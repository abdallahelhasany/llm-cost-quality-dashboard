@if ($events->isEmpty())
    <div class="empty">No alerts have fired yet.</div>
@else
    <div class="table-wrap"><table>
        <thead><tr><th>When</th><th>Rule</th><th>Event</th><th>What was seen</th></tr></thead>
        <tbody>
        @foreach ($events as $e)
            @php($d = $e->details ?? [])
            <tr>
                <td class="muted small" style="white-space:nowrap">{{ $e->created_at->format('j M, H:i') }}</td>
                <td>{{ $e->rule->type->label() }}<div class="muted small">{{ $e->rule->feature ?? 'all features' }}</div></td>
                <td><span class="badge {{ $e->kind === 'breach' ? 'danger' : 'ok' }}">{{ $e->kind === 'breach' ? 'Breach' : 'Recovered' }}</span></td>
                <td class="small">
                    @if ($e->rule->type === \App\Enums\AlertType::Budget)
                        Spent {{ \App\Support\Fmt::usd($d['spend_usd'] ?? 0) }} against a {{ \App\Support\Fmt::usd($d['budget_usd'] ?? 0) }} daily budget ({{ $d['calls'] ?? 0 }} calls).
                    @else
                        Quality {{ $d['quality'] ?? '-' }}% against a {{ rtrim(rtrim(number_format((float) $e->threshold, 1), '0'), '.') }}% floor ({{ $d['ratings'] ?? 0 }} ratings).
                    @endif
                    @if ($e->notified_at)<span class="muted"> Emailed.</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
@endif
