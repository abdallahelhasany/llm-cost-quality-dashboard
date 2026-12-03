@php($rule = $event->rule)
@php($d = $event->details ?? [])
{{ $rule->type->label() }} {{ $event->kind === 'breach' ? 'breached' : 'recovered' }} for {{ $rule->feature ?? 'all features' }} on {{ $event->day->toDateString() }}.

@if ($rule->type === \App\Enums\AlertType::Budget)
Spend today: ${{ number_format($d['spend_usd'] ?? 0, 4) }} across {{ $d['calls'] ?? 0 }} calls.
Daily budget: ${{ number_format($d['budget_usd'] ?? 0, 2) }}.
@else
Quality today: {{ $d['quality'] ?? '-' }}% from {{ $d['ratings'] ?? 0 }} ratings (human {{ $d['human'] ?? '-' }}, evaluation {{ $d['eval'] ?? '-' }}).
Quality floor: {{ rtrim(rtrim(number_format((float) $event->threshold, 1), '0'), '.') }}%.
@endif

@if ($event->kind === 'breach')
You get one breach notice per rule per day. A recovery notice follows when the number is back inside its limit.
@else
The number is back inside its limit.
@endif

Abdallah Elhasany | عبدالله الحسني
