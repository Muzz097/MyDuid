<?php

use App\Http\Controllers\AiChatController;
use App\Http\Controllers\AiConversationController;
use App\Http\Controllers\AiConversationMessageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\ReceiptParseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SmartActionDraftController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\VoiceTransactionParseController;
use App\Http\Controllers\VoiceTranscriptionController;
use App\Http\Controllers\WalletCardImageController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WalletGoalController;
use App\Http\Controllers\WrappedController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::post('/register', RegisterController::class);
    Route::post('/login', LoginController::class)->middleware('throttle:login');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', LogoutController::class);
    Route::get('/user', fn (Request $r) => new UserResource($r->user()));
    Route::get('/ai/smart-actions/{draft}', [SmartActionDraftController::class, 'show']);
    Route::patch('/ai/smart-actions/{draft}', [SmartActionDraftController::class, 'update']);
    Route::post('/ai/smart-actions/{draft}/confirm', [SmartActionDraftController::class, 'confirm']);
    Route::post('/ai/smart-actions/{draft}/cancel', [SmartActionDraftController::class, 'cancel']);
    Route::post('/ai/conversations/{conversation}/pin', [AiConversationController::class, 'pin']);
    Route::post('/ai/conversations/{conversation}/chat', [AiChatController::class, 'store'])
        ->middleware('throttle:ai-chat');
    Route::post('/ai/conversations/{conversation}/messages', [AiConversationMessageController::class, 'store']);
    Route::post('/ai/conversations/bulk-delete', [AiConversationController::class, 'bulkDestroy']);
    Route::apiResource('ai/conversations', AiConversationController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy'])
        ->parameters(['conversations' => 'conversation']);
    Route::patch('/wallets/{wallet}/archive', [WalletController::class, 'archive']);
    Route::get('/wallets/{wallet}/activity', [WalletController::class, 'activity']);
    Route::get('/wallets/{wallet}/goal', [WalletGoalController::class, 'show']);
    Route::post('/wallets/{wallet}/goal', [WalletGoalController::class, 'store']);
    Route::put('/wallets/{wallet}/goal', [WalletGoalController::class, 'update']);
    Route::delete('/wallets/{wallet}/goal', [WalletGoalController::class, 'destroy']);
    Route::post('/wallets/{wallet}/card-image', [WalletCardImageController::class, 'store']);
    Route::get('/wallets/{wallet}/card-image', [WalletCardImageController::class, 'show']);
    Route::delete('/wallets/{wallet}/card-image', [WalletCardImageController::class, 'destroy']);
    Route::patch('/categories/{category}/archive', [CategoryController::class, 'archive']);
    Route::apiResource('wallets', WalletController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('budgets', BudgetController::class);
    Route::post('/transactions/{transaction}/restore', [TransactionController::class, 'restore']);
    Route::apiResource('transactions', TransactionController::class);
    Route::post('/transfers/{transfer}/restore', [TransferController::class, 'restore']);
    Route::apiResource('transfers', TransferController::class)->only(['index', 'store', 'show', 'destroy']);
    Route::get('/dashboard', DashboardController::class);
    Route::get('/insights', InsightController::class);
    Route::get('/reports/summary', [ReportController::class, 'summary']);
    Route::get('/reports/cashflow', [ReportController::class, 'cashflow']);
    Route::get('/reports/categories', [ReportController::class, 'categories']);
    Route::get('/reports/trends', [ReportController::class, 'trends']);
    Route::get('/reports/wallets', [ReportController::class, 'wallets']);
    Route::get('/reports/comparison', [ReportController::class, 'comparison']);
    Route::get('/reports/story', [ReportController::class, 'story']);
    Route::get('/reports/wrapped/months', [WrappedController::class, 'months']);
    Route::get('/reports/wrapped', [WrappedController::class, 'show']);
    Route::post('/smart-input/voice/transcribe', [VoiceTranscriptionController::class, 'store'])
        ->middleware('throttle:voice-transcription');
    Route::post('/smart-input/voice/parse', [VoiceTransactionParseController::class, 'store'])
        ->middleware('throttle:voice-parse');
    Route::post('/smart-input/receipt/parse', [ReceiptParseController::class, 'store'])
        ->middleware('throttle:receipt-parse');
});
