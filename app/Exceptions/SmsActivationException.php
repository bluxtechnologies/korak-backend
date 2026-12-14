<?php

namespace App\Exceptions;

use RuntimeException;

class SmsActivationException extends RuntimeException
{
    /**
     * Create a new SMS activation domain exception.
     *
     * @param  array<string, mixed>|null  $details
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'sms_activation_failed',
        public readonly int $statusCode = 422,
        public readonly ?array $details = null,
    ) {
        parent::__construct($message);
    }
}
