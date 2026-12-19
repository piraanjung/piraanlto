<?php

namespace App\Services;

use App\Models\Document;
use App\Models\LotteryEntry;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class RiskCalculatorService
{
    public const SETTING_KEY = 'risk_rules_json';

    public const MODES = [
        'zero_risk' => 'จุดปลอดภัยไม่ขาดทุนอัตโนมัติ (Water-filling)',
        'safety_ratio' => 'สัดส่วนปลอดภัยตามอัตราจ่าย (ยอดรวม × อัตราจ่าย% ÷ จำนวนช่อง)',
        'manual' => 'กำหนดเพดานต่อเลขเอง (Manual Cap)',
    ];

    /**
     * @return array<string, array{payout_rate: float, mode: string, manual_cap: int, receive_discount: float, forward_discount: float}>
     */
    public function defaultRules(): array
    {
        return [
            '2_top' => ['payout_rate' => 70.0, 'mode' => 'zero_risk', 'manual_cap' => 70, 'receive_discount' => 0.0, 'forward_discount' => 0.0],
            '2_bottom' => ['payout_rate' => 70.0, 'mode' => 'zero_risk', 'manual_cap' => 70, 'receive_discount' => 0.0, 'forward_discount' => 0.0],
            '3_top' => ['payout_rate' => 500.0, 'mode' => 'zero_risk', 'manual_cap' => 20, 'receive_discount' => 0.0, 'forward_discount' => 0.0],
            '3_tod' => ['payout_rate' => 100.0, 'mode' => 'zero_risk', 'manual_cap' => 50, 'receive_discount' => 0.0, 'forward_discount' => 0.0],
            'run_top' => ['payout_rate' => 3.2, 'mode' => 'zero_risk', 'manual_cap' => 500, 'receive_discount' => 0.0, 'forward_discount' => 0.0],
            'run_bottom' => ['payout_rate' => 4.2, 'mode' => 'zero_risk', 'manual_cap' => 500, 'receive_discount' => 0.0, 'forward_discount' => 0.0],
        ];
    }

    /**
     * @return array<string, array{payout_rate: float, mode: string, manual_cap: int, receive_discount: float, forward_discount: float}>
     */
    public function getRules(): array
    {
        $defaults = $this->defaultRules();
        $raw = Setting::getValue(self::SETTING_KEY);
        if (!is_string($raw) || trim($raw) === '') {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        foreach ($defaults as $type => $defaultRule) {
            if (!isset($decoded[$type]) || !is_array($decoded[$type])) {
                continue;
            }
            $saved = $decoded[$type];
            $mode = (string) ($saved['mode'] ?? $defaultRule['mode']);
            if (!array_key_exists($mode, self::MODES)) {
                $mode = $defaultRule['mode'];
            }

            $defaults[$type] = [
                'payout_rate' => max(0.1, (float) ($saved['payout_rate'] ?? $defaultRule['payout_rate'])),
                'mode' => $mode,
                'manual_cap' => max(0, (int) ($saved['manual_cap'] ?? $defaultRule['manual_cap'])),
                'receive_discount' => min(99.0, max(0.0, (float) ($saved['receive_discount'] ?? $defaultRule['receive_discount']))),
                'forward_discount' => min(99.0, max(0.0, (float) ($saved['forward_discount'] ?? $defaultRule['forward_discount']))),
            ];
        }

        return $defaults;
    }

    /**
     * @param  array<string, array<string, mixed>>  $inputRules
     */
    public function saveRules(array $inputRules): void
    {
        $defaults = $this->defaultRules();
        $normalized = [];

        foreach ($defaults as $type => $defaultRule) {
            $row = $inputRules[$type] ?? [];
            $mode = (string) ($row['mode'] ?? $defaultRule['mode']);
            if (!array_key_exists($mode, self::MODES)) {
                $mode = $defaultRule['mode'];
            }

            $normalized[$type] = [
                'payout_rate' => max(0.1, round((float) ($row['payout_rate'] ?? $defaultRule['payout_rate']), 2)),
                'mode' => $mode,
                'manual_cap' => max(0, (int) ($row['manual_cap'] ?? $defaultRule['manual_cap'])),
                'receive_discount' => min(99.0, max(0.0, round((float) ($row['receive_discount'] ?? 0), 2))),
                'forward_discount' => min(99.0, max(0.0, round((float) ($row['forward_discount'] ?? 0), 2))),
            ];
        }

        Setting::setValue(self::SETTING_KEY, json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Calculate exact hold-vs-forward plan across all 6 bet types from database entries.
     *
     * @return array{
     *     status_filter: string,
     *     rules: array<string, array<string, mixed>>,
     *     by_type: array<string, array<string, mixed>>,
     *     rows: array<int, array<string, mixed>>,
     *     forward_rows: array<int, array<string, mixed>>,
     *     totals: array<string, float|int>,
     *     forward_line_text: string
     * }
     */
    public function calculate(string $statusFilter = '', ?array $rulesOverride = null): array
    {
        $rules = $rulesOverride ?? $this->getRules();

        $query = LotteryEntry::query()
            ->join('documents', 'documents.id', '=', 'lottery_entries.document_id')
            ->select(
                'lottery_entries.bet_type',
                'lottery_entries.number',
                DB::raw('SUM(lottery_entries.amount) as total_amount'),
                DB::raw('COUNT(DISTINCT lottery_entries.document_id) as doc_count')
            )
            ->groupBy('lottery_entries.bet_type', 'lottery_entries.number');

        if ($statusFilter !== '' && array_key_exists($statusFilter, Document::STATUSES)) {
            $query->where('documents.status', $statusFilter);
        }

        $grouped = $query->get()->groupBy('bet_type');

        $byType = [];
        $allRows = [];
        $forwardRows = [];

        $grandReceived = 0;
        $grandHold = 0;
        $grandForward = 0;
        $grandNetHoldCash = 0.0;
        $grandCommissionProfit = 0.0;
        $grandWorstPayout = 0.0;
        $grandWorstNet = 0.0;

        foreach (LotteryEntry::BET_TYPES as $type => $meta) {
            $rule = $rules[$type];
            $items = $grouped->get($type, collect())
                ->map(fn ($r): array => [
                    'number' => (string) $r->number,
                    'amount' => (int) $r->total_amount,
                    'doc_count' => (int) $r->doc_count,
                ])
                ->all();

            $typePlan = $this->calculateForType($type, $items, $rule);
            $byType[$type] = array_merge($typePlan, ['meta' => $meta, 'rule' => $rule]);

            foreach ($typePlan['rows'] as $row) {
                $row['meta'] = $meta;
                $allRows[] = $row;
                if ($row['forward'] > 0) {
                    $forwardRows[] = $row;
                }
            }

            $grandReceived += $typePlan['total_received'];
            $grandHold += $typePlan['total_hold'];
            $grandForward += $typePlan['total_forward'];
            $grandNetHoldCash += $typePlan['net_hold_cash'];
            $grandCommissionProfit += $typePlan['forward_commission_profit'];
            $grandWorstPayout += $typePlan['worst_case_payout'];
            $grandWorstNet += $typePlan['worst_case_net'];
        }

        // Build clean LINE copy-paste summary grouped by bet_type.
        $lineSections = [];
        foreach (LotteryEntry::BET_TYPES as $type => $meta) {
            $typeForward = array_filter($forwardRows, static fn (array $r): bool => $r['bet_type'] === $type);
            if (empty($typeForward)) {
                continue;
            }
            $lines = ["[{$meta['label']}] รวมส่ง " . number_format((int) $byType[$type]['total_forward']) . '฿'];
            foreach ($typeForward as $r) {
                $lines[] = "{$r['number']}={$r['forward']}";
            }
            $lineSections[] = implode("\n", $lines);
        }

        return [
            'status_filter' => $statusFilter,
            'rules' => $rules,
            'by_type' => $byType,
            'rows' => $allRows,
            'forward_rows' => $forwardRows,
            'totals' => [
                'received' => $grandReceived,
                'hold' => $grandHold,
                'forward' => $grandForward,
                'net_hold_cash' => round($grandNetHoldCash, 2),
                'forward_commission_profit' => round($grandCommissionProfit, 2),
                'worst_case_payout' => round($grandWorstPayout, 2),
                'worst_case_net' => round($grandWorstNet, 2),
                'forward_count' => count($forwardRows),
            ],
            'forward_line_text' => implode("\n\n", $lineSections),
        ];
    }

    /**
     * Pure calculation method for a single bet type (easy to unit test independently).
     *
     * @param  array<int, array{number: string, amount: int, doc_count?: int}>  $items
     * @param  array{payout_rate: float, mode: string, manual_cap: int, receive_discount: float, forward_discount: float}  $rule
     * @return array<string, mixed>
     */
    public function calculateForType(string $betType, array $items, array $rule): array
    {
        $payoutRate = max(0.1, (float) $rule['payout_rate']);
        $mode = (string) $rule['mode'];
        $manualCap = max(0, (int) $rule['manual_cap']);
        $recvDiscount = min(99.0, max(0.0, (float) $rule['receive_discount'])) / 100.0;
        $fwdDiscount = min(99.0, max(0.0, (float) $rule['forward_discount'])) / 100.0;
        $keepRatio = 1.0 - $recvDiscount;

        $amounts = array_map(static fn (array $item): int => max(0, (int) $item['amount']), $items);
        $totalReceived = array_sum($amounts);
        $digits = LotteryEntry::digitLengthForBetType($betType);
        $channelCount = 10 ** $digits;

        $effectiveCap = match ($mode) {
            'zero_risk' => $this->computeZeroRiskCap($amounts, $payoutRate, $keepRatio),
            'safety_ratio' => (int) floor(($totalReceived * ($payoutRate / 100.0)) / $channelCount),
            default => $manualCap,
        };

        $rows = [];
        $totalHold = 0;
        $totalForward = 0;
        $maxHoldAmount = 0;
        $maxHoldNumber = null;

        // Sort descending by amount so highest-risk numbers appear first.
        usort($items, static fn (array $a, array $b): int => ($b['amount'] <=> $a['amount']) ?: strcmp($a['number'], $b['number']));

        foreach ($items as $item) {
            $amount = max(0, (int) $item['amount']);
            $hold = min($amount, $effectiveCap);
            $forward = max(0, $amount - $hold);
            $payoutIfHit = round($hold * $payoutRate, 2);

            $totalHold += $hold;
            $totalForward += $forward;

            if ($hold > $maxHoldAmount) {
                $maxHoldAmount = $hold;
                $maxHoldNumber = (string) $item['number'];
            }

            $rows[] = [
                'bet_type' => $betType,
                'number' => (string) $item['number'],
                'doc_count' => (int) ($item['doc_count'] ?? 1),
                'amount' => $amount,
                'hold' => $hold,
                'forward' => $forward,
                'payout_if_hit' => $payoutIfHit,
            ];
        }

        $netHoldCash = round($totalHold * $keepRatio, 2);
        $forwardCommissionProfit = round($totalForward * ($fwdDiscount - $recvDiscount), 2);
        $worstCasePayout = round($maxHoldAmount * $payoutRate, 2);
        $worstCaseNet = round($netHoldCash - $worstCasePayout, 2);

        return [
            'bet_type' => $betType,
            'channel_count' => $channelCount,
            'unique_numbers' => count($items),
            'effective_cap' => $effectiveCap,
            'total_received' => $totalReceived,
            'total_hold' => $totalHold,
            'total_forward' => $totalForward,
            'net_hold_cash' => $netHoldCash,
            'forward_commission_profit' => $forwardCommissionProfit,
            'max_hold_number' => $maxHoldNumber,
            'max_hold_amount' => $maxHoldAmount,
            'worst_case_payout' => $worstCasePayout,
            'worst_case_net' => $worstCaseNet,
            'is_safe' => $worstCaseNet >= 0,
            'rows' => $rows,
        ];
    }

    /**
     * Exact Water-filling algorithm to find the largest integer cap C >= 0 such that:
     *
     *   sum(min(amount_i, C)) * keepRatio >= C * payoutRate
     *
     * Handles the concave relationship accurately (unlike naive total / payoutRate).
     *
     * @param  array<int, int>  $amounts
     */
    public function computeZeroRiskCap(array $amounts, float $payoutRate, float $keepRatio = 1.0): int
    {
        $positive = array_values(array_filter($amounts, static fn (int $a): bool => $a > 0));
        if (empty($positive) || $payoutRate <= 0 || $keepRatio <= 0) {
            return 0;
        }

        sort($positive, SORT_NUMERIC);
        $n = count($positive);
        $prefixSum = 0.0;
        $prevAmount = 0;
        $bestCap = 0;

        for ($i = 0; $i < $n; $i++) {
            $current = $positive[$i];
            $remaining = $n - $i; // Count of numbers >= $current (and > C in ($prevAmount, $current])

            if ($current > $prevAmount) {
                $slope = $payoutRate - ($remaining * $keepRatio);

                if ($slope <= 0.0) {
                    // Holding more in this interval always improves safety margin.
                    $bestCap = max($bestCap, $current);
                } else {
                    $maxC = (int) floor(($prefixSum * $keepRatio) / $slope);
                    if ($maxC >= $prevAmount) {
                        $candidate = min($current, $maxC);
                        // Verify floating-point precision strictly before accepting.
                        $holdSum = $prefixSum + ($remaining * $candidate);
                        if (($holdSum * $keepRatio) + 1e-9 >= ($candidate * $payoutRate)) {
                            $bestCap = max($bestCap, $candidate);
                        } elseif ($candidate > $prevAmount) {
                            $bestCap = max($bestCap, $candidate - 1);
                        }
                    }
                }
            }

            $prefixSum += $current;
            $prevAmount = $current;
        }

        return $bestCap;
    }
}
