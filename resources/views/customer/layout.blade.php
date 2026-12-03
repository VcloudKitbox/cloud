@php $me = auth()->user(); $c = $me->customer; $cur = request()->route()?->getName() ?? ''; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'Customer Area' }} · Vcloud-Kitbox</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
<link rel="stylesheet" href="{{ asset('css/portal.css') }}?v=1"><link rel="stylesheet" href="{{ asset('css/contracts.css') }}?v=1">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}"><meta name="robots" content="noindex">
</head>
<body class="gp">
<header class="gp-top"><div class="in">
    <a href="{{ route('customer.home') }}"><img src="{{ asset('images/logo.png') }}" alt="Vcloud-Kitbox Nigeria Ltd"></a>
    <span class="who">Signed in as <b>{{ $me->name }}</b> · {{ $c?->name }}</span>
    @if(\App\Support\Settings::bool('store.enabled') && app(\App\Services\ResellerClub::class)->configured())<a class="gp-btn s" href="{{ route('store.home') }}">{{ icon('cart', 15) }} Buy Domains &amp; Hosting</a>@endif
    <a class="gp-btn s" href="{{ route('customer.account') }}">{{ icon('user', 15) }} My Account</a>
    <form method="post" action="{{ route('logout') }}">@csrf<button class="gp-btn s">{{ icon('logout', 15) }} Sign Out</button></form>
</div>
<nav class="gp-nav" aria-label="Customer area"><div class="in">
    @foreach([['customer.home', 'Overview', 'dashboard'], ['customer.services', 'My Services', 'satellite'], ['customer.hosting', 'Domains & Hosting', 'globe'], ['customer.contracts', 'Contracts', 'contract'], ['customer.invoices', 'Invoices', 'invoice'], ['customer.statement', 'Statement', 'list'], ['customer.cards', 'Payment Methods', 'payment'], ['customer.requests', 'Requests', 'inbox']] as [$r, $l, $i])
        <a href="{{ route($r) }}" class="{{ $cur === $r || ($r !== 'customer.home' && str_starts_with($cur, $r . '.')) || ($r === 'customer.hosting' && str_starts_with($cur, 'customer.orders')) ? 'on' : '' }}">{{ icon($i, 16) }} {{ $l }}</a>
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
<footer class="gp-foot"><div class="in"><span><b>{{ setting('company.name') }}</b> · {{ setting('company.rc') }}</span><span>{{ collect([setting('company.email'), setting('company.phone')])->filter()->join(' · ') }}</span><span>{{ str_replace("\n", ', ', (string) setting('company.address')) }}</span></div></footer>
<script>document.addEventListener('click', function (e) { var tr = e.target.closest('tr[data-href]'); if (tr && !e.target.closest('a,button,input,select')) location.href = tr.dataset.href; });</script>
@stack('scripts')
</body>
</html>
