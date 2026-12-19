<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Sender;
use App\Models\Setting;
use App\Services\GeminiLotteryOcrService;
use App\Services\LotterySlipProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LotteryAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_queue_and_documents_pages_render_ok(): void
    {
        $this->get('/')->assertOk()->assertSee('สรุปยอดรวมแยกตามตัวเลข');
        $this->get('/queue')->assertOk()->assertSee('จัดการคิวประมวลผลโพย');
        $this->get('/documents')->assertOk()->assertSee('รายการโพยที่ประมวลผลแล้ว');
        $this->get('/senders')->assertOk()->assertSee('โปรไฟล์ลูกค้า');
    }

    public function test_document_workbench_crud_and_trace_endpoint(): void
    {
        $doc = Document::create([
            'file_name' => 'sample_test.jpg',
            'original_name' => 'sample.jpg',
            'raw_ai_json' => ['items' => [['number' => '12', 'bet_type' => '2_top', 'amount' => 50, 'expand_mode' => 'reverse']]],
            'status' => Document::STATUS_PENDING_REVIEW,
            'processed_at' => now(),
        ]);

        $doc->entries()->createMany([
            ['number' => '12', 'bet_type' => '2_top', 'amount' => 50],
            ['number' => '21', 'bet_type' => '2_top', 'amount' => 50],
        ]);

        $this->get(route('documents.show', $doc))->assertOk()->assertSee('12')->assertSee('21');

        // Add a 3-digit 6_doors entry via AJAX and confirm it expands into 6 rows.
        $res = $this->postJson(route('documents.entries.store', $doc), [
            'number' => '123',
            'bet_type' => '3_top',
            'amount' => 20,
            'expand_mode' => '6_doors',
        ]);

        $res->assertCreated()
            ->assertJsonPath('created_count', 6)
            ->assertJsonPath('summary.total_amount', 220)
            ->assertJsonPath('summary.entry_count', 8);

        // Verify traceability endpoint returns the contributing document.
        $this->getJson('/api/trace/2_top/12')
            ->assertOk()
            ->assertJsonPath('total_amount', 50)
            ->assertJsonPath('document_count', 1)
            ->assertJsonPath('sources.0.document_id', $doc->id);

        // Verify inline edit recalculates totals.
        $entry = $doc->entries()->where('number', '12')->firstOrFail();
        $this->putJson(route('entries.update', $entry), [
            'number' => '05',
            'bet_type' => '2_bottom',
            'amount' => 100,
        ])->assertOk()
            ->assertJsonPath('entry.number', '05')
            ->assertJsonPath('summary.total_amount', 270);

        // Verify status toggle to verified.
        $this->patchJson(route('documents.status', $doc), ['status' => 'verified'])
            ->assertOk()
            ->assertJsonPath('status', 'verified');

        // Verify CSV export includes UTF-8 BOM.
        $csv = $this->get(route('summary.export'));
        $csv->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent());
        $this->assertStringContainsString('05', $csv->streamedContent());

        // Verify delete entry.
        $this->deleteJson(route('entries.destroy', $entry))
            ->assertOk()
            ->assertJsonPath('summary.total_amount', 170);
    }

    public function test_gemini_ocr_service_and_processor_move_file_and_expand_entries(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'items' => [
                                            ['number' => '12', 'bet_type' => '2_top', 'amount' => 50, 'expand_mode' => 'reverse'],
                                            ['number' => '123', 'bet_type' => '3_top', 'amount' => 20, 'expand_mode' => '6_doors'],
                                            ['number' => '05', 'bet_type' => '2_bottom', 'amount' => 100, 'expand_mode' => 'none'],
                                            ['number' => '7', 'bet_type' => 'run_top', 'amount' => 500, 'expand_mode' => 'none'],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        config()->set('services.gemini.api_key', 'test-api-key');
        config()->set('services.gemini.model', 'gemini-3.1-flash-lite');

        $beforeDir = storage_path('app/public/lottery/Before');
        $completeDir = storage_path('app/public/lottery/Complete');
        File::ensureDirectoryExists($beforeDir);
        File::ensureDirectoryExists($completeDir);

        $testFile = 'phpunit_mock_slip.png';
        $testPath = $beforeDir . DIRECTORY_SEPARATOR . $testFile;
        // Write a tiny valid 1x1 PNG header/bytes.
        file_put_contents($testPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        $processor = app(LotterySlipProcessor::class);
        $result = $processor->processFile($testFile);

        try {
            $this->assertNull($result['error']);
            $this->assertSame(4, $result['raw_count']);
            // 2 (12 reverse) + 6 (123 6_doors) + 1 (05) + 1 (7 run_top) = 10 entries
            $this->assertSame(10, $result['expanded_count']);
            // (2*50) + (6*20) + 100 + 500 = 820
            $this->assertSame(820, $result['total_amount']);

            // Confirm file moved out of Before into Complete.
            $this->assertFileDoesNotExist($testPath);
            $movedPath = $completeDir . DIRECTORY_SEPARATOR . $result['document']->file_name;
            $this->assertFileExists($movedPath);

            // Confirm Gemini endpoint called with configured model and API key header.
            Http::assertSent(function ($request) {
                return str_contains($request->url(), 'models/gemini-3.1-flash-lite:generateContent')
                    && $request->hasHeader('x-goog-api-key', 'test-api-key');
            });

            $this->assertDatabaseHas('documents', [
                'id' => $result['document']->id,
                'original_name' => $testFile,
                'status' => 'pending_review',
            ]);
            $this->assertDatabaseCount('lottery_entries', 10);
        } finally {
            @unlink($testPath);
            if (isset($result['document'])) {
                @unlink($completeDir . DIRECTORY_SEPARATOR . $result['document']->file_name);
            }
        }
    }

    public function test_sender_profile_subfolder_and_multimodal_few_shot_references_are_sent_to_gemini(): void
    {
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'items' => [
                                            ['raw_text' => '23=20*20', 'number' => '23', 'bet_type' => '2_top', 'amount' => 20, 'expand_mode' => 'none', 'confidence' => 'high'],
                                            ['raw_text' => '23=20*20', 'number' => '23', 'bet_type' => '2_bottom', 'amount' => 20, 'expand_mode' => 'none', 'confidence' => 'low'],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        config()->set('services.gemini.api_key', 'test-api-key');
        config()->set('services.gemini.model', 'gemini-3.1-flash-lite');

        $folderName = 'phpunit_sender_' . uniqid();
        $sender = Sender::create([
            'name' => 'เจ๊แดงทดสอบ',
            'folder_name' => $folderName,
            'pattern_notes' => 'ใช้เครื่องหมาย * แทน x และเลข 0 มีขีดบนคล้าย 8',
        ]);

        $beforeSubdir = storage_path('app/public/lottery/Before/' . $folderName);
        $completeDir = storage_path('app/public/lottery/Complete');
        File::ensureDirectoryExists($beforeSubdir);
        File::ensureDirectoryExists($completeDir);

        $refFileName = 'phpunit_ref_' . uniqid() . '.png';
        $refPath = $completeDir . DIRECTORY_SEPARATOR . $refFileName;
        file_put_contents($refPath, $pngBytes);

        $refDoc = Document::create([
            'sender_id' => $sender->id,
            'file_name' => $refFileName,
            'original_name' => 'ref.png',
            'raw_ai_json' => [
                'items' => [
                    ['raw_text' => '08=50*50', 'number' => '08', 'bet_type' => '2_top', 'amount' => 50, 'expand_mode' => 'none', 'confidence' => 'high'],
                ],
            ],
            'reference_json' => [
                'items' => [
                    ['raw_text' => '08=50*50', 'number' => '08', 'bet_type' => '2_top', 'amount' => 50, 'expand_mode' => 'none', 'confidence' => 'high'],
                ],
            ],
            'status' => Document::STATUS_VERIFIED,
            'is_reference' => true,
            'processed_at' => now(),
        ]);

        $incomingName = 'new_slip.png';
        $incomingRel = $folderName . '/' . $incomingName;
        $incomingPath = $beforeSubdir . DIRECTORY_SEPARATOR . $incomingName;
        file_put_contents($incomingPath, $pngBytes);

        $processor = app(LotterySlipProcessor::class);
        $result = null;

        try {
            $pending = $processor->listPendingFiles();
            $matched = collect($pending)->firstWhere('relative_path', $incomingRel);
            $this->assertNotNull($matched);
            $this->assertSame($sender->id, $matched['sender']?->id);

            $result = $processor->processFile($incomingRel);
            $this->assertNull($result['error']);
            $this->assertSame($sender->id, $result['document']->sender_id);
            $this->assertSame(1, $result['document']->raw_ai_json['_reference_count']);
            $this->assertSame(1, $result['document']->low_confidence_count);

            // Check that Gemini payload contained pattern_notes, reference image+model turn, and raw_text/confidence schema.
            Http::assertSent(function ($request) {
                $body = $request->data();
                $systemText = data_get($body, 'systemInstruction.parts.0.text', '');
                $contents = $body['contents'] ?? [];
                $props = data_get($body, 'generationConfig.responseSchema.properties.items.items.properties', []);

                return str_contains($systemText, 'ใช้เครื่องหมาย * แทน x')
                    && count($contents) === 3 // user(ref image) + model(ref json) + user(target image)
                    && ($contents[0]['role'] ?? '') === 'user'
                    && ($contents[1]['role'] ?? '') === 'model'
                    && ($contents[2]['role'] ?? '') === 'user'
                    && isset($props['raw_text'], $props['confidence']);
            });

            // Show page displays the low-confidence warning panel and reference star badge option.
            $this->get(route('documents.show', $result['document']))
                ->assertOk()
                ->assertSee('เจ๊แดงทดสอบ')
                ->assertSee('รายการที่ AI ไม่มั่นใจ (1 รายการ)')
                ->assertSee('23=20*20');

            // Update reference JSON via endpoint.
            $this->patch(route('documents.reference', $result['document']), [
                'is_reference' => '1',
                'reference_json' => json_encode([
                    'items' => [
                        ['raw_text' => '23=20*20', 'number' => '23', 'bet_type' => '2_top', 'amount' => 20, 'expand_mode' => 'none'],
                    ],
                ]),
            ])->assertRedirect();

            $this->assertTrue($result['document']->fresh()->is_reference);
            $this->assertSame('23', $result['document']->fresh()->reference_json['items'][0]['number']);
        } finally {
            @unlink($refPath);
            @unlink($incomingPath);
            @rmdir($beforeSubdir);
            if ($result && isset($result['document'])) {
                @unlink($completeDir . DIRECTORY_SEPARATOR . $result['document']->file_name);
            }
            $refDoc->delete();
        }
    }

    public function test_pipeline_isolates_failed_slip_in_failed_folder_and_allows_retry(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Simulated OCR failure'],
            ], 500),
        ]);

        config()->set('services.gemini.api_key', 'test-api-key');

        $beforeDir = storage_path('app/public/lottery/Before');
        $middleDir = storage_path('app/public/lottery/Middle');
        $failedDir = storage_path('app/public/lottery/Failed');
        File::ensureDirectoryExists($beforeDir);
        File::ensureDirectoryExists($middleDir);
        File::ensureDirectoryExists($failedDir);

        $testFile = 'phpunit_fail_' . uniqid() . '.png';
        $testPath = $beforeDir . DIRECTORY_SEPARATOR . $testFile;
        file_put_contents($testPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        $processor = app(LotterySlipProcessor::class);
        $restoredPath = null;
        $result = null;

        try {
            $result = $processor->processFile($testFile);
            $this->assertNotNull($result['error']);
            $this->assertSame(Document::STATUS_ERROR, $result['document']->status);

            // Original file moved out of Before and Middle into Failed.
            $this->assertFileDoesNotExist($testPath);
            $this->assertFileDoesNotExist($middleDir . DIRECTORY_SEPARATOR . $result['document']->file_name);
            $this->assertFileExists($failedDir . DIRECTORY_SEPARATOR . $result['document']->file_name);

            // Queue page shows Failed section.
            $this->get('/queue')->assertOk()->assertSee('Failed')->assertSee($result['document']->file_name);

            // Retry moves file back to Before.
            $restored = $processor->moveBackToBefore('failed', $result['document']->file_name);
            $restoredPath = $beforeDir . DIRECTORY_SEPARATOR . $restored;
            $this->assertFileExists($restoredPath);
            $this->assertFileDoesNotExist($failedDir . DIRECTORY_SEPARATOR . $result['document']->file_name);
        } finally {
            @unlink($testPath);
            if ($restoredPath) {
                @unlink($restoredPath);
            }
            if ($result && isset($result['document'])) {
                @unlink($middleDir . DIRECTORY_SEPARATOR . $result['document']->file_name);
                @unlink($failedDir . DIRECTORY_SEPARATOR . $result['document']->file_name);
            }
        }
    }

    public function test_line_webhook_respects_group_and_personal_toggles_and_auto_creates_senders(): void
    {
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $secret = 'test-line-secret';
        config()->set('services.line.channel_secret', $secret);
        config()->set('services.line.channel_access_token', 'test-line-token');

        Http::fake([
            'api.line.me/v2/bot/group/*/member/*' => Http::response(['displayName' => 'ป้าสมกลุ่ม'], 200),
            'api.line.me/v2/bot/profile/*' => Http::response(['displayName' => 'พี่นัทส่วนตัว'], 200),
            'api-data.line.me/v2/bot/message/*/content' => Http::response($pngBytes, 200, ['Content-Type' => 'image/png']),
        ]);

        // Reject invalid signature.
        $this->postJson('/webhooks/line', ['events' => []], ['X-Line-Signature' => 'bad-sig'])
            ->assertUnauthorized();

        // Update settings via web UI: enable Group, disable Personal.
        $this->post(route('settings.line'), [
            'line_accept_group' => '1',
        ])->assertRedirect();

        $this->assertTrue(Setting::getBool('line_accept_group'));
        $this->assertFalse(Setting::getBool('line_accept_personal'));

        $payload = json_encode([
            'events' => [
                [
                    'type' => 'message',
                    'source' => ['type' => 'group', 'groupId' => 'G123', 'userId' => 'U_GROUP_1'],
                    'message' => ['type' => 'image', 'id' => 'MSG_GRP_1'],
                ],
                [
                    'type' => 'message',
                    'source' => ['type' => 'user', 'userId' => 'U_PRIV_1'],
                    'message' => ['type' => 'image', 'id' => 'MSG_PRV_1'],
                ],
            ],
        ]);
        $sig = base64_encode(hash_hmac('sha256', $payload, $secret, true));

        $savedFiles = [];
        try {
            $res = $this->call('POST', '/webhooks/line', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_LINE_SIGNATURE' => $sig,
            ], $payload);

            $res->assertOk()
                ->assertJsonPath('saved_count', 1)
                ->assertJsonPath('skipped_count', 1)
                ->assertJsonPath('saved.0.source', 'line_group')
                ->assertJsonPath('skipped.0.reason', 'personal_disabled');

            $savedFiles[] = $res->json('saved.0.file');
            $this->assertDatabaseHas('senders', [
                'name' => 'ป้าสมกลุ่ม',
                'line_user_id' => 'U_GROUP_1',
            ]);
            $this->assertFileExists(storage_path('app/public/lottery/Before/' . $savedFiles[0]));

            // Now enable Personal chat and resend just the personal message.
            Setting::setValue('line_accept_personal', true);
            $personalPayload = json_encode([
                'events' => [
                    [
                        'type' => 'message',
                        'source' => ['type' => 'user', 'userId' => 'U_PRIV_1'],
                        'message' => ['type' => 'image', 'id' => 'MSG_PRV_2'],
                    ],
                ],
            ]);
            $personalSig = base64_encode(hash_hmac('sha256', $personalPayload, $secret, true));

            $res2 = $this->call('POST', '/webhooks/line', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_LINE_SIGNATURE' => $personalSig,
            ], $personalPayload);

            $res2->assertOk()
                ->assertJsonPath('saved_count', 1)
                ->assertJsonPath('saved.0.source', 'line_personal');

            $savedFiles[] = $res2->json('saved.0.file');
            $this->assertDatabaseHas('senders', [
                'name' => 'พี่นัทส่วนตัว',
                'line_user_id' => 'U_PRIV_1',
            ]);
            $this->assertFileExists(storage_path('app/public/lottery/Before/' . $savedFiles[1]));
        } finally {
            foreach ($savedFiles as $rel) {
                $full = storage_path('app/public/lottery/Before/' . $rel);
                @unlink($full);
                @rmdir(dirname($full));
            }
        }
    }

    public function test_risk_calculator_page_saves_rules_and_exports_forward_csv(): void
    {
        $doc = Document::create([
            'file_name' => 'risk_test.jpg',
            'original_name' => 'risk_test.jpg',
            'status' => Document::STATUS_VERIFIED,
            'processed_at' => now(),
        ]);
        $doc->entries()->createMany([
            ['number' => '23', 'bet_type' => '2_top', 'amount' => 1000],
            ['number' => '05', 'bet_type' => '2_top', 'amount' => 50],
        ]);

        $rulesPayload = [];
        foreach (['2_top', '2_bottom', '3_top', '3_tod', 'run_top', 'run_bottom'] as $type) {
            $rulesPayload[$type] = [
                'payout_rate' => 70,
                'mode' => 'manual',
                'manual_cap' => 70,
                'receive_discount' => 0,
                'forward_discount' => 0,
            ];
        }

        $this->post(route('risk.rules'), ['rules' => $rulesPayload])->assertRedirect();

        $this->get(route('risk.index', ['status' => 'verified']))
            ->assertOk()
            ->assertSee('23=930')
            ->assertSee('คำนวณกักยอด / ตัดส่งเจ้ามือใหญ่');

        $csv = $this->get(route('risk.export', ['status' => 'verified', 'only_forward' => 1]));
        $csv->assertOk();
        $content = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('930', $content);
        $this->assertStringNotContainsString("\t05", $content);
    }
}
