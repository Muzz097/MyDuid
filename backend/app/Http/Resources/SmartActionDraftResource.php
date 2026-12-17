<?php

namespace App\Http\Resources;

use App\Models\SmartActionDraft;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SmartActionDraftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $payload = is_array($this->payload) ? $this->payload : [];
        $user = $request->user();
        $budget = null;
        $walletGoal = null;

        if ($this->action_type === SmartActionDraft::ACTION_CREATE_BUDGET) {
            $category = $user && isset($payload['category_id'])
                ? $user->categories()->find($payload['category_id'])
                : null;

            $wallet = $user && isset($payload['wallet_id'])
                ? $user->wallets()->find($payload['wallet_id'])
                : null;

            $formattedPayload = [
                'category_id' => isset($payload['category_id']) ? (int) $payload['category_id'] : null,
                'wallet_id' => isset($payload['wallet_id']) ? (int) $payload['wallet_id'] : null,
                'year' => isset($payload['year']) ? (int) $payload['year'] : null,
                'month' => isset($payload['month']) ? (int) $payload['month'] : null,
                'limit_amount' => isset($payload['limit_amount']) ? (int) $payload['limit_amount'] : null,
            ];
        } elseif ($this->action_type === SmartActionDraft::ACTION_UPDATE_BUDGET) {
            $budget = $user
                ? $user->budgets()->with(['category:id,name,icon_key', 'wallet:id,name'])->find($payload['budget_id'] ?? $this->budget_id)
                : null;

            $category = $budget?->category;
            $wallet = $budget?->wallet;

            $formattedPayload = [
                'budget_id' => isset($payload['budget_id']) ? (int) $payload['budget_id'] : null,
                'limit_amount' => isset($payload['limit_amount']) ? (int) $payload['limit_amount'] : null,
            ];
        } elseif ($this->action_type === SmartActionDraft::ACTION_CREATE_WALLET_GOAL) {
            $category = null;
            $wallet = $user && isset($payload['wallet_id'])
                ? $user->wallets()->find($payload['wallet_id'])
                : null;

            $formattedPayload = [
                'wallet_id' => isset($payload['wallet_id']) ? (int) $payload['wallet_id'] : null,
                'name' => $payload['name'] ?? null,
                'target_amount' => isset($payload['target_amount']) ? (int) $payload['target_amount'] : null,
                'deadline' => $payload['deadline'] ?? null,
            ];
        } elseif ($this->action_type === SmartActionDraft::ACTION_UPDATE_WALLET_GOAL) {
            $category = null;
            $walletGoal = $user
                ? $user->walletGoals()->with('wallet:id,name,group')->find($payload['wallet_goal_id'] ?? $this->wallet_goal_id)
                : null;
            $wallet = $walletGoal?->wallet;

            $formattedPayload = [
                'wallet_goal_id' => isset($payload['wallet_goal_id']) ? (int) $payload['wallet_goal_id'] : null,
                'wallet_id' => isset($payload['wallet_id']) ? (int) $payload['wallet_id'] : null,
            ];

            if (array_key_exists('name', $payload)) {
                $formattedPayload['name'] = $payload['name'];
            }
            if (array_key_exists('target_amount', $payload)) {
                $formattedPayload['target_amount'] = (int) $payload['target_amount'];
            }
            if (array_key_exists('deadline', $payload)) {
                $formattedPayload['deadline'] = $payload['deadline'];
            }
        } else {
            $category = $user && isset($payload['category_id'])
                ? $user->categories()->find($payload['category_id'])
                : null;

            $wallet = $user && isset($payload['wallet_id'])
                ? $user->wallets()->find($payload['wallet_id'])
                : null;

            $formattedPayload = [
                'type' => $payload['type'] ?? null,
                'amount' => isset($payload['amount']) ? (int) $payload['amount'] : null,
                'transaction_date' => $payload['transaction_date'] ?? null,
                'category_id' => isset($payload['category_id']) ? (int) $payload['category_id'] : null,
                'wallet_id' => isset($payload['wallet_id']) ? (int) $payload['wallet_id'] : null,
                'notes' => $payload['notes'] ?? null,
            ];
        }

        return [
            'id' => $this->public_id,
            'action_type' => $this->action_type,
            'status' => $this->status,
            'payload' => $formattedPayload,
            'category' => $category === null ? null : [
                'id' => $category->id,
                'name' => $category->name,
                'icon_key' => $category->icon_key,
            ],
            'wallet' => $wallet === null ? null : [
                'id' => $wallet->id,
                'name' => $wallet->name,
                'group' => $wallet->group ?? null,
            ],
            'budget' => $budget === null ? null : [
                'id' => $budget->id,
                'year' => $budget->year,
                'month' => $budget->month,
                'limit_amount' => $budget->limit_amount,
            ],
            'wallet_goal' => $walletGoal === null ? null : [
                'id' => $walletGoal->id,
                'wallet_id' => $walletGoal->wallet_id,
                'name' => $walletGoal->name,
                'target_amount' => $walletGoal->target_amount,
                'starting_amount' => $walletGoal->starting_amount,
                'deadline' => $walletGoal->deadline?->toDateString(),
            ],
            'expires_at' => $this->expires_at?->toIso8601String(),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'transaction_id' => $this->transaction_id,
            'budget_id' => $this->budget_id,
            'wallet_goal_id' => $this->wallet_goal_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
