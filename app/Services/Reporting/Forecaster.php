<?php

namespace App\Services\Reporting;

use App\Models\LlmCall;
use Carbon\CarbonImmutable;

/**
 * Month-end spend from the run rate: month-to-date cost divided by the days elapsed,
 * multiplied by the days in the month. Elapsed time is floored at one day so the first
 * hours of a month do not extrapolate from a sliver of data.
 */
class Forecaster
{
    /** @return array{month_to_date:float,daily_rate:float,projected:float,days_in_month:int,days_elapsed:float,days_remaining:float} */
    public function month(CarbonImmutable $now, ?string $feature = null): array
    {
        $start = $now->startOfMonth();
        $end = $start->addMonth();

        $mtd = (float) LlmCall::query()
            ->where('called_at', '>=', $start)
            ->where('called_at', '<=', $now)
            ->when($feature !== null, fn ($q) => $q->where('feature', $feature))
            ->sum('cost_usd');

        $daysInMonth = $now->daysInMonth;
        $elapsed = max(1.0, ($now->getTimestamp() - $start->getTimestamp()) / 86400);
        $rate = $mtd / $elapsed;

        return [
            'month_to_date' => $mtd,
            'daily_rate' => $rate,
            'projected' => $rate * $daysInMonth,
            'days_in_month' => $daysInMonth,
            'days_elapsed' => $elapsed,
            'days_remaining' => max(0.0, ($end->getTimestamp() - $now->getTimestamp()) / 86400),
        ];
    }
}
