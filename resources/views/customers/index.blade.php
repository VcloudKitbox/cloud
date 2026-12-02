@extends('layouts.app', ['title' => 'Customers'])
@section('top-actions')@if(auth()->user()->canDo('customers'))<a class="btn p" href="{{ route('customers.create') }}">{{ icon('plus', 16) }} New Customer</a>@endif @endsection
@section('content')
<div class="card flush">
    <form class="filters"><label class="f">Search<input name="q" value="{{ request('q') }}" placeholder="Name, code or email"></label>
        <label class="f">Status<select name="status"><option value="">Active and On Hold</option>@foreach(\App\Models\Customer::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f">Books<select name="books"><option value="">All</option><option value="unlinked" @selected(request('books') === 'unlinked')>Not Linked</option></select></label>
        <button class="btn">Filter</button></form>
    <table class="t">
        <thead><tr><th>Customer</th><th>Services</th><th class="r">Monthly Value</th><th class="r">Owed</th><th>Books</th><th>Status</th></tr></thead>
        @forelse($customers as $c)
            <tr class="rowlink" data-href="{{ route('customers.show', $c) }}">
                <td><b style="font-weight:500">{{ $c->name }}</b>@if($c->code) <span class="small muted">{{ $c->code }}</span>@endif<br><span class="small muted">{{ $c->email }}</span></td>
                <td>@foreach($c->subscriptions->groupBy('service_type') as $t => $g)<span class="chip t-{{ $t }}">{{ \App\Support\ServiceTypes::label($t) }} × {{ $g->count() }}</span> @endforeach
                    @if($c->subscriptions->isEmpty())<span class="muted small">None</span>@endif</td>
                <td class="r nowrap">{{ money_list(\App\Models\Subscription::mrrBy($c->subscriptions)) }}</td>
                <td class="r nowrap">{{ money_list(($balances[$c->id] ?? collect())->pluck('total', 'currency')->all()) }}</td>
                <td>@if($c->books_client_id)<span class="pill green">Linked</span>@else<span class="pill grey">Not Linked</span>@endif</td>
                <td>{{ status_badge($c->status, \App\Models\Customer::STATUSES[$c->status] ?? null) }}</td>
            </tr>
        @empty<tr><td colspan="6" class="empty">No customers yet.</td></tr>@endforelse
    </table>
    {{ $customers->links() }}
</div>
@endsection
