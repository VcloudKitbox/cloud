@extends('customer.layout', ['title' => 'My Orders'])
@section('content')
<h1 class="gp-h1">My Online Orders</h1>
<section class="gp-card">
@if($orders->isEmpty())<p>No online orders yet.</p>@else
    <div class="gp-tw"><table class="gp-table" style="min-width:560px"><thead><tr><th>Order</th><th>Date</th><th>Items</th><th class="r">Total</th><th>Status</th></tr></thead><tbody>
    @foreach($orders as $o)
        <tr data-href="{{ route('customer.orders.show', $o) }}"><td><a href="{{ route('customer.orders.show', $o) }}"><b>{{ $o->number }}</b></a></td><td>{{ d($o->created_at) }}</td>
            <td>{{ $o->items->pluck('domain')->unique()->take(3)->join(', ') }}</td><td class="r">{{ money($o->total, $o->currency) }}</td>
            <td><span class="gp-pill {{ $o->status === 'completed' ? 'green' : ($o->needsAttention() ? 'amber' : '') }}">{{ $o->statusLabel() }}</span></td></tr>
    @endforeach
    </tbody></table></div>
    {{ $orders->links() }}
@endif
</section>
@endsection
