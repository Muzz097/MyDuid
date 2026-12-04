<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class AiConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'pinned' => $this->isPinned(),
            'pinned_at' => $this->pinned_at?->toIso8601String(),
            'preview' => $this->whenLoaded(
                'latestMessage',
                fn () => $this->preview($this->latestMessage?->content),
                null,
            ),
            'message_count' => $this->whenCounted('messages', fn () => (int) $this->messages_count, 0),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Ringkasan singkat dari pesan terakhir, tanpa metadata internal.
     */
    private function preview(?string $content): ?string
    {
        if ($content === null) {
            return null;
        }

        $text = preg_replace('/\s+/u', ' ', trim($content)) ?? '';

        if ($text === '') {
            return null;
        }

        return Str::limit($text, 120, '…');
    }
}
