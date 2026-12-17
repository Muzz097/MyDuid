<?php

namespace App\Support\Ai\SmartActions;

use App\Exceptions\FinancialToolException;
use App\Exceptions\UnknownFinancialToolException;
use App\Models\AiConversation;
use App\Models\User;
use App\Support\Ai\SmartActions\Tools\CreateBudgetDraftTool;
use App\Support\Ai\SmartActions\Tools\CreateTransactionDraftTool;
use App\Support\Ai\SmartActions\Tools\CreateWalletGoalDraftTool;
use App\Support\Ai\SmartActions\Tools\UpdateBudgetDraftTool;
use App\Support\Ai\SmartActions\Tools\UpdateWalletGoalDraftTool;

/**
 * Registry tool Smart Action yang terpisah dari financial read-only tools.
 *
 * Pemisahan ini menjaga kontrak delapan financial tools tetap utuh, sementara
 * tool aksi tetap melewati whitelist dan validasi backend yang ketat.
 */
class SmartActionToolRegistry
{
    /** @var array<string, SmartActionTool> */
    private array $tools = [];

    public function __construct(
        CreateTransactionDraftTool $createTransactionDraft,
        CreateBudgetDraftTool $createBudgetDraft,
        UpdateBudgetDraftTool $updateBudgetDraft,
        CreateWalletGoalDraftTool $createWalletGoalDraft,
        UpdateWalletGoalDraftTool $updateWalletGoalDraft,
    ) {
        foreach ([
            $createTransactionDraft,
            $createBudgetDraft,
            $updateBudgetDraft,
            $createWalletGoalDraft,
            $updateWalletGoalDraft,
        ] as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    /**
     * @return list<array{name: string, description: string, parameters: array<string, mixed>}>
     */
    public function definitions(): array
    {
        return array_values(array_map(
            fn (SmartActionTool $tool) => [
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
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws FinancialToolException
     * @throws UnknownFinancialToolException
     */
    public function execute(User $user, AiConversation $conversation, string $name, array $input): array
    {
        $tool = $this->tools[$name] ?? null;

        if ($tool === null) {
            throw new UnknownFinancialToolException;
        }

        $validated = $tool->validate($input);

        return $tool->execute($user, $conversation, $validated);
    }
}
