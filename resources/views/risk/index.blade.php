@extends('layouts.app')

@section('title', 'คำนวณกักยอด / ตัดส่งเจ้ามือใหญ่')

@section('content')
<div class="space-y-6">
    <!-- Header & Status Scope -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">คำนวณกักยอด / ตัดส่งเจ้ามือใหญ่</h1>
            <p class="text-sm text-slate-500 mt-0.5">หั่นยอดหัวโตด้วยเพดานต่อช่อง (Per-number Cap) เพื่อกันขาดทุนจากเลขกระจุกตัว และสร้างใบตัดส่งได้ทันที</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach(['' => 'ทุกสถานะโพย', 'verified' => 'เฉพาะยืนยันแล้ว', 'pending_review' => 'เฉพาะรอตรวจ'] as $val => $label)
                <a href="{{ route('risk.index', array_filter(['status' => $val, 'bet_type' => $betTypeFilter, 'only_forward' => $onlyForward ? 1 : null])) }}"
                   class="px-3 py-1.5 rounded-xl text-xs font-semibold border transition {{ $statusFilter === $val ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    <!-- Top Grand KPI Strip -->
    @php
        $totals = $plan['totals'];
        $overallSafe = $totals['worst_case_net'] >= 0;
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">ยอดรับรวมหน้าโพย</div>
            <div class="text-2xl font-bold text-slate-900 tabular-nums mt-1">{{ number_format($totals['received']) }} <span class="text-xs font-normal text-slate-500">฿</span></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm">
            <div class="text-xs font-semibold text-sky-700">ยอดกักสู้รวม (เก็บเอง)</div>
            <div class="text-2xl font-bold text-sky-700 tabular-nums mt-1">{{ number_format($totals['hold']) }} <span class="text-xs font-normal text-slate-500">฿</span></div>
            <div class="text-[11px] text-slate-400 mt-0.5 tabular-nums">สุทธิหลังส่วนลด: {{ number_format($totals['net_hold_cash']) }}฿</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm">
            <div class="text-xs font-semibold text-amber-700">ยอดตัดส่งเจ้ามือใหญ่</div>
            <div class="text-2xl font-bold text-amber-700 tabular-nums mt-1">{{ number_format($totals['forward']) }} <span class="text-xs font-normal text-slate-500">฿</span></div>
            <div class="text-[11px] text-slate-400 mt-0.5 tabular-nums">{{ $totals['forward_count'] }} เลข • ส่วนต่างค่าคอม {{ $totals['forward_commission_profit'] >= 0 ? '+' : '' }}{{ number_format($totals['forward_commission_profit']) }}฿</div>
        </div>
        <div class="bg-white border rounded-2xl p-4 shadow-sm {{ $overallSafe ? 'border-emerald-300 bg-emerald-50/40' : 'border-rose-300 bg-rose-50/40' }}">
            <div class="text-xs font-semibold {{ $overallSafe ? 'text-emerald-800' : 'text-rose-800' }}">กำไรขั้นต่ำรวมทุกประเภท</div>
            <div class="text-2xl font-bold tabular-nums mt-1 {{ $overallSafe ? 'text-emerald-700' : 'text-rose-700' }}">
                {{ $totals['worst_case_net'] >= 0 ? '+' : '' }}{{ number_format($totals['worst_case_net']) }} <span class="text-xs font-normal">฿</span>
            </div>
            <div class="text-[11px] mt-0.5 {{ $overallSafe ? 'text-emerald-700' : 'text-rose-700' }}">
                {{ $overallSafe ? 'ออกเลขไหนก็ไม่ขาดทุน (คิดแยกประเภท)' : 'มีความเสี่ยงขาดทุนถ้าออกเลขสูงสุด' }}
            </div>
        </div>
    </div>

    <!-- Per-Bet-Type Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach($plan['by_type'] as $typeKey => $item)
            @php
                $isActive = $betTypeFilter === $typeKey;
                $hasData = $item['total_received'] > 0;
            @endphp
            <a href="{{ route('risk.index', array_filter(['status' => $statusFilter, 'bet_type' => $isActive ? '' : $typeKey, 'only_forward' => $onlyForward ? 1 : null])) }}"
               class="bg-white rounded-2xl p-4 border shadow-sm transition space-y-3 hover:border-slate-300 {{ $isActive ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-slate-200' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-sm {{ $item['meta']['accent'] }}">{{ $item['meta']['label'] }}</span>
                    @if($hasData)
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $item['is_safe'] ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                            {{ $item['is_safe'] ? '✓ ไม่ขาดทุน' : '⚠ เสี่ยงขาดทุน' }}
                        </span>
                    @else
                        <span class="text-[11px] text-slate-400">ไม่มียอด</span>
                    @endif
                </div>
                <div class="grid grid-cols-3 gap-2 text-center bg-slate-50 rounded-xl p-2.5">
                    <div>
                        <div class="text-[10px] text-slate-500">เพดานกัก</div>
                        <div class="font-mono font-bold text-sm text-slate-900 tabular-nums">{{ number_format($item['effective_cap']) }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] text-sky-700">กักสู้</div>
                        <div class="font-mono font-bold text-sm text-sky-700 tabular-nums">{{ number_format($item['total_hold']) }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] text-amber-700">ตัดส่ง</div>
                        <div class="font-mono font-bold text-sm text-amber-700 tabular-nums">{{ number_format($item['total_forward']) }}</div>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-600 tabular-nums">
                    <span>
                        จ่ายสูงสุด ({{ $item['max_hold_number'] ?? '-' }} × {{ rtrim(rtrim(number_format($item['rule']['payout_rate'], 2), '0'), '.') }}):
                        <strong class="text-slate-800">{{ number_format($item['worst_case_payout']) }}฿</strong>
                    </span>
                    <span class="font-bold {{ $item['worst_case_net'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                        {{ $item['worst_case_net'] >= 0 ? '+' : '' }}{{ number_format($item['worst_case_net']) }}฿
                    </span>
                </div>
            </a>
        @endforeach
    </div>

    <!-- Configurable Rules Form -->
    <details class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden" open>
        <summary class="px-5 py-4 cursor-pointer flex items-center justify-between list-none hover:bg-slate-50/70">
            <div>
                <h2 class="font-bold text-sm text-slate-900">ตั้งค่าอัตราจ่ายและสูตรกักยอด (แยกทั้ง 6 ประเภท)</h2>
                <p class="text-xs text-slate-500 mt-0.5">เลือกใช้ <strong>Water-filling</strong> เพื่อหาเพดานสูงสุดที่ไม่ขาดทุนอัตโนมัติ หรือ <strong>สัดส่วนปลอดภัย</strong> / <strong>กำหนดเอง</strong></p>
            </div>
            <span class="text-xs text-slate-400">ซ่อน/แสดง ▾</span>
        </summary>
        <form action="{{ route('risk.rules') }}" method="POST" class="border-t border-slate-100 p-5 space-y-4">
            @csrf
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-semibold">
                        <tr>
                            <th class="px-3 py-2.5 text-left">ประเภท</th>
                            <th class="px-3 py-2.5 text-right">จ่ายบาทละ</th>
                            <th class="px-3 py-2.5 text-left">โหมดคำนวณเพดาน</th>
                            <th class="px-3 py-2.5 text-right">เพดานกำหนดเอง (฿)</th>
                            <th class="px-3 py-2.5 text-right">ลดลูกค้า (%)</th>
                            <th class="px-3 py-2.5 text-right">ลดส่งเจ้า (%)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($betTypes as $typeKey => $meta)
                            @php $rule = $plan['rules'][$typeKey]; @endphp
                            <tr>
                                <td class="px-3 py-2.5 whitespace-nowrap font-semibold {{ $meta['accent'] }}">{{ $meta['label'] }}</td>
                                <td class="px-3 py-2.5">
                                    <input type="number" step="0.1" min="0.1" name="rules[{{ $typeKey }}][payout_rate]" value="{{ $rule['payout_rate'] }}" required
                                           class="w-24 ml-auto block text-right rounded-lg border border-slate-300 px-2 py-1 font-mono outline-none focus:border-emerald-500">
                                </td>
                                <td class="px-3 py-2.5">
                                    <select name="rules[{{ $typeKey }}][mode]"
                                            class="w-full min-w-[230px] rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs outline-none focus:border-emerald-500">
                                        @foreach($modes as $modeKey => $modeLabel)
                                            <option value="{{ $modeKey }}" @selected($rule['mode'] === $modeKey)>{{ $modeLabel }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="number" step="1" min="0" name="rules[{{ $typeKey }}][manual_cap]" value="{{ $rule['manual_cap'] }}" required
                                           class="w-24 ml-auto block text-right rounded-lg border border-slate-300 px-2 py-1 font-mono outline-none focus:border-emerald-500">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="number" step="0.1" min="0" max="99" name="rules[{{ $typeKey }}][receive_discount]" value="{{ $rule['receive_discount'] }}"
                                           class="w-20 ml-auto block text-right rounded-lg border border-slate-300 px-2 py-1 font-mono outline-none focus:border-emerald-500">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="number" step="0.1" min="0" max="99" name="rules[{{ $typeKey }}][forward_discount]" value="{{ $rule['forward_discount'] }}"
                                           class="w-20 ml-auto block text-right rounded-lg border border-slate-300 px-2 py-1 font-mono outline-none focus:border-emerald-500">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2">
                <p class="text-[11px] text-slate-500">
                    * โหมด <strong>Water-filling</strong> จะหาค่าเพดาน <code>C</code> สูงสุดที่ทำให้ <code>เงินกักรวมสุทธิ ≥ C × อัตราจ่าย</code>
                </p>
                <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition cursor-pointer shrink-0">
                    บันทึกและคำนวณใหม่
                </button>
            </div>
        </form>
    </details>

    <!-- Forward Slip Ready to Copy for LINE -->
    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm text-slate-900">ใบตัดส่งเจ้ามือใหญ่ (เฉพาะส่วนเกินที่ต้องส่งออก)</h2>
                <p class="text-xs text-slate-500 mt-0.5">รวม {{ $totals['forward_count'] }} เลข • ยอดส่งรวม {{ number_format($totals['forward']) }} บาท</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="button"
                        onclick="copyForwardText()"
                        @disabled($plan['forward_line_text'] === '')
                        class="px-3.5 py-2 rounded-xl bg-green-600 hover:bg-green-700 disabled:opacity-40 text-white text-xs font-semibold transition cursor-pointer">
                    คัดลอกส่ง LINE
                </button>
                <a href="{{ route('risk.export', ['status' => $statusFilter, 'only_forward' => 1]) }}"
                   class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition">
                    CSV ใบตัดส่ง
                </a>
                <a href="{{ route('risk.export', ['status' => $statusFilter, 'only_forward' => 0]) }}"
                   class="px-3.5 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-medium transition">
                    CSV ทั้งหมด
                </a>
            </div>
        </div>

        @if($plan['forward_line_text'] !== '')
            <textarea id="forward-line-text" readonly rows="6"
                      class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 font-mono text-xs text-slate-800 outline-none">{{ $plan['forward_line_text'] }}</textarea>
        @else
            <div class="rounded-xl border border-dashed border-emerald-200 bg-emerald-50/50 p-4 text-center text-xs text-emerald-800">
                ไม่มียอดเกินเพดานที่ต้องตัดส่งเจ้ามือใหญ่ตามกติกาปัจจุบัน
            </div>
        @endif
    </div>

    <!-- Detailed Number Table -->
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 class="font-bold text-sm text-slate-900">รายละเอียดรายตัวเลข (รับรวม / กักสู้ / ตัดส่ง)</h2>
            <div class="flex items-center gap-2 text-xs">
                <a href="{{ route('risk.index', array_filter(['status' => $statusFilter, 'bet_type' => $betTypeFilter])) }}"
                   class="px-3 py-1 rounded-full font-medium {{ !$onlyForward ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    ทั้งหมด
                </a>
                <a href="{{ route('risk.index', array_filter(['status' => $statusFilter, 'bet_type' => $betTypeFilter, 'only_forward' => 1])) }}"
                   class="px-3 py-1 rounded-full font-medium {{ $onlyForward ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-800 hover:bg-amber-100' }}">
                    เฉพาะมีตัดส่ง ({{ $totals['forward_count'] }})
                </a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-semibold">
                    <tr>
                        <th class="px-5 py-3 text-left">ตัวเลข</th>
                        <th class="px-4 py-3 text-left">ประเภท</th>
                        <th class="px-4 py-3 text-right">รับรวม (฿)</th>
                        <th class="px-4 py-3 text-right">กักสู้ (฿)</th>
                        <th class="px-4 py-3 text-right">ตัดส่งเจ้า (฿)</th>
                        <th class="px-4 py-3 text-right">จ่ายถ้าออก (฿)</th>
                        <th class="px-5 py-3 text-center">ต้นฉบับ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($displayRows as $row)
                        <tr class="{{ $row['forward'] > 0 ? 'bg-amber-50/40' : '' }} hover:bg-slate-50/80 transition">
                            <td class="px-5 py-2.5 font-mono font-bold text-base text-slate-900">{{ $row['number'] }}</td>
                            <td class="px-4 py-2.5">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ring-1 ring-inset {{ $row['meta']['badge'] }}">
                                    {{ $row['meta']['label'] }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-right font-semibold text-slate-900 tabular-nums">{{ number_format($row['amount']) }}</td>
                            <td class="px-4 py-2.5 text-right font-semibold text-sky-700 tabular-nums">{{ number_format($row['hold']) }}</td>
                            <td class="px-4 py-2.5 text-right font-bold tabular-nums {{ $row['forward'] > 0 ? 'text-amber-700' : 'text-slate-300' }}">
                                {{ $row['forward'] > 0 ? number_format($row['forward']) : '-' }}
                            </td>
                            <td class="px-4 py-2.5 text-right text-slate-600 tabular-nums">{{ number_format($row['payout_if_hit']) }}</td>
                            <td class="px-5 py-2.5 text-center">
                                <a href="{{ route('dashboard', ['q' => $row['number'], 'bet_type' => $row['bet_type'], 'status' => $statusFilter]) }}"
                                   class="text-xs font-medium text-emerald-700 hover:underline">
                                    {{ $row['doc_count'] }} โพย →
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center text-sm text-slate-500">ไม่พบรายการตัวเลขตามเงื่อนไขที่เลือก</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function copyForwardText() {
        const el = document.getElementById('forward-line-text');
        if (!el) return;
        navigator.clipboard.writeText(el.value).then(() => {
            LOTTO.toast('คัดลอกรายการตัดส่งสำหรับวางใน LINE แล้ว');
        });
    }
</script>
@endpush
