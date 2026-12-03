@php $o = $order; $canBill = auth()->user()->canDo('billing'); @endphp
@extends('layouts.app', ['title' => 'Store Order ' . $o->number])
@section('title-extra'){{ status_badge($o->needsAttention() ? 'failed' : ($o->status === 'completed' ? 'done' : ($o->status === 'pending_payment' ? 'pending' : $o->status)), $o->statusLabel()) }}@endsection
@section('crumb')<a href="{{ route('store-orders.index') }}">‹ Store Orders</a>@endsection
@section('top-actions')
    @if($canBill && $o->isPaid() && $o->status !== 'completed')
        <form method="post" action="{{ route('store-orders.retry', $o) }}" onsubmit="return confirm('Try again to set up the unfinished items at ResellerClub? RC debits the reseller account for each one.')">@csrf<button class="btn p">{{ icon('refresh', 15) }} Retry Set-Up</button></form>
    @endif
    @if($canBill && !$o->isPaid() && $o->status !== 'cancelled')
        <form method="post" action="{{ route('store-orders.cancel', $o) }}" onsubmit="return confirm('Cancel this unpaid order?')">@csrf<button class="btn">{{ icon('x', 15) }} Cancel</button></form>
    @endif
@endsection
@section('content')
@if($o->error)<div class="flash err">{{ icon('alert') }} <div style="white-space:pre-line">{{ $o->error }}</div></div>@endif
<div class="grid g3" style="align-items:start">
    <div class="card">
        <h2>{{ icon('cart') }} Order</h2>
        <dl class="kv">
            <dt>Customer</dt><dd><a href="{{ route('customers.show', $o->customer) }}">{{ $o->customer->name }}</a></dd>
            <dt>Placed By</dt><dd>{{ $o->user?->name }} · {{ $o->user?->email }}</dd>
            <dt>Placed</dt><dd>{{ $o->created_at->format('j F Y H:i') }}</dd>
            <dt>Total</dt><dd><b>{{ money($o->total, $o->currency) }}</b></dd>
            <dt>Paid</dt><dd>{{ $o->paid_at ? $o->paid_at->format('j F Y H:i') : 'Not paid' }}</dd>
            <dt>Paystack Ref</dt><dd class="small">{{ $o->payment_reference ?: '—' }}</dd>
            <dt>Invoice</dt><dd>@if($o->invoice)<a href="{{ route('invoices.show', $o->invoice) }}">{{ $o->invoice->label() }}</a>@else<span class="muted">none (Books not connected)</span>@endif</dd>
            <dt>RC Customer</dt><dd>{{ $o->customer->rc_customer_id ? '#' . $o->customer->rc_customer_id : '—' }}</dd>
        </dl>
    </div>
    <div class="card span2">
        <h2>{{ icon('list') }} Items</h2>
        <table class="t">
            <thead><tr><th>Item</th><th class="r">Amount</th><th>Status</th><th>RC Order</th></tr></thead>
            @foreach($o->items as $i)
            <tr><td>{{ $i->title() }}@if($i->error)<br><span class="small neg">{{ $i->error }}</span>@endif
                    @if($i->attempts > 1)<br><span class="small muted">{{ $i->attempts }} attempts</span>@endif</td>
                <td class="r nowrap">{{ money($i->amount, $o->currency) }}</td>
                <td>{{ status_badge($i->status === 'done' ? 'done' : $i->status) }}</td>
                <td class="nowrap">{{ $i->rc_order_id ?: '—' }}</td></tr>
            @endforeach
        </table>
        <p class="small muted" style="margin-top:10px">Retry checks ResellerClub first for an order already holding each domain under this customer, so a set-up that went through but timed out is adopted, not ordered twice.</p>
    </div>
</div>
<div class="card">
    <h2>{{ icon('payment') }} Payment Attempts</h2>
    <table class="t"><thead><tr><th>Reference</th><th>When</th><th class="r">Amount</th><th>Status</th><th>Message</th></tr></thead>
    @forelse($o->attempts as $a)<tr><td class="small">{{ $a->reference }}</td><td class="nowrap">{{ $a->created_at->format('d M Y H:i') }}</td><td class="r">{{ money($a->amount, $a->currency) }}</td><td>{{ status_badge($a->status) }}</td><td class="small">{{ $a->message }}</td></tr>
    @empty<tr><td colspan="5" class="empty">No payment started.</td></tr>@endforelse</table>
</div>
@endsection
