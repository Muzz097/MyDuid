<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAiMessageRequest;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Services\AiConversationService;

class AiConversationMessageController extends Controller
{
    public function __construct(private readonly AiConversationService $conversations) {}

    /**
     * POST /ai/conversations/{conversation}/messages
     * Simpan pesan pengguna. Role selalu ditetapkan server sebagai "user".
     */
    public function store(StoreAiMessageRequest $request, string $conversation)
    {
        /** @var AiConversation $model */
        $model = $request->user()->aiConversations()->findOrFail($conversation);
        $this->authorize('createMessage', $model);

        $message = $this->conversations->appendUserMessage($model, $request->validated('content'));

        return (new AiMessageResource($message))->response()->setStatusCode(201);
    }
}
