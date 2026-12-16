<?php

namespace App\Http\Controllers;

use App\Services\ProactiveInsightService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only endpoint for proactive financial insights of the authenticated user.
 *
 * User identity always comes from the authenticated session; no input is read
 * from the request and no financial data is mutated.
 */
class InsightController extends Controller
{
    public function __construct(private readonly ProactiveInsightService $insights) {}

    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->insights->forUser($request->user()),
        ]);
    }
}
