<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'public_id',
    'user_id',
    'conversation_id',
    'action_type',
    'payload',
    'status',
    'expires_at',
    'confirmed_at',
    'cancelled_at',
    'transaction_id',
    'budget_id',
    'wallet_goal_id',
])]
class SmartActionDraft extends Model
{
    public const ACTION_CREATE_TRANSACTION = 'create_transaction';

    public const ACTION_CREATE_BUDGET = 'create_budget';

    public const ACTION_UPDATE_BUDGET = 'update_budget';

    public const ACTION_CREATE_WALLET_GOAL = 'create_wallet_goal';

    public const ACTION_UPDATE_WALLET_GOAL = 'update_wallet_goal';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_CANCELLED,
        self::STATUS_EXPIRED,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * ID publik yang tidak dapat ditebak dan aman dipakai di URL.
     */
    public static function generatePublicId(): string
    {
        return (string) Str::ulid();
    }

    /**
     * Pemilik draft.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Percakapan i-AI yang menjadi sumber draft.
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    /**
     * Transaksi yang dihasilkan setelah draft dikonfirmasi.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * Anggaran yang dibuat atau diperbarui setelah draft dikonfirmasi.
     */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /**
     * Goal tabungan yang dibuat atau diperbarui setelah draft dikonfirmasi.
     */
    public function walletGoal(): BelongsTo
    {
        return $this->belongsTo(WalletGoal::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Draft pending yang melewati waktu kedaluwarsa. Status tersimpan tetap
     * pending sampai service melakukan transisi eksplisit.
     */
    public function hasExpired(): bool
    {
        return $this->isPending()
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }
}
