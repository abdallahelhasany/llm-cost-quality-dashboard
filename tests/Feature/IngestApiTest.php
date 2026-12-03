<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\LlmCall;
use App\Services\Costing\PriceBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCalls;
use Tests\TestCase;

class IngestApiTest extends TestCase
{
    use MakesCalls, RefreshDatabase;

    private array $valid = [
        'model' => 'gpt-x', 'feature' => 'support-assistant',
        'prompt_tokens' => 1000, 'completion_tokens' => 500, 'latency_ms' => 820,
    ];

    private function send(array $body, ?string $token = null)
    {
        return $this->postJson('/api/v1/calls', $body, $token ? ['Authorization' => "Bearer {$token}"] : []);
    }

    public function test_a_token_is_required(): void
    {
        $this->send($this->valid)->assertStatus(401);
        $this->send($this->valid, 'llmd_not-a-real-token')->assertStatus(401);
        $this->assertSame(0, LlmCall::count());
    }

    public function test_a_revoked_token_is_refused(): void
    {
        [$plain, $token] = $this->token();
        $token->update(['revoked_at' => now()]);

        $this->send($this->valid, $plain)->assertStatus(401);
    }

    public function test_a_valid_call_is_stored_and_costed(): void
    {
        app(PriceBook::class)->set('gpt-x', '2.50', '10.00', now()->subDay());
        [$plain, $token] = $this->token();

        $this->send($this->valid + ['errored' => false], $plain)
            ->assertCreated()
            ->assertJsonPath('cost_usd', '0.00750000')
            ->assertJsonPath('priced', true)
            ->assertJsonPath('created', true);

        $call = LlmCall::firstOrFail();
        $this->assertSame(['gpt-x', 'support-assistant', 1000, 500, 820], [$call->model, $call->feature, $call->prompt_tokens, $call->completion_tokens, $call->latency_ms]);
        $this->assertNotNull($token->fresh()->last_used_at);
    }

    public function test_an_unpriced_model_is_accepted_and_reported_as_unpriced(): void
    {
        [$plain] = $this->token();

        $this->send($this->valid, $plain)->assertCreated()->assertJsonPath('priced', false)->assertJsonPath('cost_usd', null);
    }

    public function test_negative_token_counts_are_rejected(): void
    {
        [$plain] = $this->token();

        $this->send(['prompt_tokens' => -1] + $this->valid, $plain)->assertStatus(422)->assertJsonValidationErrors('prompt_tokens');
        $this->send(['completion_tokens' => -10] + $this->valid, $plain)->assertStatus(422)->assertJsonValidationErrors('completion_tokens');
        $this->send(['latency_ms' => -1] + $this->valid, $plain)->assertStatus(422)->assertJsonValidationErrors('latency_ms');
        $this->assertSame(0, LlmCall::count());
    }

    public function test_required_fields_and_types_are_validated(): void
    {
        [$plain] = $this->token();

        $this->send([], $plain)->assertStatus(422)->assertJsonValidationErrors(['model', 'feature', 'prompt_tokens', 'completion_tokens', 'latency_ms']);
        $this->send(['prompt_tokens' => 'many'] + $this->valid, $plain)->assertJsonValidationErrors('prompt_tokens');
        $this->send(['occurred_at' => now()->addDay()->toIso8601String()] + $this->valid, $plain)->assertJsonValidationErrors('occurred_at');
    }

    public function test_an_errored_call_keeps_its_flag_and_message(): void
    {
        [$plain] = $this->token();

        $this->send(['errored' => true, 'error_message' => 'rate limited'] + $this->valid, $plain)->assertCreated();

        $call = LlmCall::firstOrFail();
        $this->assertTrue($call->errored);
        $this->assertSame('rate limited', $call->error_message);
    }

    public function test_resending_an_external_id_does_not_log_the_call_twice(): void
    {
        [$plain] = $this->token();
        $body = ['external_id' => 'req-123'] + $this->valid;

        $first = $this->send($body, $plain)->assertCreated();
        $second = $this->send($body, $plain)->assertOk()->assertJsonPath('created', false);

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame(1, LlmCall::count());
    }

    public function test_a_batch_is_stored_together(): void
    {
        [$plain] = $this->token();

        $this->postJson('/api/v1/calls/batch', ['calls' => [$this->valid, ['feature' => 'other'] + $this->valid]], ['Authorization' => "Bearer {$plain}"])
            ->assertCreated()->assertJsonPath('accepted', 2);

        $this->assertSame(2, LlmCall::count());
    }

    public function test_one_bad_row_rejects_the_whole_batch_and_names_the_row(): void
    {
        [$plain] = $this->token();

        $this->postJson('/api/v1/calls/batch', ['calls' => [$this->valid, ['prompt_tokens' => -4] + $this->valid]], ['Authorization' => "Bearer {$plain}"])
            ->assertStatus(422)->assertJsonValidationErrors('calls.1.prompt_tokens');

        $this->assertSame(0, LlmCall::count());
    }

    public function test_a_batch_over_the_row_cap_is_refused(): void
    {
        [$plain] = $this->token();
        config(['dashboard.max_batch' => 2]);

        $this->postJson('/api/v1/calls/batch', ['calls' => [$this->valid, $this->valid, $this->valid]], ['Authorization' => "Bearer {$plain}"])
            ->assertStatus(422)->assertJsonValidationErrors('calls');
    }

    public function test_eval_feedback_attaches_to_a_call_and_replaces_the_same_evaluator(): void
    {
        [$plain] = $this->token();
        $call = $this->makeCall();
        $headers = ['Authorization' => "Bearer {$plain}"];

        $this->postJson("/api/v1/calls/{$call->id}/feedback", ['source' => 'eval', 'evaluator' => 'faithfulness', 'passed' => false], $headers)->assertCreated();
        $this->postJson("/api/v1/calls/{$call->id}/feedback", ['source' => 'eval', 'evaluator' => 'faithfulness', 'passed' => true], $headers)->assertCreated();
        $this->postJson("/api/v1/calls/{$call->id}/feedback", ['source' => 'eval', 'evaluator' => 'toxicity', 'passed' => true], $headers)->assertCreated();

        $this->assertSame(2, $call->feedback()->count());
        $this->assertTrue($call->feedback()->where('evaluator', 'faithfulness')->firstOrFail()->passed);
    }

    public function test_eval_feedback_needs_an_evaluator_name_and_a_known_call(): void
    {
        [$plain] = $this->token();
        $call = $this->makeCall();
        $headers = ['Authorization' => "Bearer {$plain}"];

        $this->postJson("/api/v1/calls/{$call->id}/feedback", ['source' => 'eval', 'passed' => true], $headers)->assertStatus(422)->assertJsonValidationErrors('evaluator');
        $this->postJson('/api/v1/calls/99999/feedback', ['source' => 'human', 'passed' => true], $headers)->assertNotFound();
        $this->postJson("/api/v1/calls/{$call->id}/feedback", ['source' => 'human', 'passed' => true])->assertStatus(401);
    }

    public function test_only_the_token_hash_is_stored(): void
    {
        $this->actingAs($this->admin())->post('/tokens', ['name' => 'prod'])->assertRedirect('/tokens');

        $plain = session('new_token');
        $row = ApiToken::firstOrFail();

        $this->assertStringStartsWith('llmd_', $plain);
        $this->assertSame(ApiToken::hash($plain), $row->token_hash);
        $this->assertStringNotContainsString($plain, json_encode($row->toArray()));
        $this->send($this->valid, $plain)->assertCreated();
    }
}
