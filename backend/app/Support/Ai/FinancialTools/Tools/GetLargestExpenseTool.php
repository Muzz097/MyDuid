<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Models\Transaction;
use App\Models\User;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;
use App\Support\Ai\FinancialTools\PeriodResolver;

class GetLargestExpenseTool extends AbstractFinancialTool
{
    public function __construct(private readonly PeriodResolver $periods) {}

    public function name(): string
    {
        return 'get_largest_expense';
    }

    public function description(): string
    {
        return 'Transaksi pengeluaran terbesar milik pengguna pada periode tertentu, lengkap dengan tanggal, nominal, catatan, kategori, dan dompet bila tersedia.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => PeriodResolver::schemaProperties(),
            'required' => ['period'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return PeriodResolver::rules();
    }

    public function messages(): array
    {
        return PeriodResolver::messages();
    }

    public function execute(User $user, array $input): array
    {
        $period = $this->periods->resolve($input);

        $transaction = Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->with(['category', 'wallet'])
            ->orderByDesc('amount')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->first();

        return [
            'period' => $period->toArray(),
            'has_expense' => $transaction !== null,
            'largest_expense' => $transaction === null ? null : [
                'transaction_id' => $transaction->id,
                'date' => $transaction->transaction_date->toDateString(),
                'amount' => (int) $transaction->amount,
                'notes' => $transaction->notes,
                'category' => $transaction->category === null ? null : [
                    'category_id' => $transaction->category->id,
                    'name' => $transaction->category->name,
                ],
                'wallet' => $transaction->wallet === null ? null : [
                    'wallet_id' => $transaction->wallet->id,
                    'name' => $transaction->wallet->name,
                ],
            ],
        ];
    }
}
