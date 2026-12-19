<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LineWebhookController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\RiskController;
use App\Http\Controllers\SenderController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// LINE Messaging API Webhook (supports Group / Room + Personal 1-on-1 chat, signature-verified, no CSRF)
Route::post('/webhooks/line', [LineWebhookController::class, 'handle'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.line');

// Dashboard & Aggregated Summary
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/export/summary.csv', [DashboardController::class, 'exportCsv'])->name('summary.export');
Route::get('/api/trace/{betType}/{number}', [DashboardController::class, 'traceNumber'])->name('summary.trace');

// Hold vs Forward Risk Management (กักยอด / ตัดส่งเจ้ามือใหญ่)
Route::prefix('risk')->name('risk.')->group(function (): void {
    Route::get('/', [RiskController::class, 'index'])->name('index');
    Route::post('/rules', [RiskController::class, 'saveRules'])->name('rules');
    Route::get('/export.csv', [RiskController::class, 'exportCsv'])->name('export');
});

// LINE Reception Settings (Group / Personal / Auto-Process toggles)
Route::post('/settings/line', [LineWebhookController::class, 'updateSettings'])->name('settings.line');

// Customer Handwriting Profiles (One-time pattern notes + Few-shot references + LINE User ID)
Route::prefix('senders')->name('senders.')->group(function (): void {
    Route::get('/', [SenderController::class, 'index'])->name('index');
    Route::post('/', [SenderController::class, 'store'])->name('store');
    Route::put('/{sender}', [SenderController::class, 'update'])->name('update');
    Route::delete('/{sender}', [SenderController::class, 'destroy'])->name('destroy');
});

// Incoming Pipeline Queue: Before -> Middle -> Complete / Failed
Route::prefix('queue')->name('queue.')->group(function (): void {
    Route::get('/', [QueueController::class, 'index'])->name('index');
    Route::post('/upload', [QueueController::class, 'upload'])->name('upload');
    Route::post('/process', [QueueController::class, 'process'])->name('process');
    Route::post('/retry', [QueueController::class, 'retry'])->name('retry');
    Route::post('/recover-middle', [QueueController::class, 'recoverMiddle'])->name('recover');
    Route::get('/bucket/{bucket}/{filename}', [QueueController::class, 'previewBucket'])
        ->where('bucket', 'middle|failed')
        ->where('filename', '[^/]+')
        ->name('bucket.preview');
    Route::delete('/bucket/{bucket}/{filename}', [QueueController::class, 'destroyBucket'])
        ->where('bucket', 'middle|failed')
        ->where('filename', '[^/]+')
        ->name('bucket.destroy');
    Route::get('/preview/{filename}', [QueueController::class, 'preview'])
        ->where('filename', '.+')
        ->name('preview');
    Route::delete('/{filename}', [QueueController::class, 'destroy'])
        ->where('filename', '.+')
        ->name('destroy');
});

// Processed Documents & Side-by-Side Verification
Route::prefix('documents')->name('documents.')->group(function (): void {
    Route::get('/', [DocumentController::class, 'index'])->name('index');
    Route::get('/{document}', [DocumentController::class, 'show'])->name('show');
    Route::patch('/{document}/status', [DocumentController::class, 'updateStatus'])->name('status');
    Route::patch('/{document}/sender', [DocumentController::class, 'updateSender'])->name('sender');
    Route::patch('/{document}/reference', [DocumentController::class, 'updateReference'])->name('reference');
    Route::delete('/{document}', [DocumentController::class, 'destroy'])->name('destroy');
    Route::post('/{document}/entries', [DocumentController::class, 'storeEntry'])->name('entries.store');
});

// Lottery Entry Inline Edit / Delete
Route::put('/entries/{entry}', [DocumentController::class, 'updateEntry'])->name('entries.update');
Route::delete('/entries/{entry}', [DocumentController::class, 'destroyEntry'])->name('entries.destroy');
