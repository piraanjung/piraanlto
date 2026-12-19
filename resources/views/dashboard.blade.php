@extends('layouts.app')

@section('title', 'สรุปยอดรวมโพยหวย')

@section('content')
<div class="space-y-6">
    <!-- Alerts for Setup / Pending Queue -->
    @if(!$geminiConfigured)
        <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                </div>
                <div>
                    <div class="font-semibold text-amber-900 text-sm">ยังไม่ได้ตั้งค่า GEMINI_API_KEY</div>
                    <p class="text-xs text-amber-800 mt-0.5">กรุณาเพิ่ม <code class="font-mono bg-amber-100 px-1.5 py-0.5 rounded">GEMINI_API_KEY=your_key</code> ในไฟล์ <code class="font-mono bg-amber-100 px-1.5 py-0.5 rounded">.env</code> ก่อนเริ่มอ่านโพยด้วย AI (รุ่น <code class="font-mono">{{ config('services.gemini.model') }}</code>)</p>
                </div>
            </div>
        </div>
    @endif

    @if($pendingCount > 0)
        <div class="rounded-2xl bg-slate-900 text-white p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-sm">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-2.5 w-2.5 rounded-full bg-amber-400 animate-pulse"></span>
                    <span class="font-semibold text-sm sm:text-base">มีรูปโพยรอประมวลผล {{ $pendingCount }} ไฟล์ ในโฟลเดอร์ Before</span>
                </div>
                <p class="text-xs text-slate-300 mt-1">ระบบจะส่งรูปให้ Gemini AI อ่าน แตกตัวเลขกลับ/ประตูอัตโนมัติ แล้วจึงย้ายไฟล์ไปเก็บที่ Complete</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('queue.index') }}" class="px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-sm font-medium transition">ดูคิวรูปภาพ</a>
                <form action="{{ route('queue.process') }}" method="POST" onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').textContent='กำลังอ่านโพย...';">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-sm font-semibold transition cursor-pointer">
                        อ่านโพยทั้งหมด (AI)
                    </button>
                </form>
            </div>
        </div>
    @endif

    <!-- Hero KPI Row -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-6 shadow-sm flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">ยอดรวมทั้งหมด</span>
                    @if($statusFilter !== '')
                        <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                            กรอง: {{ $statuses[$statusFilter]['label'] ?? $statusFilter }}
                        </span>
                    @endif
                </div>
                <div class="mt-2 flex items-baseline gap-2">
                    <span class="text-4xl font-bold tracking-tight text-slate-900 tabular-nums">{{ number_format($grandTotal) }}</span>
                    <span class="text-sm font-medium text-slate-500">บาท</span>
                </div>
                <p class="mt-1 text-xs text-slate-500">รวมทั้งสิ้น <span class="font-semibold text-slate-700 tabular-nums">{{ number_format($totalEntries) }}</span> รายการ (หลังแตกตัวเลขแล้ว)</p>
            </div>

            <div class="mt-5 pt-4 border-t border-slate-100 grid grid-cols-3 gap-2 text-center">
                <a href="{{ route('documents.index', ['status' => 'pending_review']) }}" class="rounded-xl bg-amber-50 hover:bg-amber-100 px-2 py-2 transition">
                    <div class="text-lg font-bold text-amber-700 tabular-nums">{{ $docCounts['pending_review'] ?? 0 }}</div>
                    <div class="text-[11px] text-amber-800">รอตรวจสอบ</div>
                </a>
                <a href="{{ route('documents.index', ['status' => 'verified']) }}" class="rounded-xl bg-emerald-50 hover:bg-emerald-100 px-2 py-2 transition">
                    <div class="text-lg font-bold text-emerald-700 tabular-nums">{{ $docCounts['verified'] ?? 0 }}</div>
                    <div class="text-[11px] text-emerald-800">ยืนยันแล้ว</div>
                </a>
                <a href="{{ route('documents.index', ['status' => 'error']) }}" class="rounded-xl bg-rose-50 hover:bg-rose-100 px-2 py-2 transition">
                    <div class="text-lg font-bold text-rose-700 tabular-nums">{{ $docCounts['error'] ?? 0 }}</div>
                    <div class="text-[11px] text-rose-800">ผิดพลาด</div>
                </a>
            </div>
        </div>

        <!-- 6 Bet Type Cards -->
        <div class="lg:col-span-7 grid grid-cols-2 sm:grid-cols-3 gap-3">
            @foreach($totalsByType as $typeKey => $item)
                @php
                    $isActive = $betTypeFilter === $typeKey;
                    $percent = $grandTotal > 0 ? round(($item['amount'] / $grandTotal) * 100) : 0;
                @endphp
                <a href="{{ route('dashboard', array_filter(['bet_type' => $isActive ? '' : $typeKey, 'status' => $statusFilter, 'q' => $search, 'sort' => $sort])) }}"
                   class="bg-white rounded-2xl p-4 border transition flex flex-col justify-between shadow-sm hover:border-slate-300 {{ $isActive ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-slate-200' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold {{ $item['meta']['accent'] }}">{{ $item['meta']['label'] }}</span>
                        <span class="text-[11px] text-slate-400 tabular-nums">{{ $percent }}%</span>
                    </div>
                    <div class="mt-2">
                        <div class="text-xl font-bold text-slate-900 tabular-nums">{{ number_format($item['amount']) }}</div>
                        <div class="text-[11px] text-slate-500 mt-0.5 tabular-nums">{{ $item['unique'] }} เลข • {{ $item['count'] }} รายการ</div>
                    </div>
                    <div class="mt-3 h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full {{ $item['meta']['bar'] }} rounded-full" style="width: {{ $percent }}%"></div>
                    </div>
                </a>
            @endforeach
        </div>
    </div>

    <!-- Filter & Export Bar -->
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h1 class="text-base sm:text-lg font-bold text-slate-900">สรุปยอดรวมแยกตามตัวเลข</h1>
                <p class="text-xs text-slate-500 mt-0.5">คลิกที่ป้ายเลขโพย (#ID) ในคอลัมน์ "ตรวจสอบต้นฉบับ" เพื่อเปิดดูรูปโพยจริงได้ทันที</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('queue.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs sm:text-sm font-medium text-slate-700 transition">
                    + อัปโหลดโพย
                </a>
                <a href="{{ route('summary.export', array_filter(['bet_type' => $betTypeFilter, 'status' => $statusFilter, 'q' => $search])) }}"
                   class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-semibold transition flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    <span>ส่งออก CSV</span>
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('dashboard') }}" class="px-4 sm:px-5 py-3 bg-slate-50/70 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
            <div class="lg:col-span-4">
                <input type="text" name="q" value="{{ $search }}" placeholder="ค้นหาตัวเลข เช่น 12, 05, 123..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none font-mono">
            </div>
            <div class="lg:col-span-3">
                <select name="bet_type" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                    <option value="">ทุกประเภทการแทง</option>
                    @foreach($betTypes as $key => $meta)
                        <option value="{{ $key }}" @selected($betTypeFilter === $key)>{{ $meta['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <select name="status" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                    <option value="">ทุกสถานะโพย</option>
                    @foreach($statuses as $key => $meta)
                        <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $meta['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <select name="sort" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                    <option value="amount_desc" @selected($sort === 'amount_desc')>ยอดมาก → น้อย</option>
                    <option value="amount_asc" @selected($sort === 'amount_asc')>ยอดน้อย → มาก</option>
                    <option value="number_asc" @selected($sort === 'number_asc')>เลขน้อย → มาก</option>
                    <option value="number_desc" @selected($sort === 'number_desc')>เลขมาก → น้อย</option>
                </select>
            </div>
            <div class="lg:col-span-1 flex gap-2">
                <button type="submit" class="w-full rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-medium px-3 py-2 transition cursor-pointer">กรอง</button>
            </div>
        </form>

        <!-- Summary Table -->
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-semibold">
                    <tr>
                        <th class="px-5 py-3 text-left">ตัวเลข</th>
                        <th class="px-4 py-3 text-left">ประเภท</th>
                        <th class="px-4 py-3 text-right">ยอดรวม (บาท)</th>
                        <th class="px-4 py-3 text-center">รายการ / โพย</th>
                        <th class="px-5 py-3 text-left">ตรวจสอบต้นฉบับ (Traceability)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($summaryRows as $row)
                        @php
                            $meta = $betTypes[$row->bet_type] ?? ['label' => $row->bet_type, 'badge' => 'bg-slate-100 text-slate-700 ring-slate-300'];
                            $sources = $traceMap[$row->bet_type . '|' . $row->number] ?? [];
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="font-mono font-bold text-lg text-slate-900 tracking-wider">{{ $row->number }}</span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ring-1 ring-inset {{ $meta['badge'] }}">
                                    {{ $meta['label'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right font-bold text-slate-900 tabular-nums text-base">
                                {{ number_format($row->total_amount) }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-center text-xs text-slate-600 tabular-nums">
                                {{ $row->entry_count }} รายการ / {{ $row->doc_count }} โพย
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @foreach(array_slice($sources, 0, 5) as $src)
                                        <a href="{{ route('documents.show', ['document' => $src['document_id'], 'highlight' => $row->number]) }}"
                                           class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-medium border transition
                                                  {{ $src['status'] === 'verified' ? 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100' : 'bg-amber-50 border-amber-200 text-amber-700 hover:bg-amber-100' }}">
                                            <span>โพย #{{ $src['document_id'] }}</span>
                                            <span class="font-mono text-[11px] opacity-80">({{ number_format($src['amount']) }})</span>
                                        </a>
                                    @endforeach
                                    @if(count($sources) > 5)
                                        <span class="text-xs text-slate-400">+{{ count($sources) - 5 }} โพย</span>
                                    @endif
                                    <button type="button"
                                            onclick="openTraceModal('{{ $row->bet_type }}', '{{ $row->number }}', '{{ $statusFilter }}')"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-medium bg-slate-100 hover:bg-slate-200 text-slate-700 transition cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                        <span>ดูรูปทั้งหมด</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-14 text-center">
                                <div class="max-w-sm mx-auto space-y-2">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 mx-auto flex items-center justify-center">
                                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                    </div>
                                    <div class="font-semibold text-slate-800">ยังไม่มีข้อมูลตัวเลขที่ตรงกับเงื่อนไข</div>
                                    <p class="text-xs text-slate-500">วางรูปโพยหวยไว้ในโฟลเดอร์ <code class="font-mono bg-slate-100 px-1 rounded">Before</code> หรืออัปโหลดผ่านหน้าคิวรูปภาพ แล้วสั่งประมวลผลด้วย Gemini AI</p>
                                    <div class="pt-2">
                                        <a href="{{ route('queue.index') }}" class="inline-flex items-center px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium transition">
                                            ไปหน้าอัปโหลดโพย
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($summaryRows->hasPages())
            <div class="px-5 py-3 border-t border-slate-100">
                {{ $summaryRows->links() }}
            </div>
        @endif
    </div>

    <!-- Recent Processed Documents -->
    @if($recentDocuments->isNotEmpty())
        <section class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">โพยที่อ่านล่าสุด</h2>
                <a href="{{ route('documents.index') }}" class="text-xs font-medium text-emerald-700 hover:text-emerald-800">ดูทั้งหมด ({{ $totalDocuments }}) →</a>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($recentDocuments as $doc)
                    <a href="{{ route('documents.show', $doc) }}"
                       class="bg-white border border-slate-200 rounded-2xl p-3.5 hover:border-emerald-400 hover:shadow-sm transition flex items-center gap-3.5">
                        <div class="w-16 h-16 rounded-xl bg-slate-100 overflow-hidden shrink-0 border border-slate-200">
                            @if($doc->status !== 'error' || $doc->has_complete_image)
                                <img src="{{ $doc->image_url }}" alt="{{ $doc->original_name }}" class="w-full h-full object-cover" loading="lazy">
                            @else
                                <div class="w-full h-full flex items-center justify-center text-rose-400 text-xs font-bold">ERR</div>
                            @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-sm text-slate-900 truncate">โพย #{{ $doc->id }}</span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium ring-1 ring-inset shrink-0 {{ $doc->status_badge }}">
                                    {{ $doc->status_label }}
                                </span>
                            </div>
                            <div class="text-xs text-slate-500 truncate mt-0.5">{{ $doc->original_name }}</div>
                            <div class="mt-1.5 flex items-center justify-between text-xs">
                                <span class="text-slate-600 tabular-nums">{{ $doc->entries_count }} เลข</span>
                                <span class="font-bold text-slate-900 tabular-nums">{{ number_format($doc->total_amount) }} ฿</span>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>

<!-- Traceability Modal -->
<div id="trace-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 backdrop-blur-xs p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-3xl max-h-[85vh] flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-4">
            <div>
                <h3 id="trace-title" class="text-base font-bold text-slate-900">ตรวจสอบย้อนกลับ</h3>
                <p id="trace-subtitle" class="text-xs text-slate-500 mt-0.5"></p>
            </div>
            <button type="button" onclick="closeTraceModal()" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-500 hover:text-slate-900 text-xl leading-none cursor-pointer">&times;</button>
        </div>
        <div id="trace-body" class="p-5 overflow-y-auto space-y-3 bg-slate-50"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const traceBaseUrl = @json(url('/api/trace'));

    async function openTraceModal(betType, number, statusFilter) {
        const modal = document.getElementById('trace-modal');
        const title = document.getElementById('trace-title');
        const subtitle = document.getElementById('trace-subtitle');
        const body = document.getElementById('trace-body');

        title.textContent = `กำลังโหลดข้อมูลเลข ${number}...`;
        subtitle.textContent = '';
        body.innerHTML = '<div class="py-10 text-center text-sm text-slate-500">กำลังดึงข้อมูลโพยต้นฉบับ...</div>';
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        try {
            const url = `${traceBaseUrl}/${encodeURIComponent(betType)}/${encodeURIComponent(number)}` + (statusFilter ? `?status=${encodeURIComponent(statusFilter)}` : '');
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('โหลดข้อมูลไม่สำเร็จ');
            const data = await res.json();

            title.innerHTML = `เลข <span class="font-mono text-emerald-700">${LOTTO.escapeHtml(data.number)}</span> — ${LOTTO.escapeHtml(data.bet_type_label)}`;
            subtitle.textContent = `ยอดรวม ${LOTTO.formatNumber(data.total_amount)} บาท จาก ${data.document_count} โพยต้นฉบับ`;

            if (!data.sources.length) {
                body.innerHTML = '<div class="py-10 text-center text-sm text-slate-500">ไม่พบข้อมูลโพยต้นฉบับ</div>';
                return;
            }

            body.innerHTML = data.sources.map(src => `
                <div class="bg-white border border-slate-200 rounded-xl p-3.5 flex flex-col sm:flex-row gap-4 items-start sm:items-center">
                    <a href="${LOTTO.escapeHtml(src.document_url)}" class="w-full sm:w-28 h-28 rounded-lg overflow-hidden bg-slate-100 border border-slate-200 shrink-0 block">
                        <img src="${LOTTO.escapeHtml(src.image_url)}" alt="${LOTTO.escapeHtml(src.original_name)}" class="w-full h-full object-cover hover:scale-105 transition">
                    </a>
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-slate-900">โพย #${src.document_id}</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium ring-1 ring-inset ${LOTTO.escapeHtml(src.status_badge)}">${LOTTO.escapeHtml(src.status_label)}</span>
                        </div>
                        <div class="text-xs text-slate-500 truncate mt-1">ไฟล์เดิม: ${LOTTO.escapeHtml(src.original_name)}</div>
                        <div class="text-xs text-slate-400 mt-0.5">ประมวลผล: ${LOTTO.escapeHtml(src.processed_at || '-')}</div>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-bold text-emerald-700 bg-emerald-50 px-2 py-1 rounded-md tabular-nums">รวมจากโพยนี้: ${LOTTO.formatNumber(src.subtotal)} บาท</span>
                            <span class="text-slate-500">(${src.entry_count} รายการ: ${src.amounts.map(a => LOTTO.formatNumber(a)).join(' + ')})</span>
                        </div>
                    </div>
                    <a href="${LOTTO.escapeHtml(src.document_url)}" class="shrink-0 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium transition">
                        เปิดตรวจเทียบ →
                    </a>
                </div>
            `).join('');
        } catch (err) {
            body.innerHTML = `<div class="py-10 text-center text-sm text-rose-600">${LOTTO.escapeHtml(err.message)}</div>`;
        }
    }

    function closeTraceModal() {
        const modal = document.getElementById('trace-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    document.getElementById('trace-modal').addEventListener('click', (e) => {
        if (e.target.id === 'trace-modal') closeTraceModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeTraceModal();
    });
</script>
@endpush
