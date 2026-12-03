<?php

namespace Tests\Feature;

use App\Enums\FeedbackSource;
use App\Models\AlertRule;
use App\Models\ApiToken;
use App\Models\CallFeedback;
use App\Models\ModelPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCalls;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use MakesCalls, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 12:00:00');
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/', '/calls', '/prices', '/alerts', '/tokens'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_login_and_logout(): void
    {
        $user = $this->admin();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_dashboard_shows_cost_latency_errors_and_quality_for_the_period(): void
    {
        $a = $this->makeCall(['feature' => 'support', 'cost_usd' => '1.50', 'latency_ms' => 1000, 'errored' => false]);
        $this->makeCall(['feature' => 'support', 'cost_usd' => '0.50', 'latency_ms' => 3000, 'errored' => true]);
        $this->makeCall(['feature' => 'search', 'cost_usd' => '3.00', 'latency_ms' => 2000]);
        $this->rate($a, FeedbackSource::Human, true);

        $this->actingAs($this->viewer())->get('/?period=7d')
            ->assertOk()
            ->assertSee('Last 7 days')
            ->assertSee('$5.00')                 // total cost
            ->assertSee('2.00 s')                // average latency of 1000, 3000, 2000
            ->assertSee('33.33%')                // 1 error in 3 calls
            ->assertSee('100.0%')                // one thumbs up
            ->assertSee('support')
            ->assertSee('search');
    }

    public function test_the_period_changes_what_is_counted(): void
    {
        $this->makeCall(['cost_usd' => '1.00', 'called_at' => '2026-12-10 08:00:00']);
        $this->makeCall(['cost_usd' => '40.00', 'called_at' => '2026-11-20 08:00:00']);
        $user = $this->viewer();

        $this->actingAs($user)->get('/?period=today')->assertSee('$1.00')->assertDontSee('$41.00');
        $this->actingAs($user)->get('/?period=30d')->assertSee('$41.00');
    }

    public function test_a_custom_range_is_validated(): void
    {
        $user = $this->viewer();

        $this->actingAs($user)->get('/?period=custom')->assertSessionHasErrors(['from', 'to']);
        $this->actingAs($user)->get('/?period=custom&from=2026-12-05&to=2026-12-01')->assertSessionHasErrors('to');
        $this->actingAs($user)->get('/?period=custom&from=2024-01-01&to=2026-12-01')->assertSessionHasErrors('to');
        $this->actingAs($user)->get('/?period=nonsense')->assertSessionHasErrors('period');
        $this->actingAs($user)->get('/?period=custom&from=2026-12-01&to=2026-12-03')->assertOk()->assertSee('1 Dec 2026 to 3 Dec 2026');
    }

    public function test_the_feature_filter_narrows_the_numbers(): void
    {
        $this->makeCall(['feature' => 'support', 'cost_usd' => '2.00']);
        $this->makeCall(['feature' => 'search', 'cost_usd' => '7.00']);

        $this->actingAs($this->viewer())->get('/?period=7d&feature=support')->assertSee('$2.00')->assertDontSee('$9.00');
    }

    public function test_the_dashboard_warns_about_unpriced_calls(): void
    {
        $this->makeCall(['cost_usd' => null]);

        $this->actingAs($this->viewer())->get('/?period=7d')->assertSee('use a model with no price');
    }

    public function test_an_empty_dashboard_renders_without_dividing_by_zero(): void
    {
        $this->actingAs($this->viewer())->get('/')->assertOk()->assertSee('No cost in this period.')->assertSee('No ratings in this period.');
    }

    public function test_calls_list_filters_and_paginates(): void
    {
        foreach (range(1, 30) as $i) {
            $this->makeCall(['feature' => 'bulk']);
        }
        $this->makeCall(['feature' => 'needle', 'errored' => true]);
        $user = $this->viewer();

        $byFeature = $this->actingAs($user)->get('/calls?feature=needle')->assertOk()->viewData('calls');
        $this->assertSame(['needle'], $byFeature->pluck('feature')->all());
        $byStatus = $this->actingAs($user)->get('/calls?status=error')->viewData('calls');
        $this->assertSame(['needle'], $byStatus->pluck('feature')->all());
        $this->actingAs($user)->get('/calls')->assertSee('Page 1 of 2');
        $this->actingAs($user)->get('/calls?from=2026-12-10&to=2026-12-09')->assertSessionHasErrors('to');
    }

    public function test_calls_can_be_filtered_by_rating(): void
    {
        $good = $this->makeCall(['feature' => 'good']);
        $bad = $this->makeCall(['feature' => 'bad']);
        $this->makeCall(['feature' => 'unrated']);
        $this->rate($good, FeedbackSource::Human, true);
        $this->rate($bad, FeedbackSource::Human, false);
        $user = $this->viewer();

        $this->assertSame(['bad'], $this->actingAs($user)->get('/calls?rating=down')->viewData('calls')->pluck('feature')->all());
        $this->assertSame(['good'], $this->actingAs($user)->get('/calls?rating=up')->viewData('calls')->pluck('feature')->all());
        $this->assertSame(['unrated'], $this->actingAs($user)->get('/calls?rating=none')->viewData('calls')->pluck('feature')->all());
    }

    public function test_a_signed_in_user_can_thumb_a_call_and_change_their_mind(): void
    {
        $call = $this->makeCall();
        $user = $this->viewer();

        $this->actingAs($user)->post("/calls/{$call->id}/rating", ['rating' => 'up'])->assertSessionHas('status');
        $this->actingAs($user)->post("/calls/{$call->id}/rating", ['rating' => 'down', 'note' => 'wrong answer']);

        $this->assertSame(1, CallFeedback::count());
        $row = CallFeedback::firstOrFail();
        $this->assertFalse($row->passed);
        $this->assertSame('human', $row->source);
        $this->assertSame('wrong answer', $row->note);
        $this->actingAs($user)->post("/calls/{$call->id}/rating", ['rating' => 'sideways'])->assertSessionHasErrors('rating');
    }

    public function test_the_call_page_shows_the_price_that_applied(): void
    {
        $price = $this->price('gpt-test', '2.50', '10.00');
        $call = $this->makeCall(['model_price_id' => $price->id, 'cost_usd' => '0.0075']);

        $this->actingAs($this->viewer())->get("/calls/{$call->id}")->assertOk()->assertSee('$2.50 in')->assertSee('$10.00 out');
        $this->actingAs($this->viewer())->get('/calls/9999')->assertNotFound()->assertSee('Page not found');
    }

    public function test_viewers_cannot_change_prices_but_admins_can(): void
    {
        $body = ['model' => 'gpt-new', 'input_per_million' => '1.25', 'output_per_million' => '5'];

        $this->actingAs($this->viewer())->post('/prices', $body)->assertForbidden();
        $this->assertSame(0, ModelPrice::count());

        $this->actingAs($this->admin())->post('/prices', $body)->assertRedirect('/prices');
        $this->assertSame('1.250000', ModelPrice::firstOrFail()->input_per_million);
    }

    public function test_price_form_validation(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/prices', ['model' => '', 'input_per_million' => -1, 'output_per_million' => 'x'])
            ->assertSessionHasErrors(['model', 'input_per_million', 'output_per_million']);
    }

    public function test_the_price_page_lists_versions_and_unpriced_models(): void
    {
        $this->price('gpt-test', '1.00', '2.00', now()->subDays(30));
        $this->price('gpt-test', '1.50', '3.00', now()->subDays(2));
        $this->makeCall(['model' => 'orphan-model', 'cost_usd' => null]);

        $this->actingAs($this->viewer())->get('/prices')
            ->assertOk()->assertSee('Superseded')->assertSee('Current')->assertSee('orphan-model');
    }

    public function test_only_admins_manage_alert_rules(): void
    {
        $data = ['type' => 'budget', 'feature' => 'support', 'threshold' => '25'];

        $this->actingAs($this->viewer())->post('/alerts', $data)->assertForbidden();
        $this->actingAs($this->viewer())->post('/alerts/evaluate')->assertForbidden();
        $this->actingAs($this->admin())->post('/alerts', $data)->assertRedirect('/alerts');

        $rule = AlertRule::firstOrFail();
        $this->assertSame('support', $rule->feature);
        $this->assertSame(5, $rule->min_signals);
        $this->assertFalse($rule->enabled, 'the form posts no enabled box, so the rule is created disabled');
    }

    public function test_alert_rule_validation(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/alerts', ['type' => 'budget', 'threshold' => '5'])->assertSessionHasErrors('feature');
        $this->actingAs($admin)->post('/alerts', ['type' => 'quality_floor', 'threshold' => '150'])->assertSessionHasErrors('threshold');
        $this->actingAs($admin)->post('/alerts', ['type' => 'nope', 'threshold' => '5'])->assertSessionHasErrors('type');
        $this->actingAs($admin)->post('/alerts', ['type' => 'quality_floor', 'threshold' => '80'])->assertSessionHasNoErrors();
    }

    public function test_an_admin_can_edit_disable_and_delete_a_rule(): void
    {
        $admin = $this->admin();
        $rule = AlertRule::create(['type' => 'budget', 'feature' => 'support', 'threshold' => 10]);

        $this->actingAs($admin)->put("/alerts/{$rule->id}", ['type' => 'budget', 'feature' => 'support', 'threshold' => '99', 'notify_email' => 'a@example.com']);
        $this->assertEqualsWithDelta(99.0, (float) $rule->fresh()->threshold, 1e-6);
        $this->assertFalse($rule->fresh()->enabled, 'an unchecked box disables the rule');

        $this->actingAs($this->viewer())->delete("/alerts/{$rule->id}")->assertForbidden();
        $this->actingAs($admin)->delete("/alerts/{$rule->id}")->assertRedirect('/alerts');
        $this->assertSame(0, AlertRule::count());
    }

    public function test_the_alerts_page_lists_events_and_check_now_records_them(): void
    {
        $admin = $this->admin();
        AlertRule::create(['type' => 'budget', 'feature' => 'support', 'threshold' => 1]);
        $this->makeCall(['cost_usd' => '9']);

        $this->actingAs($admin)->post('/alerts/evaluate')->assertSessionHas('status', '1 new alert event(s) recorded.');
        $this->actingAs($admin)->get('/alerts')->assertSee('Breach')->assertSee('Spent $9.00 against a $1.00 daily budget');
    }

    public function test_viewers_cannot_see_or_create_ingest_tokens(): void
    {
        $viewer = $this->viewer();

        $this->actingAs($viewer)->get('/tokens')->assertForbidden();
        $this->actingAs($viewer)->post('/tokens', ['name' => 'x'])->assertForbidden();
        $this->assertSame(0, ApiToken::count());
    }

    public function test_a_token_can_be_revoked(): void
    {
        [$plain, $token] = $this->token();

        $this->actingAs($this->admin())->delete("/tokens/{$token->id}")->assertRedirect('/tokens');

        $this->assertFalse($token->fresh()->isActive());
        $this->postJson('/api/v1/calls', [], ['Authorization' => "Bearer {$plain}"])->assertStatus(401);
    }

    public function test_the_theme_is_applied_and_credited(): void
    {
        $html = $this->actingAs($this->viewer())->get('/')->getContent();

        $this->assertStringContainsString('Abdallah Elhasany', $html);
        $this->assertStringContainsString('Abdallah Elhasany | عبدالله الحسني', $html);
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $html);
    }
}
