<?php

use App\Enums\AuditEventName;
use App\Enums\VpnFulfillmentType;
use App\Enums\VpnOrderStatus;
use App\Enums\VpnStockStatus;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\VpnOrder;
use App\Models\VpnPlan;
use App\Models\VpnStockItem;
use App\Models\Wallet;
use App\Models\WebsiteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    VpnPlan::query()->delete();

    WebsiteService::query()->updateOrCreate(
        ['code' => 'vpn'],
        [
            'name' => 'VPN & Logs',
            'category' => 'digital',
            'is_active' => true,
            'unavailable_headline' => 'VPN Service Unavailable',
            'sort_order' => 5,
        ]
    );

    config([
        'services.vpn.driver' => 'aggregator_v1',
        'services.vpn.environment' => 'sandbox',
        'services.vpn.base_url' => 'https://api.ddboost.com',
        'services.vpn.api_key' => 'ddb_sandbox_test_key',
        'services.vpn.signing_secret' => 'ddb_sek_test_signing_secret',
    ]);
});

it('lists active VPN plans with stock availability', function (): void {
    $providerPlan = VpnPlan::create([
        'name' => 'PureVPN 3 Months',
        'slug' => 'purevpn-3-months',
        'brand' => 'purevpn',
        'duration_label' => '3 Months',
        'duration_months' => 3,
        'fulfillment_type' => VpnFulfillmentType::PROVIDER,
        'provider_plan_code' => '3',
        'price_kobo' => 850000,
        'is_active' => true,
    ]);

    $stockPlan = VpnPlan::create([
        'name' => 'Surfshark 1 Month',
        'slug' => 'surfshark-1-month',
        'brand' => 'surfshark',
        'duration_label' => '1 Month',
        'duration_months' => 1,
        'fulfillment_type' => VpnFulfillmentType::STOCK,
        'price_kobo' => 750000,
        'is_active' => true,
    ]);

    VpnStockItem::create([
        'vpn_plan_id' => $stockPlan->id,
        'status' => VpnStockStatus::AVAILABLE,
        'encrypted_payload' => ['username' => 'surf@example.com', 'password' => 'Pass123!'],
    ]);

    $response = $this->getJson('/api/v1/vpn/plans');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment([
            'id' => $providerPlan->ulid,
            'in_stock' => true,
            'available_stock' => null,
        ])
        ->assertJsonFragment([
            'id' => $stockPlan->ulid,
            'in_stock' => true,
            'available_stock' => 1,
        ]);
});

it('purchases a provider-fulfilled VPN plan with HMAC signing and idempotency', function (): void {
    Http::fake([
        'https://api.ddboost.com/sandbox/v1/vpn/orders' => Http::response([
            'success' => true,
            'data' => [
                'id' => 'DDB7K2M9X4QWERT5YU8P1ZA3',
                'service' => 'vpn',
                'client_reference' => 'idem-vpn-001',
                'status' => 'pending',
                'amount' => '6500.00',
                'currency' => 'NGN',
                'details' => [
                    'plan' => 3,
                    'email' => 'buyer@example.com',
                ],
            ],
            'request_id' => 'req_test123',
        ], 201),
    ]);

    $customer = Customer::factory()->create(['email' => 'buyer@example.com']);
    $wallet = Wallet::create([
        'customer_id' => $customer->id,
        'currency' => 'NGN',
        'balance' => 1000000, // ₦10,000
    ]);

    $plan = VpnPlan::create([
        'name' => 'PureVPN 3 Months',
        'slug' => 'purevpn-3-months',
        'brand' => 'purevpn',
        'duration_label' => '3 Months',
        'duration_months' => 3,
        'fulfillment_type' => VpnFulfillmentType::PROVIDER,
        'provider_plan_code' => '3',
        'price_kobo' => 850000, // ₦8,500
        'is_active' => true,
    ]);

    $response = $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/vpn/orders', [
            'plan_id' => $plan->ulid,
            'idempotency_key' => 'idem-vpn-001',
        ]);

    $response->assertStatus(201)
        ->assertJson([
            'data' => [
                'status' => 'pending',
                'fulfillment_type' => 'provider',
                'delivery_email' => 'buyer@example.com',
                'amount_kobo' => 850000,
            ],
        ]);

    expect($wallet->fresh()->balance)->toBe(150000);

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://api.ddboost.com/sandbox/v1/vpn/orders'
            && $request->hasHeader('Authorization', 'Bearer ddb_sandbox_test_key')
            && $request->hasHeader('X-DDB-Timestamp')
            && $request->hasHeader('X-DDB-Nonce')
            && $request->hasHeader('X-DDB-Signature')
            && $request['plan'] === 3
            && $request['email'] === 'buyer@example.com'
            && $request['client_reference'] === 'idem-vpn-001';
    });

    // Idempotent replay with same key must NOT debit wallet or create a second order
    $replay = $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/vpn/orders', [
            'plan_id' => $plan->ulid,
            'idempotency_key' => 'idem-vpn-001',
        ]);

    $replay->assertStatus(201);
    expect(VpnOrder::count())->toBe(1);
    expect($wallet->fresh()->balance)->toBe(150000);
});

