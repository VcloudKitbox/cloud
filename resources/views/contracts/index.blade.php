@extends('layouts.app', ['title' => 'Contracts'])
@section('top-actions')@if(auth()->user()->canDo('contracts'))<a class="btn p" href="{{ route('contracts.create') }}">{{ icon('plus', 16) }} New Contract</a>@endif @endsection
@section('content')
<div class="card flush">
    <form class="filters"><label class="f">Search<input name="q" value="{{ request('q') }}" placeholder="Number, title or customer"></label>
        <label class="f">Status<select name="status"><option value="">All</option>@foreach(\App\Models\Contract::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f">Service<select name="type"><option value="">All</option>@foreach(\App\Support\ServiceTypes::options() as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f">Ending Within<select name="expiring"><option value="">Any Time</option>@foreach([30, 60, 90, 180] as $d)<option value="{{ $d }}" @selected(request('expiring') == $d)>{{ $d }} Days</option>@endforeach</select></label>
        <button class="btn">Filter</button></form>
    <table class="t">
        <thead><tr><th>Contract</th><th>Customer</th><th>Services</th><th>Term</th><th class="r">Monthly Value</th><th>Status</th></tr></thead>
        @forelse($contracts as $c)
            <tr class="rowlink" data-href="{{ route('contracts.show', $c) }}">
                <td><b style="font-weight:500">{{ $c->number }}</b><br><span class="small muted">{{ $c->title }}</span></td>
                <td>{{ $c->customer->name }}</td>
                <td>@foreach($c->subscriptions->groupBy('service_type') as $t => $g)<span class="chip t-{{ $t }}">{{ \App\Support\ServiceTypes::label($t) }} × {{ $g->count() }}</span> @endforeach</td>
                <td class="nowrap small">{{ d($c->start_date) }} – {{ $c->end_date ? d($c->end_date) : 'Rolling' }}
                    @if($c->end_date && $c->isLive() && $c->daysToEnd() !== null && $c->daysToEnd() <= 60)<br><span class="pill {{ $c->auto_renew ? 'blue' : 'amber' }}">{{ $c->auto_renew ? 'Renews' : 'Ends' }} in {{ max(0, $c->daysToEnd()) }} Days</span>@endif</td>
                <td class="r nowrap">{{ money_list(\App\Models\Subscription::mrrBy($c->subscriptions)) }}</td>
                <td>{{ status_badge($c->status) }}</td>
            </tr>
        @empty<tr><td colspan="6" class="empty">No contracts match.</td></tr>@endforelse
    </table>
    {{ $contracts->links() }}
</div>
@endsection
