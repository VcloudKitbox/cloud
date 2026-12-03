@extends('store.layout', ['title' => $p['label']])
@php $cur = $catalog->currency(); $termLabel = fn ($m) => $m % 12 === 0 ? ($m / 12) . ' ' . str('year')->plural($m / 12) : $m . ' ' . str('month')->plural($m); @endphp
@section('content')
<h1 class="gp-h1" style="margin-top:0;display:flex;align-items:center;gap:.6rem"><span class="st-ic">{{ icon($p['icon'], 20) }}</span> {{ $p['label'] }}</h1>
<p class="gp-intro">{{ $p['blurb'] }}</p>
@if($error)<div class="gp-flash warn" style="width:100%;margin:0 0 1rem">{{ icon('alert', 18) }} <div>{{ $error }}</div></div>@endif
<datalist id="my-domains">@foreach($domains as $d)<option value="{{ $d }}">@endforeach</datalist>

@if($p['code'] === 'email' && $plans)
<section class="gp-card st-form">
    <h2>Mailboxes at your domain</h2>
    <p class="gp-fine" style="margin-top:0">Priced per mailbox per month:
        @foreach($plans as $r) {{ $r['max'] === PHP_INT_MAX ? $r['min'] . '+' : $r['min'] . '–' . $r['max'] }} mailboxes from <b>{{ money($r['from'], $cur) }}</b>@if(!$loop->last) · @endif @endforeach</p>
    <form method="post" action="{{ route('store.cart.product') }}" class="row" style="align-items:end">@csrf
        <input type="hidden" name="product" value="email">
        <label>Domain<input name="domain" list="my-domains" value="{{ old('domain', $domains[0] ?? '') }}" placeholder="mybusiness.com" required></label>
        <label>Mailboxes<input type="number" name="quantity" min="1" max="{{ $p['max_accounts'] ?? 500 }}" value="{{ old('quantity', 5) }}" required></label>
        <label>Term<select name="months">@foreach(array_keys($plans[0]['prices']) as $m)<option value="{{ $m }}" @selected($m == 12)>{{ $termLabel($m) }}</option>@endforeach</select></label>
        <button class="gp-btn p">{{ icon('cart', 16) }} Add to Cart</button>
    </form>
    @error('domain')<p class="err">{{ $message }}</p>@enderror
</section>
@elseif($plans)
<div class="st-plans">
@foreach($plans as $pl)
    <article class="st-plan">
        <h3>{{ $pl['name'] }}</h3>
        <p class="price">from <b>{{ money($pl['from'], $cur) }}</b> / month</p>
        @if($pl['features'])<ul>@foreach($pl['features'] as $f)<li>{{ icon('check', 15) }} {{ $f }}</li>@endforeach</ul>@else<ul></ul>@endif
        <form method="post" action="{{ route('store.cart.product') }}">@csrf
            <input type="hidden" name="product" value="{{ $p['code'] }}"><input type="hidden" name="plan_id" value="{{ $pl['id'] }}">
            <select name="months" aria-label="Term">@foreach($pl['prices'] as $m => $total)<option value="{{ $m }}" @selected($m == 12)>{{ $termLabel($m) }} — {{ money($total, $cur) }}</option>@endforeach</select>
            @if($p['code'] === 'vps')<select name="os" aria-label="Operating system">@foreach($p['os'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>@endif
            <input name="domain" list="my-domains" value="{{ $domains[0] ?? '' }}" placeholder="{{ $p['code'] === 'vps' ? 'Server hostname, e.g. server.mybusiness.com' : 'Your domain, e.g. mybusiness.com' }}" required aria-label="Domain">
            <button class="gp-btn p">{{ icon('cart', 16) }} Add to Cart</button>
        </form>
    </article>
@endforeach
</div>
@endif
<p class="gp-fine">{{ $p['code'] === 'vps' ? 'Use a hostname at a domain you own.' : 'Use a domain you already own, or ' }}@if($p['code'] !== 'vps')<a href="{{ route('store.domains') }}">find a new domain</a> and add it to the same order.@endif Prices include the whole term and are charged once at checkout.</p>
@endsection
