<?php

namespace App\Support\Ai\SmartActions\Tools;

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\SmartActionDraftService;
use App\Support\Ai\SmartActions\AbstractSmartActionTool;
use App\Support\Ai\SmartActions\SmartActionTool;
use Carbon\Carbon;
use Illuminate\Validation\Rule;

/**
 * Membuat draft transaksi pending. Tool ini tidak pernah membuat atau
 * mengubah transaksi, saldo, atau anggaran.
 */
class CreateTransactionDraftTool extends AbstractSmartActionTool implements SmartActionTool
{
    public function __construct(private readonly SmartActionDraftService $drafts) {}

    public function name(): string
    {
        return 'create_transaction_draft';
    }

    public function description(): string
    {
        return 'Menyiapkan draft transaksi pemasukan atau pengeluaran berstatus pending untuk diperiksa dan dikonfirmasi pengguna. Tool ini tidak membuat transaksi, tidak mengubah saldo, dan tidak mengubah anggaran. Wajib berisi jenis transaksi, nominal Rupiah bulat, tanggal, nama kategori, dan nama dompet yang disebut pengguna. Jangan menebak kategori atau dompet; tanyakan dulu jika belum jelas.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => [
                    'type' => 'string',
                    'enum' => ['income', 'expense'],
                    'description' => 'Jenis transaksi: income untuk pemasukan atau expense untuk pengeluaran.',
                ],
                'amount' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 9000000000000,
                    'description' => 'Nominal transaksi dalam Rupiah bulat positif.',
                ],
                'transaction_date' => [
                    'type' => 'string',
                    'format' => 'date',
                    'description' => 'Tanggal transaksi dengan format YYYY-MM-DD. Gunakan tanggal yang disebut pengguna atau hitung dari tanggal hari ini di Asia/Jakarta.',
                ],
                'category' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Nama kategori aktif milik pengguna yang disebutkan pengguna dan sesuai jenis transaksi. Jangan menebak atau mengarang.',
                ],
                'wallet' => [
                    'type' => 'string',
                    'maxLength' => 100,
                    'description' => 'Nama dompet aktif milik pengguna yang disebutkan pengguna. Jangan menebak atau mengarang.',
                ],
                'notes' => [
                    'type' => 'string',
                    'maxLength' => 500,
                    'description' => 'Opsional. Deskripsi atau catatan transaksi dari pengguna.',
                ],
            ],
            'required' => ['type', 'amount', 'transaction_date', 'category', 'wallet'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        $maxDate = Carbon::now(SmartActionDraftService::TIMEZONE)->addDay()->toDateString();

        return [
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'integer', 'min:1', 'max:9000000000000'],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$maxDate],
            'category' => ['required', 'string', 'max:100'],
            'wallet' => ['required', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Jenis transaksi wajib diisi.',
            'type.in' => 'Jenis transaksi tidak valid.',
            'amount.required' => 'Nominal transaksi wajib diisi.',
            'amount.integer' => 'Nominal harus bilangan bulat Rupiah.',
            'amount.min' => 'Nominal harus lebih dari 0.',
            'amount.max' => 'Nominal terlalu besar.',
            'transaction_date.required' => 'Tanggal transaksi wajib diisi.',
            'transaction_date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'transaction_date.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'category.required' => 'Kategori wajib disebutkan.',
            'category.string' => 'Kategori harus berupa nama.',
            'category.max' => 'Nama kategori maksimal 100 karakter.',
            'wallet.required' => 'Dompet wajib disebutkan.',
            'wallet.string' => 'Dompet harus berupa nama.',
            'wallet.max' => 'Nama dompet maksimal 100 karakter.',
            'notes.string' => 'Catatan harus berupa teks.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
        ];
    }

    public function validate(array $input): array
    {
        $validated = parent::validate($input);

        if (! is_int($validated['amount'] ?? null)) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak valid.',
                ['amount' => ['Nominal harus berupa bilangan bulat Rupiah.']],
            );
        }

        return $validated;
    }

    public function execute(User $user, AiConversation $conversation, array $input): array
    {
        $draft = $this->drafts->createTransactionDraft($user, $conversation, $input);

        return $this->drafts->toToolResult($draft);
    }
}
