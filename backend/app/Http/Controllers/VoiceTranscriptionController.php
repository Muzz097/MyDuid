<?php

namespace App\Http\Controllers;

use App\Exceptions\TranscriptionException;
use App\Http\Requests\TranscribeVoiceRequest;
use App\Services\VoiceTranscriptionService;
use Illuminate\Http\JsonResponse;

class VoiceTranscriptionController extends Controller
{
    public function __construct(private VoiceTranscriptionService $transcriptionService) {}

    /**
     * Transkripsi rekaman suara pengguna tanpa membuat transaksi.
     */
    public function store(TranscribeVoiceRequest $request): JsonResponse
    {
        try {
            $result = $this->transcriptionService->transcribe(
                $request->file('audio'),
                $request->user(),
            );
        } catch (TranscriptionException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        }

        return response()->json([
            'message' => 'Transkripsi berhasil.',
            'data' => [
                'transcript' => $result['text'],
                'language' => $result['language'],
                'duration_seconds' => $result['duration_seconds'],
                'model' => $result['model'],
            ],
        ]);
    }
}
