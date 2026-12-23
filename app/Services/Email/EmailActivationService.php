<?php

namespace App\Services\Email;

use App\Enums\AuditEventName;
use App\Enums\EmailActivationStatus;
use App\Enums\LedgerEntryType;
use App\Exceptions\EmailActivationException;
use App\Models\Customer;
use App\Models\EmailActivation;
use App\Services\Audit\AuditLogger;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class EmailActivationService
{
    /**
     * Create a new EmailActivationService instance.
     */
    public function __construct(
        protected EmailProviderManager $providerManager,
        protected EmailSettingsService $settings,
        protected WalletService $walletService,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Fetch available email domains for a site with server-computed NGN pricing.
     *
     * @return array<string, mixed>
     */
    public function getPricedDomains(string $site): array
    {
        $normalizedSite = strtolower(trim($site));
        $cacheKey = 'email_domains:'.$normalizedSite;

        $raw = Cache::get($cacheKey);
        if (! is_array($raw) || ($raw['status'] ?? 'error') !== 'success') {
            $raw = $this->providerManager->driver()->getDomains($normalizedSite);
            if (($raw['status'] ?? 'error') === 'success') {
                Cache::put($cacheKey, $raw, now()->addSeconds(60));
            }
        }

        if (($raw['status'] ?? 'error') !== 'success') {
            return $raw;
        }

        $priced = [];
        foreach ($raw['data'] ?? [] as $row) {
            if (! is_array($row) || empty($row['name'])) {
                continue;
            }

            $rawCost = (float) ($row['cost'] ?? 0);
            $currency = strtoupper((string) ($row['currency'] ?? 'USD'));
            $priceKobo = $currency === 'NGN'
                ? $this->settings->convertNgnToKobo($rawCost)
                : $this->settings->convertUsdToKobo($rawCost);

            $priced[] = [
                'name' => (string) $row['name'],
                'count' => (int) ($row['count'] ?? 0),
                'price_kobo' => $priceKobo,
                'price_ngn' => round($priceKobo / 100, 2),
                'currency' => 'NGN',
            ];
        }

        return [
            'status' => 'success',
            'data' => $priced,
        ];
    }

    /**
     * Purchase a single disposable email activation with atomic wallet debit & auto-refund on failure.
     */
    public function purchase(
        Customer $customer,
        string $site,
        string $domain,
        ?float $maxPriceUsd = null,
    ): EmailActivation {
        $normalizedSite = strtolower(trim($site));
        $normalizedDomain = strtolower(trim($domain));
        $quote = $this->resolveDomainQuote($normalizedSite, $normalizedDomain, $maxPriceUsd);

        $reference = 'EML-'.strtoupper(Str::random(10));
        $amountKobo = $quote['amount_kobo'];
        $driver = $this->providerManager->driver();

        // Step 1: Atomically debit customer wallet before calling external provider
        DB::transaction(function () use ($customer, $amountKobo, $reference, $normalizedSite, $normalizedDomain): void {
            $wallet = $this->walletService->getOrCreateWallet($customer);
            $this->walletService->debit(
                wallet: $wallet,
                amount: $amountKobo,
                type: LedgerEntryType::ORDER_DEBIT,
                description: "Disposable email activation for {$normalizedSite} ({$normalizedDomain})",
                reference: $reference,
            );
        });

        // Step 2: Call provider to allocate disposable email
        $providerResult = $driver->purchaseEmail(
            site: $normalizedSite,
            domain: $normalizedDomain,
            maxPriceUsd: $quote['max_price_usd'],
        );

        if (($providerResult['status'] ?? 'error') !== 'success' || empty($providerResult['activation'])) {
            $this->refundDebit($customer, $amountKobo, $reference, 'Auto-refund: email activation provider allocation failed.');

            throw new EmailActivationException(
                message: (string) ($providerResult['message'] ?? 'Unable to allocate disposable email at this time.'),
                errorCode: (string) ($providerResult['code'] ?? 'email_allocation_failed'),
                statusCode: 502,
            );
        }

        $payload = $providerResult['activation'];

        // Step 3: Persist activation record
        $activation = EmailActivation::create([
            'customer_id' => $customer->id,
            'reference' => $reference,
            'provider' => $driver->driverKey(),
            'provider_email_id' => (string) $payload['provider_email_id'],
            'site' => (string) ($payload['site'] ?: $normalizedSite),
            'domain' => $normalizedDomain,
            'email_address' => (string) $payload['email'],
            'verification_code' => $payload['value'],
            'email_message' => $payload['message_text'],
            'provider_cost_usd' => (float) ($payload['cost_usd'] ?: $quote['cost_usd']),
            'fx_rate' => $this->settings->getFxRate(),
            'markup_percent' => $this->settings->getMarkupPercent(),
            'amount_kobo' => $amountKobo,
            'currency' => 'NGN',
            'status' => $this->mapProviderStatus($payload['provider_status'], $payload['value'], $payload['message_text']),
            'metadata' => [
                'provider_status' => $payload['provider_status'],
                'provider_created_at' => $payload['created_at'],
            ],
        ]);

        $this->auditLogger->log(
            event: AuditEventName::EMAIL_ACTIVATION_PURCHASED,
            actor: $customer,
            subject: $activation,
            metadata: [
                'reference' => $activation->reference,
                'site' => $activation->site,
                'domain' => $activation->domain,
                'amount_kobo' => $activation->amount_kobo,
            ],
        );

        return $activation;
    }

    /**
     * Purchase multiple disposable email activations in bulk (1 to 10).
     *
     * @return Collection<int, EmailActivation>
     */
    public function purchaseBatch(
        Customer $customer,
        string $site,
        string $domain,
        int $count,
        ?float $maxPriceUsd = null,
    ): Collection {
        if ($count < 1 || $count > 10) {
            throw new EmailActivationException(
                message: 'Bulk email count must be between 1 and 10.',
                errorCode: 'invalid_batch_count',
                statusCode: 422,
            );
        }

        $normalizedSite = strtolower(trim($site));
        $normalizedDomain = strtolower(trim($domain));
        $quote = $this->resolveDomainQuote($normalizedSite, $normalizedDomain, $maxPriceUsd);

        $batchReference = 'EMLB-'.strtoupper(Str::random(10));
        $unitKobo = $quote['amount_kobo'];
        $totalKobo = $unitKobo * $count;
        $driver = $this->providerManager->driver();

        // Step 1: Atomically debit total batch amount
        DB::transaction(function () use ($customer, $totalKobo, $batchReference, $count, $normalizedSite, $normalizedDomain): void {
            $wallet = $this->walletService->getOrCreateWallet($customer);
            $this->walletService->debit(
                wallet: $wallet,
                amount: $totalKobo,
                type: LedgerEntryType::ORDER_DEBIT,
                description: "Bulk disposable email activations ({$count}x) for {$normalizedSite} ({$normalizedDomain})",
                reference: $batchReference,
            );
        });

        // Step 2: Call provider batch endpoint
        $providerResult = $driver->purchaseBatch(
            site: $normalizedSite,
            domain: $normalizedDomain,
            count: $count,
            maxPriceUsd: $quote['max_price_usd'],
        );

        if (($providerResult['status'] ?? 'error') !== 'success' || empty($providerResult['activations'])) {
            $this->refundDebit($customer, $totalKobo, $batchReference, 'Auto-refund: bulk email allocation failed.');

            throw new EmailActivationException(
                message: (string) ($providerResult['message'] ?? 'Unable to allocate bulk disposable emails at this time.'),
                errorCode: (string) ($providerResult['code'] ?? 'email_batch_failed'),
                statusCode: 502,
            );
        }

        $allocations = $providerResult['activations'];
        $fulfilledCount = count($allocations);

        // Refund unfulfilled slots if provider returned fewer than requested
        if ($fulfilledCount < $count) {
            $refundKobo = ($count - $fulfilledCount) * $unitKobo;
            $this->refundDebit(
                $customer,
                $refundKobo,
                $batchReference.'-PARTIAL',
                "Auto-refund for unfulfilled bulk email slots ({$fulfilledCount}/{$count} allocated)."
            );
        }

        $fxRate = $this->settings->getFxRate();
        $markupPercent = $this->settings->getMarkupPercent();
        $created = collect();

        foreach ($allocations as $payload) {
            $activation = EmailActivation::create([
                'customer_id' => $customer->id,
                'reference' => 'EML-'.strtoupper(Str::random(10)),
                'batch_reference' => $batchReference,
                'provider' => $driver->driverKey(),
                'provider_email_id' => (string) $payload['provider_email_id'],
                'site' => (string) ($payload['site'] ?: $normalizedSite),
                'domain' => $normalizedDomain,
                'email_address' => (string) $payload['email'],
                'verification_code' => $payload['value'],
                'email_message' => $payload['message_text'],
                'provider_cost_usd' => (float) ($payload['cost_usd'] ?: $quote['cost_usd']),
                'fx_rate' => $fxRate,
                'markup_percent' => $markupPercent,
                'amount_kobo' => $unitKobo,
                'currency' => 'NGN',
                'status' => $this->mapProviderStatus($payload['provider_status'], $payload['value'], $payload['message_text']),
                'metadata' => [
                    'provider_status' => $payload['provider_status'],
                    'provider_created_at' => $payload['created_at'],
                    'batch_reference' => $batchReference,
                ],
            ]);

            $this->auditLogger->log(
                event: AuditEventName::EMAIL_ACTIVATION_PURCHASED,
                actor: $customer,
                subject: $activation,
                metadata: [
                    'reference' => $activation->reference,
                    'batch_reference' => $batchReference,
                    'site' => $activation->site,
                    'domain' => $activation->domain,
                    'amount_kobo' => $activation->amount_kobo,
                ],
            );

            $created->push($activation);
        }

        return $created;
    }

    /**
     * Poll provider for incoming verification code / full email body and sync local state.
     */
    public function syncStatus(EmailActivation $activation): EmailActivation
    {
        if (! $activation->status->isOpen() || ! $activation->provider_email_id) {
            return $activation;
        }

        $driver = $this->providerManager->driver($activation->provider);
        $result = $driver->getEmailStatus($activation->provider_email_id);

        if (($result['status'] ?? 'error') !== 'success' || empty($result['activation'])) {
            return $activation;
        }

        $payload = $result['activation'];
        $mappedStatus = $this->mapProviderStatus(
            $payload['provider_status'],
            $payload['value'],
            $payload['message_text'],
        );

        if ($mappedStatus === EmailActivationStatus::COMPLETED) {
            $activation->update([
                'status' => EmailActivationStatus::COMPLETED,
                'verification_code' => $payload['value'] ?? $activation->verification_code,
                'email_message' => $payload['message_text'] ?? $activation->email_message,
                'received_at' => $activation->received_at ?? now(),
                'completed_at' => $activation->completed_at ?? now(),
                'metadata' => array_merge($activation->metadata ?? [], [
                    'provider_status' => $payload['provider_status'],
                ]),
            ]);

            $this->auditLogger->log(
                event: AuditEventName::EMAIL_ACTIVATION_COMPLETED,
                actor: $activation->customer,
                subject: $activation,
                metadata: [
                    'reference' => $activation->reference,
                    'has_code' => $activation->verification_code !== null,
                ],
            );
        } elseif ($mappedStatus === EmailActivationStatus::CANCELLED) {
            DB::transaction(function () use ($activation, $payload): void {
                $locked = EmailActivation::whereKey($activation->id)->lockForUpdate()->firstOrFail();
                if (! $locked->status->isOpen()) {
                    return;
                }

                $now = now();
                $locked->update([
                    'status' => EmailActivationStatus::CANCELLED,
                    'cancelled_at' => $now,
                    'refunded_at' => $locked->refunded_at ?? $now,
                    'metadata' => array_merge($locked->metadata ?? [], [
                        'provider_status' => $payload['provider_status'],
                        'cancel_reason' => 'Cancelled on upstream provider',
                    ]),
                ]);

                if ($locked->customer && $locked->amount_kobo > 0) {
                    $wallet = $this->walletService->getOrCreateWallet($locked->customer);
                    $this->walletService->credit(
                        wallet: $wallet,
                        amount: $locked->amount_kobo,
                        type: LedgerEntryType::REFUND,
                        description: "Refund for cancelled email activation ({$locked->reference})",
                        reference: 'REF-'.$locked->reference,
                    );
                }
            });
        }

        return $activation->fresh() ?? $activation;
    }

    /**
     * Reorder an existing disposable email activation, charging the customer's wallet atomically.
     */
    public function reorder(Customer $customer, EmailActivation $activation): EmailActivation
    {
        if (! $activation->provider_email_id) {
            throw new EmailActivationException(
                message: 'This email activation cannot be reordered.',
                errorCode: 'reorder_not_supported',
                statusCode: 422,
            );
        }

        $amountKobo = $activation->amount_kobo > 0
            ? $activation->amount_kobo
            : $this->settings->convertUsdToKobo($activation->provider_cost_usd);

        $reference = 'EMLR-'.strtoupper(Str::random(10));
        $driver = $this->providerManager->driver($activation->provider);

        DB::transaction(function () use ($customer, $amountKobo, $reference, $activation): void {
            $wallet = $this->walletService->getOrCreateWallet($customer);
            $this->walletService->debit(
                wallet: $wallet,
                amount: $amountKobo,
                type: LedgerEntryType::ORDER_DEBIT,
                description: "Reorder disposable email activation ({$activation->site})",
                reference: $reference,
            );
        });

        $providerResult = $driver->reorderEmail($activation->provider_email_id);

        if (($providerResult['status'] ?? 'error') !== 'success' || empty($providerResult['activation'])) {
            $this->refundDebit($customer, $amountKobo, $reference, 'Auto-refund: email activation reorder failed.');

            throw new EmailActivationException(
                message: (string) ($providerResult['message'] ?? 'Unable to reorder email activation.'),
                errorCode: (string) ($providerResult['code'] ?? 'email_reorder_failed'),
                statusCode: 400,
            );
        }

        $payload = $providerResult['activation'];

        $reordered = EmailActivation::create([
            'customer_id' => $customer->id,
            'reference' => $reference,
            'provider' => $driver->driverKey(),
            'provider_email_id' => (string) $payload['provider_email_id'],
            'site' => (string) ($payload['site'] ?: $activation->site),
            'domain' => $activation->domain,
            'email_address' => (string) ($payload['email'] ?: $activation->email_address),
            'verification_code' => $payload['value'],
            'email_message' => $payload['message_text'],
            'provider_cost_usd' => (float) ($payload['cost_usd'] ?: $activation->provider_cost_usd),
            'fx_rate' => $this->settings->getFxRate(),
            'markup_percent' => $this->settings->getMarkupPercent(),
            'amount_kobo' => $amountKobo,
            'currency' => 'NGN',
            'status' => $this->mapProviderStatus($payload['provider_status'], $payload['value'], $payload['message_text']),
            'metadata' => [
                'provider_status' => $payload['provider_status'],
                'provider_created_at' => $payload['created_at'],
                'reordered_from' => $activation->reference,
            ],
        ]);

        $this->auditLogger->log(
            event: AuditEventName::EMAIL_ACTIVATION_REORDERED,
            actor: $customer,
            subject: $reordered,
            metadata: [
                'reference' => $reordered->reference,
                'reordered_from' => $activation->reference,
                'amount_kobo' => $reordered->amount_kobo,
            ],
        );

        return $reordered;
    }

    /**
     * Cancel an unused disposable email activation and refund the customer's wallet.
     */
    public function cancel(Customer $customer, EmailActivation $activation, string $reason = 'Cancelled by customer'): EmailActivation
    {
        return DB::transaction(function () use ($customer, $activation, $reason): EmailActivation {
            /** @var EmailActivation $locked */
            $locked = EmailActivation::whereKey($activation->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw new EmailActivationException(
                    message: 'Only waiting email activations can be cancelled.',
                    errorCode: 'activation_not_cancellable',
                    statusCode: 409,
                );
            }

            if ($locked->provider_email_id) {
                $driver = $this->providerManager->driver($locked->provider);
                $cancelResult = $driver->cancelEmail($locked->provider_email_id);

                if (($cancelResult['status'] ?? 'error') !== 'success') {
                    throw new EmailActivationException(
                        message: (string) ($cancelResult['message'] ?? 'Provider rejected cancellation for this email activation.'),
                        errorCode: (string) ($cancelResult['code'] ?? 'email_cancel_rejected'),
                        statusCode: 409,
                    );
                }
            }

            $now = now();
            $locked->update([
                'status' => EmailActivationStatus::CANCELLED,
                'cancelled_at' => $now,
                'refunded_at' => $now,
                'metadata' => array_merge($locked->metadata ?? [], [
                    'cancel_reason' => $reason,
                ]),
            ]);

            if ($locked->amount_kobo > 0) {
                $wallet = $this->walletService->getOrCreateWallet($customer);
                $this->walletService->credit(
                    wallet: $wallet,
                    amount: $locked->amount_kobo,
                    type: LedgerEntryType::REFUND,
                    description: "Refund for cancelled email activation ({$locked->reference})",
                    reference: 'REF-'.$locked->reference,
                );
            }

            $this->auditLogger->log(
                event: AuditEventName::EMAIL_ACTIVATION_CANCELLED,
                actor: $customer,
                subject: $locked,
                metadata: [
                    'reference' => $locked->reference,
                    'reason' => $reason,
                    'refund_kobo' => $locked->amount_kobo,
                ],
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Resolve domain USD cost & NGN kobo quote from live provider domains.
     *
     * @return array{cost_usd: float, max_price_usd: float, amount_kobo: int}
     */
    protected function resolveDomainQuote(string $site, string $domain, ?float $maxPriceUsd = null): array
    {
        $domainsResult = $this->providerManager->driver()->getDomains($site);

        if (($domainsResult['status'] ?? 'error') !== 'success') {
            throw new EmailActivationException(
                message: (string) ($domainsResult['message'] ?? 'Unable to verify live email domain pricing.'),
                errorCode: (string) ($domainsResult['code'] ?? 'email_domains_unavailable'),
                statusCode: 502,
            );
        }

        $matched = null;
        foreach ($domainsResult['data'] ?? [] as $row) {
            if (strtolower((string) ($row['name'] ?? '')) === $domain) {
                $matched = $row;
                break;
            }
        }

        if (! $matched) {
            throw new EmailActivationException(
                message: "Domain '{$domain}' is not available for '{$site}'.",
                errorCode: 'domain_not_available',
                statusCode: 422,
            );
        }

        if ((int) ($matched['count'] ?? 0) < 1) {
            throw new EmailActivationException(
                message: "No disposable email addresses are currently in stock for '{$domain}'.",
                errorCode: 'domain_out_of_stock',
                statusCode: 409,
            );
        }

        $rawCost = (float) $matched['cost'];
        $currency = strtoupper((string) ($matched['currency'] ?? 'USD'));
        $effectiveMaxPriceUsd = $maxPriceUsd !== null && $maxPriceUsd > 0 ? $maxPriceUsd : $rawCost;

        if ($currency === 'USD' && $rawCost > $effectiveMaxPriceUsd) {
            throw new EmailActivationException(
                message: 'Current domain price exceeds your maximum allowed price.',
                errorCode: 'max_price_exceeded',
                statusCode: 409,
            );
        }

        $amountKobo = $currency === 'NGN'
            ? $this->settings->convertNgnToKobo($rawCost)
            : $this->settings->convertUsdToKobo($rawCost);

        return [
            'cost_usd' => $rawCost,
            'max_price_usd' => $effectiveMaxPriceUsd,
            'amount_kobo' => $amountKobo,
        ];
    }

    /**
     * Map provider status + received payload into internal EmailActivationStatus.
     */
    protected function mapProviderStatus(string $providerStatus, ?string $value, ?string $messageText): EmailActivationStatus
    {
        $upper = strtoupper(trim($providerStatus));

        if ($upper === 'SUCCESS' || ($value !== null && $value !== '') || ($messageText !== null && $messageText !== '')) {
            return EmailActivationStatus::COMPLETED;
        }

        if ($upper === 'CANCEL') {
            return EmailActivationStatus::CANCELLED;
        }

        return EmailActivationStatus::WAITING_EMAIL;
    }

    /**
     * Refund a prior wallet debit safely if provider allocation fails.
     */
    protected function refundDebit(Customer $customer, int $amountKobo, string $reference, string $description): void
    {
        if ($amountKobo <= 0) {
            return;
        }

        try {
            DB::transaction(function () use ($customer, $amountKobo, $reference, $description): void {
                $wallet = $this->walletService->getOrCreateWallet($customer);
                $this->walletService->credit(
                    wallet: $wallet,
                    amount: $amountKobo,
                    type: LedgerEntryType::REFUND,
                    description: $description,
                    reference: 'REF-'.$reference,
                );
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
