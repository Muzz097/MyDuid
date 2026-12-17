<?php

namespace App\Services;

use App\Exceptions\FinancialToolException;
use App\Exceptions\SmartActionDraftException;
use App\Models\AiConversation;
use App\Models\Budget;
use App\Models\Category;
use App\Models\SmartActionDraft;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletGoal;
use App\Support\SmartActions\BudgetDraftPayloadValidator;
use App\Support\SmartActions\TransactionDraftPayloadValidator;
use App\Support\SmartActions\WalletGoalDraftPayloadValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lifecycle draft Smart Action.
 *
 * Draft hanya menyimpan rencana yang sudah divalidasi. Tidak ada mutasi
 * finansial sampai draft dikonfirmasi, dan konfirmasi selalu memakai
 * TransactionService kanonik di dalam transaksi database yang sama dengan
 * perubahan status draft.
 */
class SmartActionDraftService
{
    public const TIMEZONE = 'Asia/Jakarta';

    private const DEFAULT_TTL_MINUTES = 1440;

    private const MAX_TTL_MINUTES = 10080;

    private const TRANSACTION_PAYLOAD_KEYS = [
        'type',
        'amount',
        'transaction_date',
        'category_id',
        'wallet_id',
        'notes',
    ];

    private const CREATE_BUDGET_PAYLOAD_KEYS = [
        'category_id',
        'wallet_id',
        'year',
        'month',
        'limit_amount',
    ];

    private const UPDATE_BUDGET_PAYLOAD_KEYS = [
        'limit_amount',
    ];

    private const CREATE_WALLET_GOAL_PAYLOAD_KEYS = [
        'wallet_id',
        'name',
        'target_amount',
        'deadline',
    ];

    private const UPDATE_WALLET_GOAL_PAYLOAD_KEYS = [
        'name',
        'target_amount',
        'deadline',
    ];

    public function __construct(
        private readonly TransactionService $transactions,
        private readonly TransactionDraftPayloadValidator $validator,
        private readonly BudgetService $budgets,
        private readonly BudgetDraftPayloadValidator $budgetValidator,
        private readonly WalletGoalService $walletGoals,
        private readonly WalletGoalDraftPayloadValidator $goalValidator,
    ) {}

    /**
     * Buat draft transaksi pending dari argumen tool AI. Nama kategori dan
     * dompet diresolusikan hanya ke data aktif milik pengguna; nama yang tidak
     * ditemukan atau ambigu tidak pernah ditebak.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    public function createTransactionDraft(
        User $user,
        AiConversation $conversation,
        array $input,
    ): SmartActionDraft {
        if ((int) $conversation->user_id !== (int) $user->id) {
            throw new FinancialToolException('Percakapan tidak valid untuk pengguna ini.');
        }

        $required = ['type', 'amount', 'transaction_date', 'category', 'wallet'];
        $missing = array_values(array_diff($required, array_keys($input)));

        if ($missing !== []) {
            $errors = [];
            foreach ($missing as $field) {
                $errors[$field] = ['Field '.$field.' wajib diisi.'];
            }

            throw new FinancialToolException('Parameter draft transaksi tidak lengkap.', $errors);
        }

        $type = (string) $input['type'];
        $category = $this->resolveCategory($user, (string) $input['category'], $type);
        $wallet = $this->resolveWallet($user, (string) $input['wallet']);

        try {
            $payload = $this->validator->validate([
                'type' => $type,
                'amount' => $input['amount'],
                'transaction_date' => $input['transaction_date'],
                'category_id' => $category->id,
                'wallet_id' => $wallet->id,
                'notes' => $input['notes'] ?? null,
            ], $user);
        } catch (ValidationException $exception) {
            throw new FinancialToolException(
                'Parameter draft transaksi tidak valid.',
                $exception->errors(),
            );
        }

        /** @var SmartActionDraft $draft */
        $draft = $user->smartActionDrafts()->create([
            'public_id' => SmartActionDraft::generatePublicId(),
            'conversation_id' => $conversation->id,
            'action_type' => SmartActionDraft::ACTION_CREATE_TRANSACTION,
            'payload' => $payload,
            'status' => SmartActionDraft::STATUS_PENDING,
            'expires_at' => now()->addMinutes($this->ttlMinutes()),
        ]);

