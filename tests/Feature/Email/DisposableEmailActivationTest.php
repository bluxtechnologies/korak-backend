<?php

use App\Enums\EmailActivationStatus;
use App\Enums\LedgerEntryType;
use App\Models\Customer;
use App\Models\EmailActivation;
use App\Models\Setting;
use App\Models\WebsiteService;
use App\Services\Email\EmailSettingsService;
use App\Services\Sms\SmsSettingsService;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();

    Setting::setValue(EmailSettingsService::KEY_DRIVER, 'rest_v1', 'string', 'email');
    Setting::setValue(SmsSettingsService::KEY_BASE_URL, 'https://api.example-gateway.test/v1', 'string', 'sms');
    Setting::setValue(SmsSettingsService::KEY_API_KEY, Crypt::encryptString('test_api_key_123'), 'encrypted', 'sms');
    Setting::setValue(EmailSettingsService::KEY_FX_RATE, '1600', 'float', 'email');
    Setting::setValue(EmailSettingsService::KEY_MARKUP_PERCENT, '25', 'float', 'email');
    Setting::setValue(EmailSettingsService::KEY_FLAT_FEE_NGN, '0', 'float', 'email');
    Setting::setValue(EmailSettingsService::KEY_MIN_PRICE_NGN, '50', 'float', 'email');
});

it('fetches priced disposable email domains and enforces korak services toggle', function (): void {
    Http::fake([
        'https://api.example-gateway.test/v1/emails/domains*' => Http::response([
            'data' => [
                ['name' => 'gmail.com', 'cost' => 0.10, 'count' => 42],
                ['name' => 'outlook.com', 'cost' => 0.01, 'count' => 15],
            ],
        ], 200),
    ]);

    // 0.10 * 1600 * 1.25 = 200 NGN (20000 kobo)
    // 0.01 * 1600 * 1.25 = 20 NGN -> clamped to min_price_ngn = 50 NGN (5000 kobo)
    $response = $this->getJson('/api/v1/emails/domains?site=telegram.com');

    $response->assertOk()
        ->assertJsonPath('data.0.name', 'gmail.com')
        ->assertJsonPath('data.0.price_kobo', 20000)
        ->assertJsonPath('data.0.price_ngn', 200)
        ->assertJsonPath('data.1.name', 'outlook.com')
        ->assertJsonPath('data.1.price_kobo', 5000);

    // Deactivate service in Korak Services
    WebsiteService::where('code', 'disposable_emails')->update(['is_active' => false]);
    WebsiteService::flushCache();

    $this->getJson('/api/v1/emails/domains?site=telegram.com')
        ->assertStatus(503)
        ->assertJsonPath('code', 'service_unavailable');
});

