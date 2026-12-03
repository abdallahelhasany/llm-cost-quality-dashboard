<?php

namespace Tests\Feature;

use App\Services\Reporting\Forecaster;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCalls;
use Tests\TestCase;

class ForecasterTest extends TestCase
{
    use MakesCalls, RefreshDatabase;

    public function test_projects_month_end_from_the_run_rate(): void
    {
        // 10 full days into a 31-day month with $100 spent: $10 a day, $310 for the month.
        $now = CarbonImmutable::parse('2026-12-11 00:00:00');
        $this->travelTo($now);
        $this->makeCall(['cost_usd' => '60', 'called_at' => '2026-12-02 10:00:00']);
        $this->makeCall(['cost_usd' => '40', 'called_at' => '2026-12-09 10:00:00']);

        $f = app(Forecaster::class)->month($now);

        $this->assertEqualsWithDelta(100.0, $f['month_to_date'], 1e-9);
        $this->assertEqualsWithDelta(10.0, $f['daily_rate'], 1e-9);
        $this->assertEqualsWithDelta(310.0, $f['projected'], 1e-9);
        $this->assertSame(31, $f['days_in_month']);
        $this->assertEqualsWithDelta(21.0, $f['days_remaining'], 1e-9);
    }

    public function test_spend_from_last_month_is_ignored(): void
    {
        $now = CarbonImmutable::parse('2026-12-11 00:00:00');
        $this->travelTo($now);
        $this->makeCall(['cost_usd' => '999', 'called_at' => '2026-11-30 23:59:59']);
        $this->makeCall(['cost_usd' => '10', 'called_at' => '2026-12-05 12:00:00']);

        $this->assertEqualsWithDelta(10.0, app(Forecaster::class)->month($now)['month_to_date'], 1e-9);
    }

    public function test_the_first_hours_of_the_month_use_at_least_one_day_of_run_rate(): void
    {
        $now = CarbonImmutable::parse('2026-12-01 06:00:00');
        $this->travelTo($now);
        $this->makeCall(['cost_usd' => '2', 'called_at' => '2026-12-01 03:00:00']);

        $f = app(Forecaster::class)->month($now);

        $this->assertEqualsWithDelta(2.0, $f['daily_rate'], 1e-9);
        $this->assertEqualsWithDelta(62.0, $f['projected'], 1e-9);
    }

    public function test_no_spend_projects_zero(): void
    {
        $now = CarbonImmutable::parse('2026-12-20 12:00:00');
        $this->travelTo($now);

        $this->assertSame(0.0, app(Forecaster::class)->month($now)['projected']);
    }

    public function test_a_feature_forecast_counts_only_that_feature(): void
    {
        $now = CarbonImmutable::parse('2026-12-11 00:00:00');
        $this->travelTo($now);
        $this->makeCall(['feature' => 'a', 'cost_usd' => '30', 'called_at' => '2026-12-04 10:00:00']);
        $this->makeCall(['feature' => 'b', 'cost_usd' => '70', 'called_at' => '2026-12-04 10:00:00']);

        $f = app(Forecaster::class)->month($now, 'a');

        $this->assertEqualsWithDelta(30.0, $f['month_to_date'], 1e-9);
        $this->assertEqualsWithDelta(93.0, $f['projected'], 1e-9);
    }
}
