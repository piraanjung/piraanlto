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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class LineWebhookController extends Controller
{
    public function handle(
        Request $request,
        LineMessagingService $lineService,
        LotterySlipProcessor $processor,
    ): JsonResponse {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Line-Signature');

        if (!$lineService->verifySignature($rawBody, $signature)) {
            return response()->json(['ok' => false, 'error' => 'Invalid LINE signature'], 401);
        }

        $acceptGroup = Setting::getBool('line_accept_group', (bool) config('services.line.accept_group', true));
        $acceptPersonal = Setting::getBool('line_accept_personal', (bool) config('services.line.accept_personal', true));
        $autoProcess = Setting::getBool('line_auto_process', (bool) config('services.line.auto_process', false));

        $payload = json_decode($rawBody, true);
        $events = is_array($payload['events'] ?? null) ? $payload['events'] : [];

        $saved = [];
        $skipped = [];

        foreach ($events as $event) {
            if (($event['type'] ?? '') !== 'message' || ($event['message']['type'] ?? '') !== 'image') {
                continue;
            }

            $source = $event['source'] ?? [];
            $sourceTypeRaw = (string) ($source['type'] ?? '');
            $isGroup = in_array($sourceTypeRaw, ['group', 'room'], true);
            $isPersonal = $sourceTypeRaw === 'user';

            if ($isGroup && !$acceptGroup) {
                $skipped[] = ['reason' => 'group_disabled', 'message_id' => $event['message']['id'] ?? null];
                continue;
            }
            if ($isPersonal && !$acceptPersonal) {
                $skipped[] = ['reason' => 'personal_disabled', 'message_id' => $event['message']['id'] ?? null];
                continue;
            }
            if (!$isGroup && !$isPersonal) {
                continue;
            }

            $messageId = (string) ($event['message']['id'] ?? '');
            $userId = (string) ($source['userId'] ?? '');
            $groupId = isset($source['groupId']) ? (string) $source['groupId'] : null;
            $roomId = isset($source['roomId']) ? (string) $source['roomId'] : null;

            if ($messageId === '') {
                continue;
            }

            try {
                $sender = $this->resolveOrCreateSender($lineService, $userId, $groupId, $roomId);
                $content = $lineService->downloadMessageContent($messageId);

                $prefix = $isGroup ? 'lg_' : 'lp_';
                $targetDir = $processor->beforeDirectory();
                $relPrefix = '';

                if ($sender !== null) {
                    $targetDir .= DIRECTORY_SEPARATOR . $sender->effective_folder;
                    $relPrefix = $sender->effective_folder . '/';
                }
                File::ensureDirectoryExists($targetDir);

                $fileName = $prefix . now()->format('Ymd_His') . '_' . $messageId . '.' . $content['extension'];
                file_put_contents($targetDir . DIRECTORY_SEPARATOR . $fileName, $content['body']);

                $relativePath = $relPrefix . $fileName;
                $saved[] = [
                    'file' => $relativePath,
                    'source' => $isGroup ? 'line_group' : 'line_personal',
                    'sender' => $sender?->name,
                ];

                if ($autoProcess) {
                    $senderId = $sender?->id;
                    // Run after HTTP response so LINE receives 200 OK immediately without timeout.
                    dispatch(static function () use ($relativePath, $senderId): void {
                        try {
                            app(LotterySlipProcessor::class)->processFile($relativePath, $senderId);
                        } catch (Throwable $e) {
                            Log::error('LINE auto-process failed', ['file' => $relativePath, 'error' => $e->getMessage()]);
                        }
                    })->afterResponse();
                }
            } catch (Throwable $e) {
                Log::error('LINE webhook image download failed', [
                    'message_id' => $messageId,
                    'error' => $e->getMessage(),
                ]);
                $skipped[] = ['reason' => 'download_error', 'message_id' => $messageId];
            }
        }

        // Always return 200 OK quickly after valid signature verification so LINE does not spam retries.
        return response()->json([
            'ok' => true,
            'saved_count' => count($saved),
            'skipped_count' => count($skipped),
            'saved' => $saved,
            'skipped' => $skipped,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $acceptGroup = $request->boolean('line_accept_group');
        $acceptPersonal = $request->boolean('line_accept_personal');
        $autoProcess = $request->boolean('line_auto_process');

        Setting::setValue('line_accept_group', $acceptGroup);
        Setting::setValue('line_accept_personal', $acceptPersonal);
        Setting::setValue('line_auto_process', $autoProcess);

        $modes = [];
        if ($acceptGroup) {
            $modes[] = 'LINE กลุ่ม';
        }
        if ($acceptPersonal) {
            $modes[] = 'LINE ส่วนตัว';
        }
        $summary = empty($modes) ? 'ปิดรับรูปจาก LINE ชั่วคราว' : 'เปิดรับจาก: ' . implode(' + ', $modes);

        return back()->with('success', "บันทึกการตั้งค่า LINE เรียบร้อย ({$summary})");
    }

    private function resolveOrCreateSender(
        LineMessagingService $lineService,
        string $userId,
        ?string $groupId,
        ?string $roomId,
    ): ?Sender {
        if ($userId === '') {
            return null;
        }

        $existing = Sender::query()->where('line_user_id', $userId)->first();
        if ($existing !== null) {
            return $existing;
        }

        $profile = $lineService->getProfile($userId, $groupId, $roomId);
        $rawName = trim((string) ($profile['displayName'] ?? ''));
        $baseName = $rawName !== '' ? $rawName : 'LINE-' . substr($userId, -6);

        $uniqueName = $baseName;
        if (Sender::query()->where('name', $uniqueName)->exists()) {
            $uniqueName = $baseName . ' (' . substr($userId, -4) . ')';
        }

        $baseFolder = Sender::sanitizeFolderName($baseName);
        $uniqueFolder = $baseFolder;
        if (Sender::query()->where('folder_name', $uniqueFolder)->exists()) {
            $uniqueFolder = $baseFolder . '-' . Str::lower(substr($userId, -4));
        }

        return Sender::create([
            'name' => $uniqueName,
            'folder_name' => $uniqueFolder,
            'line_user_id' => $userId,
            'pattern_notes' => null,
        ]);
    }
}
