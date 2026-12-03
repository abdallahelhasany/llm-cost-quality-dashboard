<?php

namespace App\Services\Reporting;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** A half-open time window [from, to) with a label, resolved from a selectable period key. */
final class Period
{
    public const KEYS = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'mtd' => 'Month to date', 'custom' => 'Custom range'];

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $key,
    ) {
        if ($to <= $from) {
            throw new InvalidArgumentException('Period end must be after its start.');
        }
    }

    public static function day(CarbonImmutable $now): self
    {
        return new self($now->startOfDay(), $now->startOfDay()->addDay(), 'today');
    }

    public static function resolve(string $key, CarbonImmutable $now, ?string $from = null, ?string $to = null): self
    {
        $today = $now->startOfDay();

        return match ($key) {
            'today' => self::day($now),
            '7d' => new self($today->subDays(6), $today->addDay(), '7d'),
            '30d' => new self($today->subDays(29), $today->addDay(), '30d'),
            '90d' => new self($today->subDays(89), $today->addDay(), '90d'),
            'mtd' => new self($now->startOfMonth(), $today->addDay(), 'mtd'),
            'custom' => new self(
                CarbonImmutable::parse((string) $from)->startOfDay(),
                CarbonImmutable::parse((string) $to)->startOfDay()->addDay(),
                'custom',
            ),
            default => throw new InvalidArgumentException("Unknown period [{$key}]."),
        };
    }

    public function days(): int
    {
        return (int) round(($this->to->getTimestamp() - $this->from->getTimestamp()) / 86400);
    }

    public function label(): string
    {
        if ($this->key === 'custom') {
            return $this->from->format('j M Y').' to '.$this->to->subDay()->format('j M Y');
        }

        return self::KEYS[$this->key];
    }
}
