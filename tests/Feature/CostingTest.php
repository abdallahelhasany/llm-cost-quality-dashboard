<?php

namespace Tests\Feature;

use App\Models\LlmCall;
use App\Services\Costing\PriceBook;
use App\Services\Ingest\CallIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCalls;
use Tests\TestCase;

class CostingTest extends TestCase
{
    use MakesCalls, RefreshDatabase;

    private function log(string $model, int $in, int $out, ?string $at = null): LlmCall
    {
        return app(CallIngestor::class)->ingest([
            'model' => $model, 'feature' => 'support', 'prompt_tokens' => $in, 'completion_tokens' => $out,
            'latency_ms' => 400, 'occurred_at' => $at,
        ])[0];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 12:00:00');
    }

    public function test_a_call_is_costed_from_input_and_output_tokens_at_the_models_price(): void
    {
        app(PriceBook::class)->set('gpt-x', '2.50', '10.00', now()->subDay());

        $call = $this->log('gpt-x', 1000, 500);

        $this->assertSame('0.00750000', $call->fresh()->cost_usd);
        $this->assertNotNull($call->model_price_id);
    }

    public function test_changing_a_price_recosts_new_calls_and_leaves_old_calls_on_their_price(): void
    {
        $book = app(PriceBook::class);
        $book->set('gpt-x', '2.00', '8.00', now()->subDays(5));

        $before = $this->log('gpt-x', 1_000_000, 1_000_000);   // 2 + 8 = 10
        $this->assertSame('10.00000000', $before->fresh()->cost_usd);

        $this->travelTo('2026-12-10 13:00:00');
        $book->set('gpt-x', '4.00', '16.00');                   // price doubles now

        $after = $this->log('gpt-x', 1_000_000, 1_000_000);    // 4 + 16 = 20

        $this->assertSame('20.00000000', $after->fresh()->cost_usd);
        $this->assertSame('10.00000000', $before->fresh()->cost_usd, 'history keeps the price that applied then');
        $this->assertNotSame($before->fresh()->model_price_id, $after->fresh()->model_price_id);
    }

    public function test_a_backdated_call_uses_the_price_in_force_at_its_own_time(): void
    {
        $book = app(PriceBook::class);
        $book->set('gpt-x', '1.00', '1.00', now()->subDays(10));
        $book->set('gpt-x', '3.00', '3.00', now()->subDays(2));

        $old = $this->log('gpt-x', 1_000_000, 0, now()->subDays(5)->toIso8601String());
        $new = $this->log('gpt-x', 1_000_000, 0, now()->subDay()->toIso8601String());

        $this->assertSame('1.00000000', $old->fresh()->cost_usd);
        $this->assertSame('3.00000000', $new->fresh()->cost_usd);
    }

    public function test_calls_on_an_unpriced_model_are_stored_uncosted(): void
    {
        $call = $this->log('mystery-model', 1000, 1000);

        $this->assertNull($call->fresh()->cost_usd);
        $this->assertNull($call->fresh()->model_price_id);
    }

    public function test_adding_the_missing_price_costs_the_waiting_calls_at_the_price_for_their_time(): void
    {
        $waiting = $this->log('new-model', 2_000_000, 1_000_000, now()->subDays(3)->toIso8601String());
        $this->assertNull($waiting->fresh()->cost_usd);

        app(PriceBook::class)->set('new-model', '1.50', '6.00', now()->subDays(7));

        $this->assertSame('9.00000000', $waiting->fresh()->cost_usd);   // 2*1.5 + 1*6
    }

    public function test_a_call_made_before_the_first_price_stays_uncosted(): void
    {
        $early = $this->log('new-model', 1000, 1000, now()->subDays(10)->toIso8601String());

        app(PriceBook::class)->set('new-model', '1', '1', now()->subDays(2));

        $this->assertNull($early->fresh()->cost_usd);
    }

    public function test_recosting_never_touches_calls_that_already_have_a_cost(): void
    {
        $book = app(PriceBook::class);
        $book->set('gpt-x', '1.00', '1.00', now()->subDays(4));
        $done = $this->log('gpt-x', 1_000_000, 0);

        $book->set('gpt-x', '9.00', '9.00', now()->subDays(1));

        $this->assertSame('1.00000000', $done->fresh()->cost_usd);
    }

    public function test_a_future_dated_price_does_not_apply_yet(): void
    {
        $book = app(PriceBook::class);
        $book->set('gpt-x', '1.00', '1.00', now()->subDay());
        $book->set('gpt-x', '5.00', '5.00', now()->addDays(3));

        $this->assertSame('1.00000000', $this->log('gpt-x', 1_000_000, 0)->fresh()->cost_usd);
    }
}
