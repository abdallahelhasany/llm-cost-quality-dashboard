<?php

namespace Database\Seeders;

use App\Enums\AlertType;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Models\LlmCall;
use App\Models\ModelPrice;
use App\Models\User;
use App\Services\Alerts\AlertEvaluator;
use App\Services\Costing\CostCalculator;
use App\Services\Costing\PriceBook;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Four weeks of synthetic traffic for four features, so the dashboard has real shapes to show:
 * a price change on one model, a runaway-spend day, a quality dip, and calls on a model that
 * has no price yet. The generator is seeded, so every run produces the same numbers.
 * None of this talks to any provider: these are rows, not real model calls.
 */
class DemoSeeder extends Seeder
{
    public function run(PriceBook $prices, CostCalculator $calculator, AlertEvaluator $evaluator): void
    {
        mt_srand(2812);
        $now = CarbonImmutable::now();

        $password = (string) env('DEMO_PASSWORD', 'demo-password');
        $admin = User::query()->updateOrCreate(['email' => 'admin@example.com'], ['name' => 'Abdallah Elhasany', 'role' => User::ROLE_ADMIN, 'password' => $password]);
        User::query()->updateOrCreate(['email' => 'viewer@example.com'], ['name' => 'Read-only viewer', 'role' => User::ROLE_VIEWER, 'password' => $password]);

        $this->seedPrices($prices, $now, $admin->id);

        $features = $this->profiles();
        $rows = [];
        $feedback = [];
        $id = (int) LlmCall::query()->max('id');

        for ($ago = 29; $ago >= 0; $ago--) {
            $day = $now->startOfDay()->subDays($ago);
            $isToday = $ago === 0;
            $span = $isToday ? max(900, $now->getTimestamp() - $day->getTimestamp() - 60) : 86400;
            $weekend = in_array($day->dayOfWeekIso, [6, 7], true) ? 0.5 : 1.0;

            foreach ($features as $name => $p) {
                $count = (int) round($p['per_day'] * $weekend * ($isToday ? $span / 86400 : 1) * (0.9 + mt_rand(0, 20) / 100));
                $quality = $p['quality'];

                $special = $this->special($name, $ago);
                $count = (int) round($count * $special['volume']);

                for ($i = 0; $i < $count; $i++) {
                    $id++;
                    $model = $special['model'] ?? $this->pick($p['models']);
                    $prompt = (int) round(mt_rand($p['prompt'][0], $p['prompt'][1]) * $special['prompt']);
                    $completion = mt_rand($p['completion'][0], $p['completion'][1]);
                    $at = $day->addSeconds(mt_rand(0, $span - 1));
                    $errored = mt_rand(1, 10000) <= $p['error'] * 100;
                    $price = $this->priceAt($model, $at);

                    $rows[] = [
                        'id' => $id,
                        'external_id' => null,
                        'model' => $model,
                        'feature' => $name,
                        'prompt_tokens' => $prompt,
                        'completion_tokens' => $errored ? 0 : $completion,
                        'latency_ms' => (int) round(mt_rand($p['latency'][0], $p['latency'][1]) * ($errored ? 1.8 : 1)),
                        'errored' => $errored ? 1 : 0,
                        'error_message' => $errored ? 'upstream timeout' : null,
                        'called_at' => $at->toDateTimeString(),
                        'model_price_id' => $price?->id,
                        'cost_usd' => $price ? $calculator->cost($prompt, $errored ? 0 : $completion, (string) $price->input_per_million, (string) $price->output_per_million) : null,
                        'created_at' => $at->toDateTimeString(),
                        'updated_at' => $at->toDateTimeString(),
                    ];

                    $q = $special['quality'] ?? $quality;

                    if (! $errored && mt_rand(1, 100) <= 30) {
                        $feedback[] = $this->verdict($id, 'human', 'api', mt_rand(1, 1000) <= $q * 1000, $at);
                    }
                    if (! $errored && mt_rand(1, 100) <= 55) {
                        $feedback[] = $this->verdict($id, 'eval', 'faithfulness-v1', mt_rand(1, 1000) <= ($q - 0.02) * 1000, $at);
                    }
                }
            }
        }

        // A model that was called before anyone priced it: its calls wait, uncosted, until a price is added.
        for ($i = 0; $i < 14; $i++) {
            $id++;
            $at = $now->subMinutes(mt_rand(30, 1200));
            $rows[] = [
                'id' => $id, 'external_id' => null, 'model' => 'mistral-large', 'feature' => 'doc-summarizer',
                'prompt_tokens' => mt_rand(2500, 7000), 'completion_tokens' => mt_rand(300, 800), 'latency_ms' => mt_rand(1800, 5200),
                'errored' => 0, 'error_message' => null, 'called_at' => $at->toDateTimeString(),
                'model_price_id' => null, 'cost_usd' => null, 'created_at' => $at->toDateTimeString(), 'updated_at' => $at->toDateTimeString(),
            ];
        }

        DB::transaction(function () use ($rows, $feedback) {
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('llm_calls')->insert($chunk);
            }
            foreach (array_chunk($feedback, 300) as $chunk) {
                DB::table('call_feedback')->insert($chunk);
            }
        });

