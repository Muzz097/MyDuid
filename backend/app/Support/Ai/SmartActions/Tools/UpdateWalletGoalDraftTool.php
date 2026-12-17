<?php

namespace App\Support\Ai\SmartActions\Tools;

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\SmartActionDraftService;
use App\Support\Ai\SmartActions\AbstractSmartActionTool;
use App\Support\Ai\SmartActions\SmartActionTool;

/**
 * Membuat draft perubahan goal tabungan existing pending. Tool ini tidak
 * pernah mengubah goal, transaksi, atau saldo.
 */
class UpdateWalletGoalDraftTool extends AbstractSmartActionTool implements SmartActionTool
{
    public function __construct(private readonly SmartActionDraftService $drafts) {}

    public function name(): string
    {
        return 'update_wallet_goal_draft';
    }

    public function description(): string
    {
        return 'Menyiapkan draft perubahan goal tabungan yang sudah ada berstatus pending untuk diperiksa dan dikonfirmasi pengguna. Tool ini tidak langsung mengubah database. Wajib berisi nama dompet Tabungan yang memiliki goal serta minimal satu perubahan (name, target_amount, atau deadline). Jangan menebak dompet, nominal, atau tenggat; tanyakan dulu jika belum jelas.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'wallet' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Nama dompet Tabungan milik pengguna yang memiliki goal. Jangan menebak atau mengarang.',
                ],
                'name' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Opsional. Nama baru untuk goal tabungan.',
                ],
                'target_amount' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 9000000000000,
                    'description' => 'Opsional. Target nominal tabungan baru dalam Rupiah bulat positif.',
                ],
                'deadline' => [
                    'type' => 'string',
                    'nullable' => true,
                    'format' => 'date',
                    'description' => 'Opsional. Tenggat pencapaian goal baru (YYYY-MM-DD, setelah hari ini) atau null untuk menghapus tenggat.',
                ],
            ],
            'required' => ['wallet'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'wallet' => ['required', 'string', 'max:100'],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'target_amount' => ['sometimes', 'required', 'integer', 'min:1', 'max:9000000000000'],
            'deadline' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'wallet.required' => 'Dompet wajib disebutkan.',
            'wallet.string' => 'Dompet harus berupa nama.',
            'wallet.max' => 'Nama dompet maksimal 100 karakter.',
            'name.required' => 'Nama goal wajib diisi.',
            'name.max' => 'Nama goal maksimal 100 karakter.',
            'target_amount.required' => 'Target tabungan wajib diisi.',
            'target_amount.integer' => 'Target tabungan harus bilangan bulat Rupiah.',
            'target_amount.min' => 'Target tabungan harus lebih dari 0.',
            'target_amount.max' => 'Target tabungan terlalu besar.',
            'deadline.date_format' => 'Tenggat harus dalam format YYYY-MM-DD.',
            'deadline.after' => 'Tenggat harus setelah hari ini.',
        ];
    }

    public function validate(array $input): array
    {
        $validated = parent::validate($input);

        if (array_key_exists('target_amount', $validated) && ! is_int($validated['target_amount'])) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak valid.',
                ['target_amount' => ['Target tabungan harus berupa bilangan bulat Rupiah.']],
            );
        }

        $hasAnyChange = array_key_exists('name', $validated)
            || array_key_exists('target_amount', $validated)
            || array_key_exists('deadline', $validated);

        if (! $hasAnyChange) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak valid.',
                ['name' => ['Minimal satu perubahan (nama, target, atau tenggat) wajib diisi.']],
            );
        }

        return $validated;
    }

    public function execute(User $user, AiConversation $conversation, array $input): array
    {
        $draft = $this->drafts->createUpdateWalletGoalDraft($user, $conversation, $input);

        return $this->drafts->toToolResult($draft);
    }
}
