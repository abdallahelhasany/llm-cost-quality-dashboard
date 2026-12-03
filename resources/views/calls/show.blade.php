@extends('layouts.app')
@section('title', 'Call #'.$call->id)
@section('content')
@php($f = \App\Support\Fmt::class)
@php($mine = $call->feedback->firstWhere('evaluator', 'user:'.auth()->id()))
<div class="page-head"><div><h1>Call #{{ $call->id }}</h1><p>{{ $call->feature }} · {{ $call->model }} · {{ $call->called_at->format('j M Y, H:i:s') }} UTC</p></div><a class="btn secondary" href="{{ route('calls.index') }}">Back to calls</a></div>
<div class="grid grid-2">
    <div class="card">
        <h2 style="margin-bottom:16px">Details</h2>
        <dl class="kv">
            <dt>Status</dt><dd>@if ($call->errored)<span class="badge danger">Error</span> {{ $call->error_message }}@else<span class="badge ok">OK</span>@endif</dd>
            <dt>Prompt tokens</dt><dd class="num" style="text-align:left">{{ $f::int($call->prompt_tokens) }}</dd>
            <dt>Completion tokens</dt><dd class="num" style="text-align:left">{{ $f::int($call->completion_tokens) }}</dd>
            <dt>Latency</dt><dd>{{ $f::ms($call->latency_ms) }}</dd>
            <dt>Cost</dt><dd>@if ($call->cost_usd === null)<span class="badge warn">not priced</span> This model has no price yet.@else{{ $f::usd($call->cost_usd) }} <span class="muted">({{ $call->cost_usd }})</span>@endif</dd>
            <dt>Price applied</dt><dd>@if ($call->price){{ $f::usd($call->price->input_per_million) }} in, {{ $f::usd($call->price->output_per_million) }} out per million tokens, effective {{ $call->price->effective_from->format('j M Y, H:i') }}@else <span class="muted">none</span>@endif</dd>
            @if ($call->external_id)<dt>External id</dt><dd class="mono">{{ $call->external_id }}</dd>@endif
        </dl>
    </div>
    <div class="card">
        <h2 style="margin-bottom:16px">Quality</h2>
        <form method="POST" action="{{ route('calls.rate', $call) }}" class="stack">
            @csrf
            <div class="field"><label for="note">Note (optional)</label><input id="note" name="note" maxlength="500" value="{{ $mine?->note }}"></div>
            <button class="btn secondary small up @if ($mine?->passed === true) on @endif" name="rating" value="up" type="submit">Thumbs up</button>
            <button class="btn secondary small down @if ($mine && $mine->passed === false) on @endif" name="rating" value="down" type="submit">Thumbs down</button>
            @error('rating')<div class="error">{{ $message }}</div>@enderror
        </form>
        <h3 style="margin:22px 0 8px">Verdicts on this call</h3>
        @if ($call->feedback->isEmpty())
            <div class="empty">No ratings yet.</div>
        @else
            <table><tbody>
            @foreach ($call->feedback as $fb)
                <tr><td>{{ $fb->source === 'human' ? 'Human' : 'Evaluation' }}<div class="muted small">{{ $fb->source === 'eval' ? $fb->evaluator : ($fb->evaluator === 'api' ? 'via API' : 'dashboard user') }}</div></td><td><span class="badge {{ $fb->passed ? 'ok' : 'danger' }}">{{ $fb->passed ? 'Pass' : 'Fail' }}</span></td><td class="small muted">{{ $fb->note }}</td></tr>
            @endforeach
            </tbody></table>
        @endif
    </div>
</div>
@endsection
