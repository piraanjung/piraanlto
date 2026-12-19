<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\LotteryEntry;
use App\Models\Sender;
use App\Services\LotteryNumberExpander;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class DocumentController extends Controller
{
    public function index(Request $request): View
    {
        $statusFilter = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $query = Document::query()
            ->with('sender')
            ->withCount('entries')
            ->withSum('entries', 'amount')
            ->latest('processed_at')
            ->latest('id');

        if ($statusFilter !== '' && array_key_exists($statusFilter, Document::STATUSES)) {
            $query->where('status', $statusFilter);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('original_name', 'like', "%{$search}%")
                    ->orWhere('file_name', 'like', "%{$search}%")
                    ->orWhere('id', $search);
            });
        }

        $documents = $query->paginate(20)->withQueryString();

        return view('documents.index', [
            'documents' => $documents,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'statuses' => Document::STATUSES,
        ]);
    }

    public function show(Request $request, Document $document): View
    {
        $document->load([
            'sender',
            'entries' => fn ($q) => $q->orderBy('bet_type')->orderBy('number')->orderBy('id'),
        ]);
        $highlight = trim((string) $request->query('highlight', ''));
        $senders = Sender::query()->orderBy('name')->get();

        $subtotals = [];
        foreach (LotteryEntry::BET_TYPES as $type => $meta) {
            $filtered = $document->entries->where('bet_type', $type);
            $subtotals[$type] = [
                'meta' => $meta,
                'count' => $filtered->count(),
                'amount' => (int) $filtered->sum('amount'),
            ];
        }

        return view('documents.show', [
            'document' => $document,
            'senders' => $senders,
            'highlight' => $highlight,
            'subtotals' => $subtotals,
            'betTypes' => LotteryEntry::BET_TYPES,
            'expandModes' => LotteryEntry::EXPAND_MODES,
            'statuses' => Document::STATUSES,
        ]);
    }

    public function updateSender(Request $request, Document $document): RedirectResponse
    {
        $validated = $request->validate([
            'sender_id' => ['nullable', 'integer', 'exists:senders,id'],
        ]);

        $document->update(['sender_id' => $validated['sender_id'] ?? null]);

        if ($document->sender_id === null && $document->is_reference) {
            $document->update(['is_reference' => false]);
        }

        return back()->with('success', 'อัปเดตลูกค้า/เจ้าของโพยเรียบร้อยแล้ว');
    }

    public function updateReference(Request $request, Document $document): RedirectResponse
    {
        $isReference = $request->boolean('is_reference');

        if ($isReference && $document->sender_id === null) {
            return back()->with('error', 'กรุณาเลือกลูกค้า/เจ้าของโพยก่อนตั้งเป็นตัวอย่างลายมือ');
        }

        $referenceJson = $document->reference_json;
        if ($request->filled('reference_json')) {
            $decoded = json_decode((string) $request->input('reference_json'), true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || !isset($decoded['items']) || !is_array($decoded['items'])) {
                return back()->with('error', 'รูปแบบ JSON ตัวอย่างไม่ถูกต้อง (ต้องมีคีย์ "items" เป็น array)');
            }
            $referenceJson = $decoded;
        } elseif ($isReference && empty($referenceJson)) {
            $referenceJson = $document->few_shot_payload;
        }

        $document->update([
            'is_reference' => $isReference,
            'reference_json' => $referenceJson,
        ]);

        $msg = $isReference
            ? "บันทึกโพย #{$document->id} เป็นตัวอย่างลายมือของ \"{$document->sender?->name}\" แล้ว (AI จะใช้อ้างอิงอัตโนมัติในโพยถัดไป)"
            : "ยกเลิกการใช้โพย #{$document->id} เป็นตัวอย่างลายมือแล้ว";

        return back()->with('success', $msg);
    }

    public function updateStatus(Request $request, Document $document): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Document::STATUSES))],
        ]);

        $document->update(['status' => $validated['status']]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'status' => $document->status,
                'status_label' => $document->status_label,
                'status_badge' => $document->status_badge,
            ]);
        }

        return back()->with('success', "อัปเดตสถานะโพย #{$document->id} เป็น \"{$document->status_label}\" เรียบร้อยแล้ว");
    }

    public function destroy(Document $document): RedirectResponse
    {
        $completePath = storage_path('app/public/lottery/Complete/' . basename($document->file_name));
        if ($document->status !== Document::STATUS_ERROR && is_file($completePath)) {
            File::delete($completePath);
        }

        $docId = $document->id;
        $document->delete();

        return redirect()->route('documents.index')->with('success', "ลบโพย #{$docId} และรายการตัวเลขที่เกี่ยวข้องแล้ว");
    }

    public function storeEntry(Request $request, Document $document, LotteryNumberExpander $expander): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'number' => ['required', 'string', 'regex:/^\d{1,3}$/'],
            'bet_type' => ['required', Rule::in(array_keys(LotteryEntry::BET_TYPES))],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'expand_mode' => ['nullable', Rule::in(LotteryNumberExpander::VALID_EXPAND_MODES)],
        ], [
            'number.regex' => 'กรุณากรอกตัวเลข 1–3 หลักเท่านั้น',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0 บาท',
        ]);

        try {
            $expanded = $expander->expand(
                $validated['number'],
                $validated['bet_type'],
                (int) $validated['amount'],
                (string) ($validated['expand_mode'] ?? 'none')
            );
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return back()->withErrors(['number' => $e->getMessage()])->withInput();
        }

        $created = $document->entries()->createMany($expanded);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'created_count' => $created->count(),
                'entries' => $created->map(fn (LotteryEntry $entry): array => [
                    'id' => $entry->id,
                    'number' => $entry->number,
                    'bet_type' => $entry->bet_type,
                    'bet_type_label' => $entry->bet_type_label,
                    'bet_type_badge' => $entry->bet_type_badge,
                    'amount' => $entry->amount,
                ])->values(),
                'summary' => $this->buildDocumentSummary($document),
            ], 201);
        }

        $count = $created->count();
        return back()->with('success', "เพิ่มรายการเรียบร้อย ({$count} เลขหลังแตกตัวเลข)");
    }

    public function updateEntry(Request $request, LotteryEntry $entry, LotteryNumberExpander $expander): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'number' => ['required', 'string', 'regex:/^\d{1,3}$/'],
            'bet_type' => ['required', Rule::in(array_keys(LotteryEntry::BET_TYPES))],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
        ], [
            'number.regex' => 'กรุณากรอกตัวเลข 1–3 หลักเท่านั้น',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0 บาท',
        ]);

        try {
            $normalized = $expander->expand(
                $validated['number'],
                $validated['bet_type'],
                (int) $validated['amount'],
                'none'
            )[0];
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return back()->withErrors(['number' => $e->getMessage()]);
        }

        $entry->update($normalized);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'entry' => [
                    'id' => $entry->id,
                    'number' => $entry->number,
                    'bet_type' => $entry->bet_type,
                    'bet_type_label' => $entry->bet_type_label,
                    'bet_type_badge' => $entry->bet_type_badge,
                    'amount' => $entry->amount,
                ],
                'summary' => $this->buildDocumentSummary($entry->document),
            ]);
        }

        return back()->with('success', 'บันทึกการแก้ไขรายการเรียบร้อยแล้ว');
    }

    public function destroyEntry(Request $request, LotteryEntry $entry): JsonResponse|RedirectResponse
    {
        $document = $entry->document;
        $entry->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'summary' => $this->buildDocumentSummary($document),
            ]);
        }

        return back()->with('success', 'ลบรายการตัวเลขแล้ว');
    }

    /**
     * @return array{total_amount: int, entry_count: int, subtotals: array<string, array{count: int, amount: int}>}
     */
    private function buildDocumentSummary(Document $document): array
    {
        $entries = $document->entries()->get();
        $subtotals = [];

        foreach (array_keys(LotteryEntry::BET_TYPES) as $type) {
            $filtered = $entries->where('bet_type', $type);
            $subtotals[$type] = [
                'count' => $filtered->count(),
                'amount' => (int) $filtered->sum('amount'),
            ];
        }

        return [
            'total_amount' => (int) $entries->sum('amount'),
            'entry_count' => $entries->count(),
            'subtotals' => $subtotals,
        ];
    }
}
