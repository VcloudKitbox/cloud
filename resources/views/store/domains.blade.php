@extends('store.layout', ['title' => $q ? 'Domains: ' . $q : 'Domains'])
@section('content')
<h1 class="gp-h1" style="margin-top:0">Find a domain</h1>
<form class="st-search" action="{{ route('store.domains') }}" role="search" style="box-shadow:none;border:1px solid var(--gp-line);margin:0 0 1.3rem">
    <input name="q" value="{{ $q }}" placeholder="e.g. mybusiness or mybusiness.com.ng" aria-label="Domain name" required>
    <button class="gp-btn p">{{ icon('search', 16) }} Search</button>
</form>
@if($error)<div class="gp-flash err" style="width:100%;margin:0 0 1rem">{{ icon('alert', 18) }} <div>{{ $error }}</div></div>@endif
@if($results)
<div class="st-results">
@foreach($results as $i => $d)
    <div class="st-dom {{ $i === 0 ? 'first' : '' }}">
        <div class="nm">{{ $d['domain'] }}
            @if($d['available'])<span class="gp-pill green">Available</span>
            @elseif($d['status'] === 'regthroughothers')<span class="gp-pill">Taken</span>
            @elseif($d['status'] === 'regthroughus')<span class="gp-pill">Registered with us</span>
            @else<span class="gp-pill amber">Unknown</span>@endif
        </div>
        @if(in_array($d['domain'], $inCart))
            <a class="gp-btn s" href="{{ route('store.cart') }}">{{ icon('check', 15) }} In Cart</a>
        @elseif($d['available'] && $d['register'] !== null)
            <div class="pr"><b>{{ money($d['register'], $catalog->currency()) }}</b><small>first year</small></div>
            <form method="post" action="{{ route('store.cart.domain') }}">@csrf
                <input type="hidden" name="domain" value="{{ $d['domain'] }}"><input type="hidden" name="action" value="register">
                <select name="years" aria-label="Years">@foreach([1, 2, 3, 5] as $y)<option value="{{ $y }}">{{ $y }} {{ str('year')->plural($y) }}</option>@endforeach</select>
                <button class="gp-btn p s">{{ icon('cart', 15) }} Add</button>
            </form>
        @elseif($d['transfer'] !== null)
            <div class="pr"><b>{{ money($d['transfer'], $catalog->currency()) }}</b><small>transfer, adds 1 year</small></div>
            <details><summary class="gp-btn s">Already yours? Transfer it</summary>
                <form method="post" action="{{ route('store.cart.domain') }}" style="margin-top:.5rem">@csrf
                    <input type="hidden" name="domain" value="{{ $d['domain'] }}"><input type="hidden" name="action" value="transfer">
                    <input type="text" name="auth_code" placeholder="Transfer (EPP) code" required autocomplete="off" aria-label="Transfer code">
                    <button class="gp-btn p s">Add Transfer</button>
                </form>
            </details>
        @endif
    </div>
@endforeach
</div>
<p class="gp-fine">Prices are for the first year; renewals are charged at the renewal price shown in your account. A transfer needs the authorisation (EPP) code from your current registrar, and the domain must be unlocked there.</p>
@endif
@endsection
