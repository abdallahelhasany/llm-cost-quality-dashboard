@extends('layouts.app')
@section('title', 'Prices')
@section('content')
@php($f = \App\Support\Fmt::class)
<div class="page-head"><div><h1>Model prices</h1><p>USD per million tokens. A change adds a new version; calls already costed keep the price that applied when they ran.</p></div></div>

@if ($unpricedModels->isNotEmpty())
    <div class="notice">Calls are waiting for a price: @foreach ($unpricedModels as $u){{ $u->model }} ({{ $u->calls }}){{ $loop->last ? '' : ', ' }}@endforeach. Adding a price below costs them against the price that applied at their call time.</div>
@endif

@can('create', \App\Models\ModelPrice::class)
<div class="card" style="margin-bottom:16px">
    <h2 style="margin-bottom:16px">Add a model or change a price</h2>
    <form method="POST" action="{{ route('prices.store') }}">
        @csrf
        <div class="form-row">
            <div><label for="model">Model name</label><input id="model" name="model" value="{{ old('model') }}" list="known-models" required><datalist id="known-models">@foreach ($prices->keys() as $m)<option value="{{ $m }}">@endforeach</datalist>@error('model')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="input_per_million">Input, $ per 1M tokens</label><input id="input_per_million" name="input_per_million" type="number" step="0.000001" min="0" value="{{ old('input_per_million') }}" required>@error('input_per_million')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="output_per_million">Output, $ per 1M tokens</label><input id="output_per_million" name="output_per_million" type="number" step="0.000001" min="0" value="{{ old('output_per_million') }}" required>@error('output_per_million')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="effective_from">Effective from (blank = now)</label><input id="effective_from" name="effective_from" type="datetime-local" value="{{ old('effective_from') }}">@error('effective_from')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="note">Note</label><input id="note" name="note" maxlength="255" value="{{ old('note') }}"></div>
            <div class="shrink"><button class="btn" type="submit">Save price</button></div>
        </div>
    </form>
</div>
@endcan

<div class="card">
    @if ($prices->isEmpty())
        <div class="empty">No prices yet.</div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Model</th><th class="num">Input / 1M</th><th class="num">Output / 1M</th><th>Effective from</th><th>Status</th><th class="num">Calls</th><th>Note</th></tr></thead>
        <tbody>
        @foreach ($prices as $model => $versions)
            @foreach ($versions as $i => $p)
                @php($current = $i === $versions->search(fn ($v) => $v->effective_from->lte(now())))
                <tr>
                    <td>@if ($loop->first)<strong style="font-weight:500">{{ $model }}</strong>@else <span class="muted">earlier version</span>@endif</td>
                    <td class="num">{{ $f::usd($p->input_per_million) }}</td>
                    <td class="num">{{ $f::usd($p->output_per_million) }}</td>
                    <td class="small">{{ $p->effective_from->format('j M Y, H:i') }}</td>
                    <td>@if ($p->effective_from->gt(now()))<span class="badge brand">Scheduled</span>@elseif ($current)<span class="badge ok">Current</span>@else<span class="badge">Superseded</span>@endif</td>
                    <td class="num">{{ $loop->first ? $f::int($callCounts[$model] ?? 0) : '' }}</td>
                    <td class="small muted">{{ $p->note }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
