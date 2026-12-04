<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['title', 'pinned_at'])]
class AiConversation extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pinned_at' => 'datetime',
        ];
    }

    /**
     * Pemilik percakapan.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Seluruh pesan dalam percakapan ini.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id');
    }

    /**
     * Pesan terbaru untuk ringkasan daftar percakapan.
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(AiMessage::class, 'conversation_id')->latestOfMany();
    }

    /**
     * Apakah percakapan disematkan.
     */
    public function isPinned(): bool
    {
        return $this->pinned_at !== null;
    }
}
