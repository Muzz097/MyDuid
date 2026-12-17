<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::baseRules($this->user());
    }

    /**
     * Aturan validasi anggaran kanonik yang dipakai bersama oleh endpoint
     * anggaran dan draft Smart Action.
     *
     * @return array<string, mixed>
     */
    public static function baseRules(User $user): array
    {
        $userId = $user->id;

        return [
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $userId)->where('is_active', true)],
            'wallet_id' => ['nullable', 'integer', Rule::exists('wallets', 'id')->where('user_id', $userId)->where('is_active', true)],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'limit_amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            self::validateConsistency($validator, $this->user(), $this->all());
        }];
    }

    /**
     * Validasi konsistensi cakupan, tipe kategori, dan keunikan periode.
     *
     * @param  array<string, mixed>  $input
     */
    public static function validateConsistency(Validator $validator, User $user, array $input): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $categoryId = $input['category_id'] ?? null;
        $walletId = $input['wallet_id'] ?? null;

        if ($categoryId === null && $walletId === null) {
            $validator->errors()->add('category_id', 'Pilih kategori, dompet, atau keduanya.');

            return;
        }

        if ($categoryId !== null) {
            $category = $user->categories()->find($categoryId);
            if ($category && $category->type !== 'expense') {
                $validator->errors()->add('category_id', 'Kategori anggaran harus bertipe pengeluaran.');

                return;
            }
        }

        $duplicate = $user->budgets()
            ->where('year', $input['year'] ?? null)
            ->where('month', $input['month'] ?? null)
            ->when($categoryId === null, fn ($query) => $query->whereNull('category_id'), fn ($query) => $query->where('category_id', $categoryId))
            ->when($walletId === null, fn ($query) => $query->whereNull('wallet_id'), fn ($query) => $query->where('wallet_id', $walletId))
            ->exists();

        if ($duplicate) {
            $validator->errors()->add('month', 'Anggaran untuk kombinasi ini sudah ada pada bulan tersebut.');
        }
    }

    public function messages(): array
    {
        return self::baseMessages();
    }

    /**
     * @return array<string, string>
     */
    public static function baseMessages(): array
    {
        return [
            'category_id.exists' => 'Kategori tidak valid atau tidak aktif.',
            'wallet_id.exists' => 'Dompet tidak valid atau tidak aktif.',
            'year.required' => 'Tahun wajib diisi.',
            'year.integer' => 'Tahun harus berupa bilangan bulat.',
            'year.min' => 'Tahun minimal 2000.',
            'year.max' => 'Tahun maksimal 2100.',
            'month.required' => 'Bulan wajib diisi.',
            'month.integer' => 'Bulan harus berupa bilangan bulat.',
            'month.min' => 'Bulan harus antara 1 dan 12.',
            'month.max' => 'Bulan harus antara 1 dan 12.',
            'limit_amount.required' => 'Batas anggaran wajib diisi.',
            'limit_amount.integer' => 'Batas anggaran harus bilangan bulat Rupiah.',
            'limit_amount.min' => 'Batas anggaran harus lebih dari 0.',
            'limit_amount.max' => 'Batas anggaran terlalu besar.',
        ];
    }
}
