<?php

namespace App\Contracts;

use App\Exceptions\AiChatException;
use App\Support\Ai\AiChatResult;

interface AiProvider
{
    /**
     * Pastikan provider dan konfigurasi dasarnya siap sebelum pesan disimpan.
     *
     * @throws AiChatException
     */
    public function assertConfigured(): void;

    /**
     * Minta jawaban akhir dari provider untuk konteks percakapan yang diberikan.
     *
     * @param  list<array{role: string, content: string}>  $messages
     *
     * @throws AiChatException
     */
    public function reply(string $systemPrompt, array $messages): AiChatResult;

    public function name(): string;
}
