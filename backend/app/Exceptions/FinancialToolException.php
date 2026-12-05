<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Kesalahan aman saat menjalankan financial tool.
 *
 * Pesan tidak boleh memuat instruksi model atau detail internal, dan error
 * validasi dikembalikan terstruktur agar bisa diteruskan dengan aman.
 */
class FinancialToolException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>  $errors
     */
    public function __construct(
        string $message,
        private readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
