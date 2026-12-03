<?php

namespace Tests\Concerns;

use App\Enums\FeedbackSource;
use App\Models\ApiToken;
use App\Models\CallFeedback;
use App\Models\LlmCall;
use App\Models\ModelPrice;
use App\Models\User;
use Carbon\CarbonInterface;

trait MakesCalls
{
    protected function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    protected function viewer(): User
    {
        return User::factory()->create(['role' => User::ROLE_VIEWER]);
    }

    /** A call with explicit numbers, bypassing the price book so tests control cost exactly. */
    protected function makeCall(array $attributes = []): LlmCall
    {
        return LlmCall::query()->create($attributes + [
            'model' => 'gpt-test',
            'feature' => 'support',
            'prompt_tokens' => 100,
            'completion_tokens' => 50,
            'latency_ms' => 500,
            'errored' => false,
            'called_at' => now(),
            'cost_usd' => '0.01000000',
        ]);
    }

    protected function rate(LlmCall $call, FeedbackSource $source, bool $passed, string $evaluator = ''): CallFeedback
    {
        return CallFeedback::query()->create([
            'llm_call_id' => $call->id,
            'source' => $source->value,
            'evaluator' => $evaluator !== '' ? $evaluator : 'e'.CallFeedback::query()->count(),
            'passed' => $passed,
        ]);
    }

    protected function price(string $model, string $in, string $out, ?CarbonInterface $from = null): ModelPrice
    {
        return ModelPrice::query()->create([
            'model' => $model, 'input_per_million' => $in, 'output_per_million' => $out,
            'effective_from' => $from ?? now()->subYear(),
        ]);
    }

    /** @return array{0: string, 1: ApiToken} */
    protected function token(string $name = 'test'): array
    {
        $plain = 'llmd_'.bin2hex(random_bytes(10));

        return [$plain, ApiToken::query()->create(['name' => $name, 'token_hash' => ApiToken::hash($plain), 'token_hint' => substr($plain, -4)])];
    }
}
