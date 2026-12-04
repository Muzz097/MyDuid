<?php

namespace App\Policies;

use App\Models\AiConversation;
use App\Models\User;

class AiConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, AiConversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, AiConversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }

    public function delete(User $user, AiConversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }

    public function pin(User $user, AiConversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }

    public function createMessage(User $user, AiConversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }
}