it('purchases a disposable email activation, syncs code, reorders, and cancels with refund', function (): void {
    $customer = Customer::factory()->create();
    $wallet = app(WalletService::class)->getOrCreateWallet($customer);
    app(WalletService::class)->credit(
        wallet: $wallet,
        amount: 100000, // ₦1,000.00
        type: LedgerEntryType::MANUAL_ADJUSTMENT,
        description: 'Test funding',
        reference: 'TEST-EML-FUND-1',
    );

    Http::fake([
        'https://api.example-gateway.test/v1/emails/domains*' => Http::response([
            'data' => [
                ['name' => 'gmail.com', 'cost' => 0.10, 'count' => 10],
            ],
        ], 200),
        'https://api.example-gateway.test/v1/emails' => Http::response([
            'data' => [
                'id' => 9001,
                'site' => 'telegram.com',
                'email' => 'tempuser9001@gmail.com',
                'status' => 'WAIT',
                'value' => null,
                'cost' => 0.10,
                'currency' => 'USD',
                'date' => now()->toIso8601String(),
                'message' => null,
            ],
        ], 201),
        'https://api.example-gateway.test/v1/emails/9001' => Http::sequence()
            ->push([
                'data' => [
                    'id' => 9001,
                    'site' => 'telegram.com',
                    'email' => 'tempuser9001@gmail.com',
                    'status' => 'SUCCESS',
                    'value' => '482910',
                    'cost' => 0.10,
                    'currency' => 'USD',
                    'date' => now()->toIso8601String(),
                    'message' => 'Your Telegram code is 482910',
                ],
            ], 200),
        'https://api.example-gateway.test/v1/emails/9001/reorder' => Http::response([
            'data' => [
                'id' => 9002,
                'site' => 'telegram.com',
                'email' => 'tempuser9001@gmail.com',
                'status' => 'WAIT',
                'value' => null,
                'cost' => 0.10,
                'currency' => 'USD',
                'date' => now()->toIso8601String(),
                'message' => null,
            ],
        ], 200),
        'https://api.example-gateway.test/v1/emails/9002' => Http::response('', 204),
    ]);

    // 1. Purchase single email (-₦200 => ₦800 left)
    $purchaseRes = $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/emails/activations', [
            'site' => 'telegram.com',
            'domain' => 'gmail.com',
        ]);

    $purchaseRes->assertStatus(201)
        ->assertJsonPath('data.email_address', 'tempuser9001@gmail.com')
        ->assertJsonPath('data.status', 'waiting_email');

    $reference = $purchaseRes->json('data.reference');
    expect($wallet->fresh()->balance)->toBe(80000);

    // 2. Poll/show syncs incoming code
    $showRes = $this->actingAs($customer, 'customer')
        ->getJson("/api/v1/emails/activations/{$reference}");

    $showRes->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.verification_code', '482910')
        ->assertJsonPath('data.email_message', 'Your Telegram code is 482910');

    // 3. Reorder (-₦200 => ₦600 left)
    $reorderRes = $this->actingAs($customer, 'customer')
        ->postJson("/api/v1/emails/activations/{$reference}/reorder");

    $reorderRes->assertStatus(201)
        ->assertJsonPath('data.status', 'waiting_email');

    $reorderedRef = $reorderRes->json('data.reference');
    expect($wallet->fresh()->balance)->toBe(60000);

    // 4. Cancel reordered activation (+₦200 refund => ₦800 left)
    $cancelRes = $this->actingAs($customer, 'customer')
        ->postJson("/api/v1/emails/activations/{$reorderedRef}/cancel");

    $cancelRes->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    expect($wallet->fresh()->balance)->toBe(80000);
});

it('purchases bulk disposable emails and refunds unfulfilled slots', function (): void {
    $customer = Customer::factory()->create();
    $wallet = app(WalletService::class)->getOrCreateWallet($customer);
    app(WalletService::class)->credit(
        wallet: $wallet,
        amount: 100000, // ₦1,000.00
        type: LedgerEntryType::MANUAL_ADJUSTMENT,
        description: 'Test bulk funding',
        reference: 'TEST-EML-FUND-2',
    );

    Http::fake([
        'https://api.example-gateway.test/v1/emails/domains*' => Http::response([
            'data' => [
                ['name' => 'gmail.com', 'cost' => 0.10, 'count' => 10],
            ],
        ], 200),
        // Requested 3, provider returns 2 => 1 slot (₦200) must be refunded
        'https://api.example-gateway.test/v1/emails/batch' => Http::response([
            'data' => [
                [
                    'id' => 9101,
                    'site' => 'telegram.com',
                    'email' => 'bulk1@gmail.com',
                    'status' => 'WAIT',
                    'value' => null,
                    'cost' => 0.10,
                    'currency' => 'USD',
                    'date' => now()->toIso8601String(),
                    'message' => null,
                ],
                [
                    'id' => 9102,
                    'site' => 'telegram.com',
                    'email' => 'bulk2@gmail.com',
                    'status' => 'WAIT',
                    'value' => null,
                    'cost' => 0.10,
                    'currency' => 'USD',
                    'date' => now()->toIso8601String(),
                    'message' => null,
                ],
            ],
            'meta' => ['count' => 2],
        ], 201),
    ]);

    $res = $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/emails/activations/batch', [
            'site' => 'telegram.com',
            'domain' => 'gmail.com',
            'count' => 3,
        ]);

    $res->assertStatus(201)
        ->assertJsonPath('data.count', 2);

    // ₦1,000 - (3 * ₦200) + ₦200 partial refund = ₦600 (60000 kobo)
    expect($wallet->fresh()->balance)->toBe(60000);
    expect(EmailActivation::where('customer_id', $customer->id)->count())->toBe(2);
    expect(EmailActivation::where('customer_id', $customer->id)->first()?->status)->toBe(EmailActivationStatus::WAITING_EMAIL);
});
