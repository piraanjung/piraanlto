@extends('layouts.app')

@section('title', 'รายการโพยทั้งหมด')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">รายการโพยที่ประมวลผลแล้ว</h1>
            <p class="text-sm text-slate-500 mt-0.5">คลิกที่โพยเพื่อตรวจสอบตัวเลขเทียบกับรูปต้นฉบับในโฟลเดอร์ Complete แบบเคียงข้างกัน</p>
        </div>
        <a href="{{ route('queue.index') }}" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition shrink-0 text-center">
            + เพิ่มโพยใหม่
        </a>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('documents.index') }}" class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm flex flex-col sm:flex-row gap-3">
        <input type="text" name="q" value="{{ $search }}" placeholder="ค้นหาจากเลข #ID หรือชื่อไฟล์..."
               class="flex-1 rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
        <select name="status" class="sm:w-48 rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
            <option value="">ทุกสถานะ</option>
            @foreach($statuses as $key => $meta)
                <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $meta['label'] }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-medium transition cursor-pointer">ค้นหา</button>
    </form>

    <!-- Table -->
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-semibold">
                    <tr>
                        <th class="px-5 py-3 text-left">โพย / รูป</th>
                        <th class="px-4 py-3 text-left">ชื่อไฟล์เดิม / Complete</th>
                        <th class="px-4 py-3 text-center">สถานะ</th>
                        <th class="px-4 py-3 text-right">จำนวนเลข</th>
                        <th class="px-4 py-3 text-right">ยอดรวม (บาท)</th>
                        <th class="px-4 py-3 text-left">ประมวลผลเมื่อ</th>
                        <th class="px-5 py-3 text-right">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($documents as $doc)
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-3 whitespace-nowrap">
                                <a href="{{ route('documents.show', $doc) }}" class="flex items-center gap-3 group">
                                    <div class="w-12 h-12 rounded-lg bg-slate-100 overflow-hidden border border-slate-200 shrink-0">
                                        @if($doc->status !== 'error' || $doc->has_complete_image)
                                            <img src="{{ $doc->image_url }}" alt="{{ $doc->original_name }}" class="w-full h-full object-cover" loading="lazy">
                                        @else
                                            <div class="w-full h-full flex items-center justify-center text-[10px] font-bold text-rose-500">ERR</div>
                                        @endif
                                    </div>
                                    <span class="font-bold text-slate-900 group-hover:text-emerald-700">#{{ $doc->id }}</span>
                                </a>
                            </td>
                            <td class="px-4 py-3 max-w-xs">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-medium text-slate-900 truncate" title="{{ $doc->original_name }}">{{ $doc->original_name }}</span>
                                    @if($doc->is_reference)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">★ ตัวอย่าง</span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                    @if($doc->sender)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 text-[10px] font-medium">{{ $doc->sender->name }}</span>
                                    @endif
                                    @if($doc->source_label)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded ring-1 ring-inset text-[10px] font-medium {{ $doc->source_badge }}">{{ $doc->source_label }}</span>
                                    @endif
                                    <span class="text-xs text-slate-400 font-mono truncate" title="{{ $doc->file_name }}">{{ $doc->file_name }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium ring-1 ring-inset {{ $doc->status_badge }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $doc->status_dot }}"></span>
                                    {{ $doc->status_label }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($doc->entries_count) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums font-bold text-slate-900">{{ number_format($doc->total_amount) }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-xs text-slate-500 tabular-nums">{{ $doc->processed_at?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td class="px-5 py-3 whitespace-nowrap text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ route('documents.show', $doc) }}" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium transition">
                                        ตรวจสอบ
                                    </a>
                                    <form action="{{ route('documents.destroy', $doc) }}" method="POST"
                                          onsubmit="return confirm('ยืนยันลบโพย #{{ $doc->id }} และรายการตัวเลขทั้งหมดในโพยนี้?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 text-xs font-medium transition cursor-pointer">
                                            ลบ
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center text-sm text-slate-500">
                                ยังไม่มีโพยในระบบ
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($documents->hasPages())
            <div class="px-5 py-3 border-t border-slate-100">
                {{ $documents->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
