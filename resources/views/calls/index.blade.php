@extends('layouts.app')
@section('title', 'Calls')
@section('content')
@php($f = \App\Support\Fmt::class)
<div class="page-head"><div><h1>Calls</h1><p>Every logged model call, newest first.</p></div></div>
<form method="GET" class="card form-row" style="margin-bottom:16px">
    <div><label for="feature">Feature</label><select id="feature" name="feature"><option value="">All</option>@foreach ($features as $n)<option @selected(request('feature') === $n)>{{ $n }}</option>@endforeach</select></div>
    <div><label for="model">Model</label><select id="model" name="model"><option value="">All</option>@foreach ($models as $n)<option @selected(request('model') === $n)>{{ $n }}</option>@endforeach</select></div>
    <div><label for="status">Status</label><select id="status" name="status"><option value="">Any</option><option value="ok" @selected(request('status') === 'ok')>Succeeded</option><option value="error" @selected(request('status') === 'error')>Errored</option></select></div>
    <div><label for="rating">Rating</label><select id="rating" name="rating"><option value="">Any</option><option value="up" @selected(request('rating') === 'up')>Has a pass or thumbs up</option><option value="down" @selected(request('rating') === 'down')>Has a fail or thumbs down</option><option value="none" @selected(request('rating') === 'none')>Not rated</option></select></div>
    <div><label for="from">From</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
    <div><label for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
    <div class="shrink"><button class="btn" type="submit">Filter</button> <a class="btn quiet" href="{{ route('calls.index') }}">Reset</a></div>
</form>
@if ($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
<div class="card">
    @if ($calls->isEmpty())
        <div class="empty">No calls match these filters.</div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Time</th><th>Feature</th><th>Model</th><th class="num">In / out tokens</th><th class="num">Latency</th><th class="num">Cost</th><th>Status</th><th>Quality</th></tr></thead>
        <tbody>
        @foreach ($calls as $c)
            @php($up = $c->feedback->where('passed', true)->count())
            @php($down = $c->feedback->where('passed', false)->count())
            <tr>
                <td class="small"><a href="{{ route('calls.show', $c) }}">{{ $c->called_at->format('j M, H:i:s') }}</a></td>
                <td>{{ $c->feature }}</td>
                <td class="muted">{{ $c->model }}</td>
                <td class="num">{{ $f::int($c->prompt_tokens) }} / {{ $f::int($c->completion_tokens) }}</td>
                <td class="num">{{ $f::ms($c->latency_ms) }}</td>
                <td class="num">{{ $c->cost_usd === null ? '' : $f::usd($c->cost_usd) }}@if ($c->cost_usd === null)<span class="badge warn">not priced</span>@endif</td>
                <td>@if ($c->errored)<span class="badge danger">Error</span>@else<span class="badge ok">OK</span>@endif</td>
                <td class="small">@if ($up + $down === 0)<span class="muted">-</span>@else{{ $up }} pass, {{ $down }} fail @endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
<div class="pager">
    @if ($calls->onFirstPage()) <span class="muted">Previous</span> @else <a href="{{ $calls->previousPageUrl() }}">Previous</a> @endif
    <span class="current">Page {{ $calls->currentPage() }} of {{ $calls->lastPage() }}</span>
    @if ($calls->hasMorePages()) <a href="{{ $calls->nextPageUrl() }}">Next</a> @else <span class="muted">Next</span> @endif
</div>
@endsection
