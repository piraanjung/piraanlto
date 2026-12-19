<?php

namespace App\Services;

use App\Models\LotteryEntry;
use InvalidArgumentException;

class LotteryNumberExpander
{
    public const VALID_EXPAND_MODES = ['none', 'reverse', '6_doors', '3_doors'];

    /**
     * Expand a single AI/user lottery item into concrete database rows.
     *
     * Each returned item has: ['number' => string, 'bet_type' => string, 'amount' => int].
     *
     * @return array<int, array{number: string, bet_type: string, amount: int}>
     */
    public function expand(string $number, string $betType, int $amount, string $expandMode = 'none'): array
    {
        if (!array_key_exists($betType, LotteryEntry::BET_TYPES)) {
            throw new InvalidArgumentException("ประเภทการแทงไม่ถูกต้อง: {$betType}");
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException("จำนวนเงินต้องมากกว่า 0 บาท (ได้รับ {$amount})");
        }

        $digitsOnly = preg_replace('/\D+/', '', $number) ?? '';
        if ($digitsOnly === '') {
            throw new InvalidArgumentException("ไม่พบตัวเลขที่ถูกต้องในค่า: {$number}");
        }

        $expectedLength = LotteryEntry::digitLengthForBetType($betType);
        if (strlen($digitsOnly) > $expectedLength) {
            throw new InvalidArgumentException(
                "ตัวเลข '{$number}' มีความยาวเกิน {$expectedLength} หลักสำหรับประเภท {$betType}"
            );
        }

        $normalized = str_pad($digitsOnly, $expectedLength, '0', STR_PAD_LEFT);
        $mode = in_array($expandMode, self::VALID_EXPAND_MODES, true) ? $expandMode : 'none';

        $numbers = match (true) {
            $expectedLength === 1 => [$normalized],
            $expectedLength === 2 && $mode === 'reverse' => $this->uniquePermutations($normalized),
            $expectedLength === 3 && in_array($mode, ['6_doors', '3_doors', 'reverse'], true) => $this->uniquePermutations($normalized),
            default => [$normalized],
        };

        return array_map(
            static fn (string $value): array => [
                'number' => $value,
                'bet_type' => $betType,
                'amount' => $amount,
            ],
            $numbers
        );
    }

    /**
     * Expand a list of raw items, collecting both valid expanded entries and any skipped warnings.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{entries: array<int, array{number: string, bet_type: string, amount: int}>, warnings: array<int, string>}
     */
    public function expandMany(array $items): array
    {
        $entries = [];
        $warnings = [];

        foreach ($items as $index => $item) {
            try {
                $number = (string) ($item['number'] ?? '');
                $betType = (string) ($item['bet_type'] ?? '');
                $amount = (int) ($item['amount'] ?? 0);
                $expandMode = (string) ($item['expand_mode'] ?? 'none');

                $expanded = $this->expand($number, $betType, $amount, $expandMode);
                array_push($entries, ...$expanded);
            } catch (InvalidArgumentException $e) {
                $warnings[] = 'รายการที่ ' . ($index + 1) . ': ' . $e->getMessage();
            }
        }

        return [
            'entries' => $entries,
            'warnings' => $warnings,
        ];
    }

    /**
     * Generate all unique permutations of the input string while preserving the original string first.
     *
     * Examples:
     * - "12"  -> ["12", "21"]
     * - "11"  -> ["11"]
     * - "123" -> ["123", "132", "213", "231", "312", "321"]
     * - "112" -> ["112", "121", "211"]
     * - "111" -> ["111"]
     *
     * @return array<int, string>
     */
    public function uniquePermutations(string $digits): array
    {
        $chars = str_split($digits);
        $results = [];
        $this->permuteRecursive($chars, 0, count($chars) - 1, $results);

        $unique = array_values(array_unique($results));

        // Keep original ordering first, then lexicographically sort the rest for predictable display.
        if (count($unique) > 1) {
            $first = array_shift($unique);
            sort($unique, SORT_STRING);
            array_unshift($unique, $first);
        }

        return $unique;
    }

    /**
     * @param  array<int, string>  $chars
     * @param  array<int, string>  $results
     */
    private function permuteRecursive(array &$chars, int $left, int $right, array &$results): void
    {
        if ($left === $right) {
            $results[] = implode('', $chars);
            return;
        }

        for ($i = $left; $i <= $right; $i++) {
            [$chars[$left], $chars[$i]] = [$chars[$i], $chars[$left]];
            $this->permuteRecursive($chars, $left + 1, $right, $results);
            [$chars[$left], $chars[$i]] = [$chars[$i], $chars[$left]];
        }
    }
}
