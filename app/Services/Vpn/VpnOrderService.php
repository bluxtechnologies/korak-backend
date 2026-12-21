<?php

namespace App\Services\Vpn;

use App\Enums\AuditEventName;
use App\Enums\LedgerEntryType;
use App\Enums\VpnFulfillmentType;
use App\Enums\VpnOrderStatus;
use App\Enums\VpnStockStatus;
use App\Exceptions\VpnOrderException;
use App\Models\Customer;
use App\Models\VpnOrder;
use App\Models\VpnPlan;
use App\Models\VpnStockItem;
use App\Models\VpnWebhookEvent;
use App\Models\WebsiteService;
use App\Services\Audit\AuditLogger;
use App\Services\Wallet\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VpnOrderService
{
    /**
     * Create a new VpnOrderService instance.
     */
    public function __construct(
        protected WalletService $walletService,
        protected VpnProviderManager $providerManager,
        protected VpnSettingsService $settings,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Purchase a VPN plan for a customer.
     */
    public function purchase(
        Customer $customer,
        VpnPlan $plan,
        ?string $deliveryEmail = null,
        ?string $idempotencyKey = null,
    ): VpnOrder {
        if (! WebsiteService::isServiceActive('vpn')) {
            throw new VpnOrderException(
                message: 'The VPN service is currently unavailable.',
                errorCode: 'service_unavailable',
                status: 503,
            );
        }

        if (! $plan->is_active) {
            throw new VpnOrderException(
                message: 'Selected VPN plan is not available.',
                errorCode: 'plan_unavailable',
                status: 422,
            );
        }

        $clientReference = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(preg_replace('/[^a-zA-Z0-9._:-]/', '', trim($idempotencyKey)) ?: '', 0, 80)
            : 'korak-vpn-'.strtolower((string) Str::ulid());

        /** @var VpnOrder|null $existing */
        $existing = VpnOrder::where('customer_id', $customer->id)
            ->where('client_reference', $clientReference)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        if ($plan->fulfillment_type === VpnFulfillmentType::STOCK) {
            return $this->purchaseFromStock($customer, $plan, $deliveryEmail, $clientReference);
        }

        return $this->purchaseFromProvider($customer, $plan, $deliveryEmail, $clientReference);
    }

    /**
     * Fulfill a VPN order atomically from encrypted admin stock.
     */
    protected function purchaseFromStock(
        Customer $customer,
        VpnPlan $plan,
        ?string $deliveryEmail,
        string $clientReference,
    ): VpnOrder {
        $targetEmail = $deliveryEmail ?: $customer->email;
        $orderReference = 'VPN-'.strtoupper(Str::random(12));

        $order = DB::transaction(function () use ($customer, $plan, $targetEmail, $clientReference, $orderReference): VpnOrder {
            /** @var VpnStockItem|null $stockItem */
            $stockItem = VpnStockItem::where('vpn_plan_id', $plan->id)
                ->where('status', VpnStockStatus::AVAILABLE->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($stockItem === null) {
                throw new VpnOrderException(
                    message: 'This VPN plan is currently out of stock.',
                    errorCode: 'out_of_stock',
                    status: 422,
                );
            }

            $wallet = $this->walletService->getOrCreateWallet($customer);

            $this->walletService->debit(
                wallet: $wallet,
                amount: $plan->price_kobo,
                type: LedgerEntryType::ORDER_DEBIT,
                description: "VPN Purchase: {$plan->name}",
                reference: "vpn-debit-{$orderReference}",
                metadata: [
                    'vpn_plan_id' => $plan->ulid,
                    'plan_name' => $plan->name,
                    'fulfillment_type' => VpnFulfillmentType::STOCK->value,
                ],
            );

            $order = VpnOrder::create([
                'reference' => $orderReference,
                'customer_id' => $customer->id,
                'vpn_plan_id' => $plan->id,
                'vpn_stock_item_id' => $stockItem->id,
                'fulfillment_type' => VpnFulfillmentType::STOCK,
                'client_reference' => $clientReference,
                'delivery_email' => $targetEmail,
                'amount_kobo' => $plan->price_kobo,
                'refunded_amount_kobo' => 0,
                'currency' => 'NGN',
                'status' => VpnOrderStatus::ACTIVE,
                'encrypted_deliverables' => $stockItem->encrypted_payload,
                'completed_at' => now(),
            ]);

            $stockItem->update([
                'status' => VpnStockStatus::SOLD,
                'vpn_order_id' => $order->id,
                'sold_at' => now(),
            ]);

            return $order;
        });

        $this->auditLogger->log(
            event: AuditEventName::VPN_ORDER_CREATED,
            actor: $customer,
            subject: $order,
            metadata: [
                'reference' => $order->reference,
                'plan' => $plan->slug,
                'fulfillment_type' => VpnFulfillmentType::STOCK->value,
                'amount_kobo' => $order->amount_kobo,
            ],
        );

        $this->auditLogger->log(
            event: AuditEventName::VPN_ORDER_COMPLETED,
            actor: $customer,
            subject: $order,
            metadata: ['reference' => $order->reference],
        );

        return $order->load('plan');
    }

    /**
     * Fulfill a VPN order via the configured dynamic upstream provider.
     */
    protected function purchaseFromProvider(
        Customer $customer,
        VpnPlan $plan,
        ?string $deliveryEmail,
        string $clientReference,
    ): VpnOrder {
        if ($plan->provider_plan_code === null || trim($plan->provider_plan_code) === '') {
            throw new VpnOrderException(
                message: 'This VPN plan is missing its provider plan mapping.',
                errorCode: 'plan_misconfigured',
                status: 422,
            );
        }

        $targetEmail = $deliveryEmail ?: $customer->email;
        $driver = $this->providerManager->driver();
        $environment = $this->settings->getEnvironment();
        $orderReference = 'VPN-'.strtoupper(Str::random(12));

        $order = DB::transaction(function () use ($customer, $plan, $targetEmail, $driver, $environment, $clientReference, $orderReference): VpnOrder {
            $wallet = $this->walletService->getOrCreateWallet($customer);

            $this->walletService->debit(
                wallet: $wallet,
                amount: $plan->price_kobo,
                type: LedgerEntryType::ORDER_DEBIT,
                description: "VPN Purchase: {$plan->name}",
                reference: "vpn-debit-{$orderReference}",
                metadata: [
                    'vpn_plan_id' => $plan->ulid,
                    'plan_name' => $plan->name,
                    'fulfillment_type' => VpnFulfillmentType::PROVIDER->value,
                    'provider_driver' => $driver->driverName(),
                ],
            );

            return VpnOrder::create([
                'reference' => $orderReference,
                'customer_id' => $customer->id,
                'vpn_plan_id' => $plan->id,
                'fulfillment_type' => VpnFulfillmentType::PROVIDER,
                'provider_driver' => $driver->driverName(),
                'provider_environment' => $environment,
                'client_reference' => $clientReference,
                'delivery_email' => $targetEmail,
                'amount_kobo' => $plan->price_kobo,
                'refunded_amount_kobo' => 0,
                'currency' => 'NGN',
                'status' => VpnOrderStatus::PENDING,
            ]);
        });

        $this->auditLogger->log(
            event: AuditEventName::VPN_ORDER_CREATED,
            actor: $customer,
            subject: $order,
            metadata: [
                'reference' => $order->reference,
                'plan' => $plan->slug,
                'provider_driver' => $driver->driverName(),
                'amount_kobo' => $order->amount_kobo,
            ],
        );

        $result = $driver->createOrder(
            planCode: $plan->provider_plan_code,
            email: $targetEmail,
            clientReference: $clientReference,
        );

        if (! ($result['ok'] ?? false)) {
            $reason = (string) ($result['error_message'] ?? 'Provider rejected VPN order.');
            $order->update(['status' => VpnOrderStatus::FAILED]);
            $this->refundOrder($order, "Automatic refund: {$reason}");

            throw new VpnOrderException(
                message: 'Unable to fulfill VPN order at this time. Your wallet has been refunded.',
                errorCode: 'provider_order_failed',
                status: 502,
            );
        }

        $mappedStatus = $this->mapProviderStatus((string) ($result['status'] ?? 'pending'));

        $order->update([
            'provider_order_id' => $result['provider_order_id'] ?? null,
            'status' => $mappedStatus,
            'encrypted_deliverables' => $result['deliverables'] ?? null,
            'provider_metadata' => $result['raw'] ?? null,
            'completed_at' => $mappedStatus === VpnOrderStatus::ACTIVE ? now() : null,
        ]);

        if ($mappedStatus === VpnOrderStatus::ACTIVE) {
            $this->auditLogger->log(
                event: AuditEventName::VPN_ORDER_COMPLETED,
                actor: $customer,
                subject: $order,
                metadata: ['reference' => $order->reference],
            );
        }

        return $order->fresh(['plan']) ?? $order;
    }

    /**
     * Reveal encrypted deliverables for a customer's order with audit logging.
     *
     * @return array<string, mixed>
     */
    public function revealDeliverables(Customer $customer, VpnOrder $order): array
    {
        if ($order->customer_id !== $customer->id) {
            throw new VpnOrderException(
                message: 'Resource not found.',
                errorCode: 'not_found',
                status: 404,
            );
        }

        if ($order->status->isRefundableFailure()) {
            throw new VpnOrderException(
                message: 'Deliverables are unavailable for failed or refunded orders.',
                errorCode: 'deliverable_unavailable',
                status: 422,
            );
        }

        $order->update([
            'reveal_count' => $order->reveal_count + 1,
            'revealed_at' => $order->revealed_at ?? now(),
        ]);

        $this->auditLogger->log(
            event: AuditEventName::VPN_DELIVERABLE_REVEALED,
            actor: $customer,
            subject: $order,
            metadata: [
                'reference' => $order->reference,
                'reveal_count' => $order->reveal_count,
            ],
        );

        return $order->encrypted_deliverables ?? [
            'delivery_method' => 'email',
            'email' => $order->delivery_email,
        ];
    }

    /**
     * Sync an individual provider-fulfilled order with the upstream provider.
     */
    public function syncOrderStatus(VpnOrder $order): VpnOrder
    {
        if ($order->fulfillment_type !== VpnFulfillmentType::PROVIDER || ! $order->provider_order_id) {
            return $order;
        }

        $driver = $this->providerManager->driver($order->provider_driver);
        $result = $driver->getOrder($order->provider_order_id);

        if (! ($result['ok'] ?? false)) {
            throw new VpnOrderException(
                message: (string) ($result['error_message'] ?? 'Failed to sync order status.'),
                errorCode: 'sync_failed',
                status: 502,
            );
        }

        $mappedStatus = $this->mapProviderStatus((string) ($result['status'] ?? 'pending'));

        return $this->applyProviderUpdate(
            order: $order,
            status: $mappedStatus,
            deliverables: is_array($result['deliverables'] ?? null) ? $result['deliverables'] : null,
            providerMetadata: is_array($result['raw'] ?? null) ? $result['raw'] : null,
            refundedAmountKobo: (int) round(((float) ($result['refunded_amount'] ?? 0)) * 100),
            reason: 'Provider status synced as '.$mappedStatus->value,
        );
    }

    /**
     * Handle an incoming provider webhook request.
     *
     * @return array{handled: bool, message: string}
     */
    public function handleWebhook(?string $providerDriver, Request $request): array
    {
        $driver = $this->providerManager->driver($providerDriver);
        $secret = $this->settings->getWebhookSecret();

        if (! $driver->verifyWebhookSignature($request, $secret)) {
            throw new VpnOrderException(
                message: 'Invalid webhook signature.',
                errorCode: 'invalid_signature',
                status: 400,
            );
        }

        $payload = $request->all();
        $event = $driver->parseWebhookEvent($payload);

        if ($event['event_type'] === 'ping' || $event['event_type'] === '') {
            return ['handled' => true, 'message' => 'Webhook ping acknowledged.'];
        }

        if ($event['event_id'] !== '') {
            $existing = VpnWebhookEvent::where('provider_driver', $driver->driverName())
                ->where('event_id', $event['event_id'])
                ->first();

            if ($existing !== null) {
                return ['handled' => true, 'message' => 'Duplicate webhook event ignored.'];
            }
        }

        $order = null;
        if ($event['provider_order_id']) {
            $order = VpnOrder::where('provider_order_id', $event['provider_order_id'])->first();
        }
        if ($order === null && $event['client_reference']) {
            $order = VpnOrder::where('client_reference', $event['client_reference'])->first();
        }

        if ($order !== null) {
            $mappedStatus = $this->mapWebhookStatus($event['event_type'], $event['status']);
            $this->applyProviderUpdate(
                order: $order,
                status: $mappedStatus,
                deliverables: $event['deliverables'],
                providerMetadata: $event['raw'],
                refundedAmountKobo: $event['refunded_amount_kobo'],
                reason: "Provider webhook ({$event['event_type']})",
            );
        }

        if ($event['event_id'] !== '') {
            VpnWebhookEvent::create([
                'provider_driver' => $driver->driverName(),
                'event_id' => $event['event_id'],
                'event_type' => $event['event_type'],
                'provider_order_id' => $event['provider_order_id'],
                'payload_hash' => hash('sha256', $request->getContent()),
                'processed_at' => now(),
            ]);
        }

        return ['handled' => true, 'message' => 'Webhook processed.'];
    }

    /**
     * Refund a VPN order back to the customer's wallet (idempotent).
     */
    public function refundOrder(VpnOrder $order, string $reason = 'VPN order refunded', ?int $amountKobo = null): VpnOrder
    {
        $refundAmount = $amountKobo !== null && $amountKobo > 0
            ? min($amountKobo, $order->amount_kobo)
            : $order->amount_kobo;

        if ($refundAmount <= 0 || $order->refunded_amount_kobo >= $order->amount_kobo) {
            return $order;
        }

        $alreadyRefunded = $order->refunded_amount_kobo;
        $delta = max(0, $refundAmount - $alreadyRefunded);

        if ($delta > 0) {
            $wallet = $this->walletService->getOrCreateWallet($order->customer);

            $this->walletService->credit(
                wallet: $wallet,
                amount: $delta,
                type: LedgerEntryType::REFUND,
                description: "Refund for VPN Order {$order->reference}",
                reference: "vpn-refund-{$order->reference}",
                metadata: [
                    'vpn_order_id' => $order->ulid,
                    'reason' => $reason,
                ],
            );
        }

        $newStatus = $order->status === VpnOrderStatus::FAILED
            ? VpnOrderStatus::FAILED
            : VpnOrderStatus::REFUNDED;

        $order->update([
            'status' => $newStatus,
            'refunded_amount_kobo' => $refundAmount,
            'failure_reason' => $reason,
            'refunded_at' => $order->refunded_at ?? now(),
        ]);

        $this->auditLogger->log(
            event: $newStatus === VpnOrderStatus::FAILED ? AuditEventName::VPN_ORDER_FAILED : AuditEventName::VPN_ORDER_REFUNDED,
            actor: $order->customer,
            subject: $order,
            metadata: [
                'reference' => $order->reference,
                'refunded_amount_kobo' => $refundAmount,
                'reason' => $reason,
            ],
        );

        return $order->fresh() ?? $order;
    }

    /**
     * Apply a status update from the upstream provider and handle automatic refunds.
     *
     * @param  array<string, mixed>|null  $deliverables
     * @param  array<string, mixed>|null  $providerMetadata
     */
    protected function applyProviderUpdate(
        VpnOrder $order,
        VpnOrderStatus $status,
        ?array $deliverables,
        ?array $providerMetadata,
        int $refundedAmountKobo,
        string $reason,
    ): VpnOrder {
        $updates = [
            'status' => $status,
        ];

        if ($deliverables !== null) {
            $updates['encrypted_deliverables'] = array_merge($order->encrypted_deliverables ?? [], $deliverables);
        }

        if ($providerMetadata !== null) {
            $updates['provider_metadata'] = $providerMetadata;
        }

        if (in_array($status, [VpnOrderStatus::ACTIVE, VpnOrderStatus::RENEWED], true) && $order->completed_at === null) {
            $updates['completed_at'] = now();
        }

        $order->update($updates);

        if ($status->isRefundableFailure() || $refundedAmountKobo > 0) {
            $order = $this->refundOrder($order, $reason);
        } elseif (in_array($status, [VpnOrderStatus::ACTIVE, VpnOrderStatus::RENEWED], true)) {
            $this->auditLogger->log(
                event: AuditEventName::VPN_ORDER_COMPLETED,
                actor: $order->customer,
                subject: $order,
                metadata: ['reference' => $order->reference, 'status' => $status->value],
            );
        }

        return $order->fresh(['plan']) ?? $order;
    }

    /**
     * Map an upstream provider status string to VpnOrderStatus.
     */
    protected function mapProviderStatus(string $status): VpnOrderStatus
    {
        return match (strtolower(trim($status))) {
            'active', 'completed', 'success' => VpnOrderStatus::ACTIVE,
            'renewed' => VpnOrderStatus::RENEWED,
            'expired' => VpnOrderStatus::EXPIRED,
            'failed' => VpnOrderStatus::FAILED,
            'cancelled', 'canceled' => VpnOrderStatus::CANCELLED,
            'refunded' => VpnOrderStatus::REFUNDED,
            default => VpnOrderStatus::PENDING,
        };
    }

    /**
     * Map webhook event type + status to VpnOrderStatus.
     */
    protected function mapWebhookStatus(string $eventType, ?string $status): VpnOrderStatus
    {
        if ($status !== null && $status !== '') {
            return $this->mapProviderStatus($status);
        }

        return match ($eventType) {
            'order.completed' => VpnOrderStatus::ACTIVE,
            'order.failed' => VpnOrderStatus::FAILED,
            'order.refunded' => VpnOrderStatus::REFUNDED,
            default => VpnOrderStatus::PENDING,
        };
    }
}
