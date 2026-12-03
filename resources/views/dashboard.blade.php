@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php($f = \App\Support\Fmt::class)
<div class="page-head">
    <div>
        <h1>Cost and quality</h1>
        <p>{{ $period->label() }}{{ $feature ? ' · '.$feature : ' · all features' }}</p>
    </div>
    <form method="GET" action="{{ route('dashboard') }}" class="form-row" id="filters">
        <div>
            <label for="period">Period</label>
            <select id="period" name="period" onchange="this.form.submit()">
                @foreach (\App\Services\Reporting\Period::KEYS as $k => $name)
                    <option value="{{ $k }}" @selected($period->key === $k)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        @if ($period->key === 'custom')
            <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
            <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
        @endif
        <div>
            <label for="feature">Feature</label>
            <select id="feature" name="feature" onchange="this.form.submit()">
                <option value="">All features</option>
                @foreach ($features as $name)
                    <option value="{{ $name }}" @selected($feature === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="shrink"><button class="btn secondary" type="submit">Apply</button></div>
    </form>
</div>

@if ($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif

@if ($summary['unpriced'] > 0)
    <div class="notice">{{ $f::int($summary['unpriced']) }} call(s) in this period use a model with no price, so their cost is not counted. <a href="{{ route('prices.index') }}">Add the price</a> and they are costed against the price that applied when they ran.</div>
@endif

<div class="grid grid-4">
    <div class="card kpi"><div class="label">Total cost</div><div class="value">{{ $f::usd($summary['cost']) }}</div><div class="sub">{{ $f::int($summary['prompt_tokens'] + $summary['completion_tokens']) }} tokens ({{ $f::int($summary['prompt_tokens']) }} in, {{ $f::int($summary['completion_tokens']) }} out)</div></div>
    <div class="card kpi"><div class="label">Forecast for {{ now()->format('F') }}</div><div class="value">{{ $f::usd($forecast['projected']) }}</div><div class="sub">{{ $f::usd($forecast['month_to_date']) }} so far, {{ $f::usd($forecast['daily_rate']) }} a day</div></div>
    <div class="card kpi"><div class="label">Quality score</div><div class="value">{{ $f::pct($summary['quality']) }}</div><div class="sub">Human {{ $summary['human_passed'] }}/{{ $summary['human_total'] }} up, evaluation {{ $summary['eval_passed'] }}/{{ $summary['eval_total'] }} passed</div></div>
    <div class="card kpi"><div class="label">Cost per 1,000 calls</div><div class="value">{{ $summary['cost_per_1k_calls'] === null ? '-' : $f::usd($summary['cost_per_1k_calls']) }}</div><div class="sub">{{ $f::int($summary['calls']) }} calls</div></div>
</div>
<div class="grid grid-4" style="margin-top:16px">
    <div class="card kpi"><div class="label">Average latency</div><div class="value">{{ $f::ms($summary['calls'] ? $summary['avg_latency_ms'] : null) }}</div><div class="sub">Mean across all calls</div></div>
    <div class="card kpi"><div class="label">p95 latency</div><div class="value">{{ $f::ms($summary['p95_latency_ms']) }}</div><div class="sub">95% of calls were faster</div></div>
    <div class="card kpi"><div class="label">Error rate</div><div class="value" @style(['color: var(--danger)' => $summary['error_rate'] >= 5])>{{ number_format($summary['error_rate'], 2) }}%</div><div class="sub">{{ $f::int($summary['errors']) }} failed calls</div></div>
    <div class="card kpi"><div class="label">Month to date</div><div class="value">{{ $f::usd($forecast['month_to_date']) }}</div><div class="sub">{{ number_format($forecast['days_remaining'], 1) }} days left in the month</div></div>
</div>

<div class="grid grid-2" style="margin-top:16px">
    <div class="card">
        <div class="card-head"><h2>Cost per day</h2><span class="muted small">USD</span></div>
        @if ($costChart['empty'])<div class="empty">No cost in this period.</div>@else @include('partials.chart-bars', ['chart' => $costChart, 'label' => 'Cost per day']) @endif
    </div>
    <div class="card">
        <div class="card-head"><h2>Quality per day</h2><span class="muted small">Days without ratings are skipped</span></div>
        @if ($qualityChart['empty'])<div class="empty">No ratings in this period.</div>@else @include('partials.chart-line', ['chart' => $qualityChart, 'label' => 'Quality per day']) @endif
    </div>
</div>

<div class="card" style="margin-top:16px">
    <div class="card-head"><h2>By feature</h2><span class="muted small">Cost per 1,000 calls makes features comparable</span></div>
    @if (count($byFeature) === 0)
        <div class="empty">No calls in this period.</div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Feature</th><th class="num">Calls</th><th class="num">Cost</th><th style="width:130px">Share</th><th class="num">Per 1,000 calls</th><th class="num">Avg latency</th><th class="num">p95</th><th class="num">Errors</th><th class="num">Quality</th></tr></thead>
        <tbody>
        @foreach ($byFeature as $row)
            <tr>
                <td><a href="{{ route('dashboard', ['period' => $period->key, 'from' => request('from'), 'to' => request('to'), 'feature' => $row['feature']]) }}">{{ $row['feature'] }}</a></td>
                <td class="num">{{ $f::int($row['calls']) }}</td>
                <td class="num">{{ $f::usd($row['cost']) }}</td>
                <td><div class="bar"><span style="width: {{ $maxFeatureCost > 0 ? round($row['cost'] / $maxFeatureCost * 100) : 0 }}%"></span></div></td>
                <td class="num">{{ $row['cost_per_1k_calls'] === null ? '-' : $f::usd($row['cost_per_1k_calls']) }}</td>
                <td class="num">{{ $f::ms($row['avg_latency_ms']) }}</td>
                <td class="num">{{ $f::ms($row['p95_latency_ms']) }}</td>
                <td class="num">{{ number_format($row['error_rate'], 2) }}%</td>
                <td class="num">{{ $row['quality'] === null ? '-' : number_format($row['quality'], 1).'%' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>

<div class="grid grid-3" style="margin-top:16px">
    <div class="card">
        <div class="card-head"><h2>By model</h2></div>
        @if (count($byModel) === 0)
            <div class="empty">No calls in this period.</div>
        @else
        <div class="table-wrap"><table>
            <thead><tr><th>Model</th><th class="num">Calls</th><th class="num">Input tokens</th><th class="num">Output tokens</th><th class="num">Cost</th></tr></thead>
            <tbody>
            @foreach ($byModel as $m)
                <tr><td>{{ $m['model'] }}</td><td class="num">{{ $f::int($m['calls']) }}</td><td class="num">{{ $f::int($m['prompt_tokens']) }}</td><td class="num">{{ $f::int($m['completion_tokens']) }}</td><td class="num">{{ $f::usd($m['cost']) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
    <div class="card">
        <div class="card-head"><h2>Recent alerts</h2><a class="small" href="{{ route('alerts.index') }}">All alerts</a></div>
        @if ($events->isEmpty())
            <div class="empty">Nothing has fired.</div>
        @else
            @foreach ($events as $e)
                <div style="padding:8px 0;border-bottom:1px solid var(--line)">
                    <span class="badge {{ $e->kind === 'breach' ? 'danger' : 'ok' }}">{{ $e->kind === 'breach' ? 'Breach' : 'Recovered' }}</span>
                    <strong style="font-weight:500">{{ $e->rule->feature ?? 'all features' }}</strong>
                    <div class="muted small">{{ $e->rule->type->label() }}, {{ $e->created_at->format('j M, H:i') }}</div>
                </div>
            @endforeach
        @endif
    </div>
</div>
@endsection
