<?php

namespace Tests\Feature;

use App\Enums\FeedbackSource;
use App\Services\Reporting\Aggregator;
use App\Services\Reporting\Period;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCalls;
use Tests\TestCase;

class AggregatorTest extends TestCase
{
    use MakesCalls, RefreshDatabase;

    private Aggregator $agg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 12:00:00');
        $this->agg = app(Aggregator::class);
    }

    private function week(): Period
    {
        return Period::resolve('7d', CarbonImmutable::now());   // 4 Dec to 10 Dec inclusive
    }

    public function test_totals_cost_tokens_and_calls(): void
    {
        $this->makeCall(['cost_usd' => '1.25', 'prompt_tokens' => 1000, 'completion_tokens' => 200]);
        $this->makeCall(['cost_usd' => '0.75', 'prompt_tokens' => 500, 'completion_tokens' => 100]);

        $s = $this->agg->summary($this->week());

        $this->assertSame(2, $s['calls']);
        $this->assertEqualsWithDelta(2.0, $s['cost'], 1e-9);
        $this->assertSame(1500, $s['prompt_tokens']);
        $this->assertSame(300, $s['completion_tokens']);
    }

    public function test_only_calls_inside_the_range_are_included(): void
    {
        $this->makeCall(['cost_usd' => '1', 'called_at' => '2026-12-03 23:59:59']);   // one second before
        $this->makeCall(['cost_usd' => '2', 'called_at' => '2026-12-04 00:00:00']);   // first instant
        $this->makeCall(['cost_usd' => '4', 'called_at' => '2026-12-10 23:59:59']);   // last instant
        $this->makeCall(['cost_usd' => '8', 'called_at' => '2026-12-11 00:00:00']);   // one past

        $s = $this->agg->summary($this->week());

        $this->assertSame(2, $s['calls']);
        $this->assertEqualsWithDelta(6.0, $s['cost'], 1e-9);
    }

    public function test_a_custom_range_includes_both_end_days(): void
    {
        $this->makeCall(['cost_usd' => '1', 'called_at' => '2026-12-01 08:00:00']);
        $this->makeCall(['cost_usd' => '2', 'called_at' => '2026-12-02 22:00:00']);
        $this->makeCall(['cost_usd' => '4', 'called_at' => '2026-12-03 00:00:01']);

        $s = $this->agg->summary(Period::resolve('custom', CarbonImmutable::now(), '2026-12-01', '2026-12-02'));

        $this->assertEqualsWithDelta(3.0, $s['cost'], 1e-9);
    }

    public function test_p95_latency_is_the_nearest_rank_on_a_known_set(): void
    {
        foreach (range(1, 100) as $ms) {
            $this->makeCall(['latency_ms' => $ms * 10]);
        }

        $s = $this->agg->summary($this->week());

        // 100 calls at 10..1000 ms: the 95th value is 950.
        $this->assertSame(950, $s['p95_latency_ms']);
        $this->assertEqualsWithDelta(505.0, $s['avg_latency_ms'], 0.01);
    }

    public function test_p95_on_twenty_calls_is_the_nineteenth_value_not_the_slowest(): void
    {
        foreach (range(1, 20) as $n) {
            $this->makeCall(['latency_ms' => $n * 100]);
        }

        $this->assertSame(1900, $this->agg->summary($this->week())['p95_latency_ms']);
    }

    public function test_p95_of_a_single_call_is_that_call(): void
    {
        $this->makeCall(['latency_ms' => 321]);

        $this->assertSame(321, $this->agg->summary($this->week())['p95_latency_ms']);
    }

    public function test_p95_is_null_with_no_calls(): void
    {
        $s = $this->agg->summary($this->week());

        $this->assertNull($s['p95_latency_ms']);
        $this->assertNull($s['cost_per_1k_calls']);
        $this->assertNull($s['quality']);
        $this->assertSame(0.0, $s['error_rate']);
    }

    public function test_error_rate_is_failed_calls_over_all_calls(): void
    {
        foreach ([true, false, false, false, false, false, false, false] as $errored) {
            $this->makeCall(['errored' => $errored]);
        }

        $s = $this->agg->summary($this->week());

        $this->assertSame(1, $s['errors']);
        $this->assertSame(12.5, $s['error_rate']);
    }

    public function test_quality_score_from_mixed_human_and_eval_ratings(): void
    {
        $a = $this->makeCall();
        $b = $this->makeCall();
        $this->rate($a, FeedbackSource::Human, true, 'u1');
        $this->rate($b, FeedbackSource::Human, false, 'u1');
        $this->rate($a, FeedbackSource::Eval, true, 'faith');
        $this->rate($b, FeedbackSource::Eval, true, 'faith');
        $this->rate($a, FeedbackSource::Eval, true, 'tox');
        $this->rate($b, FeedbackSource::Eval, false, 'tox');

        $s = $this->agg->summary($this->week());

        // Human 1/2 = 50%. Eval 3/4 = 75%. Average 62.5%.
        $this->assertSame(62.5, $s['quality']);
        $this->assertSame([2, 1, 4, 3], [$s['human_total'], $s['human_passed'], $s['eval_total'], $s['eval_passed']]);
    }

    public function test_ratings_belong_to_the_period_of_their_call(): void
    {
        $old = $this->makeCall(['called_at' => '2026-11-01 10:00:00']);
        $recent = $this->makeCall();
        $this->rate($old, FeedbackSource::Human, false);
        $this->rate($recent, FeedbackSource::Human, true);

        $this->assertSame(100.0, $this->agg->summary($this->week())['quality']);
    }

    public function test_cost_per_thousand_calls_makes_features_comparable(): void
    {
        foreach (range(1, 4) as $i) {
            $this->makeCall(['feature' => 'cheap', 'cost_usd' => '0.001']);
        }
        foreach (range(1, 2) as $i) {
            $this->makeCall(['feature' => 'pricey', 'cost_usd' => '0.05']);
        }

        $rows = collect($this->agg->byFeature($this->week()))->keyBy('feature');

        $this->assertEqualsWithDelta(1.0, $rows['cheap']['cost_per_1k_calls'], 1e-9);     // 0.004 / 4 * 1000
        $this->assertEqualsWithDelta(50.0, $rows['pricey']['cost_per_1k_calls'], 1e-9);   // 0.1 / 2 * 1000
        $this->assertSame('pricey', $rows->keys()->first(), 'most expensive feature first');
    }

    public function test_per_feature_numbers_do_not_leak_between_features(): void
    {
        $this->makeCall(['feature' => 'a', 'latency_ms' => 100, 'errored' => true]);
        $this->makeCall(['feature' => 'b', 'latency_ms' => 900]);

        $a = $this->agg->summary($this->week(), 'a');

        $this->assertSame(1, $a['calls']);
        $this->assertSame(100, $a['p95_latency_ms']);
        $this->assertSame(100.0, $a['error_rate']);
    }

    public function test_calls_without_a_price_are_counted_but_add_no_cost(): void
    {
        $this->makeCall(['cost_usd' => null]);
        $this->makeCall(['cost_usd' => '2']);

        $s = $this->agg->summary($this->week());

        $this->assertSame(1, $s['unpriced']);
        $this->assertEqualsWithDelta(2.0, $s['cost'], 1e-9);
    }

    public function test_daily_series_has_one_point_per_day_including_empty_days(): void
    {
        $this->makeCall(['cost_usd' => '1', 'called_at' => '2026-12-08 09:00:00']);
        $this->makeCall(['cost_usd' => '2', 'called_at' => '2026-12-08 18:00:00']);
        $rated = $this->makeCall(['cost_usd' => '5', 'called_at' => '2026-12-10 09:00:00']);
        $this->rate($rated, FeedbackSource::Human, true);

        $daily = collect($this->agg->daily($this->week()))->keyBy('date');

        $this->assertCount(7, $daily);
        $this->assertEqualsWithDelta(3.0, $daily['2026-12-08']['cost'], 1e-9);
        $this->assertSame(2, $daily['2026-12-08']['calls']);
        $this->assertSame(0.0, $daily['2026-12-09']['cost']);
        $this->assertNull($daily['2026-12-09']['quality']);
        $this->assertSame(100.0, $daily['2026-12-10']['quality']);
    }

    public function test_model_breakdown_sums_by_model(): void
    {
        $this->makeCall(['model' => 'big', 'cost_usd' => '3']);
        $this->makeCall(['model' => 'big', 'cost_usd' => '1']);
        $this->makeCall(['model' => 'small', 'cost_usd' => '0.5']);

        $models = collect($this->agg->byModel($this->week()))->keyBy('model');

        $this->assertEqualsWithDelta(4.0, $models['big']['cost'], 1e-9);
        $this->assertSame(2, $models['big']['calls']);
        $this->assertSame('big', $models->keys()->first());
    }
}
