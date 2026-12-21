<?php

namespace App\Contracts;

use Illuminate\Http\Request;

interface VpnProviderContract
{
    /**
     * Get the unique driver identifier.
     */
    public function driverName(): string;

    /**
     * Test connectivity and key validity against the provider.
     *
     * @return array{ok: bool, environment?: string, maintenance?: bool, message?: string}
     */
    public function ping(): array;

    /**
     * Fetch the provider wallet balance.
     *
     * @return array{ok: bool, currency?: string, balance?: string, environment?: string, message?: string}
     */
    public function getBalance(): array;

    /**
     * Create a VPN order with the upstream provider.
     *
     * @return array{
     *   ok: bool,
     *   provider_order_id?: string,
     *   status?: string,
     *   amount?: string,
     *   currency?: string,
     *   description?: string,
     *   details?: array<string, mixed>,
     *   deliverables?: array<string, mixed>,
     *   raw?: array<string, mixed>,
     *   error_code?: string,
     *   error_message?: string
     * }
     */
    public function createOrder(string $planCode, string $email, string $clientReference): array;

    /**
     * Fetch the latest order status from the upstream provider.
     *
     * @return array{
     *   ok: bool,
     *   provider_order_id?: string,
     *   status?: string,
     *   refunded_amount?: string,
     *   details?: array<string, mixed>,
     *   deliverables?: array<string, mixed>,
     *   raw?: array<string, mixed>,
     *   error_code?: string,
     *   error_message?: string
     * }
     */
    public function getOrder(string $providerOrderId): array;

    /**
     * Verify the incoming webhook signature.
     */
    public function verifyWebhookSignature(Request $request, ?string $secret): bool;

    /**
     * Parse a webhook payload into a normalized event array.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *   event_id: string,
     *   event_type: string,
     *   provider_order_id: string|null,
     *   client_reference: string|null,
     *   status: string|null,
     *   refunded_amount_kobo: int,
     *   deliverables: array<string, mixed>|null,
     *   raw: array<string, mixed>
     * }
     */
    public function parseWebhookEvent(array $payload): array;
}
