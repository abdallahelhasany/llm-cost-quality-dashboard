<?php

namespace Tests\Unit;

use App\Services\Costing\CostCalculator;
use PHPUnit\Framework\TestCase;

class CostCalculatorTest extends TestCase
{
    public function test_input_and_output_tokens_are_priced_separately(): void
    {
        // 1,000 input tokens at $2.50/M = $0.0025 and 500 output tokens at $10/M = $0.005.
        $this->assertSame('0.00750000', (new CostCalculator)->cost(1000, 500, '2.50', '10.00'));
    }

    public function test_a_million_tokens_cost_exactly_the_per_million_price(): void
    {
        $this->assertSame('0.45000000', (new CostCalculator)->cost(1_000_000, 500_000, '0.15', '0.60'));
    }

    public function test_zero_tokens_cost_nothing(): void
    {
        $this->assertSame('0.00000000', (new CostCalculator)->cost(0, 0, '3', '15'));
    }

    public function test_result_is_rounded_half_up_to_eight_places(): void
    {
        // 1 token at $0.5/M is exactly 0.0000005.
        $this->assertSame('0.00000050', (new CostCalculator)->cost(1, 0, '0.5', '0'));
        // 7 tokens at $0.123456/M is 0.000000864192, rounded down to 0.00000086.
        $this->assertSame('0.00000086', (new CostCalculator)->cost(7, 0, '0.123456', '0'));
        // Exactly half a unit (0.000000005) rounds up to 0.00000001.
        $this->assertSame('0.00000001', (new CostCalculator)->cost(1, 0, '0.005', '0'));
    }

    public function test_free_models_cost_nothing_whatever_the_volume(): void
    {
        $this->assertSame('0.00000000', (new CostCalculator)->cost(5_000_000, 5_000_000, '0', '0'));
    }
}
