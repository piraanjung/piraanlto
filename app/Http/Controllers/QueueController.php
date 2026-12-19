<?php

namespace App\Http\Controllers;

use App\Models\Sender;
use App\Models\Setting;
use App\Services\LineMessagingService;
use App\Services\LotterySlipProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class QueueController extends Controller
{
    public function index(LotterySlipProcessor $processor, LineMessagingService $lineService): View
    {
        $pendingFiles = $processor->listPendingFiles();
        $middleFiles = $processor->listMiddleFiles();
        $failedFiles = $processor->listFailedFiles();
        $senders = Sender::query()
            ->withCount(['documents as reference_count' => fn ($q) => $q->where('is_reference', true)])
            ->orderBy('name')
            ->get();

        $geminiConfigured = trim((string) config('services.gemini.api_key', '')) !== '';
        $geminiModel = (string) config('services.gemini.model', 'gemini-3.1-flash-lite');

        return view('queue.index', [
            'pendingFiles' => $pendingFiles,
            'middleFiles' => $middleFiles,
            'failedFiles' => $failedFiles,
            'senders' => $senders,
            'geminiConfigured' => $geminiConfigured,
            'geminiModel' => $geminiModel,
            'lineConfigured' => $lineService->isConfigured(),
            'lineAcceptGroup' => Setting::getBool('line_accept_group', (bool) config('services.line.accept_group', true)),
            'lineAcceptPersonal' => Setting::getBool('line_accept_personal', (bool) config('services.line.accept_personal', true)),
            'lineAutoProcess' => Setting::getBool('line_auto_process', (bool) config('services.line.auto_process', false)),
            'webhookUrl' => url('/webhooks/line'),
        ]);
    }

    public function upload(Request $request, LotterySlipProcessor $processor): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'sender_id' => ['nullable', 'integer', 'exists:senders,id'],
            'images' => ['required', 'array', 'min:1'],
            'images.*' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:15360'],
        ], [
            'images.required' => 'กรุณาเลือกไฟล์รูปโพยอย่างน้อย 1 ไฟล์',
            'images.*.mimes' => 'รองรับเฉพาะไฟล์ .jpg, .jpeg และ .png เท่านั้น',
            'images.*.max' => 'ขนาดไฟล์แต่ละรูปต้องไม่เกิน 15 MB',
        ]);

        $processor->ensureDirectoriesExist();
        $sender = isset($validated['sender_id']) ? Sender::find($validated['sender_id']) : null;
        $targetDir = $processor->beforeDirectory();
        $relPrefix = '';

        if ($sender !== null) {
            $targetDir .= DIRECTORY_SEPARATOR . $sender->effective_folder;
            $relPrefix = $sender->effective_folder . '/';
            File::ensureDirectoryExists($targetDir);
        }

        $uploaded = [];
        foreach ($request->file('images', []) as $file) {
            $extension = strtolower($file->getClientOriginalExtension());
            $baseName = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'slip';
            $targetName = 'up_' . now()->format('Ymd_His') . '_' . Str::limit($baseName, 34, '') . '_' . Str::lower(Str::random(4)) . '.' . $extension;

            $file->move($targetDir, $targetName);
            $uploaded[] = $relPrefix . $targetName;
        }

        if ($request->boolean('auto_process')) {
            $processed = [];
            foreach ($uploaded as $relPath) {
                $processed[] = $processor->processFile($relPath, $sender?->id);
            }

            $successCount = count(array_filter($processed, fn (array $r): bool => $r['error'] === null));
            $errorCount = count($processed) - $successCount;
            $message = 'อัปโหลด ' . count($uploaded) . " ไฟล์ และอ่านด้วย AI สำเร็จ {$successCount} โพย"
                . ($sender ? " (ลูกค้า: {$sender->name})" : '')
                . ($errorCount > 0 ? " • ผิดพลาด {$errorCount} โพย (ย้ายไป Failed แล้ว)" : '');

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => $errorCount === 0,
                    'uploaded' => $uploaded,
                    'message' => $message,
                    'results' => array_map(fn (array $r): array => [
                        'document_id' => $r['document']->id,
                        'original_name' => $r['document']->original_name,
                        'raw_count' => $r['raw_count'],
                        'expanded_count' => $r['expanded_count'],
                        'total_amount' => $r['total_amount'],
                        'error' => $r['error'],
                    ], $processed),
                ]);
            }

            return redirect()->route('queue.index')->with($errorCount > 0 ? 'error' : 'success', $message);
        }

        $message = 'อัปโหลดรูปโพยเข้าโฟลเดอร์ Before'
            . ($sender ? "/{$sender->effective_folder}" : '')
            . ' จำนวน ' . count($uploaded) . ' ไฟล์เรียบร้อยแล้ว';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'uploaded' => $uploaded,
                'message' => $message,
            ]);
        }

        return redirect()->route('queue.index')->with('success', $message);
    }

    public function process(Request $request, LotterySlipProcessor $processor): RedirectResponse|JsonResponse
    {
        $specificFile = trim((string) $request->input('file', ''));
        $senderId = $request->filled('sender_id') ? (int) $request->input('sender_id') : null;

        if ($senderId !== null && !Sender::whereKey($senderId)->exists()) {
            $senderId = null;
        }

        if ($specificFile !== '') {
            if ($processor->resolvePendingFilePath($specificFile) === null) {
                $msg = "ไม่พบไฟล์ที่ระบุในโฟลเดอร์ Before: {$specificFile}";
                return $request->expectsJson()
                    ? response()->json(['ok' => false, 'error' => $msg], 404)
                    : back()->with('error', $msg);
            }
            $results = [$processor->processFile($specificFile, $senderId)];
        } else {
            $results = $processor->processAll($senderId);
        }

        if (empty($results)) {
            $msg = 'ไม่มีรูปโพยรอประมวลผลในโฟลเดอร์ Before';
            return $request->expectsJson()
                ? response()->json(['ok' => true, 'message' => $msg, 'results' => []])
                : back()->with('success', $msg);
        }

        $successResults = array_filter($results, fn (array $r): bool => $r['error'] === null);
        $errorResults = array_filter($results, fn (array $r): bool => $r['error'] !== null);
        $expandedTotal = array_sum(array_column($successResults, 'expanded_count'));
        $amountTotal = array_sum(array_column($successResults, 'total_amount'));

        $payload = array_map(fn (array $r): array => [
            'document_id' => $r['document']->id,
            'original_name' => $r['document']->original_name,
            'status' => $r['document']->status,
            'raw_count' => $r['raw_count'],
            'expanded_count' => $r['expanded_count'],
            'total_amount' => $r['total_amount'],
            'warnings' => $r['warnings'],
            'error' => $r['error'],
            'url' => route('documents.show', $r['document']->id),
        ], $results);

        if (count($errorResults) > 0 && count($successResults) === 0) {
            $firstError = reset($errorResults)['error'] ?? 'เกิดข้อผิดพลาดระหว่างอ่านรูปโพย';
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'error' => $firstError, 'results' => $payload], 422)
                : back()->with('error', "ประมวลผลไม่สำเร็จ (ย้ายไป Failed แล้ว): {$firstError}");
        }

        $msg = 'อ่านโพยสำเร็จ ' . count($successResults) . ' ไฟล์ (แตกได้ ' . number_format($expandedTotal) . ' เลข รวม ' . number_format($amountTotal) . ' บาท)';
        if (count($errorResults) > 0) {
            $msg .= ' • ผิดพลาด ' . count($errorResults) . ' ไฟล์ (ย้ายไป Failed แล้ว)';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'results' => $payload,
            ]);
        }

        return back()->with(count($errorResults) > 0 ? 'warning' : 'success', $msg);
    }

    public function retry(Request $request, LotterySlipProcessor $processor): RedirectResponse
    {
        $validated = $request->validate([
            'bucket' => ['required', 'in:middle,failed'],
            'file' => ['required', 'string'],
        ]);

        try {
            $restored = $processor->moveBackToBefore($validated['bucket'], $validated['file']);
            return back()->with('success', "ย้ายไฟล์กลับไปยัง Before/{$restored} เรียบร้อย พร้อมประมวลผลใหม่");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function recoverMiddle(LotterySlipProcessor $processor): RedirectResponse
    {
        $count = $processor->recoverStuckMiddleFiles(0);

        return back()->with('success', "คืนไฟล์ที่ค้างในโฟลเดอร์ Middle กลับไปยัง Before จำนวน {$count} ไฟล์แล้ว");
    }

    public function preview(string $filename, LotterySlipProcessor $processor): BinaryFileResponse
    {
        $path = $processor->resolvePendingFilePath(rawurldecode($filename));
        abort_if($path === null, 404);

        return response()->file($path);
    }

    public function previewBucket(string $bucket, string $filename, LotterySlipProcessor $processor): BinaryFileResponse
    {
        $path = $processor->resolveBucketFilePath($bucket, basename(rawurldecode($filename)));
        abort_if($path === null, 404);

        return response()->file($path);
    }

    public function destroy(string $filename, LotterySlipProcessor $processor): RedirectResponse
    {
        $decoded = rawurldecode($filename);
        $path = $processor->resolvePendingFilePath($decoded);
        abort_if($path === null, 404);

        File::delete($path);

        return back()->with('success', "ลบไฟล์ \"{$decoded}\" ออกจากโฟลเดอร์ Before แล้ว");
    }

    public function destroyBucket(string $bucket, string $filename, LotterySlipProcessor $processor): RedirectResponse
    {
        $safe = basename(rawurldecode($filename));
        $path = $processor->resolveBucketFilePath($bucket, $safe);
        abort_if($path === null, 404);

        File::delete($path);

        return back()->with('success', "ลบไฟล์ \"{$safe}\" ออกจากโฟลเดอร์ " . ucfirst($bucket) . ' แล้ว');
    }
}
