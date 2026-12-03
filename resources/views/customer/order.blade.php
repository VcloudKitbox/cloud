@extends('customer.layout', ['title' => 'Order ' . $order->number])
@section('content')
<p class="gp-fine" style="margin:0 0 .4rem"><a href="{{ route('customer.orders') }}">← My Orders</a></p>
<h1 class="gp-h1">Order {{ $order->number }} <span class="gp-pill {{ $order->status === 'completed' ? 'green' : ($order->needsAttention() ? 'amber' : '') }}">{{ $order->statusLabel() }}</span></h1>
@if(!$order->isPaid() && $order->status !== 'cancelled')
<section class="gp-card"><div class="gp-slip"><div class="fig"><span>To pay</span><strong>{{ money($order->total, $order->currency) }}</strong><p>Your order is saved. Pay to have everything set up straight away.</p></div>
    <form method="post" action="{{ route('customer.orders.pay', $order) }}">@csrf<button class="gp-btn p">{{ icon('lock', 16) }} Pay Now</button></form></div></section>
@endif
<section class="gp-card"><h2>{{ icon('list', 18) }} Items</h2>
<ul class="st-steps">
@foreach($order->items as $i)
    <li class="{{ $i->status }}"><span class="st-ic">{{ icon($i->status === 'done' ? 'check' : ($i->status === 'failed' ? 'alert' : 'refresh'), 16) }}</span>
        <div class="t"><b>{{ $i->title() }}</b><small>
            @if($i->status === 'done')Set up.@if($i->store_service_id) <a href="{{ route('customer.hosting.show', $i->store_service_id) }}">Manage</a>@endif
            @elseif($i->status === 'failed')We hit a problem setting this up. Our team has been alerted and will finish it for you.
            @else{{ $order->isPaid() ? 'Being set up…' : 'Waiting for payment.' }}@endif</small></div>
        <span>{{ money($i->amount, $order->currency) }}</span></li>
@endforeach
</ul>
<div class="st-total"><span>Total</span><b>{{ money($order->total, $order->currency) }}</b></div>
</section>
@if($order->isPaid() && in_array($order->status, ['paid', 'provisioning']))
@push('scripts')<script>setTimeout(function () { location.reload(); }, 6000);</script>@endpush
@endif
@endsection
@section('aside')
<div class="gp-block"><h2>Summary</h2><dl>
    <div><dt>Placed</dt><dd>{{ $order->created_at->format('d M Y, H:i') }}</dd></div>
    <div><dt>Paid</dt><dd>{{ $order->paid_at ? $order->paid_at->format('d M Y, H:i') : 'Not yet' }}</dd></div>
    @if($order->invoice && $order->invoice->books_id)<div><dt>Invoice</dt><dd><a href="{{ route('customer.invoices.show', $order->invoice) }}">{{ $order->invoice->label() }}</a></dd></div>@endif
</dl></div>
@endsection
