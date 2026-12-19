<?php

namespace App\Http\Controllers;

use App\Models\Sender;
use App\Services\LotterySlipProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SenderController extends Controller
{
    public function index(): View
    {
        $senders = Sender::query()
            ->withCount([
                'documents',
                'documents as reference_count' => fn ($q) => $q->where('is_reference', true),
            ])
            ->orderBy('name')
            ->get();

        return view('senders.index', [
            'senders' => $senders,
        ]);
    }

    public function store(Request $request, LotterySlipProcessor $processor): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:senders,name'],
            'folder_name' => ['nullable', 'string', 'max:100', 'unique:senders,folder_name'],
            'line_user_id' => ['nullable', 'string', 'max:120', 'unique:senders,line_user_id'],
            'pattern_notes' => ['nullable', 'string', 'max:3000'],
        ], [
            'name.required' => 'กรุณาระบุชื่อลูกค้า/ผู้ส่งโพย',
            'name.unique' => 'มีชื่อลูกค้านี้อยู่แล้วในระบบ',
            'folder_name.unique' => 'ชื่อโฟลเดอร์ย่อยนี้ถูกใช้แล้ว',
            'line_user_id.unique' => 'LINE User ID นี้ผูกกับลูกค้ารายอื่นแล้ว',
        ]);

        $folderName = trim((string) ($validated['folder_name'] ?? ''));
        $folderName = $folderName !== ''
            ? Sender::sanitizeFolderName($folderName)
            : Sender::sanitizeFolderName($validated['name']);

        $sender = Sender::create([
            'name' => trim($validated['name']),
            'folder_name' => $folderName,
            'line_user_id' => trim((string) ($validated['line_user_id'] ?? '')) ?: null,
            'pattern_notes' => isset($validated['pattern_notes']) ? trim($validated['pattern_notes']) : null,
        ]);

        File::ensureDirectoryExists($processor->beforeDirectory() . DIRECTORY_SEPARATOR . $sender->effective_folder);

        return back()->with('success', "สร้างโปรไฟล์ลูกค้า \"{$sender->name}\" และโฟลเดอร์ Before/{$sender->effective_folder} แล้ว");
    }

    public function update(Request $request, Sender $sender, LotterySlipProcessor $processor): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('senders', 'name')->ignore($sender->id)],
            'folder_name' => ['nullable', 'string', 'max:100', Rule::unique('senders', 'folder_name')->ignore($sender->id)],
            'line_user_id' => ['nullable', 'string', 'max:120', Rule::unique('senders', 'line_user_id')->ignore($sender->id)],
            'pattern_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $folderName = trim((string) ($validated['folder_name'] ?? ''));
        $folderName = $folderName !== ''
            ? Sender::sanitizeFolderName($folderName)
            : Sender::sanitizeFolderName($validated['name']);

        $sender->update([
            'name' => trim($validated['name']),
            'folder_name' => $folderName,
            'line_user_id' => trim((string) ($validated['line_user_id'] ?? '')) ?: null,
            'pattern_notes' => isset($validated['pattern_notes']) ? trim($validated['pattern_notes']) : null,
        ]);

        File::ensureDirectoryExists($processor->beforeDirectory() . DIRECTORY_SEPARATOR . $sender->effective_folder);

        return back()->with('success', "บันทึกโปรไฟล์ลายมือ \"{$sender->name}\" เรียบร้อยแล้ว");
    }

    public function destroy(Sender $sender): RedirectResponse
    {
        $name = $sender->name;
        $sender->delete();

        return back()->with('success', "ลบโปรไฟล์ลูกค้า \"{$name}\" แล้ว (โพยเดิมจะยังคงอยู่)");
    }
}
