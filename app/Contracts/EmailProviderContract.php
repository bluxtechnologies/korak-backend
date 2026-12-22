<?php

namespace App\Contracts;

interface EmailProviderContract
{
    /**
     * Return the machine identifier for this configured email provider driver.
     */
    public function driverKey(): string;

    /**
     * Fetch available email domains, stock counts, and USD cost for a target site.
     *
     * @return array{
     *     status: string,
     *     data?: list<array{name: string, cost: float, count: int}>,
     *     message?: string,
     *     code?: string
     * }
     */
    public function getDomains(string $site): array;

    /**
     * Purchase a single disposable email activation.
     *
     * @return array{
     *     status: string,
     *     activation?: array{
     *         provider_email_id: string,
     *         site: string,
     *         email: string,
     *         provider_status: string,
     *         value: ?string,
     *         message_text: ?string,
     *         cost_usd: float,
     *         currency: string,
     *         created_at: ?string
     *     },
     *     message?: string,
     *     code?: string
     * }
     */
    public function purchaseEmail(
        string $site,
        string $domain,
        ?float $maxPriceUsd = null,
    ): array;

    /**
     * Purchase multiple disposable email activations in bulk (1 to 10).
     *
     * @return array{
     *     status: string,
     *     activations?: list<array{
     *         provider_email_id: string,
     *         site: string,
     *         email: string,
     *         provider_status: string,
     *         value: ?string,
     *         message_text: ?string,
     *         cost_usd: float,
     *         currency: string,
     *         created_at: ?string
     *     }>,
     *     message?: string,
     *     code?: string
     * }
     */
    public function purchaseBatch(
        string $site,
        string $domain,
        int $count,
        ?float $maxPriceUsd = null,
    ): array;

    /**
     * Check status and retrieve verification code / full email body for an activation.
     *
     * @return array{
     *     status: string,
     *     activation?: array{
     *         provider_email_id: string,
     *         site: string,
     *         email: string,
     *         provider_status: string,
     *         value: ?string,
     *         message_text: ?string,
     *         cost_usd: float,
     *         currency: string,
     *         created_at: ?string
     *     },
     *     message?: string,
     *     code?: string
     * }
     */
    public function getEmailStatus(string $providerEmailId): array;

    /**
     * Reorder an existing disposable email activation.
     *
     * @return array{
     *     status: string,
     *     activation?: array{
     *         provider_email_id: string,
     *         site: string,
     *         email: string,
     *         provider_status: string,
     *         value: ?string,
     *         message_text: ?string,
     *         cost_usd: float,
     *         currency: string,
     *         created_at: ?string
     *     },
     *     message?: string,
     *     code?: string
     * }
     */
    public function reorderEmail(string $providerEmailId): array;

    /**
     * Cancel an unused disposable email activation on the upstream provider.
     *
     * @return array{status: string, message?: string, code?: string}
     */
    public function cancelEmail(string $providerEmailId): array;
}
