<?php

namespace App\Http\Controllers;

use App\Exceptions\AiChatException;
use App\Http\Requests\StoreAiChatRequest;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Services\AiConversationOrchestrator;
use App\Services\AiDiagnostics;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class AiChatController extends Controller
{
    public function __construct(
        private readonly AiConversationOrchestrator $orchestrator,
        private readonly AiDiagnostics $diagnostics,
    ) {}

    /**
     * POST /ai/conversations/{conversation}/chat
     * Kirim pesan pengguna ke provider AI dan simpan jawaban asisten.
     */
    public function store(StoreAiChatRequest $request, string $conversation): JsonResponse
    {
        $correlationId = $this->diagnostics->beginChatTurn();
        $statusCode = 500;
        try {
            $this->diagnostics->setPhase('conversation_lookup');
            try {
                $model = $request->user()->aiConversations()->findOrFail($conversation);
            } catch (ModelNotFoundException $exception) {
                $statusCode = 404;

                throw $exception;
            }

            $this->diagnostics->setPhase('conversation_authorization');
            try {
                $this->authorize('createMessage', $model);
            } catch (AuthorizationException $exception) {
                $statusCode = 403;

                throw $exception;
            }

            try {
                $turn = $this->orchestrator->chat(
                    $model,
                    $request->validated('content'),
                    $request->validated('client_message_id'),
                );
            } catch (AiChatException $exception) {
                $statusCode = $exception->statusCode();
                $payload = ['message' => $exception->getMessage()];

                if ($exception->userMessage() !== null) {
                    $payload['data'] = [
                        'user_message' => (new AiMessageResource($exception->userMessage()))->resolve($request),
                    ];
                }

                return response()->json($payload, $statusCode)
                    ->header('X-Correlation-ID', $correlationId);
            }

            $conversation = $turn->conversation->load('latestMessage')->loadCount('messages');
            $this->diagnostics->setPhase('response_serialization');
            $statusCode = 200;

            return response()->json([
                'data' => [
                    'conversation' => (new AiConversationResource($conversation))->resolve($request),
                    'user_message' => (new AiMessageResource($turn->userMessage))->resolve($request),
                    'assistant_message' => (new AiMessageResource($turn->assistantMessage))->resolve($request),
                ],
            ])->header('X-Correlation-ID', $correlationId);
        } finally {
            $this->diagnostics->finishChatTurn($statusCode);
        }
    }
}
