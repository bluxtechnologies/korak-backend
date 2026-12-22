<?php

namespace App\Exceptions;

use RuntimeException;

class EmailActivationException extends RuntimeException
{
    /**
     * Create a new EmailActivationException instance.
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'email_activation_error',
        public readonly int $statusCode = 422,
    ) {
        parent::__construct($message);
    }
}
