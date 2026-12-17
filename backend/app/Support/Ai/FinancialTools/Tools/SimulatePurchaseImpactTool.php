<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Exceptions\FinancialToolException;
use App\Models\User;
use App\Services\SpendingSimulationService;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;

/**
 * Read-only simulation of a planned purchase for the authenticated user.
 *
 * The model may supply the amount, an optional expense category, an optional
 * wallet, an optional purchase date, and an optional description. Ownership is
 * always derived from the User argument supplied by the backend; Gemini can
 * never choose a user_id.
 */
class SimulatePurchaseImpactTool extends AbstractFinancialTool
{
    public function __construct(private readonly SpendingSimulationService $simulations) {}

    public function name(): string
    {
        return 'simulate_purchase_impact';
    }

    public function description(): string
    {
        return 'Simulasi read-only dampak rencana pembelian terhadap saldo dan anggaran pengguna. Gunakan ketika pengguna menyebut nominal pembelian dan bertanya apakah mampu membeli, apa dampaknya, atau apakah anggaran akan terlampaui. Kategori dan dompet bersifat opsional; jangan menebaknya. Tool ini tidak membuat transaksi, tidak mengubah saldo, dan tidak mengubah anggaran.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'amount' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => SpendingSimulationService::MAX_AMOUNT,
                    'description' => 'Nominal pembelian dalam Rupiah bulat positif.',
                ],
                'category_id' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'Opsional. ID kategori pengeluaran milik pengguna. Jangan menebak jika pengguna tidak menyebut kategori.',
                ],
                'wallet_id' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'Opsional. ID dompet milik pengguna yang akan dipakai. Jangan menebak jika pengguna tidak menyebut dompet.',
                ],
                'purchase_date' => [
                    'type' => 'string',
                    'format' => 'date',
                    'description' => 'Opsional. Tanggal rencana pembelian dengan format YYYY-MM-DD. Jika tidak diisi, dipakai tanggal hari ini di Asia/Jakarta.',
                ],
                'description' => [
                    'type' => 'string',
                    'maxLength' => 200,
                    'description' => 'Opsional. Nama barang atau kebutuhan yang akan dibeli.',
                ],
            ],
            'required' => ['amount'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:'.SpendingSimulationService::MAX_AMOUNT],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'wallet_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'purchase_date' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:2000-01-01',
                'before_or_equal:2100-12-31',
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Nominal pembelian wajib diisi.',
            'amount.integer' => 'Nominal harus berupa bilangan bulat Rupiah.',
            'amount.min' => 'Nominal harus lebih dari 0.',
            'amount.max' => 'Nominal terlalu besar.',
            'category_id.integer' => 'Kategori tidak valid.',
            'category_id.exists' => 'Kategori tidak valid, tidak aktif, bukan milik Anda, atau bukan kategori pengeluaran.',
            'wallet_id.integer' => 'Dompet tidak valid.',
            'wallet_id.exists' => 'Dompet tidak valid, tidak aktif, atau bukan milik Anda.',
            'purchase_date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'purchase_date.after_or_equal' => 'Tanggal rencana pembelian terlalu lampau.',
            'purchase_date.before_or_equal' => 'Tanggal rencana pembelian terlalu jauh.',
            'description.string' => 'Deskripsi pembelian harus berupa teks.',
            'description.max' => 'Deskripsi pembelian maksimal 200 karakter.',
        ];
    }

    public function validate(array $input): array
    {
        $validated = parent::validate($input);

        if (! \is_int($validated['amount'] ?? null)) {
            throw new FinancialToolException(
                'Nominal simulasi tidak valid.',
                ['amount' => ['Nominal harus berupa bilangan bulat Rupiah.']],
            );
        }

        foreach (['category_id', 'wallet_id'] as $key) {
            if (array_key_exists($key, $validated) && $validated[$key] !== null && ! \is_int($validated[$key])) {
                throw new FinancialToolException(
                    'Parameter tool keuangan tidak valid.',
                    [$key => ['Nilai harus berupa bilangan bulat.']],
                );
            }
        }

        return $validated;
    }

    public function execute(User $user, array $input): array
    {
        // Ownership validation is enforced twice: by the FormRequest-style
        // rules above and by SpendingSimulationService using the authenticated
        // User. The tool never accepts user_id from the model.
        return $this->simulations->simulate(
            $user,
            (int) $input['amount'],
            isset($input['category_id']) ? (int) $input['category_id'] : null,
            isset($input['wallet_id']) ? (int) $input['wallet_id'] : null,
            isset($input['purchase_date']) ? (string) $input['purchase_date'] : null,
            isset($input['description']) ? (string) $input['description'] : null,
        );
    }
}
