<?php

use App\Enums\SmsActivationStatus;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\SmsActivation;
use App\Models\Wallet;
use App\Models\WebsiteService;
use App\Services\Sms\SmsSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    WebsiteService::flushCache();
    Setting::flushCache();

    // Ensure SMS service is active in Korak Services for tests
    if (! WebsiteService::where('code', 'sms')->exists()) {
        WebsiteService::create([
            'name' => 'Virtual SMS Numbers',
            'code' => 'sms',
            'category' => 'telecom',
            'description' => 'Instant virtual numbers for SMS verification.',
            'icon' => 'ti ti-message-code',
            'is_active' => true,
            'unavailable_headline' => 'SMS Verification Service Unavailable',
            'maintenance_message' => 'Instant SMS number activation is currently undergoing maintenance.',
            'sort_order' => 7,
        ]);
    }

    // Configure provider via SmsSettingsService
    app(SmsSettingsService::class)->updateFromAdmin([
        'driver' => 'rest_v1',
        'base_url' => 'https://provider.example.test/api/v1',
        'legacy_url' => 'https://provider.example.test/stubs/handler_api.php',
        'api_key' => 'test_secret_sms_key_1234',
        'webhook_ips' => '84.32.223.53,185.138.88.87',
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'flat_fee_ngn' => 0,
        'min_price_ngn' => 100,
        'timeout' => 15,
    ]);
});

it('blocks sms catalog and purchase endpoints with 503 when sms is deactivated in korak services', function (): void {
    $service = WebsiteService::findByCode('sms');
    $service->update([
        'is_active' => false,
        'maintenance_message' => 'SMS numbers temporarily paused for maintenance.',
    ]);

    $customer = Customer::factory()->create();
    $wallet = Wallet::factory()->create(['customer_id' => $customer->id, 'balance' => 500000]);

    $this->getJson(route('api.v1.sms.countries'))
        ->assertStatus(503)
        ->assertJson([
            'code' => 'service_unavailable',
            'message' => 'SMS numbers temporarily paused for maintenance.',
        ]);

    $this->getJson(route('api.v1.sms.services'))
        ->assertStatus(503)
        ->assertJson(['code' => 'service_unavailable']);

    $this->getJson(route('api.v1.sms.offers', ['services' => 'wa', 'countries' => '6']))
        ->assertStatus(503)
        ->assertJson(['code' => 'service_unavailable']);

    $this->actingAs($customer, 'customer')
        ->postJson(route('api.v1.sms.activations.store'), [
            'service_code' => 'wa',
            'country_id' => 6,
        ])
        ->assertStatus(503)
        ->assertJson(['code' => 'service_unavailable']);

    expect($wallet->fresh()->balance)->toBe(500000);

    // Public web page renders clean unavailable page
    $this->get(route('services.show', 'sms'))
        ->assertOk()
        ->assertViewIs('services.unavailable')
        ->assertSee('SMS Verification Service Unavailable');
});

