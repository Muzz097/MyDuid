<?php

namespace App\Policies;

use App\Models\SmartActionDraft;
use App\Models\User;

class SmartActionDraftPolicy
{
    public function view(User $user, SmartActionDraft $draft): bool
    {
        return $draft->user_id === $user->id;
    }

    public function update(User $user, SmartActionDraft $draft): bool
    {
        return $draft->user_id === $user->id;
    }

    public function confirm(User $user, SmartActionDraft $draft): bool
    {
        return $draft->user_id === $user->id;
    }

    public function cancel(User $user, SmartActionDraft $draft): bool
    {
        return $draft->user_id === $user->id;
    }
}
