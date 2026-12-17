<?php

namespace App\Services;

use App\Contracts\AiProvider;
use App\Contracts\AiToolCallingProvider;
use App\Exceptions\AiChatException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Support\Ai\AiChatResult;
use App\Support\Ai\AiChatTurn;
use App\Support\Ai\CompositeToolExecutor;
use App\Support\Ai\FinancialTools\FinancialToolRegistry;
use App\Support\Ai\Insights\StructuredInsightBuilder;
use App\Support\Ai\SmartActions\SmartActionToolRegistry;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiConversationOrchestrator
{
    /**
     * Plafon keamanan function calling per giliran percakapan. Nilai dari
     * konfigurasi tidak pernah boleh melebihi batas ini.
     */
    private const MAX_TOOL_ROUNDS = 3;

    private const MAX_TOOL_CALLS = 5;

    public function __construct(
        private readonly AiProvider $provider,
        private readonly AiConversationService $conversations,
        private readonly AiSystemPrompt $systemPrompt,
        private readonly FinancialToolRegistry $financialTools,
        private readonly SmartActionToolRegistry $smartActionTools,
        private readonly StructuredInsightBuilder $insights,
        private readonly AiDiagnostics $diagnostics,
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
        $this->diagnostics->ensureChatTurn();
        $this->diagnostics->setPhase('provider_configuration');

        // Gagal lebih awal sebelum menyimpan apa pun bila konfigurasi belum siap.
        $this->provider->assertConfigured();

        $this->diagnostics->setPhase('persisting_user_message');
        $userMessage = $this->conversations->appendUserMessage($conversation, $content, $clientMessageId);

        // Retry dengan idempotency key yang sama tidak memanggil provider lagi.
        if ($clientMessageId !== null) {
            $existingReply = $this->conversations->findAssistantReply($userMessage);
            if ($existingReply !== null) {
                return new AiChatTurn($userMessage, $existingReply, $conversation->refresh());
            }
        }

        $shouldGenerateTitle = $conversation->messages()
            ->where('role', AiMessage::ROLE_ASSISTANT)
            ->doesntExist();

        $this->diagnostics->setPhase('loading_conversation_context');
        $maxContextMessages = max(1, min((int) config('ai.max_context_messages', 20), 100));
        $messages = $this->conversations->contextMessages($conversation, $maxContextMessages);

        try {
            $this->diagnostics->setPhase('provider');
            $result = $this->reply($conversation, $messages);
        } catch (AiChatException $exception) {
            // Beri tahu klien bahwa pesan pengguna sudah tersimpan.
            throw $exception->withUserMessage($userMessage);
        }

        $this->diagnostics->setPhase('persisting_assistant_message');
        $assistantMessage = $this->appendAssistantMessage($conversation, $userMessage, $result);

        if ($shouldGenerateTitle) {
            $this->generateContextTitle($conversation, $content, $result->content);
        }

        return new AiChatTurn($userMessage, $assistantMessage, $conversation->refresh());
    }

    /**
     * Minta jawaban ke provider. Provider yang mendukung tool calling
     * menerima daftar tool dari registry beserta executor untuk pengguna
     * pemilik percakapan; provider lain tetap memakai reply() teks biasa.
     *
     * @param  list<array{role: string, content: string}>  $messages
     *
     * @throws AiChatException
     */
    private function reply(AiConversation $conversation, array $messages): AiChatResult
    {
        $systemPrompt = $this->systemPrompt->text();

        if (! $this->provider instanceof AiToolCallingProvider) {
            return $this->provider->reply($systemPrompt, $messages);
        }

        // Identitas pengguna berasal dari percakapan milik pengguna terautentikasi
        // (sudah dipastikan oleh controller dan policy), bukan dari argumen model.
        $user = $conversation->user;
        if ($user === null) {
            Log::error('AI chat conversation owner is missing.', [
                'service' => 'ai_chat',
                'provider' => $this->provider->name(),
                'conversation_id' => $conversation->getKey(),
                'error_category' => 'conversation_owner_missing',
            ]);

            throw new AiChatException('Data percakapan tidak lengkap. Silakan coba lagi.', 500);
        }

        $executor = new CompositeToolExecutor(
            $user,
            $conversation,
            $this->financialTools,
            $this->smartActionTools,
        );

        $result = $this->provider->replyWithTools(
            $systemPrompt,
            $messages,
            $this->toolDefinitions(),
            $executor,
            $this->toolCallMaxRounds(),
            $this->toolCallMaxCalls(),
        );

        // Insight dibangun hanya dari hasil financial tool yang benar-benar
        // dieksekusi backend; teks model disimpan terpisah sebagai interpretation.
        // Draft Smart Action dicatat dari hasil yang benar-benar dibuat backend.
        return $result
            ->withInsight($this->insights->build($executor->executedTools(), $result->content))
            ->withSmartActions($executor->createdDrafts());
    }

    /**
     * Financial read-only tools dipertahankan apa adanya; tool Smart Action
     * ditambahkan setelahnya dengan skema sempit.
     *
     * @return list<array{name: string, description: string, parameters: array<string, mixed>}>
     */
    private function toolDefinitions(): array
    {
        return array_merge(
            $this->financialTools->definitions(),
            $this->smartActionTools->definitions(),
        );
    }

    private function toolCallMaxRounds(): int
    {
        $configured = (int) config('ai.tool_calling.max_rounds', self::MAX_TOOL_ROUNDS);

        return min(self::MAX_TOOL_ROUNDS, max(1, $configured));
    }

    private function toolCallMaxCalls(): int
    {
        $configured = (int) config('ai.tool_calling.max_calls', self::MAX_TOOL_CALLS);

        return min(self::MAX_TOOL_CALLS, max(1, $configured));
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

    private function generateContextTitle(
        AiConversation $conversation,
        string $userContent,
        string $assistantContent,
    ): void {
        $prompt = 'Buat satu judul percakapan singkat dalam Bahasa Indonesia (3 sampai 6 kata, maksimal 55 karakter) yang merangkum inti topik berikut. Jangan gunakan tanda kutip, titik di akhir, atau kata generik seperti "Percakapan" atau "Tanya Jawab". Balas hanya dengan judulnya saja.';

        try {
            $titleResult = $this->provider->reply($prompt, [
                [
                    'role' => 'user',
                    'content' => "Pesan pengguna:\n{$userContent}\n\nRingkasan jawaban asisten:\n".mb_substr($assistantContent, 0, 300),
                ],
            ]);

            $cleaned = trim(str_replace(['"', "'", "\n", "\r"], '', $titleResult->content));
            $cleaned = rtrim($cleaned, '.!?');

            if ($cleaned !== '' && mb_strlen($cleaned) <= 120) {
                $conversation->forceFill([
                    'title' => mb_substr($cleaned, 0, 60),
                ])->save();
            }
        } catch (Throwable) {
            // Biarkan judul fallback dari pesan pertama tetap dipakai jika AI gagal.
        }
    }
}
