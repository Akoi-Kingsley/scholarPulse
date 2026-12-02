<?php

namespace App\Exceptions;

use RuntimeException;

class AiTutorException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 502,
        public readonly string $errorCode = 'gemini_error',
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }
}
