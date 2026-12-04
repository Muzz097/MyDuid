<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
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
     */
    public function appendUserMessage(AiConversation $conversation, string $content): AiMessage
    {
        return DB::transaction(function () use ($conversation, $content) {
            /** @var AiConversation $locked */
            $locked = AiConversation::query()
                ->whereKey($conversation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $isFirstUserMessage = ! $locked->messages()
                ->where('role', AiMessage::ROLE_USER)
                ->exists();

            /** @var AiMessage $message */
            $message = $locked->messages()->create([
                'role' => AiMessage::ROLE_USER,
                'content' => $content,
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
