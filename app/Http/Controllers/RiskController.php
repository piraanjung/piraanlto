<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\LotteryEntry;
use App\Services\RiskCalculatorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RiskController extends Controller
{
    public function index(Request $request, RiskCalculatorService $calculator): View
    {
        $statusFilter = (string) $request->query('status', '');
        if ($statusFilter !== '' && !array_key_exists($statusFilter, Document::STATUSES)) {
            $statusFilter = '';
        }

        $betTypeFilter = (string) $request->query('bet_type', '');
        if ($betTypeFilter !== '' && !array_key_exists($betTypeFilter, LotteryEntry::BET_TYPES)) {
            $betTypeFilter = '';
        }

        $onlyForward = $request->boolean('only_forward');
        $plan = $calculator->calculate($statusFilter);

        $displayRows = array_values(array_filter(
            $plan['rows'],
            static function (array $row) use ($betTypeFilter, $onlyForward): bool {
                if ($betTypeFilter !== '' && $row['bet_type'] !== $betTypeFilter) {
                    return false;
                }
                if ($onlyForward && $row['forward'] <= 0) {
                    return false;
                }
                return true;
            }
        ));

        return view('risk.index', [
            'plan' => $plan,
            'displayRows' => $displayRows,
            'statusFilter' => $statusFilter,
            'betTypeFilter' => $betTypeFilter,
            'onlyForward' => $onlyForward,
            'modes' => RiskCalculatorService::MODES,
            'betTypes' => LotteryEntry::BET_TYPES,
            'statuses' => Document::STATUSES,
        ]);
    }

    public function saveRules(Request $request, RiskCalculatorService $calculator): RedirectResponse
    {
        $betTypeKeys = array_keys(LotteryEntry::BET_TYPES);
        $rulesValidation = ['rules' => ['required', 'array']];

        foreach ($betTypeKeys as $type) {
            $rulesValidation["rules.{$type}.payout_rate"] = ['required', 'numeric', 'min:0.1', 'max:100000'];
            $rulesValidation["rules.{$type}.mode"] = ['required', Rule::in(array_keys(RiskCalculatorService::MODES))];
            $rulesValidation["rules.{$type}.manual_cap"] = ['required', 'integer', 'min:0', 'max:100000000'];
            $rulesValidation["rules.{$type}.receive_discount"] = ['nullable', 'numeric', 'min:0', 'max:99'];
            $rulesValidation["rules.{$type}.forward_discount"] = ['nullable', 'numeric', 'min:0', 'max:99'];
        }

        $validated = $request->validate($rulesValidation);
        $calculator->saveRules($validated['rules']);

        return back()->with('success', 'บันทึกกติกาการกักยอดและอัตราจ่ายเรียบร้อยแล้ว');
    }

    public function exportCsv(Request $request, RiskCalculatorService $calculator): StreamedResponse
    {
        $statusFilter = (string) $request->query('status', '');
        $onlyForward = $request->boolean('only_forward', true);
        $plan = $calculator->calculate($statusFilter);
        $rows = $onlyForward ? $plan['forward_rows'] : $plan['rows'];

        $fileName = ($onlyForward ? 'lottery-forward-slip-' : 'lottery-risk-report-') . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ประเภท', 'รหัสประเภท', 'ตัวเลข', 'รับรวม (บาท)', 'กักสู้ (บาท)', 'ตัดส่งเจ้า (บาท)', 'จ่ายถ้าออก (บาท)', 'จำนวนโพย']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['meta']['label'] ?? $row['bet_type'],
                    $row['bet_type'],
                    "\t" . $row['number'],
                    $row['amount'],
                    $row['hold'],
                    $row['forward'],
                    $row['payout_if_hit'],
                    $row['doc_count'],
                ]);
            }

            fclose($out);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
