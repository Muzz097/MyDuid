<?php

namespace App\Services;

use App\Contracts\AiProvider;
use App\Exceptions\AiChatException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Support\Ai\AiChatResult;
use App\Support\Ai\AiChatTurn;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiConversationOrchestrator
{
    public function __construct(
        private readonly AiProvider $provider,
        private readonly AiConversationService $conversations,
        private readonly AiSystemPrompt $systemPrompt,
    ) {}

    /**
     * Jalankan satu putaran percakapan: simpan pesan pengguna, minta jawaban
     * ke provider, lalu simpan jawaban asisten. Pesan pengguna tidak dihapus
     * bila provider gagal.
     *
     * @throws AiChatException
     */
    public function chat(AiConversation $conversation, string $content, ?string $clientMessageId = null): AiChatTurn
    {
        // Gagal lebih awal sebelum menyimpan apa pun bila konfigurasi belum siap.
        $this->provider->assertConfigured();

        $userMessage = $this->conversations->appendUserMessage($conversation, $content, $clientMessageId);

        // Retry dengan idempotency key yang sama tidak memanggil provider lagi.
        if ($clientMessageId !== null) {
            $existingReply = $this->conversations->findAssistantReply($userMessage);
            if ($existingReply !== null) {
                return new AiChatTurn($userMessage, $existingReply, $conversation->refresh());
            }
        }

        $maxContextMessages = max(1, min((int) config('ai.max_context_messages', 20), 100));
        $messages = $this->conversations->contextMessages($conversation, $maxContextMessages);

        try {
            $result = $this->provider->reply($this->systemPrompt->text(), $messages);
        } catch (AiChatException $exception) {
            // Beri tahu klien bahwa pesan pengguna sudah tersimpan.
            throw $exception->withUserMessage($userMessage);
        }

        $assistantMessage = $this->appendAssistantMessage($conversation, $userMessage, $result);

        return new AiChatTurn($userMessage, $assistantMessage, $conversation->refresh());
    }

    /**
     * @throws AiChatException
     */
    private function appendAssistantMessage(
        AiConversation $conversation,
        AiMessage $userMessage,
        AiChatResult $result,
    ): AiMessage {
        try {
            return $this->conversations->appendAssistantMessage($conversation, $userMessage, $result);
        } catch (Throwable $exception) {
            Log::error('AI assistant message could not be saved.', [
                'service' => 'ai_chat',
                'conversation_id' => $conversation->getKey(),
                'user_message_id' => $userMessage->getKey(),
                'exception' => $exception::class,
                'error_category' => 'assistant_persistence_failed',
            ]);

            throw new AiChatException(
                'Jawaban i-AI gagal disimpan. Silakan coba lagi.',
                500,
                $userMessage,
                $exception,
            );
        }
    }
}
