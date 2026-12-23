<?php

namespace App\Services\Sms;

use App\Enums\AuditEventName;
use App\Enums\LedgerEntryType;
use App\Enums\SmsActivationStatus;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\SmsActivationException;
use App\Models\Customer;
use App\Models\SmsActivation;
use App\Services\Audit\AuditLogger;
use App\Services\Wallet\WalletService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SmsActivationService
{
    /**
     * Create a new SmsActivationService instance.
     */
    public function __construct(
        protected SmsProviderManager $providerManager,
        protected SmsSettingsService $settings,
        protected WalletService $walletService,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * List supported countries for instant SMS activations.
     *
     * @return array<string, mixed>
     */
    public function getCountries(): array
    {
        return $this->providerManager->driver()->getCountries();
    }

    /**
     * List supported target services (platforms) for SMS verification.
     *
     * @return array<string, mixed>
     */
    public function getServices(?int $countryId = null): array
    {
        return $this->providerManager->driver()->getServices($countryId);
    }

    /**
     * Fetch live instant SMS offers with server-computed customer NGN pricing.
     *
     * @param  list<string>  $services
     * @param  list<int>  $countries
     * @return array<string, mixed>
     */
    public function getPricedOffers(array $services = [], array $countries = []): array
    {
        $raw = $this->providerManager->driver()->getOffers($services, $countries);

        if (($raw['status'] ?? 'error') !== 'success') {
            return $raw;
        }

        $priced = [];
        $fxRate = $this->settings->getFxRate();
        $markupPercent = $this->settings->getMarkupPercent();

        foreach ($raw['data'] ?? [] as $serviceCode => $countryOffers) {
            if (! is_array($countryOffers)) {
                continue;
            }

            foreach ($countryOffers as $countryId => $offer) {
                if (! is_array($offer)) {
                    continue;
                }

                $counts = is_array($offer['counts'] ?? null) ? $offer['counts'] : [];
                $usdCost = $this->resolveOfferUsdPrice($offer);
                $availableCount = (int) ($counts['total'] ?? 0);

                if ($usdCost <= 0) {
                    continue;
                }

                $amountKobo = $this->settings->calculateCustomerPriceKobo($usdCost);

                $priced[(string) $serviceCode][(string) $countryId] = [
                    'service_code' => (string) $serviceCode,
                    'country_id' => (int) $countryId,
                    'available_count' => $availableCount,
                    'amount_kobo' => $amountKobo,
                    'amount_ngn' => round($amountKobo / 100, 2),
                    'formatted_price' => '₦'.number_format($amountKobo / 100, 2),
                    'currency' => 'NGN',
                    'pricing_meta' => [
                        'fx_rate' => $fxRate,
                        'markup_percent' => $markupPercent,
                    ],
                ];
            }
        }

        return [
            'status' => 'success',
            'data' => $priced,
        ];
    }

    /**
     * Purchase an instant SMS verification number for a customer.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InsufficientBalanceException
     * @throws SmsActivationException
     */
    public function purchase(Customer $customer, array $data, ?string $idempotencyKey = null): SmsActivation
    {
        $serviceCode = strtolower(trim((string) $data['service_code']));
        $countryId = (int) $data['country_id'];
        $operator = isset($data['operator']) && trim((string) $data['operator']) !== ''
            ? trim((string) $data['operator'])
            : null;
        $serviceName = trim((string) ($data['service_name'] ?? strtoupper($serviceCode)));
        $countryName = trim((string) ($data['country_name'] ?? 'Country #'.$countryId));

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $existing = SmsActivation::where('customer_id', $customer->id)
                ->where('reference', trim($idempotencyKey))
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $provider = $this->providerManager->driver();

        // 1. Always look up live provider offer price server-side (never trust client pricing)
        $offerResult = $provider->getOffers([$serviceCode], [$countryId]);
        if (($offerResult['status'] ?? 'error') !== 'success') {
            throw new SmsActivationException(
                message: (string) ($offerResult['message'] ?? 'Unable to verify live availability for this service and country.'),
                errorCode: (string) ($offerResult['code'] ?? 'offer_lookup_failed'),
                statusCode: 502,
            );
        }

        $offer = $offerResult['data'][$serviceCode][(string) $countryId]
            ?? $offerResult['data'][$serviceCode][$countryId]
            ?? null;

        if (! is_array($offer)) {
            throw new SmsActivationException(
                message: 'No instant SMS numbers are available for the selected service and country.',
                errorCode: 'no_numbers_available',
                statusCode: 422,
            );
        }

        $availableCount = (int) ($offer['counts']['total'] ?? 0);
        if ($availableCount <= 0) {
            throw new SmsActivationException(
                message: 'Stock is currently exhausted for this service and country.',
                errorCode: 'no_numbers_available',
                statusCode: 422,
            );
        }

        $providerUsdPrice = $this->resolveOfferUsdPrice($offer);
        if ($providerUsdPrice <= 0) {
            throw new SmsActivationException(
                message: 'Unable to determine a valid price for this activation.',
                errorCode: 'invalid_offer_price',
                statusCode: 422,
            );
        }

        $amountKobo = $this->settings->calculateCustomerPriceKobo($providerUsdPrice);
        $fxRate = $this->settings->getFxRate();
        $markupPercent = $this->settings->getMarkupPercent();

        $reference = ($idempotencyKey !== null && trim($idempotencyKey) !== '')
            ? trim($idempotencyKey)
            : 'SMS-'.strtoupper(Str::random(12));

        $wallet = $this->walletService->getOrCreateWallet($customer);

        // 2. Atomically debit customer wallet first
        DB::transaction(function () use ($wallet, $amountKobo, $reference, $serviceCode, $countryId, $operator): void {
            $this->walletService->debit(
                wallet: $wallet,
                amount: $amountKobo,
                type: LedgerEntryType::ORDER_DEBIT,
                description: "Instant SMS Activation: {$serviceCode} (Country #{$countryId})",
                reference: $reference,
                metadata: [
                    'channel' => 'sms_activation',
                    'service_code' => $serviceCode,
                    'country_id' => $countryId,
                    'operator' => $operator,
                ],
            );
        });

        // 3. Provision phone number from upstream provider
        $upstream = $provider->purchaseActivation(
            serviceCode: $serviceCode,
            countryId: $countryId,
            operator: $operator,
            maxPriceUsd: $providerUsdPrice * 1.15, // Small buffer for sudden upstream micro-fluctuations
            resellerUserId: $customer->ulid,
        );

        if (($upstream['status'] ?? 'error') !== 'success' || empty($upstream['activation'])) {
            // Auto-refund customer wallet immediately on provisioning failure
            DB::transaction(function () use ($wallet, $amountKobo, $reference, $upstream): void {
                $this->walletService->credit(
                    wallet: $wallet,
                    amount: $amountKobo,
                    type: LedgerEntryType::REFUND,
                    description: 'Auto-Refund: Instant SMS activation could not be provisioned',
                    reference: "{$reference}-REFUND",
                    metadata: [
                        'channel' => 'sms_activation_refund',
                        'reason' => $upstream['code'] ?? 'provider_failed',
                    ],
                );
            });

            $upstreamCode = (string) ($upstream['code'] ?? 'provider_failed');
            $clientActionableCodes = [
                'no_numbers_available',
                'invalid_operator',
                'price_changed',
                'invalid_service',
                'invalid_country',
                'service_temporarily_restricted',
                'provider_rate_limited',
            ];

            throw new SmsActivationException(
                message: (string) ($upstream['message'] ?? 'Unable to provision a virtual SMS number right now.'),
                errorCode: $upstreamCode,
                statusCode: in_array($upstreamCode, $clientActionableCodes, true) ? 422 : 502,
            );
        }

        $actData = $upstream['activation'];
        $actualUsdCost = (float) ($actData['cost_usd'] > 0 ? $actData['cost_usd'] : $providerUsdPrice);

        // 4. Persist activation record
        $activation = SmsActivation::create([
            'customer_id' => $customer->id,
            'reference' => $reference,
            'provider' => $provider->driverKey(),
            'provider_activation_id' => (string) $actData['provider_activation_id'],
            'service_code' => $serviceCode,
            'service_name' => $serviceName,
            'country_id' => $countryId,
            'country_name' => $countryName,
            'country_phone_code' => $actData['country_phone_code'] ?? null,
            'operator' => $actData['operator'] ?? $operator,
            'phone_number' => (string) $actData['phone_number'],
            'provider_cost_usd' => $actualUsdCost,
            'fx_rate' => $fxRate,
            'markup_percent' => $markupPercent,
            'amount_kobo' => $amountKobo,
            'currency' => 'NGN',
            'status' => SmsActivationStatus::WAITING_SMS,
            'can_resend_sms' => (bool) ($actData['can_resend_sms'] ?? false),
            'expires_at' => ! empty($actData['expires_at']) ? Carbon::parse((string) $actData['expires_at']) : now()->addMinutes(20),
            'metadata' => [
                'raw_status' => $actData['raw_status'] ?? null,
            ],
        ]);

        $this->auditLogger->log(
            event: AuditEventName::SMS_ACTIVATION_PURCHASED,
            actor: $customer,
            subject: $activation,
            metadata: [
                'reference' => $activation->reference,
                'service_code' => $serviceCode,
                'country_id' => $countryId,
                'amount_kobo' => $amountKobo,
            ],
        );

        return $activation;
    }

    /**
     * Poll upstream provider for OTP updates on an open SMS activation.
     */
    public function syncOtp(SmsActivation $activation): SmsActivation
    {
        if (! $activation->status->isOpen() || ! $activation->provider_activation_id) {
            return $activation;
        }

        $provider = $this->providerManager->driver($activation->provider);
        $otpResult = $provider->fetchActivationOtp($activation->provider_activation_id);

        if (($otpResult['status'] ?? 'error') === 'success' && ! empty($otpResult['received'])) {
            return $this->markCompletedWithOtp(
                activation: $activation,
                smsCode: $otpResult['sms_code'] ?? null,
                smsText: $otpResult['sms_text'] ?? null,
                receivedAt: $otpResult['received_at'] ?? null,
                phoneFrom: $otpResult['phone_from'] ?? null,
            );
        }

        // If upstream already cancelled the activation, refund if not already refunded
        if (! empty($otpResult['cancelled'])) {
            try {
                return $this->cancelAndRefund($activation, forceAdmin: true);
            } catch (Throwable) {
                // Keep existing state if already handled or ineligible
            }
        }

        // If expired without receiving an OTP, cancel upstream and refund the customer wallet
        if ($activation->expires_at && $activation->expires_at->isPast() && $activation->sms_code === null) {
            try {
                return $this->cancelAndRefund($activation, forceAdmin: true);
            } catch (Throwable) {
                $activation->update(['status' => SmsActivationStatus::EXPIRED]);
            }
        }

        return $activation->fresh() ?? $activation;
    }

    /**
     * Request another SMS OTP on the same active number.
     *
     * @throws SmsActivationException
     */
    public function requestResend(SmsActivation $activation): SmsActivation
    {
        if (! $activation->status->isOpen() || ! $activation->provider_activation_id) {
            throw new SmsActivationException(
                message: 'Another SMS can only be requested for an active activation.',
                errorCode: 'activation_not_active',
                statusCode: 422,
            );
        }

        $result = $this->providerManager->driver($activation->provider)
            ->requestAnotherSms($activation->provider_activation_id);

        if (($result['status'] ?? 'error') !== 'success') {
            throw new SmsActivationException(
                message: (string) ($result['message'] ?? 'Unable to request another SMS right now.'),
                errorCode: (string) ($result['code'] ?? 'resend_failed'),
                statusCode: 422,
            );
        }

        return $activation->fresh() ?? $activation;
    }

    /**
     * Mark an activation as completed on both provider and Korak.
     *
     * @throws SmsActivationException
     */
    public function finish(SmsActivation $activation): SmsActivation
    {
        if ($activation->status === SmsActivationStatus::CANCELLED || $activation->refunded_at !== null) {
            throw new SmsActivationException(
                message: 'Cannot complete an activation that has already been cancelled.',
                errorCode: 'activation_already_cancelled',
                statusCode: 422,
            );
        }

        if ($activation->provider_activation_id) {
            $this->providerManager->driver($activation->provider)
                ->finishActivation($activation->provider_activation_id);
        }

        $activation->update([
            'status' => SmsActivationStatus::COMPLETED,
            'completed_at' => $activation->completed_at ?? now(),
        ]);

        return $activation->fresh() ?? $activation;
    }

    /**
     * Cancel an activation upstream and refund the customer's NGN wallet atomically when no OTP was received.
     *
     * @throws SmsActivationException
     */
    public function cancelAndRefund(SmsActivation $activation, bool $forceAdmin = false): SmsActivation
    {
        if (! $activation->status->isOpen() && ! $forceAdmin) {
            throw new SmsActivationException(
                message: 'This activation is no longer open for cancellation.',
                errorCode: 'activation_not_active',
                statusCode: 422,
            );
        }

        if ($activation->sms_code !== null && ! $forceAdmin) {
            throw new SmsActivationException(
                message: 'An OTP code was already received on this number; cancellation is not permitted.',
                errorCode: 'otp_already_received',
                statusCode: 422,
            );
        }

        if ($activation->refunded_at !== null) {
            throw new SmsActivationException(
                message: 'This activation has already been refunded.',
                errorCode: 'already_refunded',
                statusCode: 422,
            );
        }

        // Cancel on provider first so upstream float is refunded (unless admin forces internal refund)
        if ($activation->provider_activation_id) {
            $cancelResult = $this->providerManager->driver($activation->provider)
                ->cancelActivation($activation->provider_activation_id);

            if (empty($cancelResult['cancelled']) && ! $forceAdmin) {
                throw new SmsActivationException(
                    message: (string) ($cancelResult['message'] ?? 'Unable to cancel this activation upstream.'),
                    errorCode: (string) ($cancelResult['code'] ?? 'cancel_denied'),
                    statusCode: 422,
                    details: isset($cancelResult['retry_after_seconds'])
                        ? ['retry_after_seconds' => $cancelResult['retry_after_seconds']]
                        : null,
                );
            }
        }

        return DB::transaction(function () use ($activation): SmsActivation {
            /** @var SmsActivation $locked */
            $locked = SmsActivation::whereKey($activation->id)->lockForUpdate()->firstOrFail();

            if ($locked->refunded_at !== null || $locked->status === SmsActivationStatus::CANCELLED) {
                return $locked;
            }

            $customer = $locked->customer;
            $wallet = $this->walletService->getOrCreateWallet($customer);

            $this->walletService->credit(
                wallet: $wallet,
                amount: $locked->amount_kobo,
                type: LedgerEntryType::REFUND,
                description: "Refund: Cancelled SMS Activation [{$locked->service_code}]",
                reference: "{$locked->reference}-CANCEL-REFUND",
                metadata: [
                    'channel' => 'sms_activation_cancel',
                    'activation_ulid' => $locked->ulid,
                    'service_code' => $locked->service_code,
                ],
            );

            $locked->update([
                'status' => SmsActivationStatus::CANCELLED,
                'cancelled_at' => now(),
                'refunded_at' => now(),
            ]);

            $this->auditLogger->log(
                event: AuditEventName::SMS_ACTIVATION_CANCELLED,
                actor: $customer,
                subject: $locked,
                metadata: [
                    'reference' => $locked->reference,
                    'amount_kobo' => $locked->amount_kobo,
                    'refunded' => true,
                ],
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Process an incoming SMS webhook notification idempotently.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleIncomingWebhook(array $payload): ?SmsActivation
    {
        $parsed = $this->providerManager->driver()->parseIncomingWebhook($payload);
        if (! $parsed) {
            return null;
        }

        $activation = SmsActivation::where('provider_activation_id', $parsed['provider_activation_id'])
            ->latest('id')
            ->first();

        if (! $activation) {
            return null;
        }

        return $this->markCompletedWithOtp(
            activation: $activation,
            smsCode: $parsed['sms_code'],
            smsText: $parsed['sms_text'],
            receivedAt: $parsed['received_at'],
            phoneFrom: $parsed['phone_from'],
        );
    }

    /**
     * Persist received OTP details idempotently inside a row-locked transaction.
     */
    protected function markCompletedWithOtp(
        SmsActivation $activation,
        ?string $smsCode,
        ?string $smsText,
        ?string $receivedAt = null,
        ?string $phoneFrom = null,
    ): SmsActivation {
        return DB::transaction(function () use ($activation, $smsCode, $smsText, $receivedAt, $phoneFrom): SmsActivation {
            /** @var SmsActivation $locked */
            $locked = SmsActivation::whereKey($activation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === SmsActivationStatus::CANCELLED || $locked->refunded_at !== null) {
                return $locked;
            }

            $meta = is_array($locked->metadata) ? $locked->metadata : [];
            if ($phoneFrom !== null && $phoneFrom !== '') {
                $meta['phone_from'] = $phoneFrom;
            }

            $locked->update([
                'sms_code' => $smsCode ?: $locked->sms_code,
                'sms_text' => $smsText ?: $locked->sms_text,
                'received_at' => $locked->received_at ?? ($receivedAt ? Carbon::parse($receivedAt) : now()),
                'completed_at' => $locked->completed_at ?? now(),
                'status' => SmsActivationStatus::COMPLETED,
                'metadata' => $meta,
            ]);

            $this->auditLogger->log(
                event: AuditEventName::SMS_ACTIVATION_COMPLETED,
                actor: $locked->customer,
                subject: $locked,
                metadata: [
                    'reference' => $locked->reference,
                    'service_code' => $locked->service_code,
                ],
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Resolve the lowest available USD price from a provider offer payload.
     * When `counts.defaultPrice` is 0, `prices.default` has no stock and the
     * lowest available tier must be read from `map`.
     *
     * @param  array<string, mixed>  $offer
     */
    protected function resolveOfferUsdPrice(array $offer): float
    {
        $prices = is_array($offer['prices'] ?? null) ? $offer['prices'] : [];
        $counts = is_array($offer['counts'] ?? null) ? $offer['counts'] : [];
        $map = is_array($offer['map'] ?? null) ? $offer['map'] : [];

        $defaultUsd = (float) ($prices['default'] ?? $prices['retail'] ?? $prices['min'] ?? 0);

        $defaultPriceAvailable = array_key_exists('defaultPrice', $counts)
            ? (int) $counts['defaultPrice'] > 0
            : true;

        if ($map !== []) {
            $availablePrices = [];
            foreach ($map as $priceKey => $stockCount) {
                if (is_numeric($priceKey) && (int) $stockCount > 0 && (float) $priceKey > 0) {
                    $availablePrices[] = (float) $priceKey;
                }
            }

            if ($availablePrices !== []) {
                $minMapPrice = min($availablePrices);

                if (! $defaultPriceAvailable || $defaultUsd <= 0 || $minMapPrice > $defaultUsd) {
                    return $minMapPrice;
                }
            }
        }

        return $defaultUsd;
    }
}
