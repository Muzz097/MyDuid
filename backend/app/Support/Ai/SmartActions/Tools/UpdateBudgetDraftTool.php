<?php

namespace App\Support\Ai\SmartActions\Tools;

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\SmartActionDraftService;
use App\Support\Ai\SmartActions\AbstractSmartActionTool;
use App\Support\Ai\SmartActions\SmartActionTool;

/**
 * Membuat draft perubahan batas anggaran existing pending. Tool ini tidak
 * pernah mengubah anggaran, transaksi, atau saldo.
 */
class UpdateBudgetDraftTool extends AbstractSmartActionTool implements SmartActionTool
{
    public function __construct(private readonly SmartActionDraftService $drafts) {}

    public function name(): string
    {
        return 'update_budget_draft';
    }

    public function description(): string
    {
        return 'Menyiapkan draft perubahan batas anggaran yang sudah ada berstatus pending untuk diperiksa dan dikonfirmasi pengguna. Tool ini hanya mengubah nominal batas anggaran dan tidak langsung menyimpan ke database. Wajib berisi nominal batas anggaran baru serta identitas anggaran (budget_id atau kombinasi periode tahun/bulan dan kategori/dompet). Jangan menebak kategori, dompet, periode, atau nominal; tanyakan dulu jika belum jelas.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'budget_id' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'Opsional. ID anggaran existing milik pengguna jika sudah diketahui.',
                ],
                'category' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Nama kategori pengeluaran anggaran yang ingin diubah. Jangan menebak atau mengarang.',
                ],
                'wallet' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Nama dompet anggaran yang ingin diubah. Jangan menebak atau mengarang.',
                ],
                'year' => [
                    'type' => 'integer',
                    'minimum' => 2000,
                    'maximum' => 2100,
                    'description' => 'Tahun anggaran (YYYY), wajib jika budget_id tidak diisi.',
                ],
                'month' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 12,
                    'description' => 'Bulan anggaran (1 sampai 12), wajib jika budget_id tidak diisi.',
                ],
                'limit_amount' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 9000000000000,
                    'description' => 'Batas anggaran baru dalam Rupiah bulat positif.',
                ],
            ],
            'required' => ['limit_amount'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'budget_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'wallet' => ['sometimes', 'nullable', 'string', 'max:100'],
            'year' => ['sometimes', 'nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:12'],
            'limit_amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'budget_id.integer' => 'ID anggaran harus berupa bilangan bulat.',
            'budget_id.min' => 'ID anggaran tidak valid.',
            'category.string' => 'Kategori harus berupa nama.',
            'category.max' => 'Nama kategori maksimal 100 karakter.',
            'wallet.string' => 'Dompet harus berupa nama.',
            'wallet.max' => 'Nama dompet maksimal 100 karakter.',
            'year.integer' => 'Tahun harus berupa bilangan bulat.',
            'year.min' => 'Tahun minimal 2000.',
            'year.max' => 'Tahun maksimal 2100.',
            'month.integer' => 'Bulan harus berupa bilangan bulat.',
            'month.min' => 'Bulan harus antara 1 dan 12.',
            'month.max' => 'Bulan harus antara 1 dan 12.',
            'limit_amount.required' => 'Batas anggaran baru wajib diisi.',
            'limit_amount.integer' => 'Batas anggaran harus bilangan bulat Rupiah.',
            'limit_amount.min' => 'Batas anggaran harus lebih dari 0.',
            'limit_amount.max' => 'Batas anggaran terlalu besar.',
        ];
    }

    public function validate(array $input): array
    {
        $validated = parent::validate($input);

        if (! is_int($validated['limit_amount'] ?? null)) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak valid.',
                ['limit_amount' => ['Batas anggaran harus berupa bilangan bulat Rupiah.']],
            );
        }

        foreach (['budget_id', 'year', 'month'] as $optionalInt) {
            if (array_key_exists($optionalInt, $validated) && $validated[$optionalInt] !== null && ! is_int($validated[$optionalInt])) {
                throw new FinancialToolException(
                    'Parameter tool keuangan tidak valid.',
                    [$optionalInt => ["Field {$optionalInt} harus berupa bilangan bulat."]],
                );
            }
        }

        if (! isset($validated['budget_id'])) {
            if (! isset($validated['year']) || ! isset($validated['month'])) {
                throw new FinancialToolException(
                    'Parameter tool keuangan tidak valid.',
                    ['month' => ['Sebutkan bulan dan tahun anggaran yang ingin diubah.']],
                );
            }

            $hasCategory = isset($validated['category']) && is_string($validated['category']) && trim($validated['category']) !== '';
            $hasWallet = isset($validated['wallet']) && is_string($validated['wallet']) && trim($validated['wallet']) !== '';

            if (! $hasCategory && ! $hasWallet) {
                throw new FinancialToolException(
                    'Parameter tool keuangan tidak valid.',
                    ['category' => ['Sebutkan kategori atau dompet anggaran yang ingin diubah.']],
                );
            }
        }

        return $validated;
    }

    public function execute(User $user, AiConversation $conversation, array $input): array
    {
        $draft = $this->drafts->createUpdateBudgetDraft($user, $conversation, $input);

        return $this->drafts->toToolResult($draft);
    }
}