it('fetches countries, services, and priced NGN offers from configured provider', function (): void {
    Http::fake([
        'https://provider.example.test/stubs/handler_api.php*action=getCountries*' => Http::response([
            ['id' => 6, 'eng' => 'Indonesia', 'visible' => 1, 'retry' => 1],
            ['id' => 99, 'eng' => 'HiddenCountry', 'visible' => 0, 'retry' => 0],
        ], 200),
        'https://provider.example.test/stubs/handler_api.php*action=getServicesList*' => Http::response([
            'status' => 'success',
            'services' => [
                ['code' => 'wa', 'name' => 'WhatsApp'],
                ['code' => 'tg', 'name' => 'Telegram'],
            ],
        ], 200),
        'https://provider.example.test/api/v1/activations/offers/sms*' => Http::response([
            'data' => [
                'wa' => [
                    '6' => [
                        'prices' => ['default' => 0.50, 'retail' => 0.50, 'min' => 0.45],
                        'counts' => ['total' => 250, 'physical' => 120, 'defaultPrice' => 100],
                    ],
                ],
            ],
        ], 200),
    ]);

    $this->getJson(route('api.v1.sms.countries'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonFragment(['id' => 6, 'name' => 'Indonesia']);

    $this->getJson(route('api.v1.sms.services'))
        ->assertOk()
        ->assertJsonFragment(['code' => 'wa', 'name' => 'WhatsApp']);

    // $0.50 * 1600 * 1.25 = ₦1,000.00 = 100,000 kobo
    $this->getJson(route('api.v1.sms.offers', ['services' => 'wa', 'countries' => '6']))
        ->assertOk()
        ->assertJsonPath('data.wa.6.amount_kobo', 100000)
        ->assertJsonPath('data.wa.6.amount_ngn', 1000)
        ->assertJsonPath('data.wa.6.available_count', 250);
});

it('falls back to lowest available map price when defaultPrice count is zero', function (): void {
    Http::fake([
        'https://provider.example.test/api/v1/activations/offers/sms*' => Http::response([
            'data' => [
                'fb' => [
                    '16' => [
                        'prices' => ['default' => 0.14, 'retail' => 0.14, 'min' => 0.14],
                        'counts' => ['total' => 500, 'physical' => 100, 'defaultPrice' => 0],
                        'map' => [
                            '0.2500' => 120,
                            '0.4000' => 380,
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    // $0.25 (lowest in map) * 1600 * 1.25 = ₦500.00 = 50,000 kobo
    $this->getJson(route('api.v1.sms.offers', ['services' => 'fb', 'countries' => '16']))
        ->assertOk()
        ->assertJsonPath('data.fb.16.amount_kobo', 50000)
        ->assertJsonPath('data.fb.16.amount_ngn', 500)
        ->assertJsonPath('data.fb.16.available_count', 500);
});

it('purchases instant SMS activation, debits NGN wallet, and hides provider internals', function (): void {
    Http::fake([
        'https://provider.example.test/api/v1/activations/offers/sms*' => Http::response([
            'data' => [
                'wa' => [
                    '6' => [
                        'prices' => ['default' => 0.50],
                        'counts' => ['total' => 100],
                    ],
                ],
            ],
        ], 200),
        'https://provider.example.test/api/v1/activations' => Http::response([
            'data' => [
                [
                    'id' => 987654321,
                    'status' => 4,
                    'phone' => 6281234567890,
                    'service' => 'wa',
                    'country' => 6,
                    'countryPhoneCode' => 62,
                    'operator' => 'axis',
                    'price' => 0.50,
                    'createdAt' => now()->toIso8601String(),
                    'expiredAt' => now()->addMinutes(20)->toIso8601String(),
                    'verificationType' => 'sms',
                    'subtype' => 1,
                    'canGetAnotherSms' => true,
                ],
            ],
        ], 200),
    ]);

    $customer = Customer::factory()->create();
    $wallet = Wallet::factory()->create(['customer_id' => $customer->id, 'balance' => 150000]); // ₦1,500.00

    $response = $this->actingAs($customer, 'customer')
        ->withHeader('Idempotency-Key', 'SMS-IDEMP-001')
        ->postJson(route('api.v1.sms.activations.store'), [
            'service_code' => 'wa',
            'service_name' => 'WhatsApp',
            'country_id' => 6,
            'country_name' => 'Indonesia',
            'operator' => 'axis',
        ]);

    $response->assertStatus(201)
        ->assertJsonPath('data.reference', 'SMS-IDEMP-001')
        ->assertJsonPath('data.phone_number', '6281234567890')
        ->assertJsonPath('data.status', 'waiting_sms')
        ->assertJsonPath('data.amount', 100000)
        ->assertJsonMissingPath('data.provider')
        ->assertJsonMissingPath('data.provider_activation_id')
        ->assertJsonMissingPath('data.provider_cost_usd');

    // Wallet debited ₦1,000.00 -> ₦500.00 left
    expect($wallet->fresh()->balance)->toBe(50000);

    // Ensure request sent verificationType = sms (no rental duration)
    Http::assertSent(function ($request): bool {
        return str_ends_with($request->url(), '/activations')
            && $request['verificationType'] === 'sms'
            && ! isset($request['duration']);
    });
});

it('auto-refunds wallet when upstream number provisioning fails', function (): void {
    Http::fake([
        'https://provider.example.test/api/v1/activations/offers/sms*' => Http::response([
            'data' => [
                'tg' => [
                    '6' => [
                        'prices' => ['default' => 0.50],
                        'counts' => ['total' => 5],
                    ],
                ],
            ],
        ], 200),
        'https://provider.example.test/api/v1/activations' => Http::response([
            'title' => 'NO_NUMBERS',
            'details' => 'Numbers Gone. Try Later',
        ], 404),
    ]);

    $customer = Customer::factory()->create();
    $wallet = Wallet::factory()->create(['customer_id' => $customer->id, 'balance' => 150000]);

    $this->actingAs($customer, 'customer')
        ->postJson(route('api.v1.sms.activations.store'), [
            'service_code' => 'tg',
            'country_id' => 6,
        ])
        ->assertStatus(422)
        ->assertJson(['code' => 'no_numbers_available']);

    expect($wallet->fresh()->balance)->toBe(150000);
    expect(SmsActivation::count())->toBe(0);
});

it('polls OTP code and completes activation cleanly', function (): void {
    $customer = Customer::factory()->create();
    $activation = SmsActivation::create([
        'customer_id' => $customer->id,
        'reference' => 'SMS-POLL-01',
        'provider' => 'rest_v1',
        'provider_activation_id' => '555666777',
        'service_code' => 'wa',
        'service_name' => 'WhatsApp',
        'country_id' => 6,
        'country_name' => 'Indonesia',
        'phone_number' => '6281234567890',
        'provider_cost_usd' => 0.50,
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'amount_kobo' => 100000,
        'currency' => 'NGN',
        'status' => SmsActivationStatus::WAITING_SMS,
        'expires_at' => now()->addMinutes(15),
    ]);

    Http::fake([
        'https://provider.example.test/api/v1/activations/555666777/otp/last' => Http::response([
            'data' => [
                'id' => '11223344',
                'smsCode' => '492018',
                'smsText' => 'Your WhatsApp code is 492-018',
                'receivedAt' => now()->toIso8601String(),
                'phoneFrom' => 'WhatsApp',
            ],
        ], 200),
    ]);

    $this->actingAs($customer, 'customer')
        ->getJson(route('api.v1.sms.activations.show', 'SMS-POLL-01'))
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.sms_code', '492018')
        ->assertJsonPath('data.sms_text', 'Your WhatsApp code is 492-018');
});

it('polls OTP code via getStatusV2 fallback when otp/last is empty and completes activation', function (): void {
    $customer = Customer::factory()->create();
    $activation = SmsActivation::create([
        'customer_id' => $customer->id,
        'reference' => 'SMS-POLL-FALLBACK-01',
        'provider' => 'rest_v1',
        'provider_activation_id' => '777888999',
        'service_code' => 'fb',
        'service_name' => 'Facebook',
        'country_id' => 6,
        'country_name' => 'Indonesia',
        'phone_number' => '6285136070640',
        'provider_cost_usd' => 0.14,
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'amount_kobo' => 28000,
        'currency' => 'NGN',
        'status' => SmsActivationStatus::WAITING_SMS,
        'expires_at' => now()->addMinutes(15),
    ]);

    Http::fake([
        'https://provider.example.test/api/v1/activations/777888999/otp/last' => Http::response(['title' => 'NOT_FOUND'], 404),
        'https://provider.example.test/api/v1/activations/777888999/otp' => Http::response(['data' => []], 200),
        'https://provider.example.test/stubs/handler_api.php*action=getStatusV2*' => Http::response([
            'verificationType' => 'sms',
            'data' => [
                'id' => '3416693217',
                'phoneFrom' => 'Facebook',
                'date' => '2026-12-20T12:15:00+00:00',
                'code' => '814290',
                'text' => '814290 is your Facebook confirmation code',
            ],
        ], 200),
    ]);

    $this->actingAs($customer, 'customer')
        ->getJson(route('api.v1.sms.activations.show', 'SMS-POLL-FALLBACK-01'))
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.sms_code', '814290')
        ->assertJsonPath('data.sms_text', '814290 is your Facebook confirmation code');
});

it('polls OTP code via plain-text getStatus STATUS_OK fallback', function (): void {
    $customer = Customer::factory()->create();
    SmsActivation::create([
        'customer_id' => $customer->id,
        'reference' => 'SMS-POLL-TEXT-01',
        'provider' => 'rest_v1',
        'provider_activation_id' => '555666777',
        'service_code' => 'tg',
        'service_name' => 'Telegram',
        'country_id' => 6,
        'country_name' => 'Indonesia',
        'phone_number' => '6285136070641',
        'provider_cost_usd' => 0.14,
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'amount_kobo' => 28000,
        'currency' => 'NGN',
        'status' => SmsActivationStatus::WAITING_SMS,
        'expires_at' => now()->addMinutes(15),
    ]);

    Http::fake([
        'https://provider.example.test/api/v1/activations/555666777/otp/last' => Http::response(['title' => 'NOT_FOUND'], 404),
        'https://provider.example.test/api/v1/activations/555666777/otp' => Http::response(['data' => []], 200),
        'https://provider.example.test/stubs/handler_api.php*action=getStatusV2*' => Http::response(['status' => 'waiting'], 200),
        'https://provider.example.test/stubs/handler_api.php*action=getStatus&*' => Http::response('STATUS_OK:492018', 200),
    ]);

    $this->actingAs($customer, 'customer')
        ->getJson(route('api.v1.sms.activations.show', 'SMS-POLL-TEXT-01'))
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.sms_code', '492018');
});

it('handles early cancel denial and single-refund cancellation cleanly', function (): void {
    $customer = Customer::factory()->create();
    $wallet = Wallet::factory()->create(['customer_id' => $customer->id, 'balance' => 50000]);

    $activation = SmsActivation::create([
        'customer_id' => $customer->id,
        'reference' => 'SMS-CANCEL-01',
        'provider' => 'rest_v1',
        'provider_activation_id' => '888999000',
        'service_code' => 'tg',
        'service_name' => 'Telegram',
        'country_id' => 6,
        'country_name' => 'Indonesia',
        'phone_number' => '6281234567890',
        'provider_cost_usd' => 0.50,
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'amount_kobo' => 100000,
        'currency' => 'NGN',
        'status' => SmsActivationStatus::WAITING_SMS,
        'expires_at' => now()->addMinutes(15),
    ]);

    Http::fake([
        'https://provider.example.test/api/v1/activations/888999000' => Http::sequence()
            ->push([
                'title' => 'EARLY_CANCEL_DENIED',
                'details' => 'Minimum activation period must pass.',
                'info' => ['minActivationTime' => 120],
            ], 409)
            ->push('', 204),
    ]);

    // Replace number endpoint remains removed
    $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/sms/activations/SMS-CANCEL-01/replace')
        ->assertStatus(404);

    // First attempt: provider says EARLY_CANCEL_DENIED (no refund yet)
    $this->actingAs($customer, 'customer')
        ->postJson(route('api.v1.sms.activations.cancel', 'SMS-CANCEL-01'))
        ->assertStatus(422)
        ->assertJson(['code' => 'early_cancel_denied']);

    expect($wallet->fresh()->balance)->toBe(50000);

    // Second attempt: provider returns 204 No Content -> cancels activation & refunds wallet once
    $this->actingAs($customer, 'customer')
        ->postJson(route('api.v1.sms.activations.cancel', 'SMS-CANCEL-01'))
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.status_label', 'Cancelled & Refunded');

    expect($wallet->fresh()->balance)->toBe(150000);
    expect($activation->fresh()->refunded_at)->not->toBeNull();

    // Third attempt: double cancel blocked
    $this->actingAs($customer, 'customer')
        ->postJson(route('api.v1.sms.activations.cancel', 'SMS-CANCEL-01'))
        ->assertStatus(422)
        ->assertJson(['code' => 'activation_not_active']);

    expect($wallet->fresh()->balance)->toBe(150000);
});

it('processes incoming SMS webhooks from whitelisted IPs and rejects unauthorized IPs', function (): void {
    $customer = Customer::factory()->create();
    $activation = SmsActivation::create([
        'customer_id' => $customer->id,
        'reference' => 'SMS-WH-01',
        'provider' => 'rest_v1',
        'provider_activation_id' => '77112233',
        'service_code' => 'tg',
        'service_name' => 'Telegram',
        'country_id' => 6,
        'country_name' => 'Indonesia',
        'phone_number' => '6281234567890',
        'provider_cost_usd' => 0.15,
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'amount_kobo' => 30000,
        'currency' => 'NGN',
        'status' => SmsActivationStatus::WAITING_SMS,
    ]);

    // Unauthorized IP rejected with 403
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->postJson(route('api.v1.webhooks.sms'), [
            'activationId' => 77112233,
            'code' => '991122',
        ])
        ->assertStatus(403);

    expect($activation->fresh()->sms_code)->toBeNull();

    // Whitelisted IP accepted and updates activation
    $this->withServerVariables(['REMOTE_ADDR' => '84.32.223.53'])
        ->postJson(route('api.v1.webhooks.sms'), [
            'activationId' => 77112233,
            'phoneFrom' => 'Telegram',
            'service' => 'tg',
            'code' => '774411',
            'text' => 'Telegram code: 774411',
            'country' => 6,
            'receivedAt' => now()->toIso8601String(),
        ])
        ->assertOk()
        ->assertJson(['status' => 'ok']);

    $activation->refresh();
    expect($activation->status)->toBe(SmsActivationStatus::COMPLETED);
    expect($activation->sms_code)->toBe('774411');

    // SMS webhook endpoint strictly requires POST; health check lives on /ping
    $this->getJson('/api/v1/webhooks/sms')->assertStatus(405);
    $this->getJson(route('api.v1.webhooks.sms.ping'))->assertOk()->assertJson(['status' => 'ok']);
});

it('allows admin to configure provider credentials, FX margin, and test live balance', function (): void {
    Http::fake([
        'https://custom-sms.example.test/stubs/handler_api.php*action=getBalance*' => Http::response('ACCESS_BALANCE:9.65', 200),
    ]);

    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.sms.index'))
        ->assertOk()
        ->assertViewIs('admin.sms.index')
        ->assertSee('Instant SMS Activations');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.sms.settings'))
        ->assertOk()
        ->assertViewIs('admin.sms.settings')
        ->assertSee('SMS Verification Settings');

    $this->actingAs($admin, 'admin')
        ->put(route('admin.sms.settings.update'), [
            'driver' => 'rest_v1',
            'base_url' => 'https://custom-sms.example.test/api/v1',
            'legacy_url' => 'https://custom-sms.example.test/stubs/handler_api.php',
            'api_key' => 'new_live_sms_secret_9876',
            'webhook_ips' => '84.32.223.53',
            'fx_rate' => 1700,
            'markup_percent' => 30,
            'flat_fee_ngn' => 50,
            'min_price_ngn' => 150,
            'timeout' => 20,
        ])
        ->assertRedirect(route('admin.sms.settings'));

    $settings = app(SmsSettingsService::class);
    expect($settings->getBaseUrl())->toBe('https://custom-sms.example.test/api/v1');
    expect($settings->getApiKey())->toBe('new_live_sms_secret_9876');
    expect($settings->getMaskedApiKey())->toEndWith('9876');
    expect($settings->getFxRate())->toBe(1700.0);

    // Test connection endpoint
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.sms.test-connection'))
        ->assertOk()
        ->assertJson([
            'status' => 'success',
            'balance' => 9.65,
            'balance_formatted' => '$9.65',
        ]);
});

it('auto-syncs open activations on index poll and accepts authenticated Cloudflare Worker relay webhooks', function (): void {
    $customer = Customer::factory()->create();
    $activation = SmsActivation::create([
        'customer_id' => $customer->id,
        'reference' => 'SMS-RELAY-01',
        'provider' => 'rest_v1',
        'provider_activation_id' => '88224466',
        'service_code' => 'tg',
        'service_name' => 'Telegram',
        'country_id' => 6,
        'country_name' => 'Indonesia',
        'phone_number' => '628199999999',
        'provider_cost_usd' => 0.15,
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'amount_kobo' => 30000,
        'currency' => 'NGN',
        'status' => SmsActivationStatus::WAITING_SMS,
    ]);

    Http::fake([
        'https://provider.example.test/api/v1/activations/88224466/otp/last' => Http::response(['data' => null], 404),
        'https://provider.example.test/api/v1/activations/88224466/otp' => Http::response(['data' => []], 200),
        'https://provider.example.test/stubs/handler_api.php*action=getStatusV2*' => Http::response('STATUS_WAIT_CODE', 200),
        'https://provider.example.test/stubs/handler_api.php*action=getStatus*' => Http::response('STATUS_WAIT_RETRY:554433', 200),
    ]);

    // Index endpoint auto-syncs open activations and returns received code
    $this->actingAs($customer, 'customer')
        ->getJson(route('api.v1.sms.activations.index'))
        ->assertOk()
        ->assertJsonPath('data.0.status', 'completed')
        ->assertJsonPath('data.0.sms_code', '554433');

    // Create a second waiting activation for Worker relay test
    $activation2 = SmsActivation::create([
        'customer_id' => $customer->id,
        'reference' => 'SMS-RELAY-02',
        'provider' => 'rest_v1',
        'provider_activation_id' => '99335577',
        'service_code' => 'wa',
        'service_name' => 'WhatsApp',
        'country_id' => 6,
        'country_name' => 'Indonesia',
        'phone_number' => '628188888888',
        'provider_cost_usd' => 0.15,
        'fx_rate' => 1600,
        'markup_percent' => 25,
        'amount_kobo' => 30000,
        'currency' => 'NGN',
        'status' => SmsActivationStatus::WAITING_SMS,
    ]);

    $admin = Admin::factory()->create();
    $this->actingAs($admin, 'admin')
        ->put(route('admin.sms.settings.update'), [
            'driver' => 'rest_v1',
            'base_url' => 'https://provider.example.test/api/v1',
            'legacy_url' => 'https://provider.example.test/stubs/handler_api.php',
            'webhook_ips' => '84.32.223.53',
            'webhook_secret' => 'cf_relay_secret_xyz999',
            'fx_rate' => 1600,
            'markup_percent' => 25,
        ])
        ->assertRedirect(route('admin.sms.settings'));

    // Non-whitelisted edge IP with wrong secret is still rejected with 403
    $this->withServerVariables(['REMOTE_ADDR' => '172.64.0.10'])
        ->postJson(route('api.v1.webhooks.sms'), [
            'activationId' => 99335577,
            'code' => '112233',
        ], ['X-Webhook-Relay-Secret' => 'wrong_secret'])
        ->assertStatus(403);

    // Non-whitelisted Cloudflare edge IP with matching X-Webhook-Relay-Secret succeeds
    $this->withServerVariables(['REMOTE_ADDR' => '172.64.0.10'])
        ->postJson(route('api.v1.webhooks.sms'), [
            'activationId' => 99335577,
            'code' => '667788',
            'text' => 'WhatsApp code 667788',
            'phoneFrom' => 'WhatsApp',
        ], [
            'X-Webhook-Relay-Secret' => 'cf_relay_secret_xyz999',
            'X-Webhook-Source-Ip' => '84.32.223.53',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ok']);

    expect($activation2->fresh()->status)->toBe(SmsActivationStatus::COMPLETED);
    expect($activation2->fresh()->sms_code)->toBe('667788');
});