        $this->seedAlerts($evaluator, $now);
    }

    private function seedPrices(PriceBook $prices, CarbonImmutable $now, int $adminId): void
    {
        $note = 'Demo price, edit to match your provider.';
        $start = $now->startOfDay()->subDays(45);

        $prices->set('gpt-4o-mini', '0.15', '0.60', $start, $adminId, $note);
        $prices->set('gpt-4o', '2.50', '10.00', $start, $adminId, $note);
        $prices->set('gpt-4o', '2.00', '8.00', $now->startOfDay()->subDays(12)->setTime(6, 0), $adminId, 'Volume discount from the 12th day back.');
        $prices->set('claude-3-5-sonnet', '3.00', '15.00', $start, $adminId, $note);
        $prices->set('llama-3.1-70b', '0.60', '0.80', $start, $adminId, 'Self-hosted, amortised GPU cost per million tokens.');
    }

    private function seedAlerts(AlertEvaluator $evaluator, CarbonImmutable $now): void
    {
        AlertRule::query()->create(['type' => AlertType::Budget, 'feature' => 'support-assistant', 'threshold' => 1.00]);
        AlertRule::query()->create(['type' => AlertType::Budget, 'feature' => 'ticket-classifier', 'threshold' => 0.05]);
        AlertRule::query()->create(['type' => AlertType::Budget, 'feature' => 'doc-summarizer', 'threshold' => 6.00]);
        AlertRule::query()->create(['type' => AlertType::QualityFloor, 'feature' => 'search-rerank', 'threshold' => 75, 'min_signals' => 8]);
        AlertRule::query()->create(['type' => AlertType::QualityFloor, 'feature' => null, 'threshold' => 70, 'min_signals' => 30]);

        // Replay the last two days as the scheduler would have seen them, then today.
        foreach ([$now->startOfDay()->subDays(2)->setTime(23, 0), $now->startOfDay()->subDay()->setTime(23, 0), $now] as $at) {
            $evaluator->evaluate($at)->each(fn (AlertEvent $e) => $e->forceFill(['created_at' => $at, 'updated_at' => $at])->save());
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function profiles(): array
    {
        return [
            'support-assistant' => ['per_day' => 220, 'models' => ['gpt-4o-mini' => 80, 'gpt-4o' => 20], 'prompt' => [900, 2200], 'completion' => [150, 520], 'latency' => [700, 2300], 'error' => 1.5, 'quality' => 0.91],
            'ticket-classifier' => ['per_day' => 120, 'models' => ['gpt-4o-mini' => 100], 'prompt' => [300, 620], 'completion' => [10, 40], 'latency' => [240, 640], 'error' => 0.8, 'quality' => 0.95],
            'doc-summarizer' => ['per_day' => 60, 'models' => ['claude-3-5-sonnet' => 100], 'prompt' => [3000, 9000], 'completion' => [300, 900], 'latency' => [2500, 7000], 'error' => 3.0, 'quality' => 0.84],
            'search-rerank' => ['per_day' => 80, 'models' => ['llama-3.1-70b' => 100], 'prompt' => [1200, 2500], 'completion' => [20, 80], 'latency' => [400, 1100], 'error' => 1.0, 'quality' => 0.88],
        ];
    }

    /** One-off incidents layered on the baseline: day offsets are days before today. */
    private function special(string $feature, int $ago): array
    {
        $none = ['volume' => 1.0, 'prompt' => 1.0, 'model' => null, 'quality' => null];

        // A retry loop sent long prompts to the large model today.
        if ($feature === 'support-assistant' && $ago === 0) {
            return ['volume' => 2.2, 'prompt' => 4.5, 'model' => 'gpt-4o', 'quality' => null];
        }
        // The classifier was re-run over a backlog two days ago.
        if ($feature === 'ticket-classifier' && $ago === 2) {
            return ['volume' => 9.0, 'prompt' => 1.0, 'model' => null, 'quality' => null];
        }
        // The reranker got worse after a prompt change today.
        if ($feature === 'search-rerank' && $ago === 0) {
            return ['volume' => 1.0, 'prompt' => 1.0, 'model' => null, 'quality' => 0.52];
        }

        return $none;
    }

    /** @param array<string, int> $weights */
    private function pick(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $model => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $model;
            }
        }

        return array_key_first($weights);
    }

    private ?array $priceCache = null;

    private function priceAt(string $model, CarbonImmutable $at): ?ModelPrice
    {
        $this->priceCache ??= ModelPrice::query()->orderByDesc('effective_from')->get()->groupBy('model')->all();

        foreach ($this->priceCache[$model] ?? [] as $price) {
            if ($price->effective_from->lte($at)) {
                return $price;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function verdict(int $callId, string $source, string $evaluator, bool $passed, CarbonImmutable $at): array
    {
        return [
            'llm_call_id' => $callId, 'source' => $source, 'evaluator' => $evaluator, 'passed' => $passed ? 1 : 0,
            'note' => null, 'created_at' => $at->toDateTimeString(), 'updated_at' => $at->toDateTimeString(),
        ];
    }
}
