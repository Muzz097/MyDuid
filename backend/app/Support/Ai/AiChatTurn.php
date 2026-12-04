<?php

namespace App\Support\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;

/**
 * Hasil satu putaran percakapan: pesan pengguna dan jawaban asisten.
 */
final readonly class AiChatTurn
{
    public function __construct(
        public AiMessage $userMessage,
        public AiMessage $assistantMessage,
        public AiConversation $conversation,
    ) {}
}
