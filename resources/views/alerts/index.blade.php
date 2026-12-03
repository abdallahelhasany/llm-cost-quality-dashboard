@extends('layouts.app')
@section('title', 'Alerts')
@section('content')
<div class="page-head">
    <div><h1>Alerts</h1><p>Each rule fires once per day with the numbers behind it, and sends a recovery notice when it clears. Rules are checked every five minutes.</p></div>
    @can('evaluate', \App\Models\AlertRule::class)
        <form method="POST" action="{{ route('alerts.evaluate') }}">@csrf<button class="btn secondary" type="submit">Check now</button></form>
    @endcan
</div>

@can('create', \App\Models\AlertRule::class)
<div class="card" style="margin-bottom:16px">
    <h2 style="margin-bottom:16px">New rule</h2>
    <form method="POST" action="{{ route('alerts.store') }}">
        @csrf
        <div class="form-row">
            <div><label for="type">Type</label><select id="type" name="type">@foreach (\App\Enums\AlertType::cases() as $t)<option value="{{ $t->value }}" @selected(old('type') === $t->value)>{{ $t->label() }}</option>@endforeach</select>@error('type')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="feature">Feature</label><input id="feature" name="feature" list="feature-list" value="{{ old('feature') }}" placeholder="required for budgets">@error('feature')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="threshold">Limit (USD per day, or quality %)</label><input id="threshold" name="threshold" type="number" step="0.01" min="0" value="{{ old('threshold') }}" required>@error('threshold')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="min_signals">Min ratings (quality)</label><input id="min_signals" name="min_signals" type="number" min="1" value="{{ old('min_signals', 5) }}">@error('min_signals')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="notify_email">Notify email</label><input id="notify_email" name="notify_email" type="email" value="{{ old('notify_email') }}">@error('notify_email')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="shrink"><label class="check"><input type="checkbox" name="enabled" value="1" checked> Enabled</label></div>
            <div class="shrink"><button class="btn" type="submit">Create rule</button></div>
        </div>
        <datalist id="feature-list">@foreach ($features as $n)<option value="{{ $n }}">@endforeach</datalist>
    </form>
</div>
@endcan

<div class="card" style="margin-bottom:16px">
    <div class="card-head"><h2>Rules</h2></div>
    @if ($rules->isEmpty())
        <div class="empty">No rules yet.</div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Rule</th><th>State</th><th>Notifies</th><th></th></tr></thead>
        <tbody>
        @foreach ($rules as $r)
            <tr>
                <td>{{ $r->type->label() }}<div class="muted small">{{ $r->describe() }}</div></td>
                <td>@if (! $r->enabled)<span class="badge">Disabled</span>@elseif ($r->status === 'breaching')<span class="badge danger">Breaching</span>@else<span class="badge ok">OK</span>@endif</td>
                <td class="small muted">{{ $r->notify_email ?: (config('dashboard.alert_recipient') ?: 'dashboard only') }}</td>
                <td class="num">
                    @can('update', $r)
                    <details style="display:inline-block;text-align:left">
                        <summary class="btn secondary small" style="list-style:none">Edit</summary>
                        <form method="POST" action="{{ route('alerts.update', $r) }}" style="margin-top:10px;min-width:260px">
                            @csrf @method('PUT')
                            <input type="hidden" name="type" value="{{ $r->type->value }}">
                            <div class="field"><label>Feature</label><input name="feature" value="{{ $r->feature }}"></div>
                            <div class="field"><label>Limit</label><input name="threshold" type="number" step="0.01" min="0" value="{{ $r->threshold }}"></div>
                            <div class="field"><label>Min ratings</label><input name="min_signals" type="number" min="1" value="{{ $r->min_signals }}"></div>
                            <div class="field"><label>Notify email</label><input name="notify_email" type="email" value="{{ $r->notify_email }}"></div>
                            <div class="field"><label class="check"><input type="checkbox" name="enabled" value="1" @checked($r->enabled)> Enabled</label></div>
                            <button class="btn small" type="submit">Save</button>
                        </form>
                    </details>
                    <form method="POST" action="{{ route('alerts.destroy', $r) }}" class="inline" onsubmit="return confirm('Delete this rule and its alert history?')">@csrf @method('DELETE')<button class="btn quiet small" type="submit">Delete</button></form>
                    @endcan
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>

<div class="card">
    <div class="card-head"><h2>History</h2></div>
    @include('partials.alert-events', ['events' => $events])
</div>
@endsection
