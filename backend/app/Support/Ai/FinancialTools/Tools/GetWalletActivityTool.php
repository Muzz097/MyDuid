<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Models\User;
use App\Services\ReportService;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;
use App\Support\Ai\FinancialTools\PeriodResolver;

class GetWalletActivityTool extends AbstractFinancialTool
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly PeriodResolver $periods,
    ) {}

    public function name(): string
    {
        return 'get_wallet_activity';
    }

    public function description(): string
    {
        return 'Daftar dompet pengguna beserta saldo saat ini dan aktivitas periode: pemasukan, pengeluaran, transfer masuk, transfer keluar, dan jumlah transaksi. Saldo dan aktivitas periode dibedakan.';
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
        $wallets = $this->reports->wallets($user, $period->from, $period->to);

        $mapped = array_map(fn (array $wallet) => [
            'wallet_id' => $wallet['wallet_id'],
            'name' => $wallet['name'],
            'is_active' => $wallet['is_active'],
            'balance' => $wallet['balance'],
            'income' => $wallet['income'],
            'expense' => $wallet['expense'],
            'transfer_in' => $wallet['transfer_in'],
            'transfer_out' => $wallet['transfer_out'],
            'transaction_count' => $wallet['transaction_count'],
        ], $wallets);

        return [
            'period' => $period->toArray(),
            'has_data' => $mapped !== [],
            'total_current_balance' => array_sum(array_column($mapped, 'balance')),
            'wallets' => $mapped,
        ];
    }
}
