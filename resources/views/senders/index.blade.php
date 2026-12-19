@extends('layouts.app')

@section('title', 'โปรไฟล์ลูกค้า & ลายมือ')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-xl font-bold text-slate-900">โปรไฟล์ลูกค้า &amp; เอกลักษณ์ลายมือ</h1>
        <p class="text-sm text-slate-500 mt-0.5">
            สอน AI แค่ครั้งเดียวต่อลูกค้า — ระบบจะแนบ <strong>โน้ตแพทเทิร์น</strong> และ <strong>รูปโพยตัวอย่างที่ตรวจแล้ว (สูงสุด 3 ใบ)</strong> ไปให้ Gemini อัตโนมัติทุกครั้งที่อ่านโพยของคนนั้น
        </p>
    </div>

    <!-- Create Sender Profile Form -->
    <form action="{{ route('senders.store') }}" method="POST" class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
        @csrf
        <div class="font-bold text-sm text-slate-900">+ เพิ่มโปรไฟล์ลูกค้าใหม่</div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">ชื่อลูกค้า / ผู้ส่งโพย <span class="text-rose-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="เช่น เจ๊แดง, ลุงสม"
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">ชื่อโฟลเดอร์ย่อยใน Before/</label>
                <input type="text" name="folder_name" value="{{ old('folder_name') }}" placeholder="เว้นว่างเพื่อใช้ตามชื่อลูกค้า"
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">LINE User ID <span class="text-slate-400 font-normal">(ถ้ามี / Webhook เติมให้อัตโนมัติ)</span></label>
                <input type="text" name="line_user_id" value="{{ old('line_user_id') }}" placeholder="Uxxxxxxxx..."
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
            </div>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">กติกาการเขียน &amp; เอกลักษณ์ลายมือ (กรอกครั้งเดียว AI จะจำไปใช้ทุกโพย)</label>
            <textarea name="pattern_notes" rows="3"
                      placeholder="ตัวอย่าง:&#10;- ใช้เครื่องหมาย * แทน x (เช่น 23=20*20 หมายถึง บน 20 ล่าง 20)&#10;- เลข 0 มักเขียนไม่ปิดวงคล้ายเลข 8 แต่เลข 8 จะมีขีดไขว้ชัดเจน&#10;- เลข 7 มีขีดกลางเสมอ&#10;- ถ้าไม่ระบุ บ/ล ให้ถือเป็น 2 ตัวบน อย่างเดียว"
                      class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">{{ old('pattern_notes') }}</textarea>
        </div>
        <div class="flex items-center justify-between gap-3">
            <p class="text-xs text-slate-500">ระบบจะสร้างโฟลเดอร์ <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">storage/app/public/lottery/Before/{ชื่อโฟลเดอร์}/</code> ให้อัตโนมัติ</p>
            <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition cursor-pointer shrink-0">
                สร้างโปรไฟล์
            </button>
        </div>
    </form>

    <!-- Existing Sender Profiles -->
    <div class="space-y-4">
        @forelse($senders as $sender)
            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-bold text-slate-900">{{ $sender->name }}</h2>
                            <span class="text-xs font-mono bg-slate-100 text-slate-600 px-2 py-0.5 rounded-md">
                                Before/{{ $sender->effective_folder }}/
                            </span>
                            @if($sender->line_user_id)
                                <span class="text-xs font-mono bg-green-50 text-green-700 ring-1 ring-inset ring-green-600/20 px-2 py-0.5 rounded-full">
                                    LINE เชื่อมแล้ว
                                </span>
                            @endif
                            <span class="text-xs bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/20 px-2 py-0.5 rounded-full font-medium tabular-nums">
                                ★ {{ $sender->reference_count }} ตัวอย่างลายมือ
                            </span>
                            <span class="text-xs bg-slate-50 text-slate-600 ring-1 ring-inset ring-slate-300 px-2 py-0.5 rounded-full tabular-nums">
                                {{ $sender->documents_count }} โพยทั้งหมด
                            </span>
                        </div>
                        <p class="text-xs text-slate-500">
                            หากต้องการเพิ่มรูปตัวอย่างลายมือ ให้เปิดหน้าตรวจสอบโพยของลูกค้ารายนี้แล้วกด <strong>"ใช้เป็นตัวอย่างลายมือ"</strong>
                        </p>
                    </div>
                    <form action="{{ route('senders.destroy', $sender) }}" method="POST"
                          onsubmit="return confirm('ยืนยันลบโปรไฟล์ลูกค้า {{ $sender->name }}? (โพยเดิมในระบบจะไม่ถูกลบ)');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-3 py-1.5 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 text-xs font-medium transition cursor-pointer">
                            ลบโปรไฟล์
                        </button>
                    </form>
                </div>

                <form action="{{ route('senders.update', $sender) }}" method="POST" class="pt-3 border-t border-slate-100 space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-medium text-slate-500 mb-1">ชื่อลูกค้า</label>
                            <input type="text" name="name" value="{{ $sender->name }}" required
                                   class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-500 mb-1">โฟลเดอร์ย่อยใน Before/</label>
                            <input type="text" name="folder_name" value="{{ $sender->effective_folder }}"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-sm font-mono focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-500 mb-1">LINE User ID</label>
                            <input type="text" name="line_user_id" value="{{ $sender->line_user_id }}" placeholder="Uxxxxxxxx..."
                                   class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-sm font-mono focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">โน้ตกติกา &amp; เอกลักษณ์ลายมือ</label>
                        <textarea name="pattern_notes" rows="3"
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none">{{ $sender->pattern_notes }}</textarea>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition cursor-pointer">
                            บันทึกการแก้ไข
                        </button>
                    </div>
                </form>
            </div>
        @empty
            <div class="bg-white border border-slate-200 rounded-2xl p-12 text-center">
                <div class="font-semibold text-slate-700 text-sm">ยังไม่มีโปรไฟล์ลูกค้า</div>
                <p class="text-xs text-slate-500 mt-1">เพิ่มชื่อลูกค้าและโน้ตลักษณะลายมือด้านบน เพื่อให้ AI จำรูปแบบการเขียนของแต่ละคนได้อัตโนมัติ</p>
            </div>
        @endforelse
    </div>
</div>
@endsection
