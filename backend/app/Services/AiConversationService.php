<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Support\Ai\AiChatResult;
use Illuminate\Support\Facades\DB;

class AiConversationService
{
    public const DEFAULT_TITLE = 'Percakapan baru';

    /**
     * Batas judul otomatis agar tidak menyalin pesan panjang secara utuh.
     */
    private const GENERATED_TITLE_LENGTH = 60;

    /**
     * Buat percakapan baru beserta pesan pertama (opsional) secara atomik.
     *
     * @param  array{title?: string|null, message?: string|null}  $data
     */
    public function create(User $user, array $data): AiConversation
    {
        $message = trim((string) ($data['message'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            $title = $message !== ''
                ? $this->titleFromMessage($message)
                : self::DEFAULT_TITLE;
        }

        return DB::transaction(function () use ($user, $title, $message) {
            /** @var AiConversation $conversation */
            $conversation = $user->aiConversations()->create([
                'title' => $title,
            ]);

            if ($message !== '') {
                $conversation->messages()->create([
                    'role' => AiMessage::ROLE_USER,
                    'content' => $message,
                ]);
            }

            return $conversation;
        });
    }

    /**
     * Simpan pesan pengguna. Judul default diisi dari pesan pertama
     * agar daftar percakapan tetap mudah dikenali.
     *
     * Bila client_message_id diberikan dan pesan dengan kunci yang sama sudah
     * ada, pesan lama dipakai kembali agar retry tidak membuat duplikat.
     */
    public function appendUserMessage(
        AiConversation $conversation,
        string $content,
        ?string $clientMessageId = null,
    ): AiMessage {
        $clientMessageId = $clientMessageId === null ? null : trim($clientMessageId);
        $clientMessageId = $clientMessageId === '' ? null : $clientMessageId;

        return DB::transaction(function () use ($conversation, $content, $clientMessageId) {
            /** @var AiConversation $locked */
            $locked = AiConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($clientMessageId !== null) {
                /** @var AiMessage|null $existing */
                $existing = $locked->messages()
                    ->where('role', AiMessage::ROLE_USER)
                    ->where('metadata->client_message_id', $clientMessageId)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $isFirstUserMessage = ! $locked->messages()
                ->where('role', AiMessage::ROLE_USER)
                ->exists();

            /** @var AiMessage $message */
            $message = $locked->messages()->create([
                'role' => AiMessage::ROLE_USER,
                'content' => $content,
                'metadata' => $clientMessageId === null
                    ? null
                    : ['client_message_id' => $clientMessageId],
            ]);

            if ($isFirstUserMessage && $locked->title === self::DEFAULT_TITLE) {
                $locked->title = $this->titleFromMessage($content);
            }

            // Menjaga urutan daftar percakapan berdasarkan aktivitas terakhir.
            $locked->save();

            return $message->refresh();
        });
    }

    /**
     * Cari jawaban asisten yang sudah tersimpan untuk pesan pengguna tertentu.
     */
    public function findAssistantReply(AiMessage $userMessage): ?AiMessage
    {
        /** @var AiMessage|null $reply */
        $reply = AiMessage::query()
            ->where('conversation_id', $userMessage->conversation_id)
            ->where('role', AiMessage::ROLE_ASSISTANT)
            ->where('metadata->reply_to_message_id', $userMessage->getKey())
            ->first();

        return $reply;
    }

    /**
     * Ambil sejumlah pesan terakhir yang relevan dalam urutan kronologis.
     * Hanya role user dan assistant yang dikirim sebagai konteks.
     *
     * @return list<array{role: string, content: string}>
     */
    public function contextMessages(AiConversation $conversation, int $limit): array
    {
        return $conversation->messages()
            ->whereIn('role', [AiMessage::ROLE_USER, AiMessage::ROLE_ASSISTANT])
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get(['role', 'content'])
            ->reverse()
            ->values()
            ->map(fn (AiMessage $message) => [
                'role' => $message->role,
                'content' => $message->content,
            ])
            ->all();
    }

    /**
     * Simpan jawaban asisten beserta metadata teknis yang aman.
     */
    public function appendAssistantMessage(
        AiConversation $conversation,
        AiMessage $userMessage,
        AiChatResult $result,
    ): AiMessage {
        return DB::transaction(function () use ($conversation, $userMessage, $result) {
            /** @var AiConversation $locked */
            $locked = AiConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Lindungi dari dua penyimpanan jawaban untuk pesan pengguna yang sama.
            /** @var AiMessage|null $existing */
            $existing = $locked->messages()
                ->where('role', AiMessage::ROLE_ASSISTANT)
                ->where('metadata->reply_to_message_id', $userMessage->getKey())
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $metadata = [
                'provider' => $result->provider,
                'model' => $result->model,
                'reply_to_message_id' => $userMessage->getKey(),
            ];

            if ($result->usage !== []) {
                $metadata['usage'] = $result->usage;
            }

            // Insight terstruktur hanya disimpan bila benar-benar ada; respons
            // teks biasa tetap memiliki metadata seperti sebelumnya.
            if ($result->insight !== null) {
                $metadata['insight'] = $result->insight;
            }

            // Draft Smart Action hanya disimpan bila backend benar-benar
            // membuatnya pada giliran ini.
            if ($result->smartActions !== null && $result->smartActions !== []) {
                $metadata['smart_actions'] = $result->smartActions;
            }

            /** @var AiMessage $message */
            $message = $locked->messages()->create([
                'role' => AiMessage::ROLE_ASSISTANT,
                'content' => $result->content,
                'metadata' => $metadata,
            ]);

            // Memperbarui aktivitas terakhir percakapan untuk sidebar.
            $locked->touch();

            return $message->refresh();
        });
    }

    /**
     * Judul sederhana dari pesan pertama tanpa AI, dibatasi panjangnya.
     */
    public function titleFromMessage(string $message): string
    {
        $text = strip_tags($message);
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        $text = trim($text);

        if ($text === '') {
            return self::DEFAULT_TITLE;
        }

        if (mb_strlen($text) > self::GENERATED_TITLE_LENGTH) {
            $text = rtrim(mb_substr($text, 0, self::GENERATED_TITLE_LENGTH - 1)).'…';
        }

        return $text;
    }
}
