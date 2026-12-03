@extends('layouts.app')
@section('title', 'Ingest tokens')
@section('content')
<div class="page-head"><div><h1>Ingest tokens</h1><p>Bearer tokens for <span class="mono">POST /api/v1/calls</span>. Only a hash is stored.</p></div></div>

@if (session('new_token'))
    <div class="card" style="margin-bottom:16px">
        <h2 style="margin-bottom:8px">Copy your new token now</h2>
        <p class="muted">It is shown once and cannot be recovered.</p>
        <div class="token-box mono">{{ session('new_token') }}</div>
    </div>
@endif

<div class="card" style="margin-bottom:16px">
    <form method="POST" action="{{ route('tokens.store') }}" class="form-row">
        @csrf
        <div><label for="name">Token name</label><input id="name" name="name" value="{{ old('name') }}" placeholder="support-assistant production" required>@error('name')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="shrink"><button class="btn" type="submit">Create token</button></div>
    </form>
</div>

<div class="card">
    @if ($tokens->isEmpty())
        <div class="empty">No tokens yet. Create one to start logging calls.</div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Ends in</th><th>Last used</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach ($tokens as $t)
            <tr>
                <td>{{ $t->name }}</td>
                <td class="mono">…{{ $t->token_hint }}</td>
                <td class="small muted">{{ $t->last_used_at?->format('j M Y, H:i') ?? 'never' }}</td>
                <td>@if ($t->isActive())<span class="badge ok">Active</span>@else<span class="badge">Revoked</span>@endif</td>
                <td class="num">@if ($t->isActive())<form method="POST" action="{{ route('tokens.destroy', $t) }}" class="inline">@csrf @method('DELETE')<button class="btn quiet small" type="submit">Revoke</button></form>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
