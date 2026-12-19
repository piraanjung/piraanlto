@extends('layouts.app')

@section('title', 'ตรวจสอบโพย #' . $document->id)

@section('content')
<div class="space-y-4">
    <!-- Top Header & Actions -->
    <div class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-5 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-start gap-3">
            <a href="{{ route('documents.index') }}" class="mt-0.5 p-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-600 transition" title="กลับไปรายการโพย">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-lg sm:text-xl font-bold text-slate-900">โพย #{{ $document->id }}</h1>
                    <span id="doc-status-badge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium ring-1 ring-inset {{ $document->status_badge }}">
                        {{ $document->status_label }}
                    </span>
                    @if($document->is_reference)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 ring-1 ring-inset ring-amber-600/20">
                            ★ ตัวอย่างลายมือ
                        </span>
                    @endif
                </div>
                <div class="text-xs text-slate-500 mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span>ไฟล์เดิม: <strong class="text-slate-700">{{ $document->original_name }}</strong></span>
                    @if($document->sender)
                        <span>ลูกค้า: <strong class="text-sky-700">{{ $document->sender->name }}</strong></span>
                    @endif
                    @if($document->source_label)
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded ring-1 ring-inset text-[10px] font-semibold {{ $document->source_badge }}">{{ $document->source_label }}</span>
                    @endif
                    @if(($document->raw_ai_json['_reference_count'] ?? 0) > 0)
                        <span class="text-emerald-700 font-medium">AI เทียบจาก {{ $document->raw_ai_json['_reference_count'] }} ตัวอย่างลายมือ</span>
                    @endif
                    <span>ประมวลผลเมื่อ: <span class="tabular-nums">{{ $document->processed_at?->format('d/m/Y H:i:s') ?? '-' }}</span></span>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="updateDocStatus('verified')"
                    class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-semibold transition cursor-pointer">
                ✓ ยืนยันถูกต้อง
            </button>
            <button type="button" onclick="updateDocStatus('pending_review')"
                    class="px-3 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs sm:text-sm font-medium transition cursor-pointer">
                รอตรวจสอบ
            </button>
            <button type="button" onclick="updateDocStatus('error')"
                    class="px-3 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs sm:text-sm font-medium transition cursor-pointer">
                มีข้อผิดพลาด
            </button>
            <form action="{{ route('documents.destroy', $document) }}" method="POST"
                  onsubmit="return confirm('ยืนยันลบโพย #{{ $document->id }} พร้อมรายการตัวเลขทั้งหมด?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-3 py-2 rounded-xl border border-slate-200 hover:bg-rose-50 hover:border-rose-200 hover:text-rose-600 text-slate-600 text-xs sm:text-sm font-medium transition cursor-pointer">
                    ลบโพย
                </button>
            </form>
        </div>
    </div>

    @if($document->status === 'error' && isset($document->raw_ai_json['error']))
        <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-800">
            <div class="font-bold">รายละเอียดข้อผิดพลาดจาก AI OCR:</div>
            <div class="font-mono text-xs mt-1">{{ $document->raw_ai_json['error'] }}</div>
        </div>
    @endif

    @if(!empty($document->raw_ai_json['_warnings']))
        <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-xs text-amber-800 space-y-1">
            <div class="font-bold text-sm">คำเตือนตอนแตกตัวเลข (กรุณาตรวจทาน):</div>
            <ul class="list-disc list-inside">
                @foreach($document->raw_ai_json['_warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Split Screen Workbench -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <!-- Left Pane: Interactive Original Image Viewer -->
        <div class="lg:col-span-6 lg:sticky lg:top-20 bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden flex flex-col">
            <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50">
                <div class="text-xs font-semibold text-slate-700 truncate">
                    รูปโพยต้นฉบับ <span class="text-slate-400 font-normal">(ลากเพื่อเลื่อน • หมุนลูกกลิ้งเพื่อซูม)</span>
                </div>
                <div class="flex items-center gap-1">
                    <button type="button" onclick="viewerZoom(-0.25)" class="w-8 h-8 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-sm font-bold cursor-pointer" title="ซูมออก">−</button>
                    <span id="zoom-label" class="text-xs font-mono w-12 text-center text-slate-600 tabular-nums">100%</span>
                    <button type="button" onclick="viewerZoom(0.25)" class="w-8 h-8 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-sm font-bold cursor-pointer" title="ซูมเข้า">+</button>
                    <button type="button" onclick="viewerRotate()" class="px-2.5 h-8 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-xs font-medium cursor-pointer" title="หมุน 90°">↻ หมุน</button>
                    <button type="button" onclick="viewerReset()" class="px-2.5 h-8 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-xs font-medium cursor-pointer">รีเซ็ต</button>
                    <a href="{{ $document->image_url }}" target="_blank" rel="noopener" class="px-2.5 h-8 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-xs font-medium inline-flex items-center" title="เปิดรูปเต็ม">↗</a>
                </div>
            </div>
            <div id="image-viewport" class="relative h-[520px] lg:h-[68vh] bg-slate-900 overflow-hidden cursor-grab active:cursor-grabbing select-none flex items-center justify-center">
                <img id="slip-image"
                     src="{{ $document->image_url }}"
                     alt="{{ $document->original_name }}"
                     draggable="false"
                     class="max-w-full max-h-full object-contain transition-transform duration-75 will-change-transform origin-center">
            </div>
            <div class="px-4 py-2 bg-slate-50 border-t border-slate-100 text-[11px] font-mono text-slate-500 truncate">
                {{ $document->file_name }}
            </div>
        </div>

        <!-- Right Pane: Editable Lottery Entries + Summary -->
        <div class="lg:col-span-6 space-y-4">
            <!-- Subtotals Card -->
            <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm space-y-3">
                <div class="flex items-baseline justify-between">
                    <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">ยอดรวมโพยนี้</div>
                    <div class="flex items-baseline gap-1.5">
                        <span id="doc-grand-total" class="text-2xl font-bold text-slate-900 tabular-nums">{{ number_format($document->total_amount) }}</span>
                        <span class="text-xs text-slate-500">บาท (<span id="doc-entry-count" class="tabular-nums">{{ $document->entries->count() }}</span> เลข)</span>
                    </div>
                </div>
                <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                    @foreach($subtotals as $type => $item)
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-2 text-center">
                            <div class="text-[10px] font-semibold {{ $item['meta']['accent'] }}">{{ $item['meta']['short'] }}</div>
                            <div id="subtotal-amount-{{ $type }}" class="text-xs font-bold text-slate-900 tabular-nums mt-0.5">{{ number_format($item['amount']) }}</div>
                            <div id="subtotal-count-{{ $type }}" class="text-[10px] text-slate-400 tabular-nums">{{ $item['count'] }} เลข</div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Add Entry Form (with auto-expansion!) -->
            <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm">
                <div class="text-xs font-bold text-slate-800 mb-3">เพิ่มรายการใหม่ (รองรับแตกตัวเลขกลับ / 6 ประตู / 3 ประตู อัตโนมัติ)</div>
                <form id="add-entry-form" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">ตัวเลข</label>
                        <input type="text" name="number" maxlength="3" pattern="\d{1,3}" required placeholder="เช่น 12, 123"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono font-semibold focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">ประเภท</label>
                        <select name="bet_type" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                            @foreach($betTypes as $key => $meta)
                                <option value="{{ $key }}">{{ $meta['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">บาท/เลข</label>
                        <input type="number" name="amount" min="1" required placeholder="50"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">แตกตัวเลข</label>
                        <select name="expand_mode" class="w-full rounded-xl border border-slate-300 px-2 py-2 text-xs focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                            @foreach($expandModes as $modeKey => $modeLabel)
                                <option value="{{ $modeKey }}">{{ $modeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="w-full px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition cursor-pointer">
                            + เพิ่ม
                        </button>
                    </div>
                </form>
            </div>

            <!-- Entries Table -->
            <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">รายการตัวเลขหลังแตกแล้ว</h2>
                    @if($highlight !== '')
                        <a href="{{ route('documents.show', $document) }}" class="text-xs font-medium text-amber-700 bg-amber-50 px-2 py-0.5 rounded-full hover:bg-amber-100">
                            กำลังไฮไลต์เลข <span class="font-mono font-bold">{{ $highlight }}</span> ×
                        </a>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-semibold">
                            <tr>
                                <th class="px-4 py-2.5 text-left">ตัวเลข</th>
                                <th class="px-3 py-2.5 text-left">ประเภท</th>
                                <th class="px-3 py-2.5 text-right">จำนวนเงิน (บาท)</th>
                                <th class="px-4 py-2.5 text-right">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody id="entries-tbody" class="divide-y divide-slate-100 bg-white">
                            @forelse($document->entries as $entry)
                                @php $isHighlighted = $highlight !== '' && $entry->number === $highlight; @endphp
                                <tr data-entry-id="{{ $entry->id }}"
                                    class="transition {{ $isHighlighted ? 'bg-amber-100/80 ring-1 ring-inset ring-amber-400' : 'hover:bg-slate-50/70' }}">
                                    <td class="px-4 py-2">
                                        <input type="text" data-field="number" value="{{ $entry->number }}" maxlength="3"
                                               class="w-20 rounded-lg border border-transparent hover:border-slate-300 focus:border-emerald-500 focus:bg-white bg-transparent px-2 py-1 font-mono font-bold text-slate-900 text-base outline-none">
                                    </td>
                                    <td class="px-3 py-2">
                                        <select data-field="bet_type"
                                                class="rounded-lg border border-transparent hover:border-slate-300 focus:border-emerald-500 focus:bg-white bg-transparent px-2 py-1 text-xs font-medium text-slate-700 outline-none">
                                            @foreach($betTypes as $key => $meta)
                                                <option value="{{ $key }}" @selected($entry->bet_type === $key)>{{ $meta['label'] }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <input type="number" data-field="amount" value="{{ $entry->amount }}" min="1"
                                               class="w-24 text-right rounded-lg border border-transparent hover:border-slate-300 focus:border-emerald-500 focus:bg-white bg-transparent px-2 py-1 font-mono font-semibold text-slate-900 tabular-nums outline-none">
                                    </td>
                                    <td class="px-4 py-2 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" onclick="saveEntry({{ $entry->id }})"
                                                    class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-600 hover:text-white text-slate-700 text-xs font-medium transition cursor-pointer">
                                                บันทึก
                                            </button>
                                            <button type="button" onclick="deleteEntry({{ $entry->id }})"
                                                    class="px-2 py-1 rounded-lg text-rose-600 hover:bg-rose-50 text-xs font-medium transition cursor-pointer">
                                                ลบ
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr id="empty-row">
                                    <td colspan="4" class="px-4 py-10 text-center text-xs text-slate-500">ยังไม่มีรายการตัวเลขในโพยนี้</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Sender & Few-Shot Handwriting Reference Panel -->
            <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <div class="text-xs font-bold text-slate-800">เจ้าของโพย &amp; ตัวอย่างลายมือ (Few-shot)</div>
                        <p class="text-[11px] text-slate-500">ผูกโพยนี้กับลูกค้าและกดติดดาว เพื่อให้ AI จำเส้นลายมือคนนี้ไปใช้กับโพยถัดไปอัตโนมัติ</p>
                    </div>
                    <form action="{{ route('documents.sender', $document) }}" method="POST" class="flex items-center gap-2 shrink-0">
                        @csrf
                        @method('PATCH')
                        <select name="sender_id" class="rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-emerald-500 outline-none">
                            <option value="">— ไม่ระบุลูกค้า —</option>
                            @foreach($senders as $sender)
                                <option value="{{ $sender->id }}" @selected($document->sender_id === $sender->id)>{{ $sender->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium transition cursor-pointer">
                            ผูกลูกค้า
                        </button>
                    </form>
                </div>

                @if($document->sender_id !== null && $document->status !== 'error')
                    <details class="border border-amber-200 bg-amber-50/50 rounded-xl overflow-hidden" @if($document->is_reference) open @endif>
                        <summary class="px-3.5 py-2.5 text-xs font-semibold text-amber-900 cursor-pointer flex items-center justify-between list-none">
                            <span>{{ $document->is_reference ? '★ โพยนี้ถูกใช้งานเป็นตัวอย่างลายมือของ "' . $document->sender->name . '"' : '☆ ตั้งโพยนี้เป็นตัวอย่างลายมือของ "' . $document->sender->name . '"' }}</span>
                            <span class="text-amber-700 text-[11px]">ตั้งค่า ▾</span>
                        </summary>
                        <form action="{{ route('documents.reference', $document) }}" method="POST" class="p-3.5 pt-2 border-t border-amber-200/70 space-y-2.5 bg-white">
                            @csrf
                            @method('PATCH')
                            <label class="block text-[11px] text-slate-600">
                                JSON เฉลยที่ใช้สอน AI (คงรูปแบบ <code class="font-mono">raw_text</code> และ <code class="font-mono">expand_mode</code> ไว้ เพื่อสอนทั้งลายมือและแพทเทิร์น เช่น <code class="font-mono">23=20*20</code>):
                            </label>
                            <textarea name="reference_json" rows="6" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 font-mono text-[11px] focus:border-amber-500 focus:bg-white outline-none">{{ json_encode($document->few_shot_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</textarea>
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                @if($document->is_reference)
                                    <button type="submit" name="is_reference" value="0" class="px-3 py-1.5 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-medium cursor-pointer">
                                        ยกเลิกเป็นตัวอย่าง
                                    </button>
                                @endif
                                <button type="submit" name="is_reference" value="1" class="px-3.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold cursor-pointer">
                                    ★ บันทึกเป็นตัวอย่างลายมือ
                                </button>
                            </div>
                        </form>
                    </details>
                @endif
            </div>

            <!-- AI Confidence & Raw Text Review -->
            @php
                $aiItems = is_array($document->raw_ai_json['items'] ?? null) ? $document->raw_ai_json['items'] : [];
                $uncertainItems = array_filter($aiItems, fn ($it) => in_array(strtolower((string) ($it['confidence'] ?? 'high')), ['low', 'medium'], true));
            @endphp
            @if(!empty($uncertainItems))
                <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 space-y-2">
                    <div class="text-xs font-bold text-amber-900">รายการที่ AI ไม่มั่นใจ ({{ count($uncertainItems) }} รายการ) — แนะนำให้ตรวจเทียบกับรูปก่อนยืนยัน</div>
                    <div class="space-y-1.5">
                        @foreach($uncertainItems as $uItem)
                            @php $isLow = strtolower((string) ($uItem['confidence'] ?? '')) === 'low'; @endphp
                            <div class="bg-white border {{ $isLow ? 'border-rose-200' : 'border-amber-200' }} rounded-lg px-3 py-1.5 text-xs flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-mono font-bold text-slate-900">{{ $uItem['number'] ?? '?' }}</span>
                                    <span class="text-slate-500">({{ $uItem['bet_type'] ?? '' }} • {{ $uItem['amount'] ?? 0 }}฿ • {{ $uItem['expand_mode'] ?? 'none' }})</span>
                                    @if(!empty($uItem['raw_text']))
                                        <span class="ml-1 text-slate-400">จากบรรทัด: <code class="font-mono bg-slate-100 px-1 rounded text-slate-700">{{ $uItem['raw_text'] }}</code></span>
                                    @endif
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isLow ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' }}">
                                    ความมั่นใจ: {{ strtoupper((string) ($uItem['confidence'] ?? '')) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Collapsible Raw AI JSON Inspector -->
            <details class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden group">
                <summary class="px-4 py-3 text-xs font-semibold text-slate-700 cursor-pointer hover:bg-slate-50 flex items-center justify-between list-none">
                    <span>ดูผลลัพธ์ JSON ดิบจาก Gemini API (<code class="font-mono">raw_ai_json</code>)</span>
                    <span class="text-slate-400 group-open:rotate-180 transition">▾</span>
                </summary>
                <div class="border-t border-slate-100 bg-slate-950 text-emerald-300 p-4 overflow-x-auto max-h-80">
                    <pre class="text-xs font-mono leading-relaxed">{{ json_encode($document->raw_ai_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            </details>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const docId = @json($document->id);
    const betTypeOptionsHtml = @json(collect($betTypes)->map(fn ($m, $k) => ['key' => $k, 'label' => $m['label']])->values());
    const statusUrl = @json(route('documents.status', $document));
    const storeEntryUrl = @json(route('documents.entries.store', $document));
    const entriesBaseUrl = @json(url('/entries'));

    // --- Interactive Image Viewer ---
    const viewport = document.getElementById('image-viewport');
    const slipImg = document.getElementById('slip-image');
    const zoomLabel = document.getElementById('zoom-label');
    let scale = 1, rotate = 0, panX = 0, panY = 0, isDragging = false, startX = 0, startY = 0;

    function applyTransform() {
        slipImg.style.transform = `translate(${panX}px, ${panY}px) scale(${scale}) rotate(${rotate}deg)`;
        zoomLabel.textContent = `${Math.round(scale * 100)}%`;
    }
    function viewerZoom(delta) {
        scale = Math.min(5, Math.max(0.5, scale + delta));
        applyTransform();
    }
    function viewerRotate() {
        rotate = (rotate + 90) % 360;
        applyTransform();
    }
    function viewerReset() {
        scale = 1; rotate = 0; panX = 0; panY = 0;
        applyTransform();
    }

    viewport.addEventListener('wheel', (e) => {
        e.preventDefault();
        viewerZoom(e.deltaY < 0 ? 0.15 : -0.15);
    }, { passive: false });

    viewport.addEventListener('pointerdown', (e) => {
        isDragging = true;
        startX = e.clientX - panX;
        startY = e.clientY - panY;
        viewport.setPointerCapture(e.pointerId);
    });
    viewport.addEventListener('pointermove', (e) => {
        if (!isDragging) return;
        panX = e.clientX - startX;
        panY = e.clientY - startY;
        applyTransform();
    });
    viewport.addEventListener('pointerup', () => { isDragging = false; });
    viewport.addEventListener('pointercancel', () => { isDragging = false; });

    // --- Update Summary Numbers ---
    function updateSummaryUi(summary) {
        document.getElementById('doc-grand-total').textContent = LOTTO.formatNumber(summary.total_amount);
        document.getElementById('doc-entry-count').textContent = LOTTO.formatNumber(summary.entry_count);
        Object.entries(summary.subtotals).forEach(([type, data]) => {
            const amtEl = document.getElementById(`subtotal-amount-${type}`);
            const cntEl = document.getElementById(`subtotal-count-${type}`);
            if (amtEl) amtEl.textContent = LOTTO.formatNumber(data.amount);
            if (cntEl) cntEl.textContent = `${data.count} เลข`;
        });
    }

    // --- Update Document Status ---
    async function updateDocStatus(status) {
        try {
            const res = await fetch(statusUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': LOTTO.csrfToken,
                },
                body: JSON.stringify({ status }),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || 'อัปเดตสถานะไม่สำเร็จ');
            const badge = document.getElementById('doc-status-badge');
            badge.className = `inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium ring-1 ring-inset ${data.status_badge}`;
            badge.textContent = data.status_label;
            LOTTO.toast(`เปลี่ยนสถานะเป็น "${data.status_label}" แล้ว`);
        } catch (err) {
            LOTTO.toast(err.message, 'error');
        }
    }

    // --- Save Inline Edit ---
    async function saveEntry(entryId) {
        const row = document.querySelector(`tr[data-entry-id="${entryId}"]`);
        if (!row) return;
        const number = row.querySelector('[data-field="number"]').value.trim();
        const bet_type = row.querySelector('[data-field="bet_type"]').value;
        const amount = parseInt(row.querySelector('[data-field="amount"]').value, 10);

        try {
            const res = await fetch(`${entriesBaseUrl}/${entryId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': LOTTO.csrfToken,
                },
                body: JSON.stringify({ number, bet_type, amount }),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || data.message || 'บันทึกไม่สำเร็จ');

            row.querySelector('[data-field="number"]').value = data.entry.number;
            row.querySelector('[data-field="bet_type"]').value = data.entry.bet_type;
            row.querySelector('[data-field="amount"]').value = data.entry.amount;
            updateSummaryUi(data.summary);
            row.classList.add('bg-emerald-50');
            setTimeout(() => row.classList.remove('bg-emerald-50'), 700);
            LOTTO.toast(`บันทึกเลข ${data.entry.number} แล้ว`);
        } catch (err) {
            LOTTO.toast(err.message, 'error');
        }
    }

    // --- Delete Entry ---
    async function deleteEntry(entryId) {
        const row = document.querySelector(`tr[data-entry-id="${entryId}"]`);
        if (!row || !confirm('ต้องการลบรายการตัวเลขนี้ใช่หรือไม่?')) return;

        try {
            const res = await fetch(`${entriesBaseUrl}/${entryId}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': LOTTO.csrfToken,
                },
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || data.message || 'ลบไม่สำเร็จ');

            row.remove();
            updateSummaryUi(data.summary);
            if (!document.querySelector('#entries-tbody tr[data-entry-id]')) {
                document.getElementById('entries-tbody').innerHTML = '<tr id="empty-row"><td colspan="4" class="px-4 py-10 text-center text-xs text-slate-500">ยังไม่มีรายการตัวเลขในโพยนี้</td></tr>';
            }
            LOTTO.toast('ลบรายการแล้ว');
        } catch (err) {
            LOTTO.toast(err.message, 'error');
        }
    }

    // --- Add Entry (with expansion) ---
    document.getElementById('add-entry-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = e.currentTarget;
        const payload = {
            number: form.number.value.trim(),
            bet_type: form.bet_type.value,
            amount: parseInt(form.amount.value, 10),
            expand_mode: form.expand_mode.value,
        };

        try {
            const res = await fetch(storeEntryUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': LOTTO.csrfToken,
                },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || data.message || 'เพิ่มรายการไม่สำเร็จ');

            const tbody = document.getElementById('entries-tbody');
            const emptyRow = document.getElementById('empty-row');
            if (emptyRow) emptyRow.remove();

            data.entries.forEach(entry => {
                const tr = document.createElement('tr');
                tr.dataset.entryId = entry.id;
                tr.className = 'bg-emerald-50/70 hover:bg-slate-50/70 transition';
                const options = betTypeOptionsHtml
                    .map(opt => `<option value="${opt.key}" ${opt.key === entry.bet_type ? 'selected' : ''}>${LOTTO.escapeHtml(opt.label)}</option>`)
                    .join('');
                tr.innerHTML = `
                    <td class="px-4 py-2">
                        <input type="text" data-field="number" value="${LOTTO.escapeHtml(entry.number)}" maxlength="3"
                               class="w-20 rounded-lg border border-transparent hover:border-slate-300 focus:border-emerald-500 focus:bg-white bg-transparent px-2 py-1 font-mono font-bold text-slate-900 text-base outline-none">
                    </td>
                    <td class="px-3 py-2">
                        <select data-field="bet_type"
                                class="rounded-lg border border-transparent hover:border-slate-300 focus:border-emerald-500 focus:bg-white bg-transparent px-2 py-1 text-xs font-medium text-slate-700 outline-none">${options}</select>
                    </td>
                    <td class="px-3 py-2 text-right">
                        <input type="number" data-field="amount" value="${entry.amount}" min="1"
                               class="w-24 text-right rounded-lg border border-transparent hover:border-slate-300 focus:border-emerald-500 focus:bg-white bg-transparent px-2 py-1 font-mono font-semibold text-slate-900 tabular-nums outline-none">
                    </td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">
                        <div class="inline-flex items-center gap-1.5">
                            <button type="button" onclick="saveEntry(${entry.id})" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-600 hover:text-white text-slate-700 text-xs font-medium transition cursor-pointer">บันทึก</button>
                            <button type="button" onclick="deleteEntry(${entry.id})" class="px-2 py-1 rounded-lg text-rose-600 hover:bg-rose-50 text-xs font-medium transition cursor-pointer">ลบ</button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);
                setTimeout(() => tr.classList.remove('bg-emerald-50/70'), 1200);
            });

            updateSummaryUi(data.summary);
            form.number.value = '';
            form.number.focus();
            LOTTO.toast(`เพิ่มเรียบร้อย ${data.created_count} เลข`);
        } catch (err) {
            LOTTO.toast(err.message, 'error');
        }
    });
</script>
@endpush
