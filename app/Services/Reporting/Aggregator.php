<?php

namespace App\Services\Reporting;

use App\Models\LlmCall;
use App\Services\Quality\QualityScorer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * All dashboard numbers. Every query is bounded by the period (called_at in [from, to)),
 * and the SQL is plain enough to run unchanged on sqlite and MySQL.
 */
class Aggregator
{
    public function __construct(private readonly QualityScorer $scorer) {}

    public function calls(Period $period, ?string $feature = null): Builder
    {
        return LlmCall::query()
            ->where('called_at', '>=', $period->from)
            ->where('called_at', '<', $period->to)
            ->when($feature !== null, fn (Builder $q) => $q->where('feature', $feature));
    }

    /**
     * @return array{calls:int,cost:float,prompt_tokens:int,completion_tokens:int,avg_latency_ms:float,p95_latency_ms:?int,errors:int,error_rate:float,unpriced:int,cost_per_1k_calls:?float,quality:?float,human_total:int,human_passed:int,eval_total:int,eval_passed:int}
     */
    public function summary(Period $period, ?string $feature = null): array
    {
        $query = $this->calls($period, $feature);

        $row = (clone $query)->toBase()->selectRaw(
            'COUNT(*) AS calls,'
            .' COALESCE(SUM(cost_usd), 0) AS cost,'
            .' COALESCE(SUM(prompt_tokens), 0) AS prompt_tokens,'
            .' COALESCE(SUM(completion_tokens), 0) AS completion_tokens,'
            .' COALESCE(AVG(latency_ms), 0) AS avg_latency,'
            .' COALESCE(SUM(CASE WHEN errored = 1 THEN 1 ELSE 0 END), 0) AS errors,'
            .' COALESCE(SUM(CASE WHEN cost_usd IS NULL THEN 1 ELSE 0 END), 0) AS unpriced'
        )->first();

        $calls = (int) $row->calls;
        $cost = (float) $row->cost;
        $quality = $this->quality($query);

        return [
            'calls' => $calls,
            'cost' => $cost,
            'prompt_tokens' => (int) $row->prompt_tokens,
            'completion_tokens' => (int) $row->completion_tokens,
            'avg_latency_ms' => round((float) $row->avg_latency, 1),
            'p95_latency_ms' => $this->p95($query, $calls),
            'errors' => (int) $row->errors,
            'error_rate' => $calls > 0 ? round($row->errors / $calls * 100, 2) : 0.0,
            'unpriced' => (int) $row->unpriced,
            'cost_per_1k_calls' => $calls > 0 ? $cost / $calls * 1000 : null,
            'quality' => $quality['score'],
            'human_total' => $quality['human_total'],
            'human_passed' => $quality['human_passed'],
            'eval_total' => $quality['eval_total'],
            'eval_passed' => $quality['eval_passed'],
        ];
    }

    /** One summary per feature seen in the period, most expensive first. */
    public function byFeature(Period $period): array
    {
        $features = $this->calls($period)->toBase()->distinct()->orderBy('feature')->pluck('feature');

        return $features
            ->map(fn (string $feature) => ['feature' => $feature] + $this->summary($period, $feature))
            ->sortByDesc('cost')
            ->values()
            ->all();
    }

    /** @return list<array{model:string,calls:int,cost:float,prompt_tokens:int,completion_tokens:int}> */
    public function byModel(Period $period, ?string $feature = null): array
    {
        return $this->calls($period, $feature)->toBase()
            ->selectRaw('model, COUNT(*) AS calls, COALESCE(SUM(cost_usd), 0) AS cost, SUM(prompt_tokens) AS prompt_tokens, SUM(completion_tokens) AS completion_tokens')
            ->groupBy('model')
            ->orderByDesc('cost')
            ->get()
            ->map(fn ($r) => [
                'model' => $r->model,
                'calls' => (int) $r->calls,
                'cost' => (float) $r->cost,
                'prompt_tokens' => (int) $r->prompt_tokens,
                'completion_tokens' => (int) $r->completion_tokens,
            ])->all();
    }