        return $draft->refresh();
    }

    /**
     * Buat draft pembuatan anggaran pending dari argumen tool AI.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    public function createBudgetDraft(
        User $user,
        AiConversation $conversation,
        array $input,
    ): SmartActionDraft {
        if ((int) $conversation->user_id !== (int) $user->id) {
            throw new FinancialToolException('Percakapan tidak valid untuk pengguna ini.');
        }

        $required = ['year', 'month', 'limit_amount'];
        $missing = array_values(array_diff($required, array_keys($input)));

        if ($missing !== []) {
            $errors = [];
            foreach ($missing as $field) {
                $errors[$field] = ['Field '.$field.' wajib diisi.'];
            }

            throw new FinancialToolException('Parameter draft anggaran tidak lengkap.', $errors);
        }

        $categoryId = $this->resolveOptionalBudgetCategoryId($user, $input);
        $walletId = $this->resolveOptionalBudgetWalletId($user, $input);

        try {
            $payload = $this->budgetValidator->validateCreate([
                'category_id' => $categoryId,
                'wallet_id' => $walletId,
                'year' => $input['year'],
                'month' => $input['month'],
                'limit_amount' => $input['limit_amount'],
            ], $user);
        } catch (ValidationException $exception) {
            throw new FinancialToolException(
                'Parameter draft anggaran tidak valid.',
                $exception->errors(),
            );
        }

        /** @var SmartActionDraft $draft */
        $draft = $user->smartActionDrafts()->create([
            'public_id' => SmartActionDraft::generatePublicId(),
            'conversation_id' => $conversation->id,
            'action_type' => SmartActionDraft::ACTION_CREATE_BUDGET,
            'payload' => $payload,
            'status' => SmartActionDraft::STATUS_PENDING,
            'expires_at' => now()->addMinutes($this->ttlMinutes()),
        ]);

        return $draft->refresh();
    }

    /**
     * Buat draft perubahan batas anggaran existing pending dari argumen tool AI.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    public function createUpdateBudgetDraft(
        User $user,
        AiConversation $conversation,
        array $input,
    ): SmartActionDraft {
        if ((int) $conversation->user_id !== (int) $user->id) {
            throw new FinancialToolException('Percakapan tidak valid untuk pengguna ini.');
        }

        if (! array_key_exists('limit_amount', $input)) {
            throw new FinancialToolException('Parameter draft perubahan anggaran tidak lengkap.', [
                'limit_amount' => ['Field limit_amount wajib diisi.'],
            ]);
        }

        $budget = $this->resolveTargetBudget($user, $input);

        try {
            $payload = $this->budgetValidator->validateUpdate([
                'budget_id' => $budget->id,
                'limit_amount' => $input['limit_amount'],
            ], $user);
        } catch (ValidationException $exception) {
            throw new FinancialToolException(
                'Parameter draft perubahan anggaran tidak valid.',
                $exception->errors(),
            );
        }

        /** @var SmartActionDraft $draft */
        $draft = $user->smartActionDrafts()->create([
            'public_id' => SmartActionDraft::generatePublicId(),
            'conversation_id' => $conversation->id,
            'action_type' => SmartActionDraft::ACTION_UPDATE_BUDGET,
            'payload' => $payload,
            'status' => SmartActionDraft::STATUS_PENDING,
            'expires_at' => now()->addMinutes($this->ttlMinutes()),
            'budget_id' => $budget->id,
        ]);

        return $draft->refresh();
    }

    /**
     * Buat draft pembuatan goal tabungan pending dari argumen tool AI.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    public function createWalletGoalDraft(
        User $user,
        AiConversation $conversation,
        array $input,
    ): SmartActionDraft {
        if ((int) $conversation->user_id !== (int) $user->id) {
            throw new FinancialToolException('Percakapan tidak valid untuk pengguna ini.');
        }

        $required = ['wallet', 'name', 'target_amount'];
        $missing = array_values(array_diff($required, array_keys($input)));

        if ($missing !== []) {
            $errors = [];
            foreach ($missing as $field) {
                $errors[$field] = ['Field '.$field.' wajib diisi.'];
            }

            throw new FinancialToolException('Parameter draft goal tabungan tidak lengkap.', $errors);
        }

        $wallet = $this->resolveWallet($user, (string) $input['wallet']);

        try {
            $payload = $this->goalValidator->validateCreate([
                'wallet_id' => $wallet->id,
                'name' => $input['name'],
                'target_amount' => $input['target_amount'],
                'deadline' => $input['deadline'] ?? null,
            ], $user);
        } catch (ValidationException $exception) {
            throw new FinancialToolException(
                'Parameter draft goal tabungan tidak valid.',
                $exception->errors(),
            );
        }

        /** @var SmartActionDraft $draft */
        $draft = $user->smartActionDrafts()->create([
            'public_id' => SmartActionDraft::generatePublicId(),
            'conversation_id' => $conversation->id,
            'action_type' => SmartActionDraft::ACTION_CREATE_WALLET_GOAL,
            'payload' => $payload,
            'status' => SmartActionDraft::STATUS_PENDING,
            'expires_at' => now()->addMinutes($this->ttlMinutes()),
        ]);

        return $draft->refresh();
    }

    /**
     * Buat draft perubahan goal tabungan existing pending dari argumen tool AI.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    public function createUpdateWalletGoalDraft(
        User $user,
        AiConversation $conversation,
        array $input,
    ): SmartActionDraft {
        if ((int) $conversation->user_id !== (int) $user->id) {
            throw new FinancialToolException('Percakapan tidak valid untuk pengguna ini.');
        }

        if (! isset($input['wallet']) || ! is_string($input['wallet']) || trim($input['wallet']) === '') {
            throw new FinancialToolException('Dompet wajib disebutkan.', [
                'wallet' => ['Field wallet wajib diisi.'],
            ]);
        }

        $wallet = $this->resolveWallet($user, (string) $input['wallet']);

        if ($wallet->group !== 'savings') {
            throw new FinancialToolException('Dompet bukan kelompok Tabungan.', [
                'wallet' => ['Goal hanya tersedia untuk dompet kelompok Tabungan.'],
            ]);
        }

        /** @var WalletGoal|null $goal */
        $goal = $wallet->goal()->where('user_id', $user->id)->first();

        if ($goal === null) {
            throw new FinancialToolException('Goal tidak ditemukan.', [
                'wallet' => ['Dompet "'.$wallet->name.'" belum memiliki goal tabungan.'],
            ]);
        }

        $candidate = [
            'wallet_goal_id' => $goal->id,
            'wallet_id' => $wallet->id,
        ];

        foreach (self::UPDATE_WALLET_GOAL_PAYLOAD_KEYS as $key) {
            if (array_key_exists($key, $input)) {
                $candidate[$key] = $input[$key];
            }
        }

        try {
            $payload = $this->goalValidator->validateUpdate($candidate, $user);
        } catch (ValidationException $exception) {
            throw new FinancialToolException(
                'Parameter draft perubahan goal tabungan tidak valid.',
                $exception->errors(),
            );
        }

        /** @var SmartActionDraft $draft */
        $draft = $user->smartActionDrafts()->create([
            'public_id' => SmartActionDraft::generatePublicId(),
            'conversation_id' => $conversation->id,
            'action_type' => SmartActionDraft::ACTION_UPDATE_WALLET_GOAL,
            'payload' => $payload,
            'status' => SmartActionDraft::STATUS_PENDING,
            'expires_at' => now()->addMinutes($this->ttlMinutes()),
            'wallet_goal_id' => $goal->id,
        ]);

        return $draft->refresh();
    }

    /**
     * Perbarui payload draft yang masih pending. Validasi dilakukan ulang
     * terhadap data pengguna saat ini, bukan terhadap data lama.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws SmartActionDraftException
     * @throws ValidationException
     */
    public function update(SmartActionDraft $draft, array $changes): SmartActionDraft
    {
        return $this->runLocked($draft, function (SmartActionDraft $locked) use ($changes): SmartActionDraft {
            $current = is_array($locked->payload) ? $locked->payload : [];
            $merged = $current;

            $allowedKeys = match ($locked->action_type) {
                SmartActionDraft::ACTION_CREATE_BUDGET => self::CREATE_BUDGET_PAYLOAD_KEYS,
                SmartActionDraft::ACTION_UPDATE_BUDGET => self::UPDATE_BUDGET_PAYLOAD_KEYS,
                SmartActionDraft::ACTION_CREATE_WALLET_GOAL => self::CREATE_WALLET_GOAL_PAYLOAD_KEYS,
                SmartActionDraft::ACTION_UPDATE_WALLET_GOAL => self::UPDATE_WALLET_GOAL_PAYLOAD_KEYS,
                default => self::TRANSACTION_PAYLOAD_KEYS,
            };

            foreach ($allowedKeys as $key) {
                if (array_key_exists($key, $changes)) {
                    $merged[$key] = $changes[$key];
                }
            }

            $payload = match ($locked->action_type) {
                SmartActionDraft::ACTION_CREATE_BUDGET => $this->budgetValidator->validateCreate($merged, $locked->user),
                SmartActionDraft::ACTION_UPDATE_BUDGET => $this->budgetValidator->validateUpdate($merged, $locked->user),
                SmartActionDraft::ACTION_CREATE_WALLET_GOAL => $this->goalValidator->validateCreate($merged, $locked->user),
                SmartActionDraft::ACTION_UPDATE_WALLET_GOAL => $this->goalValidator->validateUpdate($merged, $locked->user),
                default => $this->validator->validate($merged, $locked->user),
            };

            $locked->forceFill(['payload' => $payload])->save();

            return $locked->refresh();
        });
    }

    /**
     * Konfirmasi draft secara atomik.
     *
     * Baris draft dikunci agar dua permintaan bersamaan tidak dapat membuat
     * dua mutasi. Status diperiksa ulang setelah kunci diperoleh, sehingga
     * permintaan kedua hanya menerima konflik tanpa mutasi finansial.
     *
     * @throws SmartActionDraftException
     * @throws ValidationException
     */
    public function confirm(SmartActionDraft $draft): Transaction|Budget|WalletGoal
    {
        return $this->runLocked($draft, function (SmartActionDraft $locked): Transaction|Budget|WalletGoal {
            $rawPayload = is_array($locked->payload) ? $locked->payload : [];

            if ($locked->action_type === SmartActionDraft::ACTION_CREATE_BUDGET) {
                $payload = $this->budgetValidator->validateCreate($rawPayload, $locked->user);
                $budget = $this->budgets->create($locked->user, $payload);

                $locked->forceFill([
                    'status' => SmartActionDraft::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                    'budget_id' => $budget->id,
                ])->save();

                return $budget;
            }

            if ($locked->action_type === SmartActionDraft::ACTION_UPDATE_BUDGET) {
                $payload = $this->budgetValidator->validateUpdate($rawPayload, $locked->user);
                /** @var Budget $targetBudget */
                $targetBudget = $locked->user->budgets()->findOrFail($payload['budget_id']);
                $budget = $this->budgets->update($targetBudget, ['limit_amount' => $payload['limit_amount']]);

                $locked->forceFill([
                    'status' => SmartActionDraft::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                    'budget_id' => $budget->id,
                ])->save();

                return $budget;
            }

            if ($locked->action_type === SmartActionDraft::ACTION_CREATE_WALLET_GOAL) {
                if (isset($rawPayload['wallet_id'])) {
                    $locked->user->wallets()->lockForUpdate()->find($rawPayload['wallet_id']);
                }

                $payload = $this->goalValidator->validateCreate($rawPayload, $locked->user);
                /** @var Wallet $wallet */
                $wallet = $locked->user->wallets()->findOrFail($payload['wallet_id']);
                $goal = $this->walletGoals->create($locked->user, $wallet, $payload);

                $locked->forceFill([
                    'status' => SmartActionDraft::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                    'wallet_goal_id' => $goal->id,
                ])->save();

                return $goal;
            }

            if ($locked->action_type === SmartActionDraft::ACTION_UPDATE_WALLET_GOAL) {
                if (isset($rawPayload['wallet_goal_id'])) {
                    $locked->user->walletGoals()->lockForUpdate()->find($rawPayload['wallet_goal_id']);
                }

                $payload = $this->goalValidator->validateUpdate($rawPayload, $locked->user);
                /** @var WalletGoal $targetGoal */
                $targetGoal = $locked->user->walletGoals()->findOrFail($payload['wallet_goal_id']);
                $goal = $this->walletGoals->update($targetGoal, $payload);

                $locked->forceFill([
                    'status' => SmartActionDraft::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                    'wallet_goal_id' => $goal->id,
                ])->save();

                return $goal;
            }

            $payload = $this->validator->validate($rawPayload, $locked->user);
            $transaction = $this->transactions->create($locked->user, $payload);

            $locked->forceFill([
                'status' => SmartActionDraft::STATUS_CONFIRMED,
                'confirmed_at' => now(),
                'transaction_id' => $transaction->id,
            ])->save();

            return $transaction;
        });
    }

    /**
     * @throws SmartActionDraftException
     */
    public function cancel(SmartActionDraft $draft): SmartActionDraft
    {
        return $this->runLocked($draft, function (SmartActionDraft $locked): SmartActionDraft {
            $locked->forceFill([
                'status' => SmartActionDraft::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Transisi malas ke status expired. Dipanggil saat draft dibaca atau
     * sebelum operasi status, sehingga draft kedaluwarsa tidak pernah dapat
     * dikonfirmasi.
     */
    public function expireIfNeeded(SmartActionDraft $draft): SmartActionDraft
    {
        if (! $draft->hasExpired()) {
            return $draft;
        }

        SmartActionDraft::query()
            ->whereKey($draft->getKey())
            ->where('status', SmartActionDraft::STATUS_PENDING)
            ->update([
                'status' => SmartActionDraft::STATUS_EXPIRED,
                'updated_at' => now(),
            ]);

        return $draft->refresh();
    }

    /**
     * Ringkasan aman untuk hasil tool dan metadata pesan asisten. ID internal
     * database tidak dikirim ke model.
     *
     * @return array<string, mixed>
     */
    public function toToolResult(SmartActionDraft $draft): array
    {
        $message = match ($draft->action_type) {
            SmartActionDraft::ACTION_CREATE_BUDGET => 'Draft anggaran dibuat dan belum mengubah data keuangan. Minta pengguna memeriksa lalu mengonfirmasi melalui aplikasi.',
            SmartActionDraft::ACTION_UPDATE_BUDGET => 'Draft perubahan anggaran dibuat dan belum mengubah data keuangan. Minta pengguna memeriksa lalu mengonfirmasi melalui aplikasi.',
            SmartActionDraft::ACTION_CREATE_WALLET_GOAL => 'Draft goal tabungan dibuat dan belum mengubah data keuangan. Minta pengguna memeriksa lalu mengonfirmasi melalui aplikasi.',
            SmartActionDraft::ACTION_UPDATE_WALLET_GOAL => 'Draft perubahan goal tabungan dibuat dan belum mengubah data keuangan. Minta pengguna memeriksa lalu mengonfirmasi melalui aplikasi.',
            default => 'Draft transaksi dibuat dan belum mengubah data keuangan. Minta pengguna memeriksa lalu mengonfirmasi melalui aplikasi.',
        };

        return [
            'draft' => [
                'id' => $draft->public_id,
                'action_type' => $draft->action_type,
                'status' => $draft->status,
                'expires_at' => $draft->expires_at?->toIso8601String(),
                'payload' => $this->displayPayload($draft),
            ],
            'requires_user_confirmation' => true,
            'message' => $message,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function displayPayload(SmartActionDraft $draft): array
    {
        $payload = is_array($draft->payload) ? $draft->payload : [];

        if ($draft->action_type === SmartActionDraft::ACTION_CREATE_BUDGET) {
            $category = isset($payload['category_id'])
                ? $draft->user->categories()->find($payload['category_id'])
                : null;

            $wallet = isset($payload['wallet_id'])
                ? $draft->user->wallets()->find($payload['wallet_id'])
                : null;

            return [
                'category' => $category?->name,
                'wallet' => $wallet?->name,
                'year' => isset($payload['year']) ? (int) $payload['year'] : null,
                'month' => isset($payload['month']) ? (int) $payload['month'] : null,
                'limit_amount' => isset($payload['limit_amount']) ? (int) $payload['limit_amount'] : null,
            ];
        }

        if ($draft->action_type === SmartActionDraft::ACTION_UPDATE_BUDGET) {
            $budget = $draft->user->budgets()
                ->with(['category:id,name', 'wallet:id,name'])
                ->find($payload['budget_id'] ?? $draft->budget_id);

            return [
                'budget_id' => $budget?->id ?? (isset($payload['budget_id']) ? (int) $payload['budget_id'] : null),
                'category' => $budget?->category?->name,
                'wallet' => $budget?->wallet?->name,
                'year' => $budget?->year,
                'month' => $budget?->month,
                'current_limit_amount' => $budget?->limit_amount,
                'limit_amount' => isset($payload['limit_amount']) ? (int) $payload['limit_amount'] : null,
            ];
        }

        if ($draft->action_type === SmartActionDraft::ACTION_CREATE_WALLET_GOAL) {
            $wallet = isset($payload['wallet_id'])
                ? $draft->user->wallets()->find($payload['wallet_id'])
                : null;

            return [
                'wallet' => $wallet?->name,
                'name' => isset($payload['name']) ? (string) $payload['name'] : null,
                'target_amount' => isset($payload['target_amount']) ? (int) $payload['target_amount'] : null,
                'deadline' => isset($payload['deadline']) ? (string) $payload['deadline'] : null,
            ];
        }

        if ($draft->action_type === SmartActionDraft::ACTION_UPDATE_WALLET_GOAL) {
            $goal = $draft->user->walletGoals()
                ->with('wallet:id,name')
                ->find($payload['wallet_goal_id'] ?? $draft->wallet_goal_id);

            $result = [
                'wallet' => $goal?->wallet?->name,
                'current_name' => $goal?->name,
                'current_target_amount' => $goal?->target_amount,
                'current_deadline' => $goal?->deadline?->toDateString(),
            ];

            if (array_key_exists('name', $payload)) {
                $result['name'] = (string) $payload['name'];
            }
            if (array_key_exists('target_amount', $payload)) {
                $result['target_amount'] = (int) $payload['target_amount'];
            }
            if (array_key_exists('deadline', $payload)) {
                $result['deadline'] = $payload['deadline'] !== null ? (string) $payload['deadline'] : null;
            }

            return $result;
        }

        $category = isset($payload['category_id'])
            ? $draft->user->categories()->find($payload['category_id'])
            : null;

        $wallet = isset($payload['wallet_id'])
            ? $draft->user->wallets()->find($payload['wallet_id'])
            : null;

        return [
            'type' => isset($payload['type']) ? (string) $payload['type'] : null,
            'amount' => isset($payload['amount']) ? (int) $payload['amount'] : null,
            'transaction_date' => isset($payload['transaction_date']) ? (string) $payload['transaction_date'] : null,
            'category' => $category?->name,
            'wallet' => $wallet?->name,
            'notes' => isset($payload['notes']) ? (string) $payload['notes'] : null,
        ];
    }

    /**
     * Jalankan operasi yang membutuhkan status pending di dalam kunci baris.
     *
     * @template T
     *
     * @param  callable(SmartActionDraft): T  $callback
     * @return T
     *
     * @throws SmartActionDraftException
     */
    private function runLocked(SmartActionDraft $draft, callable $callback): mixed
    {
        $this->expireIfNeeded($draft);

        try {
            return DB::transaction(function () use ($draft, $callback): mixed {
                /** @var SmartActionDraft $locked */
                $locked = SmartActionDraft::query()
                    ->whereKey($draft->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->hasExpired()) {
                    throw new SmartActionDraftException('Draft sudah kedaluwarsa. Silakan buat draft baru.');
                }

                if (! $locked->isPending()) {
                    throw new SmartActionDraftException($this->notPendingMessage($locked->status));
                }

                return $callback($locked);
            });
        } catch (SmartActionDraftException $exception) {
            // Transaksi database sudah di-rollback; simpan transisi expired
            // secara terpisah agar status draft tetap konsisten.
            $this->expireIfNeeded($draft);

            throw $exception;
        }
    }

    private function notPendingMessage(string $status): string
    {
        return match ($status) {
            SmartActionDraft::STATUS_CONFIRMED => 'Draft ini sudah dikonfirmasi.',
            SmartActionDraft::STATUS_CANCELLED => 'Draft ini sudah dibatalkan.',
            SmartActionDraft::STATUS_EXPIRED => 'Draft sudah kedaluwarsa. Silakan buat draft baru.',
            default => 'Draft tidak dapat diproses.',
        };
    }

    /**
     * @throws FinancialToolException
     */
    private function resolveCategory(User $user, string $name, string $type): Category
    {
        $needle = mb_strtolower(trim($name));

        $active = $user->categories()
            ->where('is_active', true)
            ->where('type', $type)
            ->orderBy('name')
            ->get();

        $matches = $active
            ->filter(fn (Category $category) => mb_strtolower(trim($category->name)) === $needle)
            ->values();

        if ($matches->isEmpty()) {
            $available = $active->take(20)->pluck('name')->all();
            $hint = $available === []
                ? 'Belum ada kategori aktif dengan jenis yang sesuai.'
                : 'Kategori aktif yang tersedia: '.implode(', ', $available).'.';

            throw new FinancialToolException('Kategori tidak ditemukan.', [
                'category' => [
                    'Kategori "'.trim($name).'" tidak ditemukan, tidak aktif, atau jenisnya tidak sesuai. '.$hint.' Tanyakan kepada pengguna.',
                ],
            ]);
        }

        if ($matches->count() > 1) {
            throw new FinancialToolException('Kategori ambigu.', [
                'category' => [
                    'Ada lebih dari satu kategori bernama "'.trim($name).'". Minta pengguna memilih kategori yang tepat.',
                ],
            ]);
        }

        /** @var Category $category */
        $category = $matches->first();

        return $category;
    }

    /**
     * @throws FinancialToolException
     */
    private function resolveWallet(User $user, string $name): Wallet
    {
        $needle = mb_strtolower(trim($name));

        $active = $user->wallets()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $matches = $active
            ->filter(fn (Wallet $wallet) => mb_strtolower(trim($wallet->name)) === $needle)
            ->values();

        if ($matches->isEmpty()) {
            $available = $active->take(20)->pluck('name')->all();
            $hint = $available === []
                ? 'Belum ada dompet aktif.'
                : 'Dompet aktif yang tersedia: '.implode(', ', $available).'.';

            throw new FinancialToolException('Dompet tidak ditemukan.', [
                'wallet' => [
                    'Dompet "'.trim($name).'" tidak ditemukan atau tidak aktif. '.$hint.' Tanyakan kepada pengguna.',
                ],
            ]);
        }

        if ($matches->count() > 1) {
            throw new FinancialToolException('Dompet ambigu.', [
                'wallet' => [
                    'Ada lebih dari satu dompet bernama "'.trim($name).'". Minta pengguna memilih dompet yang tepat.',
                ],
            ]);
        }

        /** @var Wallet $wallet */
        $wallet = $matches->first();

        return $wallet;
    }

    private function ttlMinutes(): int
    {
        $configured = (int) config('ai.smart_actions.draft_ttl_minutes', self::DEFAULT_TTL_MINUTES);

        return min(self::MAX_TTL_MINUTES, max(1, $configured));
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    private function resolveOptionalBudgetCategoryId(User $user, array $input): mixed
    {
        if (isset($input['category']) && is_string($input['category']) && trim($input['category']) !== '') {
            return $this->resolveCategory($user, $input['category'], 'expense')->id;
        }

        return $input['category_id'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    private function resolveOptionalBudgetWalletId(User $user, array $input): mixed
    {
        if (isset($input['wallet']) && is_string($input['wallet']) && trim($input['wallet']) !== '') {
            return $this->resolveWallet($user, $input['wallet'])->id;
        }

        return $input['wallet_id'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    private function resolveTargetBudget(User $user, array $input): Budget
    {
        if (array_key_exists('budget_id', $input) && $input['budget_id'] !== null) {
            if (! is_int($input['budget_id']) && ! ctype_digit((string) $input['budget_id'])) {
                throw new FinancialToolException('Anggaran tidak valid.', [
                    'budget_id' => ['ID anggaran tidak valid.'],
                ]);
            }

            $budget = $user->budgets()->find((int) $input['budget_id']);

            if ($budget === null) {
                throw new FinancialToolException('Anggaran tidak ditemukan.', [
                    'budget_id' => ['Anggaran tidak ditemukan atau bukan milik pengguna.'],
                ]);
            }

            return $budget;
        }

        if (! array_key_exists('year', $input) || ! array_key_exists('month', $input)) {
            throw new FinancialToolException('Periode anggaran wajib diisi.', [
                'month' => ['Sebutkan bulan dan tahun anggaran yang ingin diubah.'],
            ]);
        }

        $categoryId = $this->resolveOptionalBudgetCategoryId($user, $input);
        $walletId = $this->resolveOptionalBudgetWalletId($user, $input);

        if ($categoryId === null && $walletId === null) {
            throw new FinancialToolException('Cakupan anggaran belum jelas.', [
                'category' => ['Sebutkan kategori atau dompet anggaran yang ingin diubah.'],
            ]);
        }

        $budget = $user->budgets()
            ->where('year', (int) $input['year'])
            ->where('month', (int) $input['month'])
            ->when($categoryId === null, fn ($query) => $query->whereNull('category_id'), fn ($query) => $query->where('category_id', $categoryId))
            ->when($walletId === null, fn ($query) => $query->whereNull('wallet_id'), fn ($query) => $query->where('wallet_id', $walletId))
            ->first();

        if ($budget === null) {
            throw new FinancialToolException('Anggaran tidak ditemukan.', [
                'budget' => ['Anggaran untuk kombinasi kategori, dompet, dan periode tersebut tidak ditemukan.'],
            ]);
        }

        return $budget;
    }
}
