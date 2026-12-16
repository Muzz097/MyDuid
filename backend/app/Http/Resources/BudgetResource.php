<?php

namespace App\Http\Resources;

use App\Services\BudgetProgressService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BudgetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $spent = (int) ($this->spent ?? 0);
        $limit = (int) $this->limit_amount;
        $percent = BudgetProgressService::percent($spent, $limit);
        $status = BudgetProgressService::status($spent, $limit);

        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'wallet_id' => $this->wallet_id,
            'year' => $this->year,
            'month' => $this->month,
            'limit_amount' => $limit,
            'spent' => $spent,
            'remaining' => $limit - $spent,
            'percent' => $percent,
            'status' => $status,
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'icon_key' => $this->category->icon_key,
            ]),
            'wallet' => $this->whenLoaded('wallet', fn () => $this->wallet === null ? null : [
                'id' => $this->wallet->id,
                'name' => $this->wallet->name,
            ]),
        ];
    }
}
