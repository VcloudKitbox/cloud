@php $me = auth()->user(); $cur = request()->route()?->getName() ?? ''; $cartCount ??= app(\App\Services\StoreCart::class)->count(); $products ??= app(\App\Services\StoreCatalog::class)->enabled(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'Domains & Hosting' }} · {{ setting('company.name') }}</title>
<meta name="description" content="Register domains, buy web hosting, WordPress hosting, business email, SSL certificates and VPS servers from {{ setting('company.name') }}. Pay online by card.">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
<link rel="stylesheet" href="{{ asset('css/portal.css') }}?v=1"><link rel="stylesheet" href="{{ asset('css/contracts.css') }}?v=1"><link rel="stylesheet" href="{{ asset('css/store.css') }}?v=1">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
</head>
<body class="gp">
<header class="gp-top"><div class="in">
    <a href="{{ route('store.home') }}"><img src="{{ asset('images/logo.png') }}" alt="{{ setting('company.name') }}"></a>
    <span class="who">@if($me) Signed in as <b>{{ $me->name }}</b>@else Domains, hosting &amp; email @endif</span>
    <a class="gp-btn s st-cartlink" href="{{ route('store.cart') }}">{{ icon('cart', 15) }} Cart @if($cartCount)<span class="st-badge">{{ $cartCount }}</span>@endif</a>
    @if($me)
        <a class="gp-btn s" href="{{ $me->isCustomer() ? route('customer.hosting') : route('dashboard') }}">{{ icon('user', 15) }} My Account</a>
    @else
        <a class="gp-btn s" href="{{ route('login') }}">{{ icon('user', 15) }} Sign In</a>
    @endif
</div>
<nav class="gp-nav" aria-label="Store"><div class="in">
    <a href="{{ route('store.home') }}" class="{{ $cur === 'store.home' ? 'on' : '' }}">{{ icon('dashboard', 16) }} Store</a>
    <a href="{{ route('store.domains') }}" class="{{ $cur === 'store.domains' ? 'on' : '' }}">{{ icon('globe', 16) }} Domains</a>
    @foreach($products as $code => $p)
        <a href="{{ route('store.product', $code) }}" class="{{ request()->route('product') === $code ? 'on' : '' }}">{{ icon($p['icon'], 16) }} {{ $p['label'] }}</a>
    @endforeach
</div></nav>
</header>
@yield('band')
@if(session('ok'))<div class="gp-flash ok" role="status">{{ icon('check', 18) }} <div>{{ session('ok') }}</div></div>@endif
@if(session('warn'))<div class="gp-flash warn" role="status">{{ icon('alert', 18) }} <div>{{ session('warn') }}</div></div>@endif
@if($errors->any())<div class="gp-flash err" role="alert">{{ icon('alert', 18) }} <div>{{ $errors->first() }}</div></div>@endif
<div class="gp-wrap @hasSection('aside') @else full @endif">
    <main class="gp-main">@yield('content')</main>
    @hasSection('aside')<aside class="gp-aside">@yield('aside')</aside>@endif
</div>
<footer class="gp-foot"><div class="in"><span><b>{{ setting('company.name') }}</b> · {{ setting('company.rc') }}</span><span>{{ collect([setting('company.email'), setting('company.phone')])->filter()->join(' · ') }}</span><span>{{ str_replace("\n", ', ', (string) setting('company.address')) }}</span><span>Prices in {{ app(\App\Services\StoreCatalog::class)->currency() }} · secure card payment by Paystack</span></div></footer>
@stack('scripts')
</body>
</html>
