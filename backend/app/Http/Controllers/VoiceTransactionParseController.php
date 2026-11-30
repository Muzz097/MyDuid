<?php

namespace App\Http\Controllers;

use App\Exceptions\VoiceTransactionParseException;
use App\Http\Requests\ParseVoiceTranscriptRequest;
use App\Services\VoiceTransactionDraftService;
use Illuminate\Http\JsonResponse;

class VoiceTransactionParseController extends Controller
{
    public function __construct(private VoiceTransactionDraftService $draftService) {}

    public function store(ParseVoiceTranscriptRequest $request): JsonResponse
    {
        try {
            $result = $this->draftService->parse(
                $request->user(),
                $request->validated('transcript'),
            );
        } catch (VoiceTransactionParseException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        }

        return response()->json([
            'message' => 'Draft transaksi berhasil diproses.',
            'data' => $result,
        ]);
    }
}
