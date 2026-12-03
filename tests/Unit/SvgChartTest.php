<?php

namespace Tests\Unit;

use App\Support\SvgChart;
use PHPUnit\Framework\TestCase;

class SvgChartTest extends TestCase
{
    public function test_nice_max_rounds_up_to_a_readable_axis(): void
    {
        $this->assertSame(0.0, SvgChart::niceMax(0));
        $this->assertSame(5.0, SvgChart::niceMax(3.7));
        $this->assertSame(2.5, SvgChart::niceMax(2.3));
        $this->assertSame(100.0, SvgChart::niceMax(100));
        $this->assertSame(0.002, SvgChart::niceMax(0.0013));
    }

    public function test_tallest_bar_fills_the_plot_and_others_scale_to_it(): void
    {
        $chart = SvgChart::bars([
            ['label' => '2026-12-01', 'value' => 5],
            ['label' => '2026-12-02', 'value' => 2.5],
            ['label' => '2026-12-03', 'value' => 0],
        ]);

        $this->assertSame(5.0, $chart['max']);
        $this->assertEqualsWithDelta($chart['bars'][0]['h'] / 2, $chart['bars'][1]['h'], 0.01);
        $this->assertSame(0.0, $chart['bars'][2]['h']);
        $this->assertFalse($chart['empty']);
    }

    public function test_an_all_zero_series_is_flagged_empty(): void
    {
        $this->assertTrue(SvgChart::bars([['label' => '2026-12-01', 'value' => 0]])['empty']);
    }

    public function test_line_breaks_at_days_without_data(): void
    {
        $chart = SvgChart::line([
            ['label' => '2026-12-01', 'value' => 90],
            ['label' => '2026-12-02', 'value' => 80],
            ['label' => '2026-12-03', 'value' => null],
            ['label' => '2026-12-04', 'value' => 70],
        ], 0, 100);

        $this->assertCount(2, $chart['segments']);
        $this->assertCount(3, $chart['dots']);
    }
}
