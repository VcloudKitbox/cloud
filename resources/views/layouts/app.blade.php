@php
    $u = auth()->user();
    $ct = rescue(fn () => [
        'requests' => \App\Models\ServiceRequest::where('status', 'open')->count(),
        'overdue' => \App\Models\Invoice::open()->whereDate('due_date', '<', today())->count(),
        'problems' => \App\Models\BillingRunItem::whereIn('status', ['failed', 'skipped'])->where('created_at', '>=', now()->subDays(7))->count(),
        'store' => \App\Models\StoreOrder::whereIn('status', ['partially_failed', 'failed'])->count(),
    ], [], false);
    $nav = [
        ['Overview', [['Dashboard', 'dashboard', 'dashboard', 'view']]],
        ['Contracts', [
            ['Customers', 'customers.index', 'users', 'view'], ['Contracts', 'contracts.index', 'contract', 'view'], ['Services', 'subscriptions.index', 'satellite', 'view'],
            ['Plans & Prices', 'plans.index', 'box', 'view'],
        ]],
        ['Billing', [
            ['Upcoming Billing', 'billing.upcoming', 'calendar', 'view'], ['Billing Runs', 'billing.runs', 'repeat', 'view', $ct['problems'] ?? 0, true],
            ['One-Off Charges', 'charges.index', 'plus-circle', 'view'], ['Invoices', 'invoices.index', 'invoice', 'view', $ct['overdue'] ?? 0, true], ['Card Payments', 'payments.index', 'payment', 'view'],
        ]],
        ['Customers', [['Requests', 'requests.index', 'inbox', 'view', $ct['requests'] ?? 0, true]]],
        ['Online Store', [['Store Orders', 'store-orders.index', 'cart', 'view', $ct['store'] ?? 0, true], ['Domains & Hosting', 'store-services.index', 'globe', 'view']]],
        ['Admin', [['Settings', 'settings.show', 'settings', 'settings'], ['Users', 'users.index', 'user', 'settings'], ['Activity Log', 'activity', 'activity', 'settings']]],
    ];
    $current = request()->route()?->getName() ?? '';
    $isOn = function ($r) use ($current) {
        if ($r === $current) return true;
        if ($r === 'billing.runs' && $current === 'billing.runs.show') return true;
        if ($r === 'subscriptions.index') return false;
        if ($r === 'contracts.index' && str_starts_with($current, 'subscriptions.')) return true;
        $base = explode('.', $r)[0];
        return !in_array($base, ['dashboard', 'billing']) && str_starts_with($current, $base . '.');
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Vcloud-Kitbox Contracts' }} · Vcloud-Kitbox Contracts</title>
    <link rel="preload" href="{{ asset('fonts/inter-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/contracts.css') }}?v=1">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}"><link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
</head>
<body>
<div class="app">
    <aside class="side" id="side-nav">
        <a class="brand" href="{{ route('dashboard') }}"><img src="{{ asset('images/mark.png') }}" alt=""><div><b>Vcloud-Kitbox Contracts</b><small>Vcloud-Kitbox Nigeria Ltd</small></div></a>
        <nav class="nav" aria-label="Main">
            @foreach($nav as [$group, $items])
                @php $items = array_filter($items, fn ($i) => $u->canDo($i[3])); @endphp
                @if($items)
                    <h6>{{ $group }}</h6>
                    @foreach($items as $it)
                        <a href="{{ route($it[1]) }}" class="{{ $isOn($it[1]) ? 'on' : '' }}" @if($isOn($it[1])) aria-current="page" @endif>{{ icon($it[2]) }} {{ $it[0] }}@if(!empty($it[4]))<span class="ct {{ !empty($it[5]) ? 'hot' : '' }}">{{ $it[4] }}</span>@endif</a>
                    @endforeach
                @endif
            @endforeach
        </nav>
        <div class="me"><span class="av" aria-hidden="true">{{ $u->initials() }}</span>
            <span class="who">{{ $u->name }}<small>{{ \App\Models\User::ROLES[$u->role] ?? $u->role }}</small></span>
            <a href="{{ route('two-factor.show') }}" title="Two-Factor Sign-In" aria-label="Two-Factor Sign-In" style="display:inline-flex;color:inherit">{{ icon('lock', 18) }}</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button title="Sign Out" aria-label="Sign Out">{{ icon('logout') }}</button></form></div>
    </aside>
    <main class="main">
        <div class="topbar">
            <button type="button" class="menu-btn" id="menu-btn" aria-controls="side-nav" aria-expanded="false" aria-label="Menu">{{ icon('menu', 18) }}</button>
            <form class="search" action="{{ route('subscriptions.index') }}" role="search">{{ icon('search', 16) }}<input name="q" id="gsearch" aria-label="Search" placeholder="Find a vessel, kit ID, SIM, domain or customer…" value="{{ request()->routeIs('subscriptions.index') ? request('q') : '' }}"><span class="kbd" aria-hidden="true">/</span></form>
            <span class="sp"></span>
            @if($u->canDo('contracts') || $u->canDo('billing'))
            <details class="newmenu"><summary class="btn p">{{ icon('plus', 15) }} New</summary>
                <div class="menu">
                    @if($u->canDo('contracts'))<a href="{{ route('contracts.create') }}">Contract</a>@endif
                    @if($u->canDo('customers'))<a href="{{ route('customers.create') }}">Customer</a>@endif
                    @if($u->canDo('billing'))<a href="{{ route('charges.create') }}">One-Off Charge</a>@endif
                    @if($u->canDo('contracts'))<a href="{{ route('plans.create') }}">Plan</a>@endif
                </div></details>
            @endif
        </div>
        <div class="content">
            <div class="page-head">
                <div class="tt">
                    @hasSection('crumb')<span class="crumb">@yield('crumb')</span>@endif
                    <h1>{{ $title ?? '' }} @yield('title-extra')</h1>
                    @hasSection('subtitle')<span class="sub">@yield('subtitle')</span>@endif
                </div>
                @hasSection('top-actions')<div class="acts">@yield('top-actions')</div>@endif
            </div>
            @if(session('ok'))<div class="flash ok" role="status">{{ icon('check') }} <div>{{ session('ok') }}</div></div>@endif
            @if(session('warn'))<div class="flash warn" role="status">{{ icon('alert') }} <div>{{ session('warn') }}</div></div>@endif
            @if($errors->any())<div class="flash err" role="alert">{{ icon('alert') }} <div>@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div></div>@endif
            @yield('content')
        </div>
    </main>
</div>
<div class="nav-scrim" id="nav-scrim" aria-hidden="true"></div>
<script src="{{ asset('js/app.js') }}?v=1"></script>
@stack('scripts')
</body>
</html>
