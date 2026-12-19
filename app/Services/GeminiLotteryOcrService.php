<?php

namespace App\Services;

use App\Models\Sender;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiLotteryOcrService
{
    public function __construct(
        private ?string $apiKey = null,
        private ?string $model = null,
        private ?string $endpoint = null,
    ) {
        $this->apiKey ??= (string) config('services.gemini.api_key', '');
        $this->model ??= (string) config('services.gemini.model', 'gemini-3.1-flash-lite');
        $this->endpoint ??= rtrim((string) config('services.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta'), '/');
    }

    /**
     * Read a handwritten Thai lottery slip image using Gemini API and return structured JSON.
     *
     * When $sender is supplied, their saved pattern_notes and up to 3 verified reference slips
     * (image + corrected JSON pairs) are injected automatically as multimodal few-shot examples.
     *
     * @return array{raw_json: array<string, mixed>, items: array<int, array<string, mixed>>, model: string, reference_count: int}
     */
    public function readSlipImage(string $filePath, ?Sender $sender = null): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('ยังไม่ได้ตั้งค่า GEMINI_API_KEY ในไฟล์ .env');
        }

        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("ไม่สามารถอ่านไฟล์รูปภาพได้: {$filePath}");
        }

        $targetInlineData = $this->encodeImageInlineData($filePath);
        $contents = [];
        $referenceCount = 0;

        // Inject multimodal few-shot reference examples from this sender (one-time visual training!).
        if ($sender !== null) {
            foreach ($sender->usableReferences(3) as $refDoc) {
                $refPath = storage_path('app/public/lottery/Complete/' . basename($refDoc->file_name));
                $refPayload = $refDoc->few_shot_payload;
                if (!is_file($refPath) || empty($refPayload['items'])) {
                    continue;
                }

                $referenceCount++;
                $contents[] = [
                    'role' => 'user',
                    'parts' => [
                        [
                            'text' => "ตัวอย่างลายมือจริงที่ {$referenceCount} ของลูกค้า \"{$sender->name}\" (โปรดจดจำลักษณะตัวเลขและรูปแบบการเขียนของคนนี้):",
                        ],
                        [
                            'inlineData' => $this->encodeImageInlineData($refPath),
                        ],
                    ],
                ];
                $contents[] = [
                    'role' => 'model',
                    'parts' => [
                        [
                            'text' => json_encode($refPayload, JSON_UNESCAPED_UNICODE),
                        ],
                    ],
                ];
            }
        }

        $finalPrompt = 'กรุณาอ่านโพยหวยลายมือในรูปภาพนี้ทั้งหมด แล้วส่งออกเป็น JSON ตาม schema ที่กำหนดเท่านั้น โดยห้ามแตกตัวเลขกลับหรือประตูเอง ให้ระบุผ่านฟิลด์ expand_mode และคัดลอกข้อความบรรทัดต้นฉบับไว้ใน raw_text พร้อมประเมิน confidence';
        if ($sender !== null && $referenceCount > 0) {
            $finalPrompt .= "\nหมายเหตุ: รูปภาพนี้เป็นของลูกค้า \"{$sender->name}\" ให้เทียบลักษณะเส้นลายมือ (เช่น 0 กับ 8, 1 กับ 7, 4 กับ 9, 5 กับ 6) กับตัวอย่างลายมือข้างต้นก่อนตัดสินใจ";
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [
                ['text' => $finalPrompt],
                ['inlineData' => $targetInlineData],
            ],
        ];

        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $this->systemPrompt($sender)],
                ],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->responseSchema(),
            ],
        ];

        $url = "{$this->endpoint}/models/{$this->model}:generateContent";

        $response = Http::timeout(90)
            ->connectTimeout(15)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'x-goog-api-key' => $this->apiKey,
            ])
            ->post($url, $payload);

        if ($response->failed()) {
            $body = $response->json();
            $message = is_array($body)
                ? (data_get($body, 'error.message') ?? $response->body())
                : $response->body();

            throw new RuntimeException("Gemini API ตอบกลับผิดพลาด (HTTP {$response->status()}): {$message}");
        }

        $responseData = $response->json();
        $rawText = data_get($responseData, 'candidates.0.content.parts.0.text');

        if (!is_string($rawText) || trim($rawText) === '') {
            $blockReason = data_get($responseData, 'promptFeedback.blockReason')
                ?? data_get($responseData, 'candidates.0.finishReason')
                ?? 'unknown';
            throw new RuntimeException("Gemini API ไม่ได้ส่งข้อความ JSON กลับมา (reason: {$blockReason})");
        }

        $decoded = json_decode($this->stripCodeFences($rawText), true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new RuntimeException('ไม่สามารถแปลงผลลัพธ์จาก Gemini เป็น JSON ได้: ' . json_last_error_msg());
        }

        $items = $decoded['items'] ?? null;
        if (!is_array($items)) {
            throw new RuntimeException('รูปแบบ JSON จาก Gemini ไม่พบคีย์ items ที่เป็น array');
        }

        return [
            'raw_json' => $decoded,
            'items' => array_values($items),
            'model' => $this->model,
            'reference_count' => $referenceCount,
        ];
    }

    /**
     * @return array{mimeType: string, data: string}
     */
    private function encodeImageInlineData(string $filePath): array
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mimeType = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => mime_content_type($filePath) ?: 'image/jpeg',
        };

        $binary = file_get_contents($filePath);
        if ($binary === false || $binary === '') {
            throw new RuntimeException("ไฟล์รูปภาพว่างเปล่าหรือไม่สามารถอ่านข้อมูลได้: {$filePath}");
        }

        return [
            'mimeType' => $mimeType,
            'data' => base64_encode($binary),
        ];
    }

    private function systemPrompt(?Sender $sender = null): string
    {
        $basePrompt = <<<'PROMPT'
คุณคือผู้เชี่ยวชาญการอ่านโพยหวยไทยที่เขียนด้วยลายมือจากรูปภาพ
ให้สกัดทุกรายการตัวเลขและยอดเงินที่ปรากฏในโพยออกมาเป็น JSON ตาม schema อย่างเคร่งครัด

กฎหลัก:
1. ห้ามแตกตัวเลขกลับหรือสลับตำแหน่งเองเด็ดขาด! ให้ส่งเลขต้นฉบับ 1 ชุด พร้อมระบุ expand_mode เท่านั้น
2. คัดลอกข้อความบรรทัดดิบที่เห็นในรูปลงฟิลด์ raw_text ก่อน แล้วค่อยตีความเป็น number, bet_type, amount, expand_mode
3. ประเมินความมั่นใจ (confidence):
   - "high": ลายมือและราคาชัดเจน ไม่กำกวม
   - "medium": อ่านได้แต่มีส่วนคล้ายเลขอื่นหรือเขียนชิดกัน
   - "low": ลายมือหวัด เลอะ จาง ขีดทับ หรือไม่แน่ใจว่าเป็นเลข/ราคาใด

พจนานุกรมแพทเทิร์นโพยหวยไทย:
4. ตัวคั่นราคาคู่ "เลข = ราคาหน้า [ตัวคั่น] ราคาหลัง":
   - ตัวคั่นที่ลูกค้าแต่ละคนใช้แทนกันได้: x, X, ×, *, ·, /, -, หรือเว้นวรรคคู่
   - ตัวอย่าง 2 หลัก: "23 = 20x20", "23=20*20", "23 20/20", "23-20-20"
     -> แยกเป็น 2 รายการ: (23, 2_top, 20) และ (23, 2_bottom, 20)
   - ตัวอย่าง 3 หลัก: "123 = 50*20", "123=50x20", "123 50/20"
     -> แยกเป็น 2 รายการ: (123, 3_top, 50) และ (123, 3_tod, 20)
5. ประเภทการแทง (bet_type):
   - "2_top": 2 ตัวบน (บ, บ., บน, ตัวหน้าของคู่ราคา 2 หลัก)
   - "2_bottom": 2 ตัวล่าง (ล, ล., ล่าง, ตัวหลังของคู่ราคา 2 หลัก)
   - "3_top": 3 ตัวบน / ตรง / เต็ง (ต, ตรง, เต็ง, บ, บน, ตัวหน้าของคู่ราคา 3 หลัก)
   - "3_tod": 3 ตัวโต๊ด (ต, โต๊ด, ตัวหลังของคู่ราคา 3 หลัก)
   - "run_top": วิ่งบน (วิ่งบน, ว.บ., วบ, วิ่ง บ)
   - "run_bottom": วิ่งล่าง (วิ่งล่าง, ว.ล., วล, วิ่ง ล)
6. หลายเลขใช้ราคาเดียวกัน (Group / Bracket / Header):
   - เช่น "12 34 56 = 20*20" -> แตกเป็นทีละเลข (12 บน 20, 12 ล่าง 20, 34 บน 20, 34 ล่าง 20, 56 บน 20, 56 ล่าง 20)
   - หากมีหัวกลุ่ม เช่น "บน 50" แล้วไล่เลขลงมาหลายบรรทัด ให้ใช้ bet_type=2_top/3_top และ amount=50 กับทุกเลขในกลุ่มนั้น
   - หากมีวงเล็บปีกกา "}" คลุมหลายบรรทัดแล้วเขียน "= 50x50" หรือ "บนล่าง 20" ให้ใช้ราคานั้นกับทุกบรรทัดในปีกกา
7. เครื่องหมายซ้ำและตัวเลขไทย:
   - เครื่องหมาย " หรือ 〃 ใต้ราคา หมายถึงใช้ราคา/ประเภทเดียวกับบรรทัดก่อนหน้า
   - แปลงเลขไทย (๐-๙) เป็นเลขอารบิก (0-9) เสมอ
8. โหมดการแตกตัวเลข (expand_mode):
   - "none": เลขตรงตัวไม่กลับ (รวมถึงเลขวิ่งและเลข 3 ตัวโต๊ดปกติ)
   - "reverse": เลข 2 ตัวที่มีสัญลักษณ์กลับ เช่น กลับ, ก, ก., กบ, บลกลับ, ลก, (ก), <=>, ⇄
   - "6_doors": เลข 3 ตัวที่ไม่ซ้ำกันทั้ง 3 หลัก และระบุ 6 ประตู, 6ป, 6กลับ, ก., กลับทุกประตู, 6x
   - "3_doors": เลข 3 ตัวที่มีเลขซ้ำ 2 หลัก (เช่น 112, 225) และระบุ 3 ประตู, 3ป, 3กลับ, ก., กลับทุกประตู
9. รูปแบบตัวเลข (number) และจำนวนเงิน (amount):
   - คงเลข 0 นำหน้าไว้เสมอ ("05", "007", "0")
   - เลขวิ่ง 1 หลัก, เลข 2 ตัว 2 หลัก, เลข 3 ตัว 3 หลัก
   - amount เป็นจำนวนเต็มบาทต่อ 1 เลข (ก่อนแตกตัวเลข เช่น "23=20*20 ก" -> 2_top 20 reverse, 2_bottom 20 reverse)
10. ข้ามรายการที่ถูกขีดฆ่า/กาออก, วันที่, ชื่อลูกค้า, หัวกระดาษ และยอดรวมท้ายโพย
11. หากไม่พบรายการหวยเลย ให้ส่ง {"items": []}

ตัวอย่างการแปลง (Few-shot):
- "23=20*20" -> [{"raw_text":"23=20*20","number":"23","bet_type":"2_top","amount":20,"expand_mode":"none","confidence":"high"},{"raw_text":"23=20*20","number":"23","bet_type":"2_bottom","amount":20,"expand_mode":"none","confidence":"high"}]
- "05 50x30 ก" -> [{"raw_text":"05 50x30 ก","number":"05","bet_type":"2_top","amount":50,"expand_mode":"reverse","confidence":"high"},{"raw_text":"05 50x30 ก","number":"05","bet_type":"2_bottom","amount":30,"expand_mode":"reverse","confidence":"high"}]
- "123 = 20*10" -> [{"raw_text":"123 = 20*10","number":"123","bet_type":"3_top","amount":20,"expand_mode":"none","confidence":"high"},{"raw_text":"123 = 20*10","number":"123","bet_type":"3_tod","amount":10,"expand_mode":"none","confidence":"high"}]
- "112 3ป 20" -> [{"raw_text":"112 3ป 20","number":"112","bet_type":"3_top","amount":20,"expand_mode":"3_doors","confidence":"high"}]
- "วิ่งบน 7 = 500" -> [{"raw_text":"วิ่งบน 7 = 500","number":"7","bet_type":"run_top","amount":500,"expand_mode":"none","confidence":"high"}]
PROMPT;

        if ($sender !== null && trim((string) $sender->pattern_notes) !== '') {
            $notes = trim((string) $sender->pattern_notes);
            $basePrompt .= "\n\nกติกาและเอกลักษณ์ลายมือเฉพาะของลูกค้า \"{$sender->name}\" (ให้ความสำคัญสูงสุด!):\n{$notes}";
        }

        return $basePrompt;
    }

    /**
     * @return array<string, mixed>
     */
    private function responseSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'items' => [
                    'type' => 'ARRAY',
                    'description' => 'รายการหวยทั้งหมดที่อ่านได้จากโพยโดยยังไม่แตกตัวเลข',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'raw_text' => [
                                'type' => 'STRING',
                                'description' => 'ข้อความดิบจากบรรทัดในรูปก่อนตีความ',
                            ],
                            'number' => [
                                'type' => 'STRING',
                                'description' => 'ตัวเลขตามโพยโดยคงเลข 0 นำหน้า (1 หลักสำหรับวิ่ง, 2 หลักสำหรับ 2 ตัว, 3 หลักสำหรับ 3 ตัว)',
                            ],
                            'bet_type' => [
                                'type' => 'STRING',
                                'enum' => ['2_top', '2_bottom', '3_top', '3_tod', 'run_top', 'run_bottom'],
                                'description' => 'ประเภทการแทง',
                            ],
                            'amount' => [
                                'type' => 'INTEGER',
                                'description' => 'จำนวนเงินบาทต่อ 1 เลข',
                            ],
                            'expand_mode' => [
                                'type' => 'STRING',
                                'enum' => ['none', 'reverse', '6_doors', '3_doors'],
                                'description' => 'โหมดแตกตัวเลข: none, reverse (2 ตัวกลับ), 6_doors (3 ตัว 6 ประตู), 3_doors (3 ตัว 3 ประตู)',
                            ],
                            'confidence' => [
                                'type' => 'STRING',
                                'enum' => ['high', 'medium', 'low'],
                                'description' => 'ระดับความมั่นใจในการอ่านลายมือรายการนี้',
                            ],
                        ],
                        'required' => ['raw_text', 'number', 'bet_type', 'amount', 'expand_mode', 'confidence'],
                    ],
                ],
            ],
            'required' => ['items'],
        ];
    }

    private function stripCodeFences(string $text): string
    {
        $trimmed = trim($text);
        if (str_starts_with($trimmed, '```')) {
            $trimmed = preg_replace('/^```(?:json)?\s*/i', '', $trimmed) ?? $trimmed;
            $trimmed = preg_replace('/\s*```$/', '', $trimmed) ?? $trimmed;
        }

        return trim($trimmed);
    }
}
