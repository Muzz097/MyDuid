<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Models\Transaction;
use App\Models\User;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;
use App\Support\Ai\FinancialTools\PeriodResolver;

class GetRecentTransactionsTool extends AbstractFinancialTool
{
    public const MAX_LIMIT = 10;

    public function __construct(private readonly PeriodResolver $periods) {}

    public function name(): string
    {
        return 'get_recent_transactions';
    }

    public function description(): string
    {
        return 'Transaksi pemasukan atau pengeluaran terbaru milik pengguna pada periode tertentu, maksimal 10 transaksi. Transfer tidak termasuk.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => PeriodResolver::schemaProperties() + [
                'limit' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => self::MAX_LIMIT,
                    'description' => 'Jumlah maksimal transaksi, 1 sampai 10. Default 10.',
                ],
            ],
            'required' => ['period'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return PeriodResolver::rules() + [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
        ];
    }

    public function messages(): array
    {
        return PeriodResolver::messages() + [
            'limit.integer' => 'Limit harus berupa angka bulat.',
            'limit.min' => 'Limit minimal 1.',
            'limit.max' => 'Limit maksimal '.self::MAX_LIMIT.'.',
        ];
    }

    public function execute(User $user, array $input): array
    {
        $period = $this->periods->resolve($input);
        $limit = (int) ($input['limit'] ?? self::MAX_LIMIT);

        $transactions = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('transaction_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->with(['category', 'wallet'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return [
            'period' => $period->toArray(),
            'limit' => $limit,
            'has_data' => $transactions->isNotEmpty(),
            'transactions' => $transactions->map(fn (Transaction $transaction) => [
                'transaction_id' => $transaction->id,
                'date' => $transaction->transaction_date->toDateString(),
                'amount' => (int) $transaction->amount,
                'type' => $transaction->type,
                'notes' => $transaction->notes,
                'category' => $transaction->category === null ? null : [
                    'category_id' => $transaction->category->id,
                    'name' => $transaction->category->name,
                ],
                'wallet' => $transaction->wallet === null ? null : [
                    'wallet_id' => $transaction->wallet->id,
                    'name' => $transaction->wallet->name,
                ],
            ])->values()->all(),
        ];
    }
}
