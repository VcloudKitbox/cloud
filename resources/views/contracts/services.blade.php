@extends('layouts.app', ['title' => 'Services'])
@section('subtitle')Every Starlink kit, Inmarsat SIM, VSAT link and hosting plan under contract.@endsection
@section('content')
<div class="card flush">
    <form class="filters"><label class="f">Search<input name="q" value="{{ request('q') }}" placeholder="Vessel, site, kit ID, SIM, serial, domain, customer"></label>
        <label class="f">Service<select name="type"><option value="">All</option>@foreach(\App\Support\ServiceTypes::options() as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f">Status<select name="status"><option value="">Pending, Active, Suspended</option>@foreach(\App\Models\Subscription::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></label>
        <button class="btn">Filter</button></form>
    <div class="tw"><table class="t">
        <thead><tr><th>Customer</th><th>Service</th><th>Identifier</th><th>Contract</th><th class="r">Price</th><th>Next Billing</th><th>Status</th></tr></thead>
        @forelse($subs as $s)
            <tr class="rowlink" data-href="{{ route('contracts.show', $s->contract_id) }}">
                <td>{{ $s->customer->name }}</td>
                <td><span class="svc-ic sm t-{{ $s->service_type }}">{{ icon(\App\Support\ServiceTypes::icon($s->service_type), 14) }}</span> <b style="font-weight:500">{{ $s->label ?: $s->typeLabel() }}</b><br><span class="small muted">{{ $s->description ?: $s->plan?->name }}</span></td>
                <td class="small">{{ $s->identifier ?: '—' }}</td>
                <td class="small">{{ $s->contract->number }}</td>
                <td class="r nowrap">{{ money($s->amount(), $s->contract->currency) }}<br><span class="small muted">{{ \App\Models\Subscription::CYCLES[$s->billing_cycle] }}</span></td>
                <td class="small nowrap">{{ $s->status === 'pending' ? 'From ' . d($s->start_date) : ($s->next_period_start ? d($s->billDateFor($s->next_period_start)) : '—') }}</td>
                <td>{{ status_badge($s->status, \App\Models\Subscription::STATUSES[$s->status] ?? null) }}</td>
            </tr>
        @empty<tr><td colspan="7" class="empty">No services match.</td></tr>@endforelse
    </table></div>
    {{ $subs->links() }}
</div>
@endsection
