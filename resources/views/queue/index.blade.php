@extends('layouts.app')

@section('title', 'คิวรูปภาพ Before / Middle / Failed')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">จัดการคิวประมวลผลโพย (4-Stage Pipeline)</h1>
            <p class="text-sm text-slate-500 mt-0.5">
                ลำดับการทำงาน: <code class="font-mono text-xs bg-slate-200/70 px-1.5 py-0.5 rounded">Before</code> → <code class="font-mono text-xs bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded">Middle</code> (จองกันอ่านซ้ำ) → <code class="font-mono text-xs bg-emerald-100 text-emerald-800 px-1.5 py-0.5 rounded">Complete</code> / <code class="font-mono text-xs bg-rose-100 text-rose-800 px-1.5 py-0.5 rounded">Failed</code>
            </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <a href="{{ route('senders.index') }}" class="text-xs font-medium px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 transition">
                ลูกค้า / ลายมือ ({{ $senders->count() }})
            </a>
            <div class="text-xs text-slate-500 bg-white border border-slate-200 rounded-xl px-3 py-2">
                Gemini: <code class="font-mono font-semibold text-slate-800">{{ $geminiModel }}</code>
                @if($geminiConfigured)
                    <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-medium">พร้อม</span>
                @else
                    <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded-full bg-amber-50 text-amber-700 font-medium">ยังไม่ใส่ Key</span>
                @endif
            </div>
        </div>
    </div>

    <!-- Pipeline Summary Strip -->
    <div class="grid grid-cols-3 gap-3">
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold text-slate-500">Before (รอคิว)</div>
                <div class="text-2xl font-bold text-slate-900 tabular-nums mt-0.5">{{ count($pendingFiles) }}</div>
            </div>
            <span class="w-3 h-3 rounded-full bg-sky-500"></span>
        </div>
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold text-amber-700">Middle (กำลังอ่าน/ค้าง)</div>
                <div class="text-2xl font-bold text-amber-700 tabular-nums mt-0.5">{{ count($middleFiles) }}</div>
            </div>
            <span class="w-3 h-3 rounded-full bg-amber-500 {{ count($middleFiles) > 0 ? 'animate-pulse' : '' }}"></span>
        </div>
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold text-rose-700">Failed (ผิดพลาด)</div>
                <div class="text-2xl font-bold text-rose-700 tabular-nums mt-0.5">{{ count($failedFiles) }}</div>
            </div>
            <span class="w-3 h-3 rounded-full bg-rose-500"></span>
        </div>
    </div>

    <!-- LINE Messaging API Settings (Group + Personal 1-on-1 Toggle) -->
    <form action="{{ route('settings.line') }}" method="POST"
          class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
        @csrf
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-green-600 text-white flex items-center justify-center font-bold text-xs shrink-0">LINE</div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-bold text-sm text-slate-900">รับรูปโพยหวยอัตโนมัติผ่าน LINE Messaging API</h2>
                        @if($lineConfigured)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20">เชื่อมต่อ Token แล้ว</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20">ยังไม่ตั้งค่า LINE_CHANNEL_SECRET / TOKEN ใน .env</span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Webhook URL: <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded text-slate-800 select-all">{{ $webhookUrl }}</code>
                        <button type="button" onclick="navigator.clipboard.writeText(@js($webhookUrl)).then(() => LOTTO.toast('คัดลอก Webhook URL แล้ว'))" class="ml-1 text-emerald-700 hover:underline font-medium cursor-pointer">คัดลอก</button>
                    </p>
                </div>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition cursor-pointer shrink-0">
                บันทึกการตั้งค่า LINE
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-100">
            <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                <input type="checkbox" name="line_accept_group" value="1" @checked($lineAcceptGroup) class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                <div class="text-xs">
                    <div class="font-semibold text-slate-900">รับจาก LINE กลุ่ม</div>
                    <div class="text-slate-500 mt-0.5">รองรับทั้ง Group และ Room (ระบุตัวคนส่งอัตโนมัติ)</div>
                </div>
            </label>
            <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                <input type="checkbox" name="line_accept_personal" value="1" @checked($lineAcceptPersonal) class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                <div class="text-xs">
                    <div class="font-semibold text-slate-900">รับจาก LINE ส่วนตัว (1:1)</div>
                    <div class="text-slate-500 mt-0.5">ลูกค้าทักแชทส่วนตัวส่งรูปเข้า LINE OA</div>
                </div>
            </label>
            <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                <input type="checkbox" name="line_auto_process" value="1" @checked($lineAutoProcess) class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                <div class="text-xs">
                    <div class="font-semibold text-slate-900">อ่านด้วย AI ทันทีหลังรับรูป</div>
                    <div class="text-slate-500 mt-0.5">รันหลังตอบ 200 OK ให้ LINE (กัน Timeout)</div>
                </div>
            </label>
        </div>
    </form>

    <!-- Upload Dropzone -->
    <form action="{{ route('queue.upload') }}" method="POST" enctype="multipart/form-data"
          class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm space-y-4">
        @csrf
        <label id="dropzone"
               class="flex flex-col items-center justify-center border-2 border-dashed border-slate-300 hover:border-emerald-500 rounded-2xl p-8 cursor-pointer transition bg-slate-50/50 hover:bg-emerald-50/30 text-center">
            <input id="image-input" type="file" name="images[]" multiple accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="hidden" required>
            <div class="w-12 h-12 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center mb-3">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
            </div>
            <div class="font-semibold text-slate-800">คลิกเพื่อเลือกรูปโพย หรือลากไฟล์มาวางที่นี่</div>
            <div class="text-xs text-slate-500 mt-1">เลือกได้หลายรูปพร้อมกัน (.jpg, .jpeg, .png ขนาดไม่เกิน 15 MB ต่อไฟล์)</div>
            <div id="selected-files-list" class="mt-3 text-xs font-medium text-emerald-700 hidden"></div>
        </label>

        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center">
            <div class="sm:col-span-5">
                <select name="sender_id" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                    <option value="">ลูกค้าทั่วไป (ไม่ระบุโปรไฟล์ลายมือ)</option>
                    @foreach($senders as $sender)
                        <option value="{{ $sender->id }}">
                            {{ $sender->name }} (Before/{{ $sender->effective_folder }}/{{ $sender->reference_count > 0 ? " • ★ {$sender->reference_count} ตัวอย่าง" : '' }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-4">
                <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" name="auto_process" value="1" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" @disabled(!$geminiConfigured)>
                    <span>อ่านด้วย AI ทันทีหลังอัปโหลด</span>
                </label>
            </div>
            <div class="sm:col-span-3 flex justify-end">
                <button type="submit" class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold transition cursor-pointer">
                    อัปโหลดเข้า Before
                </button>
            </div>
        </div>
    </form>

    <!-- Stage 1: Before (Pending Files) -->
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900">1. Before — รอประมวลผล ({{ count($pendingFiles) }} ไฟล์)</h2>
                <p class="text-xs text-slate-500 mt-0.5">สั่งอ่านผ่านเว็บ หรือรัน <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">php artisan lottery:process</code></p>
            </div>
            @if(count($pendingFiles) > 0)
                <form action="{{ route('queue.process') }}" method="POST"
                      onsubmit="return handleProcessSubmit(this, 'กำลังประมวลผลทั้งหมด...')">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition cursor-pointer flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                        <span>อ่านโพยทั้งหมดด้วย AI</span>
                    </button>
                </form>
            @endif
        </div>

        @if(empty($pendingFiles))
            <div class="py-12 text-center px-4">
                <div class="text-sm font-semibold text-slate-700">ไม่มีไฟล์รอประมวลผลในโฟลเดอร์ Before</div>
                <p class="text-xs text-slate-500 mt-1">อัปโหลดรูปโพยด้านบน, ส่งผ่าน LINE OA, หรือวางรูปใน <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">storage/app/public/lottery/Before/{ชื่อลูกค้า}/</code></p>
            </div>
        @else
            <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($pendingFiles as $file)
                    @php
                        $sourceMeta = \App\Models\Document::SOURCE_LABELS[$file['source_type']] ?? null;
                    @endphp
                    <div class="border border-slate-200 rounded-2xl overflow-hidden bg-white flex flex-col">
                        <div class="relative aspect-[4/3] bg-slate-100 overflow-hidden border-b border-slate-100">
                            <img src="{{ route('queue.preview', ['filename' => $file['relative_path']]) }}"
                                 alt="{{ $file['relative_path'] }}"
                                 class="w-full h-full object-cover" loading="lazy">
                            <div class="absolute top-2.5 left-2.5 flex flex-wrap gap-1.5">
                                @if($file['sender'])
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-600 text-white shadow-sm">
                                        {{ $file['sender']->name }}
                                    </span>
                                @elseif($file['sender_folder'])
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500 text-white shadow-sm">
                                        {{ $file['sender_folder'] }} (ยังไม่ผูก)
                                    </span>
                                @endif
                                @if($sourceMeta && in_array($file['source_type'], ['line_group', 'line_personal'], true))
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white/95 text-green-700 shadow-sm">
                                        {{ $sourceMeta['label'] }}
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="p-3.5 flex-1 flex flex-col justify-between gap-3">
                            <div>
                                <div class="font-medium text-sm text-slate-900 truncate" title="{{ $file['relative_path'] }}">{{ $file['relative_path'] }}</div>
                                <div class="text-xs text-slate-500 mt-0.5 tabular-nums">
                                    {{ number_format($file['size'] / 1024, 1) }} KB • {{ date('d/m/Y H:i', $file['modified_at']) }}
                                </div>
                            </div>
                            <form action="{{ route('queue.process') }}" method="POST" class="space-y-2"
                                  onsubmit="return handleProcessSubmit(this, 'กำลังอ่าน...')">
                                @csrf
                                <input type="hidden" name="file" value="{{ $file['relative_path'] }}">
                                @if($senders->isNotEmpty())
                                    <select name="sender_id" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs outline-none focus:border-emerald-500">
                                        <option value="">{{ $file['sender'] ? 'ใช้โปรไฟล์อัตโนมัติ: ' . $file['sender']->name : 'เลือกโปรไฟล์ลูกค้า (ถ้ามี)' }}</option>
                                        @foreach($senders as $sender)
                                            <option value="{{ $sender->id }}" @selected($file['sender']?->id === $sender->id)>{{ $sender->name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <div class="flex items-center gap-2">
                                    <button type="submit" class="flex-1 px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition cursor-pointer">
                                        อ่านโพยนี้
                                    </button>
                                    <button type="button"
                                            onclick="if(confirm('ต้องการลบไฟล์ {{ addslashes($file['relative_path']) }} ออกจาก Before?')) { document.getElementById('del-{{ $loop->index }}').submit(); }"
                                            class="px-3 py-2 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 text-xs font-medium transition cursor-pointer">
                                        ลบ
                                    </button>
                                </div>
                            </form>
                            <form id="del-{{ $loop->index }}" action="{{ route('queue.destroy', ['filename' => $file['relative_path']]) }}" method="POST" class="hidden">
                                @csrf
                                @method('DELETE')
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Stage 2: Middle (In-progress / Stuck) -->
    @if(!empty($middleFiles))
        <div class="bg-amber-50/50 border border-amber-200 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-amber-900">2. Middle — กำลังประมวลผล / ไฟล์ค้าง ({{ count($middleFiles) }} ไฟล์)</h2>
                    <p class="text-xs text-amber-800 mt-0.5">หากเซิร์ฟเวอร์ดับกลางคันหรือไฟล์ค้างนานผิดปกติ สามารถกดคืนกลับไป Before เพื่ออ่านใหม่ได้</p>
                </div>
                <form action="{{ route('queue.recover') }}" method="POST">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold transition cursor-pointer">
                        ↺ คืนทั้งหมดกลับไป Before
                    </button>
                </form>
            </div>
            <div class="p-4 divide-y divide-amber-200/70">
                @foreach($middleFiles as $mFile)
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <img src="{{ route('queue.bucket.preview', ['bucket' => 'middle', 'filename' => $mFile['name']]) }}"
                                 alt="{{ $mFile['name'] }}" class="w-12 h-12 rounded-lg object-cover border border-amber-200 bg-white shrink-0">
                            <div class="min-w-0">
                                <div class="font-mono text-xs font-semibold text-slate-900 truncate">{{ $mFile['name'] }}</div>
                                <div class="text-[11px] text-amber-800 tabular-nums">ค้างมาแล้ว {{ $mFile['age_minutes'] }} นาที • {{ number_format($mFile['size'] / 1024, 1) }} KB</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <form action="{{ route('queue.retry') }}" method="POST">
                                @csrf
                                <input type="hidden" name="bucket" value="middle">
                                <input type="hidden" name="file" value="{{ $mFile['name'] }}">
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-white border border-amber-300 text-amber-800 hover:bg-amber-100 text-xs font-medium cursor-pointer">
                                    คืนกลับ Before
                                </button>
                            </form>
                            <form action="{{ route('queue.bucket.destroy', ['bucket' => 'middle', 'filename' => $mFile['name']]) }}" method="POST"
                                  onsubmit="return confirm('ลบไฟล์ {{ $mFile['name'] }} ออกจาก Middle?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-3 py-1.5 rounded-lg border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 text-xs font-medium cursor-pointer">ลบ</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Stage 3: Failed -->
    @if(!empty($failedFiles))
        <div class="bg-rose-50/40 border border-rose-200 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-rose-200">
                <h2 class="font-bold text-rose-900">3. Failed — ประมวลผลไม่สำเร็จ ({{ count($failedFiles) }} ไฟล์)</h2>
                <p class="text-xs text-rose-800 mt-0.5">แยกเก็บออกจาก Before เพื่อไม่ให้วนยิง Gemini API ซ้ำ — แก้ไขปัญหาแล้วกด "ส่งกลับไป Before" เพื่อลองใหม่ได้</p>
            </div>
            <div class="p-4 divide-y divide-rose-200/70">
                @foreach($failedFiles as $fFile)
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <img src="{{ route('queue.bucket.preview', ['bucket' => 'failed', 'filename' => $fFile['name']]) }}"
                                 alt="{{ $fFile['name'] }}" class="w-12 h-12 rounded-lg object-cover border border-rose-200 bg-white shrink-0">
                            <div class="min-w-0">
                                <div class="font-mono text-xs font-semibold text-slate-900 truncate">{{ $fFile['name'] }}</div>
                                <div class="text-[11px] text-rose-700 tabular-nums">{{ date('d/m/Y H:i', $fFile['modified_at']) }} • {{ number_format($fFile['size'] / 1024, 1) }} KB</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <form action="{{ route('queue.retry') }}" method="POST">
                                @csrf
                                <input type="hidden" name="bucket" value="failed">
                                <input type="hidden" name="file" value="{{ $fFile['name'] }}">
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">
                                    ↺ ส่งกลับ Before ลองใหม่
                                </button>
                            </form>
                            <form action="{{ route('queue.bucket.destroy', ['bucket' => 'failed', 'filename' => $fFile['name']]) }}" method="POST"
                                  onsubmit="return confirm('ลบไฟล์ {{ $fFile['name'] }} ออกจาก Failed?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-3 py-1.5 rounded-lg border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 text-xs font-medium cursor-pointer">ลบ</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    const input = document.getElementById('image-input');
    const dropzone = document.getElementById('dropzone');
    const list = document.getElementById('selected-files-list');

    function updateSelectedLabel(files) {
        if (!files || !files.length) {
            list.classList.add('hidden');
            list.textContent = '';
            return;
        }
        list.classList.remove('hidden');
        list.textContent = `เลือกแล้ว ${files.length} ไฟล์: ` + Array.from(files).map(f => f.name).join(', ');
    }

    input.addEventListener('change', () => updateSelectedLabel(input.files));

    ['dragenter', 'dragover'].forEach(evt => {
        dropzone.addEventListener(evt, (e) => {
            e.preventDefault();
            dropzone.classList.add('border-emerald-500', 'bg-emerald-50/60');
        });
    });

    ['dragleave', 'drop'].forEach(evt => {
        dropzone.addEventListener(evt, (e) => {
            e.preventDefault();
            dropzone.classList.remove('border-emerald-500', 'bg-emerald-50/60');
        });
    });

    dropzone.addEventListener('drop', (e) => {
        if (e.dataTransfer.files.length) {
            input.files = e.dataTransfer.files;
            updateSelectedLabel(input.files);
        }
    });

    function handleProcessSubmit(form, label) {
        const btn = form.querySelector('button[type="submit"]');
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-60');
            btn.textContent = label;
        }
        return true;
    }
</script>
@endpush
