<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Sender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LotterySlipProcessor
{
    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png'];

    public function __construct(
        private GeminiLotteryOcrService $ocrService,
        private LotteryNumberExpander $expander,
    ) {}

    public function beforeDirectory(): string
    {
        return storage_path('app/public/lottery/Before');
    }

    public function middleDirectory(): string
    {
        return storage_path('app/public/lottery/Middle');
    }

    public function completeDirectory(): string
    {
        return storage_path('app/public/lottery/Complete');
    }

    public function failedDirectory(): string
    {
        return storage_path('app/public/lottery/Failed');
    }

    public function ensureDirectoriesExist(): void
    {
        File::ensureDirectoryExists($this->beforeDirectory());
        File::ensureDirectoryExists($this->middleDirectory());
        File::ensureDirectoryExists($this->completeDirectory());
        File::ensureDirectoryExists($this->failedDirectory());
    }

    /**
     * List supported image files waiting in Before/ and 1-level subfolders Before/{sender}/.
     *
     * @return array<int, array{name: string, relative_path: string, sender_folder: ?string, sender: ?Sender, source_type: string, path: string, size: int, modified_at: int, extension: string}>
     */
    public function listPendingFiles(): array
    {
        $this->ensureDirectoriesExist();

        $senders = Sender::all();
        $senderLookup = [];
        foreach ($senders as $sender) {
            $senderLookup[$sender->effective_folder] = $sender;
            $senderLookup[$sender->name] = $sender;
        }

        $files = [];
        $beforeDir = $this->beforeDirectory();

        foreach (File::files($beforeDir) as $file) {
            $extension = strtolower($file->getExtension());
            if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                continue;
            }

            $files[] = [
                'name' => $file->getFilename(),
                'relative_path' => $file->getFilename(),
                'sender_folder' => null,
                'sender' => null,
                'source_type' => $this->inferSourceType($file->getFilename()),
                'path' => $file->getPathname(),
                'size' => $file->getSize(),
                'modified_at' => $file->getMTime(),
                'extension' => $extension,
            ];
        }

        foreach (File::directories($beforeDir) as $subDir) {
            $folderName = basename($subDir);
            if ($folderName === '' || str_starts_with($folderName, '.')) {
                continue;
            }

            $matchedSender = $senderLookup[$folderName] ?? null;

            foreach (File::files($subDir) as $file) {
                $extension = strtolower($file->getExtension());
                if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                    continue;
                }

                $files[] = [
                    'name' => $file->getFilename(),
                    'relative_path' => $folderName . '/' . $file->getFilename(),
                    'sender_folder' => $folderName,
                    'sender' => $matchedSender,
                    'source_type' => $this->inferSourceType($file->getFilename()),
                    'path' => $file->getPathname(),
                    'size' => $file->getSize(),
                    'modified_at' => $file->getMTime(),
                    'extension' => $extension,
                ];
            }
        }

        usort($files, static fn (array $a, array $b): int => $a['modified_at'] <=> $b['modified_at']);

        return $files;
    }

    /**
     * List files currently inside Middle/ (in-progress or stuck claims).
     *
     * @return array<int, array{name: string, path: string, size: int, modified_at: int, age_minutes: int}>
     */
    public function listMiddleFiles(): array
    {
        return $this->listFlatBucket($this->middleDirectory());
    }

    /**
     * List files currently inside Failed/.
     *
     * @return array<int, array{name: string, path: string, size: int, modified_at: int, age_minutes: int}>
     */
    public function listFailedFiles(): array
    {
        return $this->listFlatBucket($this->failedDirectory());
    }

    /**
     * @return array<int, array{name: string, path: string, size: int, modified_at: int, age_minutes: int}>
     */
    private function listFlatBucket(string $dir): array
    {
        $this->ensureDirectoriesExist();
        $files = [];
        $now = time();

        foreach (File::files($dir) as $file) {
            $extension = strtolower($file->getExtension());
            if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                continue;
            }

            $mtime = $file->getMTime();
            $files[] = [
                'name' => $file->getFilename(),
                'path' => $file->getPathname(),
                'size' => $file->getSize(),
                'modified_at' => $mtime,
                'age_minutes' => (int) max(0, floor(($now - $mtime) / 60)),
            ];
        }

        usort($files, static fn (array $a, array $b): int => $b['modified_at'] <=> $a['modified_at']);

        return $files;
    }

    /**
     * Resolve a safe filename inside Middle/ or Failed/.
     */
    public function resolveBucketFilePath(string $bucket, string $filename): ?string
    {
        $dir = match ($bucket) {
            'middle' => $this->middleDirectory(),
            'failed' => $this->failedDirectory(),
            'complete' => $this->completeDirectory(),
            default => null,
        };
        if ($dir === null) {
            return null;
        }

        $safeName = basename($filename);
        if ($safeName !== $filename || $safeName === '' || str_contains($safeName, '..')) {
            return null;
        }

        $extension = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return null;
        }

        $baseReal = realpath($dir);
        $candidateReal = realpath($dir . DIRECTORY_SEPARATOR . $safeName);
        if ($baseReal === false || $candidateReal === false || !is_file($candidateReal)) {
            return null;
        }

        if (!str_starts_with($candidateReal, $baseReal . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidateReal;
    }

    /**
     * Validate and resolve a safe relative path (either "file.jpg" or "folder/file.jpg") inside Before/.
     */
    public function resolvePendingFilePath(string $relativePath): ?string
    {
        $normalized = str_replace('\\', '/', trim($relativePath));
        if ($normalized === '' || str_starts_with($normalized, '/') || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
            return null;
        }

        $segments = explode('/', $normalized);
        if (count($segments) > 2) {
            return null;
        }

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return null;
            }
        }

        $fileName = end($segments);
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return null;
        }

        $baseReal = realpath($this->beforeDirectory());
        $candidateReal = realpath($this->beforeDirectory() . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments));

        if ($baseReal === false || $candidateReal === false || !is_file($candidateReal)) {
            return null;
        }

        if (!str_starts_with($candidateReal, $baseReal . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidateReal;
    }

    /**
     * Extract sender subfolder name from a relative path, or null if at root of Before/.
     */
    public function extractSenderFolder(string $relativePath): ?string
    {
        $normalized = str_replace('\\', '/', trim($relativePath));
        $segments = explode('/', $normalized);

        return count($segments) === 2 ? $segments[0] : null;
    }

    public function inferSourceType(string $filename): string
    {
        return match (true) {
            str_starts_with($filename, 'lg_') => 'line_group',
            str_starts_with($filename, 'lp_') => 'line_personal',
            str_starts_with($filename, 'up_') => 'upload',
            default => 'folder',
        };
    }

    /**
     * Return a file from Middle/ or Failed/ back to Before/ so it can be retried.
     */
    public function moveBackToBefore(string $bucket, string $filename): string
    {
        $sourcePath = $this->resolveBucketFilePath($bucket, $filename);
        if ($sourcePath === null) {
            throw new RuntimeException("ไม่พบไฟล์ในโฟลเดอร์ {$bucket}: {$filename}");
        }

        $targetDir = $this->beforeDirectory();
        // If a previous Document exists for this filename and has a sender, restore into that sender's subfolder.
        $existingDoc = Document::query()->with('sender')->where('file_name', $filename)->latest('id')->first();
        $relPrefix = '';
        if ($existingDoc?->sender !== null) {
            $targetDir .= DIRECTORY_SEPARATOR . $existingDoc->sender->effective_folder;
            $relPrefix = $existingDoc->sender->effective_folder . '/';
            File::ensureDirectoryExists($targetDir);
        }

        $targetPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
        if (is_file($targetPath)) {
            $ext = pathinfo($filename, PATHINFO_EXTENSION);
            $base = pathinfo($filename, PATHINFO_FILENAME);
            $filename = $base . '_retry_' . Str::lower(Str::random(4)) . '.' . $ext;
            $targetPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
        }

        if (!@rename($sourcePath, $targetPath)) {
            throw new RuntimeException("ไม่สามารถย้ายไฟล์กลับไปยัง Before ได้: {$filename}");
        }

        return $relPrefix . $filename;
    }

    /**
     * Recover stuck files from Middle/ back to Before/.
     *
     * @return int Number of recovered files.
     */
    public function recoverStuckMiddleFiles(int $olderThanMinutes = 0): int
    {
        $recovered = 0;
        foreach ($this->listMiddleFiles() as $file) {
            if ($file['age_minutes'] >= $olderThanMinutes) {
                $this->moveBackToBefore('middle', $file['name']);
                $recovered++;
            }
        }

        return $recovered;
    }

    /**
     * Process a single image using atomic 4-stage pipeline: Before -> Middle -> Complete (or Failed).
     *
     * @return array{document: Document, raw_count: int, expanded_count: int, total_amount: int, warnings: array<int, string>, error: ?string}
     */
    public function processFile(string $relativePath, ?int $senderIdOverride = null): array
    {
        $this->ensureDirectoriesExist();

        $sourcePath = $this->resolvePendingFilePath($relativePath);
        if ($sourcePath === null) {
            throw new RuntimeException("ไม่พบไฟล์รูปภาพที่รองรับในโฟลเดอร์ Before: {$relativePath}");
        }

        $normalizedRel = str_replace('\\', '/', trim($relativePath));
        $originalName = basename($sourcePath);
        $senderFolder = $this->extractSenderFolder($normalizedRel);
        $sourceType = $this->inferSourceType($originalName);

        $sender = null;
        if ($senderIdOverride !== null) {
            $sender = Sender::find($senderIdOverride);
        } elseif ($senderFolder !== null) {
            $sender = Sender::findByFolder($senderFolder);
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $prefix = match ($sourceType) {
            'line_group' => 'lg_',
            'line_personal' => 'lp_',
            'upload' => 'up_',
            default => '',
        };
        $baseSlug = Str::slug(preg_replace('/^(?:lg|lp|up)_/', '', pathinfo($originalName, PATHINFO_FILENAME)) ?: '') ?: 'slip';
        $targetFileName = $prefix . now()->format('Ymd_His') . '_' . Str::limit($baseSlug, 36, '') . '_' . Str::lower(Str::random(6)) . '.' . $extension;

        $middlePath = $this->middleDirectory() . DIRECTORY_SEPARATOR . $targetFileName;
        $completePath = $this->completeDirectory() . DIRECTORY_SEPARATOR . $targetFileName;
        $failedPath = $this->failedDirectory() . DIRECTORY_SEPARATOR . $targetFileName;

        // Stage 1 -> 2: Atomic claim (Before -> Middle) prevents duplicate OCR by concurrent workers.
        if (!@rename($sourcePath, $middlePath)) {
            throw new RuntimeException("ไม่สามารถจองไฟล์ไปที่ Middle ได้ (อาจมีโปรเซสอื่นกำลังอ่านอยู่): {$relativePath}");
        }

        try {
            $ocrResult = $this->ocrService->readSlipImage($middlePath, $sender);
            $expanded = $this->expander->expandMany($ocrResult['items']);
            $entries = $expanded['entries'];
            $warnings = $expanded['warnings'];

            $rawPayload = $ocrResult['raw_json'];
            if (!empty($warnings)) {
                $rawPayload['_warnings'] = $warnings;
            }
            $rawPayload['_model'] = $ocrResult['model'];
            $rawPayload['_reference_count'] = $ocrResult['reference_count'];
            $rawPayload['_source_type'] = $sourceType;
            if ($sender !== null) {
                $rawPayload['_sender_name'] = $sender->name;
            }

            $storedOriginalName = $senderFolder !== null ? $normalizedRel : $originalName;

            $document = DB::transaction(function () use ($sender, $targetFileName, $storedOriginalName, $sourceType, $rawPayload, $entries, $middlePath, $completePath): Document {
                $document = Document::create([
                    'sender_id' => $sender?->id,
                    'file_name' => $targetFileName,
                    'original_name' => $storedOriginalName,
                    'source_type' => $sourceType,
                    'raw_ai_json' => $rawPayload,
                    'status' => Document::STATUS_PENDING_REVIEW,
                    'processed_at' => now(),
                ]);

                if (!empty($entries)) {
                    $document->entries()->createMany($entries);
                }

                // Stage 2 -> 3: Move from Middle -> Complete on success.
                if (!@rename($middlePath, $completePath)) {
                    throw new RuntimeException("ไม่สามารถย้ายไฟล์จาก Middle ไปยัง Complete ได้: {$targetFileName}");
                }

                return $document;
            });

            $totalAmount = array_sum(array_column($entries, 'amount'));

            return [
                'document' => $document,
                'raw_count' => count($ocrResult['items']),
                'expanded_count' => count($entries),
                'total_amount' => (int) $totalAmount,
                'warnings' => $warnings,
                'error' => null,
            ];
        } catch (Throwable $e) {
            // Stage 2 -> Failed: Isolate failed slip so it does not keep looping & billing API calls.
            if (is_file($middlePath) && !is_file($completePath)) {
                @rename($middlePath, $failedPath);
            }

            $errorDoc = Document::create([
                'sender_id' => $sender?->id,
                'file_name' => $targetFileName,
                'original_name' => $senderFolder !== null ? $normalizedRel : $originalName,
                'source_type' => $sourceType,
                'raw_ai_json' => [
                    'error' => $e->getMessage(),
                    'failed_at' => now()->toIso8601String(),
                    'pipeline_stage' => is_file($failedPath) ? 'Failed' : 'Middle',
                ],
                'status' => Document::STATUS_ERROR,
                'processed_at' => now(),
            ]);

            return [
                'document' => $errorDoc,
                'raw_count' => 0,
                'expanded_count' => 0,
                'total_amount' => 0,
                'warnings' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Process all pending files currently waiting inside Before/ and its 1-level sender subfolders.
     *
     * @return array<int, array{document: Document, raw_count: int, expanded_count: int, total_amount: int, warnings: array<int, string>, error: ?string}>
     */
    public function processAll(?int $senderIdOverride = null): array
    {
        $pending = $this->listPendingFiles();
        $results = [];

        foreach ($pending as $file) {
            $results[] = $this->processFile($file['relative_path'], $senderIdOverride);
        }

        return $results;
    }
}
