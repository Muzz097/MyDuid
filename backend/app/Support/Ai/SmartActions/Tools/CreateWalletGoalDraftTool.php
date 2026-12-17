<?php

namespace App\Support\Ai\SmartActions\Tools;

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\SmartActionDraftService;
use App\Support\Ai\SmartActions\AbstractSmartActionTool;
use App\Support\Ai\SmartActions\SmartActionTool;

/**
 * Membuat draft pembuatan goal tabungan pending. Tool ini tidak pernah
 * membuat atau mengubah goal, transaksi, atau saldo.
 */
class CreateWalletGoalDraftTool extends AbstractSmartActionTool implements SmartActionTool
{
    public function __construct(private readonly SmartActionDraftService $drafts) {}

    public function name(): string
    {
        return 'create_wallet_goal_draft';
    }

    public function description(): string
    {
        return 'Menyiapkan draft pembuatan goal tabungan baru berstatus pending untuk diperiksa dan dikonfirmasi pengguna. Tool ini tidak membuat atau mengubah goal di database. Wajib berisi nama dompet Tabungan milik pengguna, nama goal, dan target nominal Rupiah bulat positif; tenggat (YYYY-MM-DD) bersifat opsional. Jangan menebak dompet, nominal, atau tenggat; tanyakan dulu jika belum jelas.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'wallet' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Nama dompet Tabungan aktif milik pengguna yang disebutkan pengguna. Jangan menebak atau mengarang.',
                ],
                'name' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Nama goal tabungan, maksimal 100 karakter.',
                ],
                'target_amount' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 9000000000000,
                    'description' => 'Target nominal tabungan dalam Rupiah bulat positif.',
                ],
                'deadline' => [
                    'type' => 'string',
                    'format' => 'date',
                    'description' => 'Opsional. Tenggat pencapaian goal dengan format YYYY-MM-DD dan harus setelah hari ini.',
                ],
            ],
            'required' => ['wallet', 'name', 'target_amount'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'wallet' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:100'],
            'target_amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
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

        if (! is_int($validated['target_amount'] ?? null)) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak valid.',
                ['target_amount' => ['Target tabungan harus berupa bilangan bulat Rupiah.']],
            );
        }

        return $validated;
    }

    public function execute(User $user, AiConversation $conversation, array $input): array
    {
        $draft = $this->drafts->createWalletGoalDraft($user, $conversation, $input);

        return $this->drafts->toToolResult($draft);
    }
}
