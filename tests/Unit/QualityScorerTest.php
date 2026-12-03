<?php

namespace Tests\Unit;

use App\Services\Quality\QualityScorer;
use PHPUnit\Framework\TestCase;

class QualityScorerTest extends TestCase
{
    public function test_no_signals_means_no_score(): void
    {
        $this->assertNull((new QualityScorer)->score(0, 0, 0, 0));
    }

    public function test_human_only(): void
    {
        $this->assertSame(75.0, (new QualityScorer)->score(4, 3, 0, 0));
    }

    public function test_eval_only(): void
    {
        $this->assertSame(90.0, (new QualityScorer)->score(0, 0, 10, 9));
    }

    public function test_mixed_signals_average_the_two_pass_rates(): void
    {
        // Humans: 1 of 2 = 50%. Evals: 9 of 10 = 90%. Equal weight: 70%.
        $this->assertSame(70.0, (new QualityScorer)->score(2, 1, 10, 9));
    }

    public function test_many_evals_do_not_drown_a_few_human_ratings(): void
    {
        $this->assertSame(50.0, (new QualityScorer)->score(2, 0, 1000, 1000));
    }
}
