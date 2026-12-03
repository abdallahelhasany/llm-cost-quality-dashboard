<?php

namespace Tests\Unit;

use App\Services\Reporting\Period;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PeriodTest extends TestCase
{
    private function now(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-10 15:30:00', 'UTC');
    }

    public function test_today_covers_the_calendar_day(): void
    {
        $p = Period::resolve('today', $this->now());

        $this->assertSame('2026-12-10 00:00:00', $p->from->toDateTimeString());
        $this->assertSame('2026-12-11 00:00:00', $p->to->toDateTimeString());
        $this->assertSame(1, $p->days());
    }

    public function test_seven_days_includes_today(): void
    {
        $p = Period::resolve('7d', $this->now());

        $this->assertSame('2026-12-04 00:00:00', $p->from->toDateTimeString());
        $this->assertSame(7, $p->days());
    }

    public function test_month_to_date_starts_on_the_first(): void
    {
        $p = Period::resolve('mtd', $this->now());

        $this->assertSame('2026-12-01 00:00:00', $p->from->toDateTimeString());
        $this->assertSame(10, $p->days());
    }

    public function test_custom_range_is_inclusive_of_both_dates(): void
    {
        $p = Period::resolve('custom', $this->now(), '2026-11-01', '2026-11-03');

        $this->assertSame(3, $p->days());
        $this->assertSame('2026-11-04 00:00:00', $p->to->toDateTimeString());
        $this->assertSame('1 Nov 2026 to 3 Nov 2026', $p->label());
    }

    public function test_unknown_key_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Period::resolve('forever', $this->now());
    }

    public function test_backwards_custom_range_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Period::resolve('custom', $this->now(), '2026-11-05', '2026-11-01');
    }
}
