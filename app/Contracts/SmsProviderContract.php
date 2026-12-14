<?php

namespace App\Contracts;

interface SmsProviderContract
{
    /**
     * Return the machine identifier for this configured SMS provider driver.
     */
    public function driverKey(): string;

    /**
     * Fetch current merchant account balance in provider billing currency (e.g. USD).
     *
     * @return array{status: string, balance?: float, currency?: string, message?: string, code?: string}
     */
    public function getBalance(): array;

    /**
     * Fetch supported countries for instant SMS activations.
     *
     * @return array{status: string, data?: list<array{id: int, name: string, visible: bool, retry: bool}>, message?: string, code?: string}
     */
    public function getCountries(): array;

    /**
     * Fetch supported target services (e.g. WhatsApp, Telegram, Google).
     *
     * @return array{status: string, data?: list<array{code: string, name: string}>, message?: string, code?: string}
     */
    public function getServices(?int $countryId = null): array;

    /**
     * Fetch live instant SMS activation offers (price & stock) filtered by service and/or country.
     *
     * @param  list<string>  $services
     * @param  list<int>  $countries
     * @return array{status: string, data?: array<string, array<int|string, array<string, mixed>>>, meta?: array<string, mixed>, message?: string, code?: string}
     */
    public function getOffers(array $services = [], array $countries = []): array;

    /**
     * Fetch available telecom operators for a specific service & country.
     *
     * @return array{status: string, data?: array<string, mixed>, message?: string, code?: string}
     */
    public function getOperators(string $serviceCode, int $countryId): array;

    /**
     * Purchase an instant single-number SMS activation (no rental).
     *
     * @return array{
     *     status: string,
     *     activation?: array{
     *         provider_activation_id: string,
     *         phone_number: string,
     *         service_code: string,
     *         country_id: int,
     *         country_phone_code: ?string,
     *         operator: ?string,
     *         cost_usd: float,
     *         can_resend_sms: bool,
     *         expires_at: ?string,
     *         raw_status: mixed
     *     },
     *     message?: string,
     *     code?: string
     * }
     */
    public function purchaseActivation(
        string $serviceCode,
        int $countryId,
        ?string $operator = null,
        ?float $maxPriceUsd = null,
        ?string $resellerUserId = null,
    ): array;

    /**
     * Fetch the latest received SMS OTP (or list of OTPs) for an activation.
     *
     * @return array{
     *     status: string,
     *     received: bool,
     *     sms_code?: ?string,
     *     sms_text?: ?string,
     *     received_at?: ?string,
     *     phone_from?: ?string,
     *     otps?: list<array<string, mixed>>,
     *     message?: string,
     *     code?: string
     * }
     */
    public function fetchActivationOtp(string $providerActivationId): array;

    /**
     * Request another SMS OTP for an active activation if supported.
     *
     * @return array{status: string, message?: string, code?: string}
     */
    public function requestAnotherSms(string $providerActivationId): array;

    /**
     * Replace the assigned phone number for an active activation before OTP arrives.
     *
     * @return array{
     *     status: string,
     *     activation?: array{
     *         provider_activation_id: string,
     *         phone_number: string,
     *         service_code: string,
     *         country_id: int,
     *         country_phone_code: ?string,
     *         operator: ?string,
     *         cost_usd: float,
     *         can_resend_sms: bool,
     *         expires_at: ?string
     *     },
     *     message?: string,
     *     code?: string
     * }
     */
    public function replaceActivation(string $providerActivationId): array;

    /**
     * Mark an activation as completed on the provider.
     *
     * @return array{status: string, message?: string, code?: string}
     */
    public function finishActivation(string $providerActivationId): array;

    /**
     * Cancel an activation on the provider and request provider-side refund.
     *
     * @return array{status: string, cancelled: bool, retry_after_seconds?: ?int, message?: string, code?: string}
     */
    public function cancelActivation(string $providerActivationId): array;

    /**
     * Normalize an incoming webhook payload into a provider-agnostic OTP event array.
     *
     * @param  array<string, mixed>  $payload
     * @return array{provider_activation_id: string, sms_code: ?string, sms_text: ?string, phone_from: ?string, received_at: ?string}|null
     */
    public function parseIncomingWebhook(array $payload): ?array;
}
