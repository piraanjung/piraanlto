<?php

namespace Tests\Unit;

use App\Services\LotteryNumberExpander;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class LotteryNumberExpanderTest extends TestCase
{
    private LotteryNumberExpander $expander;

    protected function setUp(): void
    {
        parent::setUp();
        $this->expander = new LotteryNumberExpander();
    }

    public function test_2_digit_reverse_expands_into_two_entries(): void
    {
        $result = $this->expander->expand('12', '2_top', 50, 'reverse');

        $this->assertCount(2, $result);
        $this->assertSame(['12', '21'], array_column($result, 'number'));
        $this->assertSame([50, 50], array_column($result, 'amount'));
        $this->assertSame(['2_top', '2_top'], array_column($result, 'bet_type'));
    }

    public function test_2_digit_double_reverse_does_not_duplicate(): void
    {
        $result = $this->expander->expand('55', '2_bottom', 100, 'reverse');

        $this->assertCount(1, $result);
        $this->assertSame('55', $result[0]['number']);
        $this->assertSame(100, $result[0]['amount']);
    }

    public function test_preserves_leading_zero_for_2_and_3_digits(): void
    {
        $two = $this->expander->expand('5', '2_bottom', 40, 'reverse');
        $this->assertSame(['05', '50'], array_column($two, 'number'));

        $three = $this->expander->expand('007', '3_top', 20, 'none');
        $this->assertSame(['007'], array_column($three, 'number'));
    }

    public function test_3_digit_6_doors_expands_into_6_unique_permutations(): void
    {
        $result = $this->expander->expand('123', '3_top', 20, '6_doors');

        $this->assertCount(6, $result);
        $this->assertSame(
            ['123', '132', '213', '231', '312', '321'],
            array_column($result, 'number')
        );
        $this->assertSame(array_fill(0, 6, 20), array_column($result, 'amount'));
    }

    public function test_3_digit_3_doors_with_repeated_digit_expands_into_3_permutations(): void
    {
        $result = $this->expander->expand('112', '3_top', 30, '3_doors');

        $this->assertCount(3, $result);
        $this->assertSame(['112', '121', '211'], array_column($result, 'number'));
    }

    public function test_3_digit_triple_expands_into_single_entry(): void
    {
        $result = $this->expander->expand('777', '3_tod', 50, '6_doors');

        $this->assertCount(1, $result);
        $this->assertSame('777', $result[0]['number']);
    }

    public function test_running_digit_never_expands(): void
    {
        $top = $this->expander->expand('0', 'run_top', 500, 'reverse');
        $this->assertCount(1, $top);
        $this->assertSame('0', $top[0]['number']);
        $this->assertSame('run_top', $top[0]['bet_type']);
        $this->assertSame(500, $top[0]['amount']);
    }

    public function test_rejects_excess_digits_and_zero_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expander->expand('123', '2_top', 50, 'none');
    }

    public function test_expand_many_collects_warnings_for_invalid_items(): void
    {
        $result = $this->expander->expandMany([
            ['number' => '12', 'bet_type' => '2_top', 'amount' => 50, 'expand_mode' => 'reverse'],
            ['number' => '999', 'bet_type' => '2_bottom', 'amount' => 10, 'expand_mode' => 'none'],
            ['number' => '7', 'bet_type' => 'run_bottom', 'amount' => 200, 'expand_mode' => 'none'],
        ]);

        $this->assertCount(3, $result['entries']);
        $this->assertCount(1, $result['warnings']);
    }
}
