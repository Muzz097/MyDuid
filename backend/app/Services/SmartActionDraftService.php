<?php

namespace App\Services;

use App\Exceptions\FinancialToolException;
use App\Exceptions\SmartActionDraftException;
use App\Models\AiConversation;
use App\Models\Category;
use App\Models\SmartActionDraft;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\SmartActions\TransactionDraftPayloadValidator;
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

    private const PAYLOAD_KEYS = [
        'type',
        'amount',
        'transaction_date',
        'category_id',
        'wallet_id',
        'notes',
    ];

    public function __construct(
        private readonly TransactionService $transactions,
        private readonly TransactionDraftPayloadValidator $validator,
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

            foreach (self::PAYLOAD_KEYS as $key) {
                if (array_key_exists($key, $changes)) {
                    $merged[$key] = $changes[$key];
                }
            }

            $payload = $this->validator->validate($merged, $locked->user);

            $locked->forceFill(['payload' => $payload])->save();

            return $locked->refresh();
        });
    }

    /**
     * Konfirmasi draft secara atomik.
     *
     * Baris draft dikunci agar dua permintaan bersamaan tidak dapat membuat
     * dua transaksi. Status diperiksa ulang setelah kunci diperoleh, sehingga
     * permintaan kedua hanya menerima konflik tanpa mutasi finansial.
     *
     * @throws SmartActionDraftException
     * @throws ValidationException
     */
    public function confirm(SmartActionDraft $draft): Transaction
    {
        return $this->runLocked($draft, function (SmartActionDraft $locked): Transaction {
            $payload = $this->validator->validate(
                is_array($locked->payload) ? $locked->payload : [],
                $locked->user,
            );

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
        return [
            'draft' => [
                'id' => $draft->public_id,
                'action_type' => $draft->action_type,
                'status' => $draft->status,
                'expires_at' => $draft->expires_at?->toIso8601String(),
                'payload' => $this->displayPayload($draft),
            ],
            'requires_user_confirmation' => true,
            'message' => 'Draft transaksi dibuat dan belum mengubah data keuangan. Minta pengguna memeriksa lalu mengonfirmasi melalui aplikasi.',
        ];
    }

    /**
     * @return array{type: string|null, amount: int|null, transaction_date: string|null, category: string|null, wallet: string|null, notes: string|null}
     */
    public function displayPayload(SmartActionDraft $draft): array
    {
        $payload = is_array($draft->payload) ? $draft->payload : [];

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
}
