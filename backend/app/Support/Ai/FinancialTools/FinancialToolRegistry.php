<?php

namespace App\Support\Ai\FinancialTools;

use App\Exceptions\FinancialToolException;
use App\Exceptions\UnknownFinancialToolException;
use App\Models\User;
use App\Support\Ai\FinancialTools\Tools\GetCategoryBreakdownTool;
use App\Support\Ai\FinancialTools\Tools\GetFinancialInsightsTool;
use App\Support\Ai\FinancialTools\Tools\GetFinancialSummaryTool;
use App\Support\Ai\FinancialTools\Tools\GetLargestExpenseTool;
use App\Support\Ai\FinancialTools\Tools\GetRecentTransactionsTool;
use App\Support\Ai\FinancialTools\Tools\GetSpendingTrendsTool;
use App\Support\Ai\FinancialTools\Tools\GetWalletActivityTool;
use App\Support\Ai\FinancialTools\Tools\SimulatePurchaseImpactTool;

/**
 * Registry read-only financial tools yang provider-agnostic.
 *
 * Identitas pengguna selalu berasal dari parameter User yang diberikan
 * backend terpercaya, bukan dari input model. Hanya tool di whitelist yang
 * dapat dijalankan.
 */
class FinancialToolRegistry
{
    /** @var array<string, FinancialTool> */
    private array $tools = [];

    public function __construct(
        GetFinancialSummaryTool $summary,
        GetCategoryBreakdownTool $categoryBreakdown,
        GetWalletActivityTool $walletActivity,
        GetLargestExpenseTool $largestExpense,
        GetRecentTransactionsTool $recentTransactions,
        GetSpendingTrendsTool $spendingTrends,
        GetFinancialInsightsTool $financialInsights,
        SimulatePurchaseImpactTool $purchaseImpact,
    ) {
        foreach ([$summary, $categoryBreakdown, $walletActivity, $largestExpense, $recentTransactions, $spendingTrends, $financialInsights, $purchaseImpact] as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    /**
     * Definisi tool dalam format netral yang nantinya diterjemahkan ke
     * Gemini Function Calling pada Task 4B.
     *
     * @return list<array{name: string, description: string, parameters: array<string, mixed>}>
     */
    public function definitions(): array
    {
        return array_values(array_map(
            fn (FinancialTool $tool) => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->parameters(),
            ],
            $this->tools,
        ));
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * Jalankan tool setelah memvalidasi nama dan input.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws FinancialToolException
     * @throws UnknownFinancialToolException
     */
    public function execute(User $user, string $name, array $input): array
    {
        $tool = $this->tools[$name] ?? null;

        if ($tool === null) {
            throw new UnknownFinancialToolException;
        }

        $validated = $tool->validate($input);

        return $tool->execute($user, $validated);
    }
}
