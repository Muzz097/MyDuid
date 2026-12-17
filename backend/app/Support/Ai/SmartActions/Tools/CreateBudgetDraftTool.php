<?php

namespace App\Support\Ai\SmartActions\Tools;

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\SmartActionDraftService;
use App\Support\Ai\SmartActions\AbstractSmartActionTool;
use App\Support\Ai\SmartActions\SmartActionTool;

/**
 * Membuat draft pembuatan anggaran pending. Tool ini tidak pernah membuat
 * atau mengubah anggaran, transaksi, atau saldo.
 */
class CreateBudgetDraftTool extends AbstractSmartActionTool implements SmartActionTool
{
    public function __construct(private readonly SmartActionDraftService $drafts) {}

    public function name(): string
    {
        return 'create_budget_draft';
    }

    public function description(): string
    {
        return 'Menyiapkan draft pembuatan anggaran baru berstatus pending untuk diperiksa dan dikonfirmasi pengguna. Tool ini tidak membuat atau mengubah anggaran. Wajib berisi tahun, bulan (1-12), batas anggaran Rupiah bulat positif, serta minimal nama kategori pengeluaran atau nama dompet yang disebut pengguna. Jangan menebak kategori, dompet, periode, atau nominal; tanyakan dulu jika belum jelas.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'category' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Opsional jika wallet diisi. Nama kategori pengeluaran aktif milik pengguna. Jangan menebak atau mengarang.',
                ],
                'wallet' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Opsional jika category diisi. Nama dompet aktif milik pengguna. Jangan menebak atau mengarang.',
                ],
                'year' => [
                    'type' => 'integer',
                    'minimum' => 2000,
                    'maximum' => 2100,
                    'description' => 'Tahun anggaran (YYYY), misalnya 2026.',
                ],
                'month' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 12,
                    'description' => 'Bulan anggaran (1 sampai 12).',
                ],
                'limit_amount' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 9000000000000,
                    'description' => 'Batas anggaran dalam Rupiah bulat positif.',
                ],
            ],
            'required' => ['year', 'month', 'limit_amount'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'wallet' => ['sometimes', 'nullable', 'string', 'max:100'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'limit_amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.string' => 'Kategori harus berupa nama.',
            'category.max' => 'Nama kategori maksimal 100 karakter.',
            'wallet.string' => 'Dompet harus berupa nama.',
            'wallet.max' => 'Nama dompet maksimal 100 karakter.',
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

    public function validate(array $input): array
    {
        $validated = parent::validate($input);

        foreach (['year', 'month', 'limit_amount'] as $intField) {
            if (! is_int($validated[$intField] ?? null)) {
                throw new FinancialToolException(
                    'Parameter tool keuangan tidak valid.',
                    [$intField => ["Field {$intField} harus berupa bilangan bulat."]],
                );
            }
        }

        $hasCategory = isset($validated['category']) && is_string($validated['category']) && trim($validated['category']) !== '';
        $hasWallet = isset($validated['wallet']) && is_string($validated['wallet']) && trim($validated['wallet']) !== '';

        if (! $hasCategory && ! $hasWallet) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak valid.',
                ['category' => ['Pilih kategori, dompet, atau keduanya.']],
            );
        }

        return $validated;
    }

    public function execute(User $user, AiConversation $conversation, array $input): array
    {
        $draft = $this->drafts->createBudgetDraft($user, $conversation, $input);

        return $this->drafts->toToolResult($draft);
    }
}
