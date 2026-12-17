<?php

namespace App\Support\Ai\SmartActions;

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\User;

/**
 * Kontrak provider-agnostic untuk tool Smart Action.
 *
 * Tool hanya boleh menyiapkan draft untuk pengguna dan percakapan yang
 * diberikan backend terpercaya. Tool tidak pernah menerima user_id dari
 * argumen model dan tidak boleh melakukan mutasi finansial.
 */
interface SmartActionTool
{
    public function name(): string;

    public function description(): string;

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * @return array<string, string>
     */
    public function messages(): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws FinancialToolException
     */
    public function validate(array $input): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(User $user, AiConversation $conversation, array $input): array;
}
