<?php

namespace App\Services\Alerts;

use App\Enums\AlertType;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Services\Reporting\Aggregator;
use App\Services\Reporting\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Evaluates every enabled rule against today's numbers.
 *
 * A rule is either ok or breaching. Going ok -> breaching records one breach event; going
 * breaching -> ok records one recovery event. A rule that is still breaching on a new day
 * fires again for that day. The unique key (rule, kind, day) means a given rule never sends
 * the same kind of notice twice in a day, however often this runs.
 */
class AlertEvaluator
{
    public function __construct(
        private readonly Aggregator $aggregator,
        private readonly AlertNotifier $notifier,
    ) {}

    /** @return Collection<int, AlertEvent> The events created by this run. */
    public function evaluate(?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now();
        $created = collect();

        foreach (AlertRule::query()->enabled()->orderBy('id')->get() as $rule) {
            $event = $this->evaluateRule($rule, $now);

            if ($event !== null) {
                $created->push($event);
            }
        }

        // Notices go out after the state change is committed, so a mail failure cannot undo it.
        $created->each(fn (AlertEvent $event) => $this->notifier->send($event));

        return $created;
    }

    private function evaluateRule(AlertRule $rule, CarbonImmutable $now): ?AlertEvent
    {
        return DB::transaction(function () use ($rule, $now) {
            $rule = AlertRule::query()->lockForUpdate()->findOrFail($rule->id);
            $period = Period::day($now);
            $day = $period->from->toDateString();

            $reading = $this->measure($rule, $period);

            // Not enough ratings to judge quality: leave the state alone rather than guess.
            if ($reading === null) {
                return null;
            }

            [$breached, $observed, $details] = $reading;

            if ($breached) {
                $already = AlertEvent::query()->where('alert_rule_id', $rule->id)->where('kind', AlertEvent::BREACH)->whereDate('day', $day)->exists();
                $this->setStatus($rule, AlertRule::STATUS_BREACHING, $now);

                return $already ? null : $this->record($rule, AlertEvent::BREACH, $day, $observed, $details);
            }

            if ($rule->status !== AlertRule::STATUS_BREACHING) {
                return null;
            }

            $this->setStatus($rule, AlertRule::STATUS_OK, $now);
            $already = AlertEvent::query()->where('alert_rule_id', $rule->id)->where('kind', AlertEvent::RECOVERY)->whereDate('day', $day)->exists();

            return $already ? null : $this->record($rule, AlertEvent::RECOVERY, $day, $observed, $details);
        });
    }

    /** @return array{0: bool, 1: float, 2: array<string, mixed>}|null */
    private function measure(AlertRule $rule, Period $period): ?array
    {
        $summary = $this->aggregator->summary($period, $rule->feature);
        $threshold = (float) $rule->threshold;

        if ($rule->type === AlertType::Budget) {
            return [
                $summary['cost'] > $threshold,
                $summary['cost'],
                [
                    'feature' => $rule->feature,
                    'spend_usd' => $summary['cost'],
                    'budget_usd' => $threshold,
                    'calls' => $summary['calls'],
                ],
            ];
        }

        $signals = $summary['human_total'] + $summary['eval_total'];

        if ($summary['quality'] === null || $signals < $rule->min_signals) {
            return null;
        }

        return [
            $summary['quality'] < $threshold,
            $summary['quality'],
            [
                'feature' => $rule->feature,
                'quality' => $summary['quality'],
                'floor' => $threshold,
                'ratings' => $signals,
                'human' => "{$summary['human_passed']}/{$summary['human_total']}",
                'eval' => "{$summary['eval_passed']}/{$summary['eval_total']}",
                'calls' => $summary['calls'],
            ],
        ];
    }

    private function setStatus(AlertRule $rule, string $status, CarbonImmutable $now): void
    {
        if ($rule->status !== $status) {
            $rule->forceFill(['status' => $status, 'status_changed_at' => $now])->save();
        }
    }

    /** @param array<string, mixed> $details */
    private function record(AlertRule $rule, string $kind, string $day, float $observed, array $details): AlertEvent
    {
        return AlertEvent::query()->create([
            'alert_rule_id' => $rule->id,
            'kind' => $kind,
            'day' => $day,
            'observed' => $observed,
            'threshold' => $rule->threshold,
            'details' => $details,
        ]);
    }
}
