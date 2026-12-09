<?php

namespace App\Contracts;

use App\Exceptions\FinancialToolException;

/**
 * Eksekutor tool milik backend untuk provider tool calling.
 *
 * Implementasi wajib memvalidasi nama dan argumen sebelum mengeksekusi, dan
 * selalu menjalankan tool untuk identitas pengguna yang berasal dari konteks
 * autentikasi backend, bukan dari argumen model.
 */
interface AiToolExecutor
{
    /**
     * Jalankan satu tool dan kembalikan hasil terstruktur.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws FinancialToolException bila nama atau argumen tidak valid
     */
    public function execute(string $name, array $arguments): array;
}
