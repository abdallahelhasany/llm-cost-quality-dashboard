<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Models\AlertEvent;
use App\Services\Reporting\Aggregator;
use App\Services\Reporting\Forecaster;
use App\Support\SvgChart;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(DashboardRequest $request, Aggregator $aggregator, Forecaster $forecaster): View
    {
        $period = $request->period();
        $feature = $request->input('feature') ?: null;
        $now = CarbonImmutable::now();

        $daily = $aggregator->daily($period, $feature);
        $byFeature = $aggregator->byFeature($period);

        $qualitySeries = array_map(fn ($d) => ['label' => $d['date'], 'value' => $d['quality']], $daily);
        $known = array_filter(array_column($qualitySeries, 'value'), fn ($v) => $v !== null);
        $qualityFloor = $known === [] ? 0.0 : max(0.0, floor(min($known) / 10) * 10 - 10);

        return view('dashboard', [
            'period' => $period,
            'feature' => $feature,
            'features' => $aggregator->featureNames(),
            'summary' => $aggregator->summary($period, $feature),
            'forecast' => $forecaster->month($now, $feature),
            'byFeature' => $byFeature,
            'byModel' => $aggregator->byModel($period, $feature),
            'costChart' => SvgChart::bars(array_map(fn ($d) => ['label' => $d['date'], 'value' => $d['cost']], $daily)),
            'qualityChart' => SvgChart::line($qualitySeries, $qualityFloor, 100),
            'maxFeatureCost' => max(array_column($byFeature, 'cost') ?: [0]),
            'events' => AlertEvent::query()->with('rule')->latest('id')->limit(6)->get(),
        ]);
    }
}
