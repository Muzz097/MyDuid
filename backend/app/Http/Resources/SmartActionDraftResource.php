<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SmartActionDraftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $payload = is_array($this->payload) ? $this->payload : [];
        $user = $request->user();

        $category = $user && isset($payload['category_id'])
            ? $user->categories()->find($payload['category_id'])
            : null;

        $wallet = $user && isset($payload['wallet_id'])
            ? $user->wallets()->find($payload['wallet_id'])
            : null;

        return [
            'id' => $this->public_id,
            'action_type' => $this->action_type,
            'status' => $this->status,
            'payload' => [
                'type' => $payload['type'] ?? null,
                'amount' => isset($payload['amount']) ? (int) $payload['amount'] : null,
                'transaction_date' => $payload['transaction_date'] ?? null,
                'category_id' => isset($payload['category_id']) ? (int) $payload['category_id'] : null,
                'wallet_id' => isset($payload['wallet_id']) ? (int) $payload['wallet_id'] : null,
                'notes' => $payload['notes'] ?? null,
            ],
            'category' => $category === null ? null : [
                'id' => $category->id,
                'name' => $category->name,
                'icon_key' => $category->icon_key,
            ],
            'wallet' => $wallet === null ? null : [
                'id' => $wallet->id,
                'name' => $wallet->name,
            ],
            'expires_at' => $this->expires_at?->toIso8601String(),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'transaction_id' => $this->transaction_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
