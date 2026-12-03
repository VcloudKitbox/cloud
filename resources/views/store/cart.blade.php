@extends('store.layout', ['title' => 'Your Cart'])
@section('content')
<h1 class="gp-h1" style="margin-top:0">Your cart</h1>
@if(!$cart['items'])
<section class="gp-card"><p>Your cart is empty.</p><div class="gp-actions"><a class="gp-btn p" href="{{ route('store.domains') }}">{{ icon('search', 16) }} Find a Domain</a><a class="gp-btn" href="{{ route('store.home') }}">Browse Products</a></div></section>
@else
<section class="gp-card">
    <div class="gp-tw"><table class="gp-table" style="min-width:560px"><thead><tr><th>Item</th><th class="r">Price</th><th></th></tr></thead><tbody>
    @foreach($cart['items'] as $i)
        @php $m = new \App\Models\StoreOrderItem(['action' => $i['action'], 'product' => $i['product'], 'plan_name' => $i['plan_name'], 'domain' => $i['domain'], 'months' => $i['months'], 'quantity' => $i['quantity']]); @endphp
        <tr><td><b>{{ $m->title() }}</b>
                @if($i['product'] === 'domain' && $i['action'] === 'register')
                <form method="post" action="{{ route('store.cart.update', $i['id']) }}" style="margin-top:.35rem">@csrf @method('put')
                    <select name="months" onchange="this.form.submit()" aria-label="Years" style="min-height:34px;border:1px solid #C3C7CE;border-radius:6px">@foreach([1, 2, 3, 5] as $y)<option value="{{ $y * 12 }}" @selected($i['months'] == $y * 12)>{{ $y }} {{ str('year')->plural($y) }}</option>@endforeach</select>
                </form>@endif
                @if($i['action'] === 'transfer')<div class="gp-fine" style="margin:0">Transfer code received.</div>@endif
            </td>
            <td class="r">{!! $i['amount'] !== null ? e(money($i['amount'], $cart['currency'])) : '<span class="gp-pill red">Unavailable</span>' !!}</td>
            <td class="r"><form method="post" action="{{ route('store.cart.remove', $i['id']) }}">@csrf @method('delete')<button class="gp-btn s" aria-label="Remove">{{ icon('trash', 15) }}</button></form></td></tr>
    @endforeach
    </tbody></table></div>
    <div class="st-total"><span>Total</span><b>{{ money($cart['total'], $cart['currency']) }}</b></div>
    <div class="gp-actions" style="justify-content:flex-end">
        <a class="gp-btn" href="{{ route('store.home') }}">Keep Shopping</a>
        @if($cart['ok'])<a class="gp-btn p" href="{{ route('store.checkout') }}">{{ icon('lock', 16) }} Check Out</a>@else<span class="gp-pill red">Remove unavailable items to check out</span>@endif
    </div>
</section>
@php $domainsNoHosting = collect($cart['items'])->where('product', 'domain')->where('action', '!=', 'renew')->pluck('domain')->diff(collect($cart['items'])->where('product', 'hosting')->pluck('domain')); @endphp
@if($domainsNoHosting->isNotEmpty() && isset($products['hosting']))
<section class="gp-card"><h2>{{ icon('server', 18) }} Need a website for {{ $domainsNoHosting->first() }}?</h2>
    <p style="margin:0">Add <a href="{{ route('store.product', 'hosting') }}">web hosting</a>@if(isset($products['email'])) or <a href="{{ route('store.product', 'email') }}">business email</a>@endif to the same order — the domain is filled in for you.</p></section>
@endif
@endif
@endsection
