<?php

namespace App\Contracts;

use App\Exceptions\AiChatException;
use App\Support\Ai\AiChatResult;

/**
 * Kontrak provider yang mampu menjalankan tool calling provider-agnostic.
 *
 * Provider menerima daftar definisi tool dari backend dan mengeksekusinya
 * melalui AiToolExecutor. Provider tidak pernah mengetahui identitas
 * pengguna; identitas selalu dibawa oleh executor yang dibuat backend.
 */
interface AiToolCallingProvider extends AiProvider
{
    /**
     * Minta jawaban akhir sambil mengizinkan provider memanggil tool yang
     * sudah didefinisikan backend melalui $executor.
     *
     * Provider harus berhenti memanggil tool setelah $maxRounds putaran atau
     * $maxCalls pemanggilan, lalu meminta model menyusun jawaban final dari
     * hasil yang sudah tersedia.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  list<array{name: string, description: string, parameters: array<string, mixed>}>  $toolDefinitions
     *
     * @throws AiChatException
     */
    public function replyWithTools(
        string $systemPrompt,
        array $messages,
        array $toolDefinitions,
        AiToolExecutor $executor,
        int $maxRounds,
        int $maxCalls,
    ): AiChatResult;
}
