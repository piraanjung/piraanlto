<?php

namespace App\Console\Commands;

use App\Models\Sender;
use App\Services\LotterySlipProcessor;
use Illuminate\Console\Command;

class ProcessLotterySlips extends Command
{
    protected $signature = 'lottery:process
        {--file= : ประมวลผลเฉพาะ path ไฟล์ในโฟลเดอร์ Before (เช่น slip.jpg หรือ เจ๊แดง/slip.jpg)}
        {--sender= : บังคับระบุชื่อหรือ ID ลูกค้าสำหรับใช้โน้ตลายมือและรูปตัวอย่าง Few-shot}
        {--recover : คืนไฟล์ที่ค้างอยู่ในโฟลเดอร์ Middle กลับไปยัง Before ก่อนประมวลผล}';

    protected $description = 'อ่านโพยหวยด้วย Pipeline 4 ขั้นตอน (Before -> Middle -> Complete/Failed) พร้อมรองรับโฟลเดอร์ย่อยตามลูกค้า';

    public function handle(LotterySlipProcessor $processor): int
    {
        $processor->ensureDirectoriesExist();

        if ($this->option('recover')) {
            $recovered = $processor->recoverStuckMiddleFiles(0);
            $this->info("คืนไฟล์ที่ค้างจาก Middle กลับไปยัง Before จำนวน {$recovered} ไฟล์");
        }

        $specificFile = $this->option('file');
        $senderOption = $this->option('sender');

        $senderIdOverride = null;
        if ($senderOption !== null && $senderOption !== '') {
            $sender = is_numeric($senderOption)
                ? Sender::find((int) $senderOption)
                : Sender::findByFolder((string) $senderOption);

            if ($sender === null) {
                $this->error("ไม่พบโปรไฟล์ลูกค้าที่ระบุ: {$senderOption}");
                return self::FAILURE;
            }
            $senderIdOverride = $sender->id;
        }

        if ($specificFile !== null && $specificFile !== '') {
            $files = [['relative_path' => (string) $specificFile, 'sender' => null]];
        } else {
            $files = $processor->listPendingFiles();
        }

        if (empty($files)) {
            $this->info('ไม่พบไฟล์รูปภาพ (.jpg, .jpeg, .png) ที่รอประมวลผลใน storage/app/public/lottery/Before');
            return self::SUCCESS;
        }

        $this->info('กำลังเริ่มประมวลผลโพยหวยจำนวน ' . count($files) . ' ไฟล์ (Before -> Middle -> Complete/Failed)...');

        $rows = [];
        $hasError = false;

        foreach ($files as $file) {
            $relPath = $file['relative_path'];
            $senderLabel = $file['sender']?->name ?? ($senderIdOverride ? "ID:{$senderIdOverride}" : 'ทั่วไป');
            $this->line(" -> กำลังจองและอ่านไฟล์: {$relPath} [ลูกค้า: {$senderLabel}]");

            try {
                $result = $processor->processFile($relPath, $senderIdOverride);
                $doc = $result['document'];

                if ($result['error'] !== null) {
                    $hasError = true;
                    $rows[] = [$doc->id, $relPath, $doc->sender?->name ?? '-', 'FAILED', 0, 0, '0', $result['error']];
                    $this->error("    ผิดพลาด (ย้ายไป Failed แล้ว): {$result['error']}");
                    continue;
                }

                $refCount = (int) ($doc->raw_ai_json['_reference_count'] ?? 0);
                $note = empty($result['warnings'])
                    ? 'สำเร็จ (ย้ายไป Complete แล้ว)' . ($refCount > 0 ? " • เทียบ {$refCount} ตัวอย่าง" : '')
                    : implode('; ', $result['warnings']);

                $rows[] = [
                    $doc->id,
                    $relPath,
                    $doc->sender?->name ?? '-',
                    $doc->status,
                    $result['raw_count'],
                    $result['expanded_count'],
                    number_format($result['total_amount']),
                    $note,
                ];
                $this->info("    สำเร็จ: อ่านได้ {$result['raw_count']} รายการ -> แตกเป็น {$result['expanded_count']} เลข (รวม " . number_format($result['total_amount']) . ' บาท)');
            } catch (\Throwable $e) {
                $hasError = true;
                $rows[] = ['-', $relPath, '-', 'ERROR', 0, 0, '0', $e->getMessage()];
                $this->error("    ผิดพลาด: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->table(
            ['Doc ID', 'ไฟล์ต้นฉบับ', 'ลูกค้า', 'สถานะ', 'AI อ่านได้', 'หลังแตกเลข', 'ยอดรวม (บาท)', 'หมายเหตุ'],
            $rows
        );

        return $hasError ? self::FAILURE : self::SUCCESS;
    }
}
