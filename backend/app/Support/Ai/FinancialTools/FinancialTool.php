<?php

namespace App\Support\Ai\FinancialTools;

use App\Exceptions\FinancialToolException;
use App\Models\User;

/**
 * Kontrak provider-agnostic untuk satu read-only financial tool.
 *
 * Tool hanya boleh membaca data milik pengguna yang diberikan oleh konteks
 * backend terpercaya. Tool tidak pernah menerima user_id dari parameter.
 */
interface FinancialTool
{
    /**
     * Nama unik yang dipakai registry dan, nantinya, function calling provider.
     */
    public function name(): string;

    /**
     * Deskripsi singkat agar model memahami kapan tool ini relevan.
     */
    public function description(): string;

    /**
     * JSON schema parameter untuk diterjemahkan ke format provider pada Task 4B.
     *
     * @return array<string, mixed>
     */
    public function parameters(): array;

    /**
     * Aturan validasi backend (Laravel Validator).
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Pesan validasi berbahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array;

    /**
     * Validasi input dan kembalikan hanya field yang diizinkan.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws FinancialToolException
     */
    public function validate(array $input): array;

    /**
     * Jalankan tool untuk pengguna terautentikasi.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(User $user, array $input): array;
}
