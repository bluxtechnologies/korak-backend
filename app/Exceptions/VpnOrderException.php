<?php

namespace App\Exceptions;

use RuntimeException;

class VpnOrderException extends RuntimeException
{
    /**
     * Create a new VPN order exception instance.
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'vpn_order_failed',
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }
}
