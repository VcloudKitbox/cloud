@extends('store.layout', ['title' => 'Domains & Hosting'])
@section('band')
<section class="st-hero"><div class="in">
    <h1>Get your business online with the right domain and hosting.</h1>
    <p>Search for a domain, add hosting, email or SSL, and pay by card. Everything is set up automatically as soon as you pay.</p>
    <form class="st-search" action="{{ route('store.domains') }}" role="search">
        <input name="q" placeholder="Find your domain, e.g. mybusiness.com.ng" aria-label="Domain name" required autofocus>
        <button class="gp-btn p">{{ icon('search', 16) }} Search</button>
    </form>
    @if($tldList)<div class="st-tlds">@foreach($tldList as $t)<span>.{{ $t }}</span>@endforeach</div>@endif
</div></section>
@endsection
@section('content')
<h2 class="gp-h1" style="margin-top:0">What would you like to set up?</h2>
<div class="st-grid">
    <a class="st-tile" href="{{ route('store.domains') }}">
        <h3><span class="st-ic">{{ icon('globe', 20) }}</span> Domains</h3>
        <p>Register a new domain or move one you already own to us.</p>
        <span class="from">Search to see prices</span>
    </a>
    @foreach($products as $code => $p)
    <a class="st-tile" href="{{ route('store.product', $code) }}">
        <h3><span class="st-ic">{{ icon($p['icon'], 20) }}</span> {{ $p['label'] }}</h3>
        <p>{{ $p['blurb'] }}</p>
        @if($from[$code] ?? null)<span class="from">From <b>{{ money($from[$code], $catalog->currency()) }}</b> / month{{ $code === 'email' ? ' per mailbox' : '' }}</span>@else<span class="from">See plans</span>@endif
    </a>
    @endforeach
</div>
<section class="gp-card" style="margin-top:1.6rem">
    <h2>{{ icon('check', 18) }} How it works</h2>
    <ol class="st-steps">
        <li><span class="st-ic">1</span><div class="t"><b>Choose</b><small>Search for your domain and add hosting, email or SSL for it.</small></div></li>
        <li><span class="st-ic">2</span><div class="t"><b>Pay securely</b><small>Check out with your card through Paystack. Your invoice is emailed to you.</small></div></li>
        <li><span class="st-ic">3</span><div class="t"><b>It's set up for you</b><small>Your services are created straight away. Manage them, change nameservers and renew from your account.</small></div></li>
    </ol>
</section>
@endsection
