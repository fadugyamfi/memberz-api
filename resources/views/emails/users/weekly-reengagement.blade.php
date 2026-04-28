@component('mail::message')
# Hello {{ $member_name }},

We have missed you. Since you have been away, here is what happened in your organisations.

**Time Window:** {{ $payload['window_start'] }} to {{ $payload['window_end'] }}

@component('mail::panel')
Organisations: {{ $payload['totals']['organisations'] }}

New members joined: {{ number_format($payload['totals']['new_members']) }}

Total contributions received: {{ number_format($payload['totals']['contributions_total'], 2) }}

Events created or held: {{ number_format($payload['totals']['events_count']) }}
@endcomponent

@if(!empty($payload['organisations']))
### Organisation Breakdown

@foreach($payload['organisations'] as $organisation)
- **{{ $organisation['name'] }}**: {{ number_format($organisation['new_members']) }} new members, {{ number_format($organisation['contributions_total'], 2) }} contributions, {{ number_format($organisation['events_count']) }} events
@endforeach
@endif

Get back into your account and continue making greatness

@component('mail::button', ['url' => $url])
Get Back In
@endcomponent

Thanks,<br>
{{ config('mail.from.name') }}
@endcomponent
