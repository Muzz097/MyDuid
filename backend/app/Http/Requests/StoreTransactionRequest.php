<?php

namespace App\Http\Requests;

use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTransactionRequest extends FormRequest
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
     * Aturan validasi transaksi kanonik yang dipakai bersama oleh endpoint
     * transaksi dan draft Smart Action agar keduanya tidak menyimpang.
     *
     * @return array<string, mixed>
     */
    public static function baseRules(User $user): array
    {
        $uid = $user->id;
        $maxDate = Carbon::now('Asia/Jakarta')->addDay()->toDateString();

        return [
            'wallet_id' => ['required', 'integer', Rule::exists('wallets', 'id')->where('user_id', $uid)->where('is_active', true)],
            'category_id' => [
                'required_without:allocations',
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $uid)->where('is_active', true),
            ],
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$maxDate],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['sometimes', 'nullable', 'array', 'min:2', 'max:20'],
            'allocations.*.category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $uid)->where('is_active', true),
            ],
            'allocations.*.amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
            'allocations.*.description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $this->validateConsistency($v);
        }];
    }

    /**
     * Shared validation for normal and split transactions.
     *
     * A split transaction keeps one parent cash movement. Allocation totals
     * must match the parent amount and each allocation category must belong to
     * the authenticated user with the same income/expense type.
     */
    protected function validateConsistency(Validator $v, ?Transaction $transaction = null): void
    {
        if ($v->errors()->hasAny(['category_id', 'type', 'amount', 'allocations'])) {
            return;
        }

        $type = $this->input('type', $transaction?->type);
        $amount = (int) $this->input('amount', $transaction?->amount);
        $hasAllocationsInput = $this->exists('allocations');
        $allocations = $this->input('allocations');
        $existingAllocations = $transaction?->allocations ?? collect();

        $normalizingSplit = is_array($allocations) && $allocations !== [];

        // For a normal transaction the parent category must match the type.
        // For a split transaction the allocations define the categories.
        if (! $normalizingSplit) {
            $categoryId = $this->input('category_id', $transaction?->category_id);
            $category = $categoryId === null ? null : $this->user()->categories()->find($categoryId);
            if ($category && $category->type !== $type) {
                $v->errors()->add('category_id', 'Jenis kategori tidak sesuai dengan jenis transaksi.');
            }
        }

        // Existing split transactions must keep their allocations in sync when
        // the parent amount or type changes.
        if (! $hasAllocationsInput && $transaction && $existingAllocations->isNotEmpty()) {
            $amountChanged = $this->exists('amount') && $amount !== $transaction->amount;
            $typeChanged = $this->exists('type') && $type !== $transaction->type;
            if ($amountChanged || $typeChanged) {
                $v->errors()->add(
                    'allocations',
                    'Transaksi split harus menyertakan rincian alokasi saat mengubah nominal atau jenis transaksi.',
                );
            }

            return;
        }

        if (! $normalizingSplit) {
            return;
        }

        $allocationTotal = 0;
        foreach (array_values($allocations) as $index => $allocation) {
            $allocationTotal += (int) ($allocation['amount'] ?? 0);

            $categoryId = $allocation['category_id'] ?? null;
            if ($categoryId === null) {
                continue;
            }

            $category = $this->user()->categories()->find($categoryId);
            if ($category && $category->type !== $type) {
                $v->errors()->add(
                    "allocations.{$index}.category_id",
                    'Kategori alokasi harus sesuai dengan jenis transaksi.',
                );
            }
        }

        if ($allocationTotal !== $amount) {
            $v->errors()->add(
                'allocations',
                'Total alokasi harus sama dengan nominal transaksi.',
            );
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
            'wallet_id.required' => 'Dompet wajib dipilih.',
            'wallet_id.exists' => 'Dompet tidak valid atau tidak aktif.',
            'category_id.required_without' => 'Pilih kategori atau bagi transaksi ke beberapa kategori.',
            'category_id.exists' => 'Kategori tidak valid atau tidak aktif.',
            'type.in' => 'Jenis transaksi tidak valid.',
            'amount.integer' => 'Nominal harus bilangan bulat Rupiah.',
            'amount.min' => 'Nominal harus lebih dari 0.',
            'amount.max' => 'Nominal terlalu besar.',
            'transaction_date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'transaction_date.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'allocations.array' => 'Rincian alokasi tidak valid.',
            'allocations.min' => 'Split transaksi memerlukan minimal dua kategori.',
            'allocations.max' => 'Rincian alokasi maksimal 20 baris.',
            'allocations.*.category_id.required' => 'Kategori alokasi wajib dipilih.',
            'allocations.*.category_id.exists' => 'Kategori alokasi tidak valid atau tidak aktif.',
            'allocations.*.amount.required' => 'Nominal alokasi wajib diisi.',
            'allocations.*.amount.integer' => 'Nominal alokasi harus bilangan bulat Rupiah.',
            'allocations.*.amount.min' => 'Nominal alokasi harus lebih dari 0.',
            'allocations.*.amount.max' => 'Nominal alokasi terlalu besar.',
            'allocations.*.description.max' => 'Deskripsi alokasi maksimal 255 karakter.',
        ];
    }
}
