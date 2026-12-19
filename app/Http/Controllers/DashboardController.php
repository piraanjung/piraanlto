<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\LotteryEntry;
use App\Models\Sender;
use App\Services\LotterySlipProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function index(Request $request, LotterySlipProcessor $processor): View
    {
        $pendingCount = count($processor->listPendingFiles());
        $geminiConfigured = trim((string) config('services.gemini.api_key', '')) !== '';

        $statusFilter = (string) $request->query('status', '');
        if ($statusFilter !== '' && !array_key_exists($statusFilter, Document::STATUSES)) {
            $statusFilter = '';
        }

        // Sender selection from left navbar: '' (all), numeric sender ID, or 'none' (unassigned)
        $senderParam = trim((string) $request->query('sender', ''));
        $selectedSender = null;
        $isUnassignedView = false;

        if ($senderParam === 'none') {
            $isUnassignedView = true;
        } elseif ($senderParam !== '' && ctype_digit($senderParam)) {
            $selectedSender = Sender::find((int) $senderParam);
            if ($selectedSender === null) {
                $senderParam = '';
            }
        } else {
            $senderParam = '';
        }

        // Build Left Navbar sender list with totals & slip counts (respects statusFilter)
        $senderAggQuery = LotteryEntry::query()
            ->join('documents', 'documents.id', '=', 'lottery_entries.document_id')
            ->select(
                'documents.sender_id',
                DB::raw('SUM(lottery_entries.amount) as total_amount'),
                DB::raw('COUNT(*) as entry_count'),
                DB::raw('COUNT(DISTINCT documents.id) as doc_count')
            )
            ->groupBy('documents.sender_id');

        if ($statusFilter !== '') {
            $senderAggQuery->where('documents.status', $statusFilter);
        }

        $senderAggRaw = $senderAggQuery->get();
        $senderStatsMap = [];
        $unassignedStats = ['total_amount' => 0, 'entry_count' => 0, 'doc_count' => 0];
        $allSendersGrandTotal = 0;
        $allSendersEntryCount = 0;

        foreach ($senderAggRaw as $row) {
            $amount = (int) $row->total_amount;
            $entries = (int) $row->entry_count;
            $docs = (int) $row->doc_count;
            $allSendersGrandTotal += $amount;
            $allSendersEntryCount += $entries;

            if ($row->sender_id === null) {
                $unassignedStats = [
                    'total_amount' => $amount,
                    'entry_count' => $entries,
                    'doc_count' => $docs,
                ];
            } else {
                $senderStatsMap[(int) $row->sender_id] = [
                    'total_amount' => $amount,
                    'entry_count' => $entries,
                    'doc_count' => $docs,
                ];
            }
        }

        $senderNavList = Sender::query()
            ->orderBy('name')
            ->get()
            ->map(function (Sender $sender) use ($senderStatsMap): array {
                $stat = $senderStatsMap[$sender->id] ?? ['total_amount' => 0, 'entry_count' => 0, 'doc_count' => 0];

                return [
                    'id' => $sender->id,
                    'name' => $sender->name,
                    'total_amount' => $stat['total_amount'],
                    'entry_count' => $stat['entry_count'],
                    'doc_count' => $stat['doc_count'],
                ];
            });

        // Query aggregated entries for the selected scope (All or specific Sender or Unassigned)
        $entryQuery = LotteryEntry::query()
            ->join('documents', 'documents.id', '=', 'lottery_entries.document_id')
            ->select(
                'lottery_entries.bet_type',
                'lottery_entries.number',
                DB::raw('SUM(lottery_entries.amount) as total_amount'),
                DB::raw('COUNT(*) as entry_count'),
                DB::raw('COUNT(DISTINCT lottery_entries.document_id) as doc_count')
            )
            ->groupBy('lottery_entries.bet_type', 'lottery_entries.number');

        if ($statusFilter !== '') {
            $entryQuery->where('documents.status', $statusFilter);
        }

        if ($selectedSender !== null) {
            $entryQuery->where('documents.sender_id', $selectedSender->id);
        } elseif ($isUnassignedView) {
            $entryQuery->whereNull('documents.sender_id');
        }

        $aggregatedRows = $entryQuery->get();

        // Initialize matrices:
        // 1) 2-digit: 00..99 with top & bottom
        $twoDigitMatrix = [];
        for ($i = 0; $i < 100; $i++) {
            $key = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $twoDigitMatrix[$key] = ['top' => 0, 'bottom' => 0];
        }

        // 2) 3-digit: rows 00..99 × cols 0..9 (hundreds digit) for 3_top, plus Tod column (3_tod) grouped by last 2 digits
        $threeDigitTopMatrix = [];
        $threeDigitTodByRow = [];
        $threeDigitColTotals = [];
        for ($col = 0; $col < 10; $col++) {
            $threeDigitColTotals[(string) $col] = 0;
        }
        for ($i = 0; $i < 100; $i++) {
            $suffix = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $threeDigitTopMatrix[$suffix] = array_fill_keys(array_map('strval', range(0, 9)), 0);
            $threeDigitTodByRow[$suffix] = [];
        }

        // 3) Running digits: 0..9 with top & bottom
        $runDigitMatrix = [];
        for ($d = 0; $d < 10; $d++) {
            $runDigitMatrix[(string) $d] = ['top' => 0, 'bottom' => 0];
        }

        $totalsByType = [];
        foreach (LotteryEntry::BET_TYPES as $key => $meta) {
            $totalsByType[$key] = [
                'meta' => $meta,
                'amount' => 0,
                'count' => 0,
                'unique' => 0,
            ];
        }

        $grandTotal = 0;
        $totalEntries = 0;
        $threeDigitActiveRows = [];

        foreach ($aggregatedRows as $row) {
            $type = (string) $row->bet_type;
            $num = (string) $row->number;
            $amount = (int) $row->total_amount;
            $count = (int) $row->entry_count;

            $grandTotal += $amount;
            $totalEntries += $count;

            if (isset($totalsByType[$type])) {
                $totalsByType[$type]['amount'] += $amount;
                $totalsByType[$type]['count'] += $count;
                $totalsByType[$type]['unique']++;
            }

            if ($type === '2_top') {
                $padded = str_pad($num, 2, '0', STR_PAD_LEFT);
                if (isset($twoDigitMatrix[$padded])) {
                    $twoDigitMatrix[$padded]['top'] += $amount;
                }
            } elseif ($type === '2_bottom') {
                $padded = str_pad($num, 2, '0', STR_PAD_LEFT);
                if (isset($twoDigitMatrix[$padded])) {
                    $twoDigitMatrix[$padded]['bottom'] += $amount;
                }
            } elseif ($type === '3_top') {
                $padded = str_pad($num, 3, '0', STR_PAD_LEFT);
                $hundreds = $padded[0];
                $suffix = substr($padded, 1, 2);
                if (isset($threeDigitTopMatrix[$suffix][$hundreds])) {
                    $threeDigitTopMatrix[$suffix][$hundreds] += $amount;
                    $threeDigitColTotals[$hundreds] += $amount;
                    $threeDigitActiveRows[$suffix] = true;
                }
            } elseif ($type === '3_tod') {
                $padded = str_pad($num, 3, '0', STR_PAD_LEFT);
                $suffix = substr($padded, 1, 2);
                if (isset($threeDigitTodByRow[$suffix])) {
                    $threeDigitTodByRow[$suffix][] = [
                        'number' => $padded,
                        'amount' => $amount,
                    ];
                    $threeDigitActiveRows[$suffix] = true;
                }
            } elseif ($type === 'run_top') {
                if (isset($runDigitMatrix[$num])) {
                    $runDigitMatrix[$num]['top'] += $amount;
                }
            } elseif ($type === 'run_bottom') {
                if (isset($runDigitMatrix[$num])) {
                    $runDigitMatrix[$num]['bottom'] += $amount;
                }
            }
        }

        // Sort Tod chips inside each row cleanly by number.
        foreach ($threeDigitTodByRow as $suffix => &$chips) {
            usort($chips, static fn (array $a, array $b): int => strcmp($a['number'], $b['number']));
        }
        unset($chips);

        $docCounts = Document::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $totalDocuments = array_sum($docCounts);

        return view('dashboard', [
            'pendingCount' => $pendingCount,
            'geminiConfigured' => $geminiConfigured,
            'statusFilter' => $statusFilter,
            'senderParam' => $senderParam,
            'selectedSender' => $selectedSender,
            'isUnassignedView' => $isUnassignedView,
            'senderNavList' => $senderNavList,
            'unassignedStats' => $unassignedStats,
            'allSendersGrandTotal' => $allSendersGrandTotal,
            'allSendersEntryCount' => $allSendersEntryCount,
            'twoDigitMatrix' => $twoDigitMatrix,
            'threeDigitTopMatrix' => $threeDigitTopMatrix,
            'threeDigitColTotals' => $threeDigitColTotals,
            'threeDigitTodByRow' => $threeDigitTodByRow,
            'threeDigitActiveRows' => $threeDigitActiveRows,
            'runDigitMatrix' => $runDigitMatrix,
            'totalsByType' => $totalsByType,
            'grandTotal' => $grandTotal,
            'totalEntries' => $totalEntries,
            'docCounts' => $docCounts,
            'totalDocuments' => $totalDocuments,
            'betTypes' => LotteryEntry::BET_TYPES,
            'statuses' => Document::STATUSES,
        ]);
    }

    public function traceNumber(Request $request, string $betType, string $number): JsonResponse
    {
        if (!array_key_exists($betType, LotteryEntry::BET_TYPES)) {
            return response()->json(['error' => 'ประเภทการแทงไม่ถูกต้อง'], 422);
        }

        $statusFilter = (string) $request->query('status', '');
        $senderParam = trim((string) $request->query('sender', ''));

        $query = LotteryEntry::query()
            ->with('document.sender')
            ->where('bet_type', $betType)
            ->where('number', $number)
            ->orderBy('document_id')
            ->orderBy('id');

        if ($statusFilter !== '' && array_key_exists($statusFilter, Document::STATUSES)) {
            $query->whereHas('document', fn ($q) => $q->where('status', $statusFilter));
        }

        if ($senderParam === 'none') {
            $query->whereHas('document', fn ($q) => $q->whereNull('sender_id'));
        } elseif ($senderParam !== '' && ctype_digit($senderParam)) {
            $query->whereHas('document', fn ($q) => $q->where('sender_id', (int) $senderParam));
        }

        $entries = $query->get();

        $grouped = $entries->groupBy('document_id')->map(function ($docEntries) {
            /** @var Document $doc */
            $doc = $docEntries->first()->document;

            return [
                'document_id' => $doc->id,
                'sender_name' => $doc->sender?->name,
                'original_name' => $doc->original_name,
                'file_name' => $doc->file_name,
                'status' => $doc->status,
                'status_label' => $doc->status_label,
                'status_badge' => $doc->status_badge,
                'processed_at' => $doc->processed_at?->format('d/m/Y H:i'),
                'image_url' => $doc->image_url,
                'document_url' => route('documents.show', ['document' => $doc->id, 'highlight' => $docEntries->first()->number]),
                'subtotal' => (int) $docEntries->sum('amount'),
                'entry_count' => $docEntries->count(),
                'amounts' => $docEntries->pluck('amount')->values()->all(),
            ];
        })->values();

        return response()->json([
            'bet_type' => $betType,
            'bet_type_label' => LotteryEntry::BET_TYPES[$betType]['label'],
            'number' => $number,
            'total_amount' => (int) $entries->sum('amount'),
            'document_count' => $grouped->count(),
            'sources' => $grouped,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $betTypeFilter = (string) $request->query('bet_type', '');
        $statusFilter = (string) $request->query('status', '');
        $senderParam = trim((string) $request->query('sender', ''));
        $search = trim((string) $request->query('q', ''));

        $query = LotteryEntry::query()
            ->join('documents', 'documents.id', '=', 'lottery_entries.document_id')
            ->select(
                'lottery_entries.bet_type',
                'lottery_entries.number',
                DB::raw('SUM(lottery_entries.amount) as total_amount'),
                DB::raw('COUNT(*) as entry_count'),
                DB::raw('COUNT(DISTINCT lottery_entries.document_id) as doc_count')
            )
            ->groupBy('lottery_entries.bet_type', 'lottery_entries.number')
            ->orderBy('lottery_entries.bet_type')
            ->orderBy('lottery_entries.number');

        if ($statusFilter !== '' && array_key_exists($statusFilter, Document::STATUSES)) {
            $query->where('documents.status', $statusFilter);
        }
        if ($senderParam === 'none') {
            $query->whereNull('documents.sender_id');
        } elseif ($senderParam !== '' && ctype_digit($senderParam)) {
            $query->where('documents.sender_id', (int) $senderParam);
        }
        if ($betTypeFilter !== '' && array_key_exists($betTypeFilter, LotteryEntry::BET_TYPES)) {
            $query->where('lottery_entries.bet_type', $betTypeFilter);
        }
        if ($search !== '') {
            $query->where('lottery_entries.number', 'like', "%{$search}%");
        }

        $rows = $query->get();
        $scopeSlug = $senderParam === 'none' ? 'unassigned-' : ($senderParam !== '' ? "sender-{$senderParam}-" : 'all-');
        $fileName = 'lottery-summary-' . $scopeSlug . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ประเภท', 'รหัสประเภท', 'ตัวเลข', 'จำนวนโพย', 'จำนวนรายการ', 'ยอดรวม (บาท)']);

            foreach ($rows as $row) {
                $label = LotteryEntry::BET_TYPES[$row->bet_type]['label'] ?? $row->bet_type;
                fputcsv($out, [
                    $label,
                    $row->bet_type,
                    "\t" . $row->number,
                    (int) $row->doc_count,
                    (int) $row->entry_count,
                    (int) $row->total_amount,
                ]);
            }

            fclose($out);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
