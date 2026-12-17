<?php

namespace App\Support\SmartActions;

use App\Http\Requests\StoreBudgetRequest;
use App\Http\Requests\UpdateBudgetRequest;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * Memvalidasi payload draft anggaran dengan aturan kanonik yang sama seperti
 * endpoint anggaran. Kepemilikan, status aktif, tipe kategori, dan duplikasi
 * selalu diperiksa ulang terhadap data pengguna saat ini.
 */
class BudgetDraftPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{category_id: int|null, wallet_id: int|null, year: int, month: int, limit_amount: int}
     */
    public function validateCreate(array $payload, User $user): array
    {
        $validator = Validator::make(
            $payload,
            StoreBudgetRequest::baseRules($user),
            StoreBudgetRequest::baseMessages(),
        );

        $validator->after(function (ValidationValidator $validator) use ($payload, $user): void {
            StoreBudgetRequest::validateConsistency($validator, $user, $payload);
        });

        $validated = $validator->validate();

        return [
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'wallet_id' => isset($validated['wallet_id']) ? (int) $validated['wallet_id'] : null,
            'year' => (int) $validated['year'],
            'month' => (int) $validated['month'],
            'limit_amount' => (int) $validated['limit_amount'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{budget_id: int, limit_amount: int}
     */
    public function validateUpdate(array $payload, User $user): array
    {
        $rules = array_merge(
            ['budget_id' => ['required', 'integer', 'min:1']],
            UpdateBudgetRequest::baseRules(required: true),
        );

        $messages = array_merge(
            [
                'budget_id.required' => 'Anggaran wajib dipilih.',
                'budget_id.integer' => 'Anggaran tidak valid.',
                'budget_id.min' => 'Anggaran tidak valid.',
            ],
            UpdateBudgetRequest::baseMessages(),
        );

        $validator = Validator::make($payload, $rules, $messages);

        $validator->after(function (ValidationValidator $validator) use ($payload, $user): void {
            if ($validator->errors()->has('budget_id')) {
                return;
            }

            $budget = $user->budgets()->find($payload['budget_id'] ?? null);

            if ($budget === null) {
                $validator->errors()->add('budget_id', 'Anggaran tidak ditemukan atau bukan milik pengguna.');
            }
        });

        $validated = $validator->validate();

        return [
            'budget_id' => (int) $validated['budget_id'],
            'limit_amount' => (int) $validated['limit_amount'],
        ];
    }
}
