<?php

use App\Enums\VpnFulfillmentType;
use App\Models\Admin;
use App\Models\VpnPlan;
use App\Models\VpnStockItem;
use App\Services\Vpn\VpnSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('allows admin to create VPN plans and bulk upload encrypted stock', function (): void {
    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.vpn.plans.store'), [
            'name' => 'Surfshark 1 Month',
            'brand' => 'surfshark',
            'duration_label' => '1 Month',
            'duration_months' => 1,
            'fulfillment_type' => VpnFulfillmentType::STOCK->value,
            'price_ngn' => 7500,
            'cost_ngn' => 6000,
        ])
        ->assertRedirect();

    $plan = VpnPlan::where('brand', 'surfshark')->first();
    expect($plan)->not->toBeNull()
        ->and($plan->price_kobo)->toBe(750000);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.vpn.stock.store'), [
            'vpn_plan_id' => $plan->id,
            'batch_reference' => 'SURF-01',
            'bulk_lines' => "acc1@test.com:Pass111\nacc2@test.com:Pass222",
        ])
        ->assertRedirect();

    expect(VpnStockItem::where('vpn_plan_id', $plan->id)->count())->toBe(2);
});

it('allows admin to save dynamic VPN provider settings and test connection', function (): void {
    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'admin')
        ->put(route('admin.vpn.settings.update'), [
            'driver' => 'aggregator_v1',
            'environment' => 'sandbox',
            'base_url' => 'https://api.ddboost.com',
            'timeout' => 25,
            'api_key' => 'ddb_sandbox_new_key',
            'signing_secret' => 'ddb_sek_new_secret',
            'webhook_secret' => 'whsec_new_secret',
        ])
        ->assertRedirect();

    $settings = app(VpnSettingsService::class);
    expect($settings->getDriver())->toBe('aggregator_v1')
        ->and($settings->getApiKey())->toBe('ddb_sandbox_new_key')
        ->and($settings->getSigningSecret())->toBe('ddb_sek_new_secret')
        ->and($settings->getWebhookSecret())->toBe('whsec_new_secret');

    Http::fake([
        'https://api.ddboost.com/sandbox/v1/ping' => Http::response([
            'success' => true,
            'data' => ['environment' => 'sandbox', 'status' => 'ok', 'maintenance' => false],
        ]),
        'https://api.ddboost.com/sandbox/v1/balance' => Http::response([
            'success' => true,
            'data' => ['environment' => 'sandbox', 'currency' => 'NGN', 'balance' => '50000.00'],
        ]),
    ]);

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.vpn.test-connection'))
        ->assertOk()
        ->assertJson([
            'status' => 'success',
            'data' => [
                'environment' => 'sandbox',
                'balance' => '50000.00',
                'currency' => 'NGN',
            ],
        ]);
});

it('allows super admin to trigger migrations and cache clear from dashboard without shell', function (): void {
    $superAdmin = Admin::factory()->superAdmin()->create();
    $regularAdmin = Admin::factory()->create();

    $this->actingAs($regularAdmin, 'admin')
        ->post(route('admin.system.migrate'))
        ->assertStatus(403);

    $this->actingAs($superAdmin, 'admin')
        ->post(route('admin.system.migrate'))
        ->assertRedirect();

    $this->actingAs($superAdmin, 'admin')
        ->post(route('admin.system.optimize-clear'))
        ->assertRedirect();
});
