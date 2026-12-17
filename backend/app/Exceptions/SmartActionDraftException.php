<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Kesalahan aman saat memproses draft Smart Action yang statusnya tidak
 * mengizinkan tindakan yang diminta.
 */
class SmartActionDraftException extends RuntimeException
{
    public function __construct(string $message, private readonly int $statusCode = 409)
    {
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}
