@extends('customer.layout', ['title' => 'My Services'])
@section('content')
<h1 class="gp-h1">My Services</h1>
@forelse($subs->groupBy('service_type') as $type => $group)
<section class="gp-card">
    <h2><span class="svc-ic sm t-{{ $type }}">{{ icon(\App\Support\ServiceTypes::icon($type), 14) }}</span> {{ \App\Support\ServiceTypes::label($type) }} <span class="gp-pill">{{ $group->count() }}</span></h2>
    <div class="gp-tw"><table class="gp-table" style="min-width:640px"><thead><tr><th>Vessel / Site</th><th>Plan</th><th>{{ \App\Support\ServiceTypes::identifier($type) }}</th><th class="r">Price</th><th>Next Invoice</th><th>Status</th><th></th></tr></thead><tbody>
    @foreach($group as $s)
        <tr><td><b>{{ $s->label ?: '—' }}</b></td><td>{{ $s->description ?: $s->plan?->name }}@if($s->plan?->allowance)<div class="gp-fine" style="margin:0">{{ $s->plan->allowance }}</div>@endif</td>
            <td>{{ $s->identifier ?: '—' }}</td>
            <td class="r" style="white-space:nowrap">{{ money($s->amount(), $s->contract->currency) }}<div class="gp-fine" style="margin:0">{{ \App\Models\Subscription::CYCLES[$s->billing_cycle] }}</div></td>
            <td style="white-space:nowrap">{{ $s->status === 'pending' ? 'From ' . d($s->start_date) : ($s->next_period_start && $s->isEarning() ? d($s->billDateFor($s->next_period_start)) : '—') }}</td>
            <td><span class="gp-pill {{ $s->status === 'active' ? 'green' : 'amber' }}">{{ \App\Models\Subscription::STATUSES[$s->status] }}</span></td>
            <td class="r"><a class="gp-btn s" href="{{ route('customer.requests', ['service' => $s->id]) }}">Request Change</a></td></tr>
    @endforeach
    </tbody></table></div>
</section>
@empty<section class="gp-card"><p>No services yet.</p></section>@endforelse
@endsection
