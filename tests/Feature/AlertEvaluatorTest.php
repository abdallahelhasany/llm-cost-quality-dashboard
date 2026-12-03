<?php

namespace Tests\Feature;

use App\Enums\AlertType;
use App\Enums\FeedbackSource;
use App\Mail\AlertNotification;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Services\Alerts\AlertEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesCalls;
use Tests\TestCase;

class AlertEvaluatorTest extends TestCase
{
    use MakesCalls, RefreshDatabase;

    private function at(string $time): CarbonImmutable
    {
        $now = CarbonImmutable::parse($time);
        $this->travelTo($now);

        return $now;
    }

    private function budget(string $feature = 'support', float $limit = 10.0, ?string $email = null): AlertRule
    {
        return AlertRule::create(['type' => AlertType::Budget, 'feature' => $feature, 'threshold' => $limit, 'notify_email' => $email]);
    }

    private function qualityRule(?string $feature = 'support', float $floor = 80, int $min = 4): AlertRule
    {
        return AlertRule::create(['type' => AlertType::QualityFloor, 'feature' => $feature, 'threshold' => $floor, 'min_signals' => $min]);
    }

    /** Rate $n fresh calls today, $pass of them passing. */
    private function ratings(int $n, int $pass, string $feature = 'support'): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->rate($this->makeCall(['feature' => $feature]), FeedbackSource::Eval, $i < $pass, 'judge');
        }
    }

    public function test_budget_alert_fires_with_the_numbers_that_caused_it(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $rule = $this->budget('support', 10);
        $this->makeCall(['cost_usd' => '7.5']);
        $this->makeCall(['cost_usd' => '4.25']);

        $events = app(AlertEvaluator::class)->evaluate($now);

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame(AlertEvent::BREACH, $event->kind);
        $this->assertEqualsWithDelta(11.75, (float) $event->observed, 1e-6);
        $this->assertEqualsWithDelta(10.0, (float) $event->threshold, 1e-6);
        $this->assertSame(2, $event->details['calls']);
        $this->assertEqualsWithDelta(11.75, $event->details['spend_usd'], 1e-6);
        $this->assertSame('2026-12-10', $event->day->toDateString());
        $this->assertSame(AlertRule::STATUS_BREACHING, $rule->fresh()->status);
    }

    public function test_spend_under_budget_or_exactly_on_it_stays_silent(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 10);
        $this->makeCall(['cost_usd' => '10']);

        $this->assertCount(0, app(AlertEvaluator::class)->evaluate($now));
    }

    public function test_the_budget_alert_does_not_repeat_on_later_runs_the_same_day(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 1);
        $this->makeCall(['cost_usd' => '5']);
        $evaluator = app(AlertEvaluator::class);

        $first = $evaluator->evaluate($now);
        $this->makeCall(['cost_usd' => '5']);
        $second = $evaluator->evaluate($now->addHours(3));
        $third = $evaluator->evaluate($now->addHours(9));

        $this->assertCount(1, $first);
        $this->assertCount(0, $second);
        $this->assertCount(0, $third);
        $this->assertSame(1, AlertEvent::count());
    }

    public function test_only_that_features_spend_counts_toward_its_budget(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 10);
        $this->makeCall(['feature' => 'other', 'cost_usd' => '500']);

        $this->assertCount(0, app(AlertEvaluator::class)->evaluate($now));
    }

    public function test_yesterdays_spend_does_not_count_toward_todays_budget(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 10);
        $this->makeCall(['cost_usd' => '500', 'called_at' => '2026-12-09 23:00:00']);

        $this->assertCount(0, app(AlertEvaluator::class)->evaluate($now));
    }

    public function test_a_recovery_notice_is_sent_once_when_the_budget_clears(): void
    {
        $day1 = $this->at('2026-12-10 12:00:00');
        $rule = $this->budget('support', 10);
        $this->makeCall(['cost_usd' => '20']);
        $evaluator = app(AlertEvaluator::class);
        $evaluator->evaluate($day1);

        // A new day with no spend yet: the rule recovers, once.
        $day2 = $this->at('2026-12-11 01:00:00');
        $recovered = $evaluator->evaluate($day2);
        $again = $evaluator->evaluate($day2->addHour());

        $this->assertCount(1, $recovered);
        $this->assertSame(AlertEvent::RECOVERY, $recovered->first()->kind);
        $this->assertCount(0, $again);
        $this->assertSame(AlertRule::STATUS_OK, $rule->fresh()->status);
    }

    public function test_a_rule_still_over_budget_on_a_new_day_fires_again_for_that_day(): void
    {
        $evaluator = app(AlertEvaluator::class);
        $this->budget('support', 10);
        $this->makeCall(['cost_usd' => '20', 'called_at' => '2026-12-10 08:00:00']);
        $this->makeCall(['cost_usd' => '30', 'called_at' => '2026-12-11 02:00:00']);

        $evaluator->evaluate($this->at('2026-12-10 12:00:00'));
        $next = $evaluator->evaluate($this->at('2026-12-11 03:00:00'));

        $this->assertCount(1, $next);
        $this->assertSame(AlertEvent::BREACH, $next->first()->kind);
        $this->assertSame(2, AlertEvent::where('kind', AlertEvent::BREACH)->count());
        $this->assertEqualsWithDelta(30.0, (float) $next->first()->observed, 1e-6);
    }

    public function test_the_quality_floor_fires_then_recovers_once(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $rule = $this->qualityRule('support', 80, 4);
        $evaluator = app(AlertEvaluator::class);

        $this->ratings(4, 2);                                  // 50% < 80%
        $breach = $evaluator->evaluate($now);

        $this->assertCount(1, $breach);
        $this->assertSame(AlertEvent::BREACH, $breach->first()->kind);
        $this->assertEqualsWithDelta(50.0, (float) $breach->first()->observed, 1e-6);
        $this->assertSame(4, $breach->first()->details['ratings']);
        $this->assertCount(0, $evaluator->evaluate($now->addMinutes(5)), 'no repeat while still below');

        $this->ratings(16, 16);                                // 18 of 20 pass = 90%
        $recovery = $evaluator->evaluate($now->addMinutes(10));

        $this->assertCount(1, $recovery);
        $this->assertSame(AlertEvent::RECOVERY, $recovery->first()->kind);
        $this->assertCount(0, $evaluator->evaluate($now->addMinutes(15)), 'recovery is announced once');
        $this->assertSame(AlertRule::STATUS_OK, $rule->fresh()->status);
    }

    public function test_quality_alert_waits_for_enough_ratings(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $rule = $this->qualityRule('support', 80, 5);
        $this->ratings(3, 0);                                  // 0% but only 3 ratings

        $this->assertCount(0, app(AlertEvaluator::class)->evaluate($now));
        $this->assertSame(AlertRule::STATUS_OK, $rule->fresh()->status);
    }

    public function test_thin_data_does_not_clear_a_quality_breach(): void
    {
        $day1 = $this->at('2026-12-10 12:00:00');
        $rule = $this->qualityRule('support', 80, 4);
        $this->ratings(4, 0);
        $evaluator = app(AlertEvaluator::class);
        $evaluator->evaluate($day1);

        // Next morning nobody has rated anything yet: that is not a recovery.
        $events = $evaluator->evaluate($this->at('2026-12-11 02:00:00'));

        $this->assertCount(0, $events);
        $this->assertSame(AlertRule::STATUS_BREACHING, $rule->fresh()->status);
    }

    public function test_a_quality_rule_without_a_feature_watches_everything(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $this->qualityRule(null, 80, 4);
        $this->ratings(2, 0, 'a');
        $this->ratings(2, 0, 'b');

        $events = app(AlertEvaluator::class)->evaluate($now);

        $this->assertCount(1, $events);
        $this->assertSame(4, $events->first()->details['ratings']);
    }

    public function test_disabled_rules_are_skipped(): void
    {
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 1)->update(['enabled' => false]);
        $this->makeCall(['cost_usd' => '50']);

        $this->assertCount(0, app(AlertEvaluator::class)->evaluate($now));
    }

    public function test_the_database_refuses_a_second_breach_for_the_same_rule_and_day(): void
    {
        $this->at('2026-12-10 12:00:00');
        $rule = $this->budget();
        $row = ['alert_rule_id' => $rule->id, 'kind' => 'breach', 'day' => '2026-12-10', 'observed' => 1, 'threshold' => 1];
        AlertEvent::create($row);

        $this->expectException(UniqueConstraintViolationException::class);
        AlertEvent::create($row);
    }

    public function test_a_notice_is_mailed_with_the_numbers_and_marked_notified(): void
    {
        Mail::fake();
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 10, 'owner@example.com');
        $this->makeCall(['cost_usd' => '12.5']);

        $event = app(AlertEvaluator::class)->evaluate($now)->first();

        Mail::assertSent(AlertNotification::class, function (AlertNotification $mail) {
            return $mail->hasTo('owner@example.com')
                && str_contains($mail->envelope()->subject, 'support')
                && str_contains($mail->render(), '12.5000');
        });
        $this->assertNotNull($event->fresh()->notified_at);
    }

    public function test_the_default_recipient_is_used_when_the_rule_has_none(): void
    {
        Mail::fake();
        config(['dashboard.alert_recipient' => 'team@example.com']);
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 1);
        $this->makeCall(['cost_usd' => '5']);

        app(AlertEvaluator::class)->evaluate($now);

        Mail::assertSent(AlertNotification::class, fn ($mail) => $mail->hasTo('team@example.com'));
    }

    public function test_without_any_recipient_the_event_is_recorded_but_nothing_is_mailed(): void
    {
        Mail::fake();
        config(['dashboard.alert_recipient' => null]);
        $now = $this->at('2026-12-10 12:00:00');
        $this->budget('support', 1);
        $this->makeCall(['cost_usd' => '5']);

        $event = app(AlertEvaluator::class)->evaluate($now)->first();

        Mail::assertNothingSent();
        $this->assertNull($event->fresh()->notified_at);
        $this->assertSame(1, AlertEvent::count());
    }

    public function test_the_artisan_command_runs_the_evaluator(): void
    {
        $this->at('2026-12-10 12:00:00');
        $this->budget('support', 1);
        $this->makeCall(['cost_usd' => '5']);

        $this->artisan('alerts:evaluate')->expectsOutputToContain('1 alert event(s) recorded.')->assertSuccessful();
        $this->artisan('alerts:evaluate')->expectsOutputToContain('0 alert event(s) recorded.')->assertSuccessful();
    }
}
