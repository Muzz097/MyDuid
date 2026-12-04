<?php

namespace App\Http\Controllers;

use App\Exceptions\AiChatException;
use App\Http\Requests\StoreAiChatRequest;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Services\AiConversationOrchestrator;
use Illuminate\Http\JsonResponse;

class AiChatController extends Controller
{
    public function __construct(private readonly AiConversationOrchestrator $orchestrator) {}

    /**
     * POST /ai/conversations/{conversation}/chat
     * Kirim pesan pengguna ke provider AI dan simpan jawaban asisten.
     */
    public function store(StoreAiChatRequest $request, string $conversation): JsonResponse
    {
        $model = $request->user()->aiConversations()->findOrFail($conversation);
        $this->authorize('createMessage', $model);

        try {
            $turn = $this->orchestrator->chat(
                $model,
                $request->validated('content'),
                $request->validated('client_message_id'),
            );
        } catch (AiChatException $exception) {
            $payload = ['message' => $exception->getMessage()];

            if ($exception->userMessage() !== null) {
                $payload['data'] = [
                    'user_message' => (new AiMessageResource($exception->userMessage()))->resolve($request),
                ];
            }

            return response()->json($payload, $exception->statusCode());
        }

        $conversation = $turn->conversation->load('latestMessage')->loadCount('messages');

        return response()->json([
            'data' => [
                'conversation' => (new AiConversationResource($conversation))->resolve($request),
                'user_message' => (new AiMessageResource($turn->userMessage))->resolve($request),
                'assistant_message' => (new AiMessageResource($turn->assistantMessage))->resolve($request),
            ],
        ]);
    }
}
