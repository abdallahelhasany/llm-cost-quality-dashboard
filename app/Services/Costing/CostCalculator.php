<?php

namespace App\Services\Costing;

/**
 * Pure cost maths. Prices are USD per one million tokens, passed as decimal strings so
 * nothing is rounded through floats. The result is rounded half up to 8 decimal places,
 * the precision of llm_calls.cost_usd.
 */
final class CostCalculator
{
    public const SCALE = 8;

    public function cost(int $promptTokens, int $completionTokens, string $inputPerMillion, string $outputPerMillion): string
    {
        $sum = bcadd(
            bcmul((string) $promptTokens, $inputPerMillion, 12),
            bcmul((string) $completionTokens, $outputPerMillion, 12),
            12,
        );

        $exact = bcdiv($sum, '1000000', 12);

        // bcadd truncates to its scale, so add half a unit of the last place first.
        return bcadd(bcadd($exact, '0.000000005', 12), '0', self::SCALE);
    }
}
