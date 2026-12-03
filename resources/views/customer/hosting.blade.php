@extends('customer.layout', ['title' => 'Domains & Hosting'])
@section('content')
<h1 class="gp-h1">Domains &amp; Hosting
    @if(\App\Support\Settings::bool('store.enabled'))<a class="gp-btn p s" href="{{ route('store.home') }}" style="margin-left:auto">{{ icon('plus', 15) }} Buy More</a>@endif</h1>
@foreach($pending as $o)
<div class="gp-flash {{ $o->needsAttention() ? 'warn' : 'ok' }}" style="width:100%;margin:0 0 1rem">{{ icon($o->needsAttention() ? 'alert' : 'refresh', 18) }}
    <div>Order <a href="{{ route('customer.orders.show', $o) }}"><b>{{ $o->number }}</b></a>: {{ $o->status === 'pending_payment' ? 'awaiting payment.' : ($o->needsAttention() ? 'we are finishing the set-up of some items and will be in touch.' : 'being set up.') }}</div></div>
@endforeach
@forelse($services->groupBy(fn ($s) => $s->label()) as $label => $group)
<section class="gp-card">
    <h2><span class="svc-ic sm t-hosting">{{ icon($group->first()->icon(), 14) }}</span> {{ $label }} <span class="gp-pill">{{ $group->count() }}</span></h2>
    <div class="gp-tw"><table class="gp-table" style="min-width:600px"><thead><tr><th>Domain</th><th>Plan</th><th>Expires</th><th>Status</th><th></th></tr></thead><tbody>
    @foreach($group as $s)
        <tr data-href="{{ route('customer.hosting.show', $s) }}"><td><b>{{ $s->domain }}</b></td>
            <td>{{ $s->plan_name ?: ($s->product === 'email' ? $s->quantity . ' ' . str('mailbox')->plural($s->quantity) : '—') }}</td>
            <td style="white-space:nowrap">{{ $s->expires_at ? d($s->expires_at) : '—' }}@if($s->expiringSoon() && $s->status !== 'deleted') <span class="gp-pill {{ $s->daysLeft() < 0 ? 'red' : 'amber' }}">{{ $s->daysLeft() < 0 ? 'Expired' : $s->daysLeft() . ' days' }}</span>@endif</td>
            <td><span class="gp-pill {{ $s->status === 'active' ? 'green' : ($s->status === 'expired' ? 'red' : 'amber') }}">{{ \App\Models\StoreService::STATUSES[$s->status] ?? $s->status }}</span></td>
            <td class="r"><a class="gp-btn s" href="{{ route('customer.hosting.show', $s) }}">Manage</a></td></tr>
    @endforeach
    </tbody></table></div>
</section>
@empty
<section class="gp-card"><p>You have no domains or hosting with us yet.</p>
    @if(\App\Support\Settings::bool('store.enabled'))<div class="gp-actions"><a class="gp-btn p" href="{{ route('store.domains') }}">{{ icon('search', 16) }} Find a Domain</a><a class="gp-btn" href="{{ route('store.home') }}">See Hosting Plans</a></div>@endif
</section>
@endforelse
<p class="gp-fine"><a href="{{ route('customer.orders') }}">See all my online orders</a></p>
@endsection