    /**
     * One entry per day in the period, empty days included so the chart has no holes.
     *
     * @return list<array{date:string,cost:float,calls:int,quality:?float}>
     */
    public function daily(Period $period, ?string $feature = null): array
    {
        $rows = $this->calls($period, $feature)->toBase()
            ->selectRaw('DATE(called_at) AS day, COUNT(*) AS calls, COALESCE(SUM(cost_usd), 0) AS cost')
            ->groupBy(DB::raw('DATE(called_at)'))
            ->get()->keyBy('day');

        $quality = DB::table('call_feedback AS f')
            ->join('llm_calls AS c', 'c.id', '=', 'f.llm_call_id')
            ->where('c.called_at', '>=', $period->from)
            ->where('c.called_at', '<', $period->to)
            ->when($feature !== null, fn ($q) => $q->where('c.feature', $feature))
            ->selectRaw($this->feedbackColumns('f').', DATE(c.called_at) AS day')
            ->groupBy(DB::raw('DATE(c.called_at)'))
            ->get()->keyBy('day');

        $series = [];
        for ($d = $period->from; $d < $period->to; $d = $d->addDay()) {
            $key = $d->format('Y-m-d');
            $q = $quality->get($key);

            $series[] = [
                'date' => $key,
                'cost' => (float) ($rows->get($key)->cost ?? 0),
                'calls' => (int) ($rows->get($key)->calls ?? 0),
                'quality' => $q ? $this->scorer->score((int) $q->human_total, (int) $q->human_passed, (int) $q->eval_total, (int) $q->eval_passed) : null,
            ];
        }

        return $series;
    }

    /** Distinct feature names ever logged, for filters and rule forms. */
    public function featureNames(): array
    {
        return LlmCall::query()->toBase()->distinct()->orderBy('feature')->pluck('feature')->all();
    }

    /** Nearest-rank 95th percentile of latency: the smallest value with at least 95% of calls at or below it. */
    private function p95(Builder $query, int $count): ?int
    {
        if ($count === 0) {
            return null;
        }

        $rank = intdiv(95 * $count + 99, 100);

        $value = (clone $query)->toBase()->reorder()->orderBy('latency_ms')->offset($rank - 1)->limit(1)->value('latency_ms');

        return $value === null ? null : (int) $value;
    }

    /** @return array{score:?float,human_total:int,human_passed:int,eval_total:int,eval_passed:int} */
    private function quality(Builder $query): array
    {
        $row = DB::table('call_feedback AS f')
            ->joinSub((clone $query)->toBase()->select('llm_calls.id'), 'c', 'c.id', '=', 'f.llm_call_id')
            ->selectRaw($this->feedbackColumns('f'))
            ->first();

        $ht = (int) ($row->human_total ?? 0);
        $hp = (int) ($row->human_passed ?? 0);
        $et = (int) ($row->eval_total ?? 0);
        $ep = (int) ($row->eval_passed ?? 0);

        return [
            'score' => $this->scorer->score($ht, $hp, $et, $ep),
            'human_total' => $ht,
            'human_passed' => $hp,
            'eval_total' => $et,
            'eval_passed' => $ep,
        ];
    }

    private function feedbackColumns(string $alias): string
    {
        return "COALESCE(SUM(CASE WHEN {$alias}.source = 'human' THEN 1 ELSE 0 END), 0) AS human_total,"
            ." COALESCE(SUM(CASE WHEN {$alias}.source = 'human' AND {$alias}.passed = 1 THEN 1 ELSE 0 END), 0) AS human_passed,"
            ." COALESCE(SUM(CASE WHEN {$alias}.source = 'eval' THEN 1 ELSE 0 END), 0) AS eval_total,"
            ." COALESCE(SUM(CASE WHEN {$alias}.source = 'eval' AND {$alias}.passed = 1 THEN 1 ELSE 0 END), 0) AS eval_passed";
    }
}
