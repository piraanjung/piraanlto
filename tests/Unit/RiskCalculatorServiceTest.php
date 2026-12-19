<?php

namespace Tests\Unit;

use App\Services\RiskCalculatorService;
use PHPUnit\Framework\TestCase;

class RiskCalculatorServiceTest extends TestCase
{
    private RiskCalculatorService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RiskCalculatorService();
    }

    public function test_zero_risk_water_filling_matches_exact_break_even_cap(): void
    {
        // 1 number at 1,000 + 99 numbers totaling 9,000 (90 * 99 = 8910, or 90*90 + 9*100 = 9000) -> total = 10,000.
        $items = [['number' => '23', 'amount' => 1000]];
        for ($i = 0; $i < 99; $i++) {
            $num = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            if ($num === '23') {
                $num = '99';
            }
            $items[] = ['number' => $num, 'amount' => $i < 9 ? 100 : 90];
        }
        // Prefix sum of 99 others = 900 + 8100 = 9000; total = 10000.
        $rule = [
            'payout_rate' => 70.0,
            'mode' => 'zero_risk',
            'manual_cap' => 0,
            'receive_discount' => 0.0,
            'forward_discount' => 0.0,
        ];

        $plan = $this->service->calculateForType('2_top', $items, $rule);

        $this->assertSame(10000, $plan['total_received']);
        $this->assertSame(130, $plan['effective_cap']);
        $this->assertSame(9130, $plan['total_hold']);
        $this->assertSame(870, $plan['total_forward']);
        $this->assertSame(9100.0, $plan['worst_case_payout']);
        $this->assertSame(30.0, $plan['worst_case_net']);
        $this->assertTrue($plan['is_safe']);

        // Confirm C = 131 would lose money (9131 - 131*70 = 9131 - 9170 = -39).
        $this->assertLessThan(0, 9131 - (131 * 70));
    }

    public function test_safety_ratio_mode_matches_user_example(): void
    {
        $items = [];
        for ($i = 0; $i < 100; $i++) {
            $items[] = ['number' => str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'amount' => 100];
        }

        $plan = $this->service->calculateForType('2_top', $items, [
            'payout_rate' => 70.0,
            'mode' => 'safety_ratio',
            'manual_cap' => 0,
            'receive_discount' => 0.0,
            'forward_discount' => 0.0,
        ]);

        $this->assertSame(10000, $plan['total_received']);
        $this->assertSame(70, $plan['effective_cap']);
        $this->assertSame(7000, $plan['total_hold']);
        $this->assertSame(3000, $plan['total_forward']);
        $this->assertSame(4900.0, $plan['worst_case_payout']);
        $this->assertSame(2100.0, $plan['worst_case_net']);
        $this->assertTrue($plan['is_safe']);
    }

    public function test_manual_cap_and_discounts_calculate_commission_profit(): void
    {
        $items = [
            ['number' => '23', 'amount' => 1000],
            ['number' => '05', 'amount' => 50],
        ];

        $plan = $this->service->calculateForType('2_bottom', $items, [
            'payout_rate' => 70.0,
            'mode' => 'manual',
            'manual_cap' => 70,
            'receive_discount' => 20.0,
            'forward_discount' => 30.0,
        ]);

        $this->assertSame(120, $plan['total_hold']); // 70 + 50
        $this->assertSame(930, $plan['total_forward']); // 930 + 0
        $this->assertSame(96.0, $plan['net_hold_cash']); // 120 * 0.8
        $this->assertSame(93.0, $plan['forward_commission_profit']); // 930 * (0.30 - 0.20)
        $this->assertSame(4900.0, $plan['worst_case_payout']); // 70 * 70
        $this->assertFalse($plan['is_safe']);
    }

    public function test_empty_items_return_zero_safely(): void
    {
        $plan = $this->service->calculateForType('3_top', [], [
            'payout_rate' => 500.0,
            'mode' => 'zero_risk',
            'manual_cap' => 0,
            'receive_discount' => 0.0,
            'forward_discount' => 0.0,
        ]);

        $this->assertSame(0, $plan['effective_cap']);
        $this->assertSame(0, $plan['total_received']);
        $this->assertSame(0, $plan['total_hold']);
        $this->assertSame(0, $plan['total_forward']);
        $this->assertTrue($plan['is_safe']);
    }
}
