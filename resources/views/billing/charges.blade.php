@extends('layouts.app', ['title' => 'One-Off Charges'])
@section('subtitle')Top-ups, installation, hardware and overage: each goes on the customer's next invoice in its currency.@endsection
@section('top-actions')
    <a class="btn" href="{{ route('charges.index', request()->boolean('all') ? [] : ['all' => 1]) }}">{{ request()->boolean('all') ? 'Not Yet Invoiced' : 'Show All' }}</a>
    @if(auth()->user()->canDo('billing'))<a class="btn p" href="{{ route('charges.create') }}">{{ icon('plus', 16) }} New Charge</a>@endif
@endsection
@section('content')
<div class="card flush">
    <table class="t">
        <thead><tr><th>Date</th><th>Customer</th><th>Description</th><th class="r">Amount</th><th>Invoice</th><th></th></tr></thead>
        @forelse($charges as $c)
            <tr><td class="nowrap">{{ d($c->charge_date) }}</td><td>{{ $c->customer->name }}</td><td class="wrap">{{ $c->description }}@if($c->contract)<br><span class="small muted">{{ $c->contract->number }}</span>@endif</td>
                <td class="r nowrap">{{ money($c->amount(), $c->currency) }}</td>
                <td>@if($c->invoice)<a href="{{ route('invoices.show', $c->invoice) }}">{{ $c->invoice->label() }}</a>@else<span class="pill amber">Next Invoice</span>@endif</td>
                <td>@if(!$c->invoice_id && auth()->user()->canDo('billing'))<form method="post" action="{{ route('charges.destroy', $c) }}" onsubmit="return confirm('Remove this charge?')">@csrf @method('delete')<button class="link d">Remove</button></form>@endif</td></tr>
        @empty<tr><td colspan="6" class="empty">No charges waiting to be invoiced.</td></tr>@endforelse
    </table>
    {{ $charges->links() }}
</div>
@endsection
