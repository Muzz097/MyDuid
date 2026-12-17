<?php

namespace App\Support\SmartActions;

use App\Http\Requests\StoreWalletGoalRequest;
use App\Http\Requests\UpdateWalletGoalRequest;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * Memvalidasi payload draft goal tabungan dengan aturan kanonik yang sama
 * seperti endpoint WalletGoal. Kepemilikan dompet, kelompok Tabungan, dan
 * keunikan goal selalu diperiksa ulang terhadap data pengguna saat ini.
 */
class WalletGoalDraftPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{wallet_id: int, name: string, target_amount: int, deadline: string|null}
     */
    public function validateCreate(array $payload, User $user): array
    {
        $rules = array_merge(
            ['wallet_id' => ['required', 'integer', 'min:1']],
            StoreWalletGoalRequest::baseRules(),
        );

        $messages = array_merge(
            [
                'wallet_id.required' => 'Dompet wajib dipilih.',
                'wallet_id.integer' => 'Dompet tidak valid.',
                'wallet_id.min' => 'Dompet tidak valid.',
            ],
            StoreWalletGoalRequest::baseMessages(),
        );

        $validator = Validator::make($payload, $rules, $messages);

        $validator->after(function (ValidationValidator $validator) use ($payload, $user): void {
            if ($validator->errors()->has('wallet_id')) {
                return;
            }

            $wallet = $user->wallets()->find($payload['wallet_id'] ?? null);
            if ($wallet === null) {
                $validator->errors()->add('wallet_id', 'Dompet tidak ditemukan atau bukan milik pengguna.');

                return;
            }

            StoreWalletGoalRequest::validateConsistency($validator, $user, $wallet->id);
        });

        $validated = $validator->validate();

        return [
            'wallet_id' => (int) $validated['wallet_id'],
            'name' => trim((string) $validated['name']),
            'target_amount' => (int) $validated['target_amount'],
            'deadline' => isset($validated['deadline']) && $validated['deadline'] !== ''
                ? (string) $validated['deadline']
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{wallet_goal_id: int, wallet_id: int, name?: string, target_amount?: int, deadline?: string|null}
     */
    public function validateUpdate(array $payload, User $user): array
    {
        $rules = array_merge(
            [
                'wallet_goal_id' => ['required', 'integer', 'min:1'],
                'wallet_id' => ['required', 'integer', 'min:1'],
            ],
            UpdateWalletGoalRequest::baseRules(),
        );

        $messages = array_merge(
            [
                'wallet_goal_id.required' => 'Goal wajib dipilih.',
                'wallet_goal_id.integer' => 'Goal tidak valid.',
                'wallet_goal_id.min' => 'Goal tidak valid.',
                'wallet_id.required' => 'Dompet wajib dipilih.',
                'wallet_id.integer' => 'Dompet tidak valid.',
                'wallet_id.min' => 'Dompet tidak valid.',
            ],
            UpdateWalletGoalRequest::baseMessages(),
        );

        $validator = Validator::make($payload, $rules, $messages);

        $validator->after(function (ValidationValidator $validator) use ($payload, $user): void {
            if ($validator->errors()->hasAny(['wallet_goal_id', 'wallet_id'])) {
                return;
            }

            $goal = $user->walletGoals()
                ->where('wallet_id', $payload['wallet_id'])
                ->find($payload['wallet_goal_id']);

            if ($goal === null) {
                $validator->errors()->add('wallet_goal_id', 'Goal tidak ditemukan atau bukan milik pengguna.');

                return;
            }

            $hasAnyChange = array_key_exists('name', $payload)
                || array_key_exists('target_amount', $payload)
                || array_key_exists('deadline', $payload);

            if (! $hasAnyChange) {
                $validator->errors()->add('name', 'Minimal satu perubahan (nama, target, atau tenggat) wajib diisi.');
            }
        });

        $validated = $validator->validate();

        $result = [
            'wallet_goal_id' => (int) $validated['wallet_goal_id'],
            'wallet_id' => (int) $validated['wallet_id'],
        ];

        if (array_key_exists('name', $validated)) {
            $result['name'] = trim((string) $validated['name']);
        }

        if (array_key_exists('target_amount', $validated)) {
            $result['target_amount'] = (int) $validated['target_amount'];
        }

        if (array_key_exists('deadline', $validated)) {
            $result['deadline'] = isset($validated['deadline']) && $validated['deadline'] !== ''
                ? (string) $validated['deadline']
                : null;
        }

        return $result;
    }
}
