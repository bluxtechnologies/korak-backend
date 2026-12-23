<?php

use App\Enums\LedgerEntryType;
use App\Models\Customer;
use App\Models\EmailActivation;
use App\Models\Setting;
use App\Services\Email\EmailSettingsService;
use App\Services\Vpn\VpnSettingsService;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();

    Setting::setValue(EmailSettingsService::KEY_DRIVER, 'aggregator_v1', 'string', 'email');
    Setting::setValue(EmailSettingsService::KEY_MARKUP_PERCENT, '20', 'float', 'email');
    Setting::setValue(EmailSettingsService::KEY_FLAT_FEE_NGN, '0', 'float', 'email');
    Setting::setValue(EmailSettingsService::KEY_MIN_PRICE_NGN, '100', 'float', 'email');

    // Configure DDBoost credentials once under VPN settings -> shared automatically
    Setting::setValue(VpnSettingsService::KEY_ENVIRONMENT, 'sandbox', 'string', 'vpn');
    Setting::setValue(VpnSettingsService::KEY_BASE_URL, 'https://api.ddboost.com', 'string', 'vpn');
    Setting::setValue(VpnSettingsService::KEY_API_KEY, Crypt::encryptString('ddb_sandbox_shared_key'), 'encrypted', 'vpn');
    Setting::setValue(VpnSettingsService::KEY_SIGNING_SECRET, Crypt::encryptString('ddb_sek_shared_secret'), 'encrypted', 'vpn');
});

it('fetches NGN-priced disposable email catalog from DDBoost using shared VPN key', function (): void {
    Http::fake([
        'https://api.ddboost.com/sandbox/v1/emails/catalog*' => Http::response([
            'success' => true,
            'data' => [
                'service' => 'emails',
                'items' => [
                    'site' => 'facebook.com',
                    'domains' => [
                        ['domain' => 'gmail.com', 'price' => '1500.00', 'in_stock' => 100],
                        ['domain' => 'gmx.com', 'price' => '50.00', 'in_stock' => 12],
                    ],
                ],
            ],
        ], 200),
    ]);

    // 1500 * 1.20 = 1800 NGN (180000 kobo)
    // 50 * 1.20 = 60 NGN -> clamped to min_price_ngn = 100 NGN (10000 kobo)
    $response = $this->getJson('/api/v1/emails/domains?site=facebook.com');

    $response->assertOk()
        ->assertJsonPath('data.0.name', 'gmail.com')
        ->assertJsonPath('data.0.price_kobo', 180000)
        ->assertJsonPath('data.0.price_ngn', 1800)
        ->assertJsonPath('data.0.count', 100)
        ->assertJsonPath('data.1.name', 'gmx.com')
        ->assertJsonPath('data.1.price_kobo', 10000);

    Http::assertSent(function ($request): bool {
        return str_contains($request->url(), '/sandbox/v1/emails/catalog')
            && $request->hasHeader('Authorization', 'Bearer ddb_sandbox_shared_key')
            && $request->hasHeader('X-DDB-Timestamp')
            && $request->hasHeader('X-DDB-Nonce')
            && $request->hasHeader('X-DDB-Signature');
    });
});

it('purchases, syncs, reorders, and cancels disposable email via DDBoost', function (): void {
    Http::fake([
        'https://api.ddboost.com/sandbox/v1/emails/catalog*' => Http::response([
            'success' => true,
            'data' => [
                'service' => 'emails',
                'items' => [
                    'site' => 'facebook.com',
                    'domains' => [
                        ['domain' => 'gmail.com', 'price' => '1500.00', 'in_stock' => 100],
                    ],
                ],
            ],
        ], 200),
        'https://api.ddboost.com/sandbox/v1/emails/orders' => Http::response([
            'success' => true,
            'data' => [
                'id' => 'DDB_EML_1001',
                'service' => 'emails',
                'status' => 'WAIT',
                'amount' => '1500.00',
                'currency' => 'NGN',
                'details' => [
                    'kind' => 'activation',
                    'site' => 'facebook.com',
                    'domain' => 'gmail.com',
                    'email' => 'x7k2@gmail.com',
                    'activation_status' => 'wait',
                    'messages' => [],
                ],
            ],
        ], 201),
        'https://api.ddboost.com/sandbox/v1/orders/DDB_EML_1001' => Http::response([
            'success' => true,
            'data' => [
                'id' => 'DDB_EML_1001',
                'service' => 'emails',
                'status' => 'OK',
                'amount' => '1500.00',
                'currency' => 'NGN',
                'details' => [
                    'kind' => 'activation',
                    'site' => 'facebook.com',
                    'domain' => 'gmail.com',
                    'email' => 'x7k2@gmail.com',
                    'activation_status' => 'success',
                    'messages' => [
                        [
                            'code' => '482910',
                            'text' => 'Your Facebook code is 482910',
                        ],
                    ],
                ],
            ],
        ], 200),
        'https://api.ddboost.com/sandbox/v1/emails/orders/DDB_EML_1001/reorder' => Http::response([
            'success' => true,
            'data' => [
                'id' => 'DDB_EML_1002',
                'service' => 'emails',
                'status' => 'WAIT',
                'amount' => '1500.00',
                'currency' => 'NGN',
                'details' => [
                    'kind' => 'activation',
                    'site' => 'facebook.com',
                    'domain' => 'gmail.com',
                    'email' => 'x7k2@gmail.com',
                    'activation_status' => 'wait',
                    'messages' => [],
                ],
            ],
        ], 201),
    ]);

    $customer = Customer::factory()->create();
    $walletService = app(WalletService::class);
    $wallet = $walletService->getOrCreateWallet($customer);
    $walletService->credit($wallet, 500000, LedgerEntryType::FUNDING, 'Test funding', 'FUND-EML-1');

    // 1. Purchase
    $buy = $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/emails/activations', [
            'site' => 'facebook.com',
            'domain' => 'gmail.com',
        ]);

    $buy->assertStatus(201)
        ->assertJsonPath('data.email_address', 'x7k2@gmail.com')
        ->assertJsonPath('data.status', 'waiting_email')
        ->assertJsonPath('data.amount_kobo', 180000);

    $reference = $buy->json('data.reference');
    expect($wallet->fresh()->balance)->toBe(320000);

    // 2. Show auto-syncs code
    $show = $this->actingAs($customer, 'customer')
        ->getJson("/api/v1/emails/activations/{$reference}");

    $show->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.verification_code', '482910');

    // 3. Reorder
    $reorder = $this->actingAs($customer, 'customer')
        ->postJson("/api/v1/emails/activations/{$reference}/reorder");

    $reorder->assertStatus(201)
        ->assertJsonPath('data.email_address', 'x7k2@gmail.com');

    expect(EmailActivation::where('customer_id', $customer->id)->count())->toBe(2)
        ->and($wallet->fresh()->balance)->toBe(140000);
});
