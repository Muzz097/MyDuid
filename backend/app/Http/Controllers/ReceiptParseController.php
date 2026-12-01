<?php

namespace App\Http\Controllers;

use App\Exceptions\ReceiptParseException;
use App\Http\Requests\ParseReceiptRequest;
use App\Services\ReceiptTransactionDraftService;
use Illuminate\Http\JsonResponse;

class ReceiptParseController extends Controller
{
    public function __construct(private ReceiptTransactionDraftService $draftService) {}

    public function store(ParseReceiptRequest $request): JsonResponse
    {
        try {
            $result = $this->draftService->parse(
                $request->user(),
                $request->file('image'),
            );
        } catch (ReceiptParseException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        }

        return response()->json([
            'message' => 'Draft dari struk berhasil diproses.',
            'data' => $result,
        ]);
    }
}
