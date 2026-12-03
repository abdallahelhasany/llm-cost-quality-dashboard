<?php

namespace App\Services\Quality;

/**
 * Rolls the two quality signals into one score between 0 and 100.
 *
 * Human thumbs and automated evaluation verdicts each produce a pass rate. The score is
 * the plain average of the rates that exist, so a flood of cheap automated checks cannot
 * drown out a handful of human ratings. With no signal at all there is no score (null),
 * never a made-up 100 or 0.
 */
final class QualityScorer
{
    public function score(int $humanTotal, int $humanPassed, int $evalTotal, int $evalPassed): ?float
    {
        $rates = [];

        if ($humanTotal > 0) {
            $rates[] = $humanPassed / $humanTotal;
        }

        if ($evalTotal > 0) {
            $rates[] = $evalPassed / $evalTotal;
        }

        if ($rates === []) {
            return null;
        }

        return round(array_sum($rates) / count($rates) * 100, 1);
    }
}
