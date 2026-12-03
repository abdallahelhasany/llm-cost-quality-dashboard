<?php

namespace App\Http\Controllers;

use App\Http\Requests\AlertRuleRequest;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Services\Alerts\AlertEvaluator;
use App\Services\Reporting\Aggregator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertRuleController extends Controller
{
    public function index(Aggregator $aggregator): View
    {
        $this->authorize('viewAny', AlertRule::class);

        return view('alerts.index', [
            'rules' => AlertRule::query()->orderBy('type')->orderBy('feature')->get(),
            'events' => AlertEvent::query()->with('rule')->latest('id')->limit(30)->get(),
            'features' => $aggregator->featureNames(),
        ]);
    }

    public function store(AlertRuleRequest $request): RedirectResponse
    {
        AlertRule::query()->create($this->attributes($request));

        return redirect()->route('alerts.index')->with('status', 'Alert rule created.');
    }

    public function update(AlertRuleRequest $request, AlertRule $rule): RedirectResponse
    {
        $rule->update($this->attributes($request));

        return redirect()->route('alerts.index')->with('status', 'Alert rule updated.');
    }

    public function destroy(AlertRule $rule): RedirectResponse
    {
        $this->authorize('delete', $rule);
        $rule->delete();

        return redirect()->route('alerts.index')->with('status', 'Alert rule deleted.');
    }

    public function evaluate(Request $request, AlertEvaluator $evaluator): RedirectResponse
    {
        $this->authorize('evaluate', AlertRule::class);

        $events = $evaluator->evaluate();

        return redirect()->route('alerts.index')->with('status', $events->count().' new alert event(s) recorded.');
    }

    /** @return array<string, mixed> */
    private function attributes(AlertRuleRequest $request): array
    {
        $data = $request->validated();
        $data['min_signals'] = $data['min_signals'] ?? 5;

        return $data;
    }
}
