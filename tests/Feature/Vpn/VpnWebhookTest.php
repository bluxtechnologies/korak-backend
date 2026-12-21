<?php

use App\Enums\VpnFulfillmentType;
use App\Enums\VpnOrderStatus;
use App\Models\Customer;
use App\Models\VpnOrder;
use App\Models\VpnPlan;
use App\Models\VpnWebhookEvent;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'services.vpn.driver' => 'aggregator_v1',
        'services.vpn.webhook_secret' => 'whsec_vpn_test_secret',
    ]);
});

function signVpnWebhook(string $body, string $eventId, int $timestamp, string $secret = 'whsec_vpn_test_secret'): array
{
    $sig = 'v1='.hash_hmac('sha256', "{$timestamp}.{$eventId}.{$body}", $secret);

    return [
        'X-DDBoost-Timestamp' => (string) $timestamp,
        'X-DDBoost-Event-Id' => $eventId,
        'X-DDBoost-Signature' => $sig,
    ];
}

it('rejects VPN webhook with invalid signature', function (): void {
    $payload = json_encode(['id' => 'evt_1', 'type' => 'ping']);

    $this->postJson('/api/v1/webhooks/vpn', json_decode($payload, true), [
        'X-DDBoost-Timestamp' => (string) time(),
        'X-DDBoost-Event-Id' => 'evt_1',
        'X-DDBoost-Signature' => 'v1=invalid',
    ])->assertStatus(400);
});

it('processes signed order.completed webhook and deduplicates replays', function (): void {
    $customer = Customer::factory()->create();
    $plan = VpnPlan::create([
        'name' => 'PureVPN 3 Months',
        'slug' => 'purevpn-3m',
        'brand' => 'purevpn',
        'duration_label' => '3 Months',
        'fulfillment_type' => VpnFulfillmentType::PROVIDER,
        'provider_plan_code' => '3',
        'price_kobo' => 850000,
    ]);

    $order = VpnOrder::create([
        'reference' => 'VPN-TESTORDER01',
        'customer_id' => $customer->id,
        'vpn_plan_id' => $plan->id,
        'fulfillment_type' => VpnFulfillmentType::PROVIDER,
        'provider_driver' => 'aggregator_v1',
        'provider_order_id' => 'DDB_VPN_1001',
        'client_reference' => 'korak-vpn-1001',
        'delivery_email' => 'buyer@example.com',
        'amount_kobo' => 850000,
        'status' => VpnOrderStatus::PENDING,
    ]);

    $bodyArray = [
        'id' => 'ddb_evt_complete_1',
        'type' => 'order.completed',
        'created_at' => now()->toIso8601String(),
        'environment' => 'sandbox',
        'data' => [
            'id' => 'DDB_VPN_1001',
            'service' => 'vpn',
            'client_reference' => 'korak-vpn-1001',
            'status' => 'active',
            'refunded_amount' => '0.00',
            'details' => [
                'plan' => 3,
                'email' => 'buyer@example.com',
            ],
        ],
    ];

    $rawBody = json_encode($bodyArray);
    $headers = signVpnWebhook($rawBody, 'ddb_evt_complete_1', time());

    $this->call('POST', '/api/v1/webhooks/vpn', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_DDBOOST_TIMESTAMP' => $headers['X-DDBoost-Timestamp'],
        'HTTP_X_DDBOOST_EVENT_ID' => $headers['X-DDBoost-Event-Id'],
        'HTTP_X_DDBOOST_SIGNATURE' => $headers['X-DDBoost-Signature'],
    ], $rawBody)->assertOk();

    expect($order->fresh()->status)->toBe(VpnOrderStatus::ACTIVE)
        ->and($order->fresh()->completed_at)->not->toBeNull()
        ->and(VpnWebhookEvent::count())->toBe(1);

    // Replay same event_id -> still 200, ignored
    $this->call('POST', '/api/v1/webhooks/vpn', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_DDBOOST_TIMESTAMP' => $headers['X-DDBoost-Timestamp'],
        'HTTP_X_DDBOOST_EVENT_ID' => $headers['X-DDBoost-Event-Id'],
        'HTTP_X_DDBOOST_SIGNATURE' => $headers['X-DDBoost-Signature'],
    ], $rawBody)->assertOk();

    expect(VpnWebhookEvent::count())->toBe(1);
});

it('automatically refunds wallet once on signed order.failed webhook', function (): void {
    $customer = Customer::factory()->create();
    $wallet = Wallet::create([
        'customer_id' => $customer->id,
        'currency' => 'NGN',
        'balance' => 100000,
    ]);

    $plan = VpnPlan::create([
        'name' => 'PureVPN 1 Month',
        'slug' => 'purevpn-1m',
        'brand' => 'purevpn',
        'duration_label' => '1 Month',
        'fulfillment_type' => VpnFulfillmentType::PROVIDER,
        'provider_plan_code' => '1',
        'price_kobo' => 500000,
    ]);

    $order = VpnOrder::create([
        'reference' => 'VPN-FAILORDER01',
        'customer_id' => $customer->id,
        'vpn_plan_id' => $plan->id,
        'fulfillment_type' => VpnFulfillmentType::PROVIDER,
        'provider_driver' => 'aggregator_v1',
        'provider_order_id' => 'DDB_VPN_FAIL_1',
        'client_reference' => 'korak-vpn-fail-1',
        'delivery_email' => 'fail@example.com',
        'amount_kobo' => 500000,
        'status' => VpnOrderStatus::PENDING,
    ]);

    $rawBody = json_encode([
        'id' => 'ddb_evt_fail_1',
        'type' => 'order.failed',
        'data' => [
            'id' => 'DDB_VPN_FAIL_1',
            'service' => 'vpn',
            'client_reference' => 'korak-vpn-fail-1',
            'status' => 'failed',
            'refunded_amount' => '5000.00',
        ],
    ]);

    $headers = signVpnWebhook($rawBody, 'ddb_evt_fail_1', time());

    $this->call('POST', '/api/v1/webhooks/vpn', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_DDBOOST_TIMESTAMP' => $headers['X-DDBoost-Timestamp'],
        'HTTP_X_DDBOOST_EVENT_ID' => $headers['X-DDBoost-Event-Id'],
        'HTTP_X_DDBOOST_SIGNATURE' => $headers['X-DDBoost-Signature'],
    ], $rawBody)->assertOk();

    expect($order->fresh()->status)->toBe(VpnOrderStatus::FAILED)
        ->and($order->fresh()->refunded_amount_kobo)->toBe(500000)
        ->and($wallet->fresh()->balance)->toBe(600000);
});
