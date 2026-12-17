<?php

namespace App\Http\Controllers;

use App\Exceptions\SmartActionDraftException;
use App\Http\Requests\UpdateSmartActionDraftRequest;
use App\Http\Resources\BudgetResource;
use App\Http\Resources\SmartActionDraftResource;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\WalletGoalResource;
use App\Models\Budget;
use App\Models\SmartActionDraft;
use App\Models\WalletGoal;
use App\Services\BalanceService;
use App\Services\BudgetProgressService;
use App\Services\GoalProgressService;
use App\Services\SmartActionDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmartActionDraftController extends Controller
{
    public function __construct(
        private readonly SmartActionDraftService $drafts,
        private readonly BudgetProgressService $budgetProgress,
        private readonly BalanceService $balances,
        private readonly GoalProgressService $goalProgress,
    ) {}

    private function find(Request $request, string $publicId): SmartActionDraft
    {
        return $request->user()
            ->smartActionDrafts()
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    /**
     * GET /ai/smart-actions/{draft}
     */
    public function show(Request $request, string $draft): SmartActionDraftResource
    {
        $model = $this->find($request, $draft);
        $this->authorize('view', $model);

        $this->drafts->expireIfNeeded($model);

        return new SmartActionDraftResource($model->refresh());
    }

    /**
     * PATCH /ai/smart-actions/{draft}
     */
    public function update(UpdateSmartActionDraftRequest $request, string $draft): SmartActionDraftResource|JsonResponse
    {
        $model = $this->find($request, $draft);
        $this->authorize('update', $model);

        try {
            $updated = $this->drafts->update($model, $request->validated());
        } catch (SmartActionDraftException $exception) {
            return $this->conflict($request, $model, $exception);
        }

        return new SmartActionDraftResource($updated);
    }

    /**
     * POST /ai/smart-actions/{draft}/confirm
     */
    public function confirm(Request $request, string $draft): JsonResponse
    {
        $model = $this->find($request, $draft);
        $this->authorize('confirm', $model);

        try {
            $result = $this->drafts->confirm($model);
        } catch (SmartActionDraftException $exception) {
            return $this->conflict($request, $model, $exception);
        }

        $model->refresh();

        if ($result instanceof Budget) {
            $result->load(['category:id,name,icon_key', 'wallet:id,name']);
            $spent = $this->budgetProgress->forBudgets(collect([$result]));
            $result->setAttribute('spent', $spent[$result->id] ?? 0);

            return response()->json([
                'data' => [
                    'draft' => (new SmartActionDraftResource($model))->resolve($request),
                    'budget' => (new BudgetResource($result))->resolve($request),
                ],
            ]);
        }

        if ($result instanceof WalletGoal) {
            $result->load('wallet:id,name,group,opening_balance');
            $this->goalProgress->attach($result, $this->balances->forWallet($result->wallet));

            return response()->json([
                'data' => [
                    'draft' => (new SmartActionDraftResource($model))->resolve($request),
                    'wallet_goal' => (new WalletGoalResource($result))->resolve($request),
                ],
            ]);
        }

        $result->load([
            'wallet:id,name',
            'category:id,name,icon_key',
            'allocations.category:id,name,icon_key',
        ]);

        return response()->json([
            'data' => [
                'draft' => (new SmartActionDraftResource($model))->resolve($request),
                'transaction' => (new TransactionResource($result))->resolve($request),
            ],
        ]);
    }

    /**
     * POST /ai/smart-actions/{draft}/cancel
     */
    public function cancel(Request $request, string $draft): SmartActionDraftResource|JsonResponse
    {
        $model = $this->find($request, $draft);
        $this->authorize('cancel', $model);

        try {
            $cancelled = $this->drafts->cancel($model);
        } catch (SmartActionDraftException $exception) {
            return $this->conflict($request, $model, $exception);
        }

        return new SmartActionDraftResource($cancelled);
    }

    private function conflict(Request $request, SmartActionDraft $draft, SmartActionDraftException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'data' => [
                'draft' => (new SmartActionDraftResource($draft->refresh()))->resolve($request),
            ],
        ], $exception->statusCode());
    }
}
