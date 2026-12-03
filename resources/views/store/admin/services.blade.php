@extends('layouts.app', ['title' => 'Domains & Hosting'])
@section('subtitle')Every domain and ResellerClub service customers hold through the store, refreshed from RC daily.@endsection
@section('top-actions')<a class="btn" href="{{ route('store-orders.index') }}">{{ icon('cart', 15) }} Store Orders</a>@endsection
@section('content')
<div class="card flush">
    <div class="tabs">@foreach(['' => 'All', 'domain' => 'Domains'] + collect(config('store.products'))->map(fn ($p) => $p['label'])->all() as $k => $v)
        <a href="{{ route('store-services.index', array_filter(['product' => $k, 'q' => request('q'), 'expiring' => request('expiring')])) }}" class="{{ (string) request('product') === $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
    <form class="filters"><input type="hidden" name="product" value="{{ request('product') }}"><label class="f">Search<input name="q" value="{{ request('q') }}" placeholder="Domain, customer or RC order"></label>
        <label class="f check"><input type="checkbox" name="expiring" value="1" @checked(request('expiring'))> Expiring within 30 days</label><button class="btn">Filter</button></form>
    <table class="t">
        <thead><tr><th>Domain</th><th>Product</th><th>Customer</th><th>Expires</th><th>Status</th><th>RC Order</th><th></th></tr></thead>
        @forelse($services as $s)
            <tr><td><b style="font-weight:500">{{ $s->domain }}</b></td><td>{{ $s->label() }}@if($s->plan_name)<br><span class="small muted">{{ $s->plan_name }}</span>@endif</td>
                <td><a href="{{ route('customers.show', $s->customer) }}">{{ $s->customer->name }}</a></td>
                <td class="nowrap {{ $s->expiringSoon() ? 'neg' : '' }}">{{ $s->expires_at ? d($s->expires_at) : '—' }}</td>
                <td>{{ status_badge($s->status) }}</td><td class="nowrap">{{ $s->rc_order_id }}</td>
                <td class="r">@if(auth()->user()->canDo('billing'))<form method="post" action="{{ route('store-services.refresh', $s) }}">@csrf<button class="btn" title="Refresh from ResellerClub">{{ icon('refresh', 14) }}</button></form>@endif</td></tr>
        @empty<tr><td colspan="7" class="empty">Nothing yet.</td></tr>@endforelse
    </table>
    {{ $services->links() }}
</div>
@endsection