it('automatically refunds wallet when provider rejects a VPN order', function (): void {
    Http::fake([
        'https://api.ddboost.com/sandbox/v1/vpn/orders' => Http::response([
            'success' => false,
            'error' => [
                'code' => 'INSUFFICIENT_BALANCE',
                'message' => 'Provider wallet too low.',
            ],
        ], 402),
    ]);

    $customer = Customer::factory()->create(['email' => 'refund@example.com']);
    $wallet = Wallet::create([
        'customer_id' => $customer->id,
        'currency' => 'NGN',
        'balance' => 1000000,
    ]);

    $plan = VpnPlan::create([
        'name' => 'PureVPN 3 Months',
        'slug' => 'purevpn-3-months',
        'brand' => 'purevpn',
        'duration_label' => '3 Months',
        'fulfillment_type' => VpnFulfillmentType::PROVIDER,
        'provider_plan_code' => '3',
        'price_kobo' => 850000,
        'is_active' => true,
    ]);

    $response = $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/vpn/orders', [
            'plan_id' => $plan->ulid,
        ]);

    $response->assertStatus(502)
        ->assertJson([
            'code' => 'provider_order_failed',
        ]);

    expect($wallet->fresh()->balance)->toBe(1000000);
    $order = VpnOrder::first();
    expect($order->status)->toBe(VpnOrderStatus::FAILED)
        ->and($order->refunded_amount_kobo)->toBe(850000);
});

it('fulfills encrypted stock VPN order, masks deliverables on show, and audits reveal', function (): void {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $wallet = Wallet::create([
        'customer_id' => $customer->id,
        'currency' => 'NGN',
        'balance' => 1000000,
    ]);

    $plan = VpnPlan::create([
        'name' => 'ExpressVPN 1 Month',
        'slug' => 'expressvpn-1-month',
        'brand' => 'expressvpn',
        'duration_label' => '1 Month',
        'fulfillment_type' => VpnFulfillmentType::STOCK,
        'price_kobo' => 600000,
        'is_active' => true,
    ]);

    // Out of stock before adding item -> must reject without debiting
    $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/vpn/orders', ['plan_id' => $plan->ulid])
        ->assertStatus(422)
        ->assertJson(['code' => 'out_of_stock']);

    expect($wallet->fresh()->balance)->toBe(1000000);

    $stockItem = VpnStockItem::create([
        'vpn_plan_id' => $plan->id,
        'status' => VpnStockStatus::AVAILABLE,
        'encrypted_payload' => [
            'delivery_method' => 'credentials',
            'username' => 'exp_user@korak.test',
            'password' => 'SuperSecretExpress123!',
        ],
    ]);

    // Confirm raw DB column is encrypted, not plaintext
    $rawPayload = DB::table('vpn_stock_items')->where('id', $stockItem->id)->value('encrypted_payload');
    expect($rawPayload)->not->toContain('SuperSecretExpress123!');

    $orderResp = $this->actingAs($customer, 'customer')
        ->postJson('/api/v1/vpn/orders', ['plan_id' => $plan->ulid]);

    $orderResp->assertStatus(201)
        ->assertJson([
            'data' => [
                'status' => 'active',
                'fulfillment_type' => 'stock',
                'has_deliverables' => true,
                'is_revealed' => false,
            ],
        ]);

    // Password must NOT appear in order creation or show responses
    expect(json_encode($orderResp->json()))->not->toContain('SuperSecretExpress123!');

    $reference = $orderResp->json('data.reference');
    expect($stockItem->fresh()->status)->toBe(VpnStockStatus::SOLD);
    expect($wallet->fresh()->balance)->toBe(400000);

    $showResp = $this->actingAs($customer, 'customer')
        ->getJson("/api/v1/vpn/orders/{$reference}");

    $showResp->assertOk();
    expect(json_encode($showResp->json()))->not->toContain('SuperSecretExpress123!');

    // Another customer cannot reveal or view this order
    $this->actingAs($otherCustomer, 'customer')
        ->postJson("/api/v1/vpn/orders/{$reference}/reveal")
        ->assertStatus(404);

    // Owner reveals deliverables -> decrypted + audited
    $revealResp = $this->actingAs($customer, 'customer')
        ->postJson("/api/v1/vpn/orders/{$reference}/reveal");

    $revealResp->assertOk()
        ->assertJson([
            'data' => [
                'reference' => $reference,
                'reveal_count' => 1,
                'deliverables' => [
                    'username' => 'exp_user@korak.test',
                    'password' => 'SuperSecretExpress123!',
                ],
            ],
        ]);

    expect(AuditEvent::where('event', AuditEventName::VPN_DELIVERABLE_REVEALED->value)->exists())->toBeTrue();
});
