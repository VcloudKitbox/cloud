@extends('layouts.app', ['title' => 'Store Orders'])
@section('subtitle')Orders placed and paid online in the hosting store, and set up at ResellerClub.@endsection
@section('top-actions')<a class="btn" href="{{ route('store-services.index') }}">{{ icon('globe', 15) }} Domains &amp; Hosting</a>@if(\App\Support\Settings::bool('store.enabled'))<a class="btn" href="{{ route('store.home') }}" target="_blank" rel="noopener">{{ icon('link', 15) }} Open Store</a>@endif @endsection
@section('content')
<div class="card flush">
    <div class="tabs">@foreach(['' => 'All', 'attention' => 'Needs Attention' . ($attention ? " ($attention)" : ''), 'completed' => 'Completed', 'pending_payment' => 'Awaiting Payment', 'cancelled' => 'Cancelled'] as $k => $v)
        <a href="{{ route('store-orders.index', array_filter(['status' => $k, 'q' => request('q')])) }}" class="{{ (string) request('status') === $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
    <form class="filters"><input type="hidden" name="status" value="{{ request('status') }}"><label class="f">Search<input name="q" value="{{ request('q') }}" placeholder="Order, customer or domain"></label><button class="btn">Filter</button></form>
    <table class="t">
        <thead><tr><th>Order</th><th>Customer</th><th>Items</th><th class="r">Total</th><th>Paid</th><th>Status</th></tr></thead>
        @forelse($orders as $o)
            <tr class="rowlink" data-href="{{ route('store-orders.show', $o) }}">
                <td class="nowrap"><b style="font-weight:500">{{ $o->number }}</b><br><span class="small muted">{{ $o->created_at->format('d M Y H:i') }}</span></td>
                <td>{{ $o->customer->name }}@if($o->customer->source === 'store')<br><span class="small muted">signed up online</span>@endif</td>
                <td class="small wrap">{{ \Illuminate\Support\Str::limit($o->items->map(fn ($i) => $i->title())->join('; '), 110) }}</td>
                <td class="r nowrap">{{ money($o->total, $o->currency) }}</td>
                <td class="nowrap">{{ $o->paid_at ? d($o->paid_at) : '—' }}</td>
                <td>{{ status_badge($o->needsAttention() ? 'failed' : ($o->status === 'completed' ? 'done' : ($o->status === 'pending_payment' ? 'pending' : $o->status)), $o->statusLabel()) }}</td>
            </tr>
        @empty<tr><td colspan="6" class="empty">No store orders yet.</td></tr>@endforelse
    </table>
    {{ $orders->links() }}
</div>
@endsection
