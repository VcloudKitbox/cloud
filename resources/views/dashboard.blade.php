@php $u = auth()->user(); $tones = ['r' => 'red', 'a' => 'amber', 'b' => 'blue', 'n' => 'grey']; @endphp
@extends('layouts.app', ['title' => 'Dashboard'])
@section('crumb'){{ now()->format('l, j F Y') }}@endsection
@section('subtitle'){{ now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening') }}, {{ explode(' ', trim($u->name))[0] }} — contracts, services and billing at a glance.@endsection
@section('top-actions')
    <a class="btn" href="{{ route('billing.upcoming') }}">{{ icon('calendar', 15) }} Upcoming Billing</a>
    @if($u->canDo('contracts'))<a class="btn p" href="{{ route('contracts.create') }}">{{ icon('plus', 15) }} New Contract</a>@endif
@endsection
@section('content')
<section class="kpis" aria-label="Key figures">
    <a class="kpi2" href="{{ route('subscriptions.index') }}">
        <div class="kh"><span class="ki">{{ icon('repeat', 16) }}</span><small>Monthly Recurring Revenue</small></div>
        @php [$m1, $m2] = money_split($mrr, money(0, 'USD')); @endphp
        <b>{{ $m1 }}</b>
        <span class="k2">@if($m2)+ {{ $m2 }} · @endif{{ $activeServices }} billable {{ \Illuminate\Support\Str::plural('service', $activeServices) }} · {{ $activeContracts }} active {{ \Illuminate\Support\Str::plural('contract', $activeContracts) }}</span>
        <span class="kf"><span>{{ $customers }} active {{ \Illuminate\Support\Str::plural('customer', $customers) }}</span></span>
    </a>
    <a class="kpi2" href="{{ route('invoices.index', ['status' => 'open']) }}">
        <div class="kh"><span class="ki">{{ icon('invoice', 16) }}</span><small>Owed by Customers</small></div>
        @php [$o1, $o2] = money_split($open->pluck('total', 'currency')->all(), money(0, 'USD')); @endphp
        <b>{{ $o1 }}</b>
        <span class="k2">@if($o2)+ {{ $o2 }} · @endif{{ $open->sum('n') }} open {{ \Illuminate\Support\Str::plural('invoice', $open->sum('n')) }} in Books</span>
        <span class="kf"><span>@if($overdue->sum('n'))<span class="neg">{{ money_list($overdue->pluck('total', 'currency')->all()) }} overdue</span>@else Nothing overdue @endif</span>
            @if($overdue->sum('n'))<span class="pill red">{{ $overdue->sum('n') }} Overdue</span>@else<span class="pill green">On Time</span>@endif</span>
    </a>
    <a class="kpi2" href="{{ route('billing.upcoming') }}">
        <div class="kh"><span class="ki">{{ icon('calendar', 16) }}</span><small>To Bill in the Next 14 Days</small></div>
        @php $up = []; foreach ($upcoming as $g) $up[$g['currency']] = ($up[$g['currency']] ?? 0) + $g['total']; @endphp
        @php [$u1, $u2] = money_split($up, money(0, 'USD')); @endphp
        <b>{{ $u1 }}</b>
        <span class="k2">@if($u2)+ {{ $u2 }} · @endif{{ $upcoming->count() }} {{ \Illuminate\Support\Str::plural('invoice', $upcoming->count()) }} · next run {{ setting('billing.run_time') }} daily</span>
        <span class="kf"><span>@if($lastRun)Last run {{ $lastRun->created_at->diffForHumans() }}@else No runs yet @endif</span>@if($lastRun)<span class="pill {{ $lastRun->errors_count ? 'amber' : 'green' }}">{{ $lastRun->invoices_count }} Created{{ $lastRun->errors_count ? ' · ' . $lastRun->errors_count . ' Problems' : '' }}</span>@endif</span>
    </a>
    <a class="kpi2" href="{{ route('contracts.index', ['expiring' => 60]) }}">
        <div class="kh"><span class="ki">{{ icon('contract', 16) }}</span><small>Contracts Ending in 60 Days</small></div>
        <b>{{ $expiring->count() }}</b>
        <span class="k2">{{ $expiring->where('auto_renew', true)->count() }} renew automatically · {{ $expiring->where('auto_renew', false)->count() }} need a decision</span>
        <span class="kf"><span>@if($expiring->first())Next: {{ $expiring->first()->customer->name }}, {{ $expiring->first()->end_date->format('j M') }}@else None due @endif</span></span>
    </a>
</section>

<details class="attn" open>
    <summary>
        <span class="attn-ic {{ $attention->isEmpty() ? 'ok' : '' }}">{{ icon($attention->isEmpty() ? 'check' : 'alert', 16) }}</span>
        <b>{{ $attention->isEmpty() ? 'Nothing Needs Your Attention' : $attention->count() . ' ' . \Illuminate\Support\Str::plural('Item', $attention->count()) . ' Need Your Attention' }}</b>
    </summary>
    @if($attention->count())
    <div class="attn-list">@foreach($attention as [$tone, $n, $title, $detail, $href, $go])
        <a class="task" href="{{ $href }}"><span class="pill {{ $tones[$tone] }}">{{ $n }}</span><span><b>{{ $title }}</b><small>{{ $detail }}</small></span><span class="go">{{ $go }} ›</span></a>
    @endforeach</div>
    @endif
</details>

<div class="grid g2" style="align-items:start">
    <div class="card">
        <h2>{{ icon('satellite') }} Services by Type <span class="sp"></span><a href="{{ route('subscriptions.index') }}">All Services</a></h2>
        @forelse($byType as $k => $t)
            <a class="svc-row" href="{{ route('subscriptions.index', ['type' => $k]) }}">
                <span class="svc-ic t-{{ $k }}">{{ icon($t['icon'], 18) }}</span>
                <span class="svc-name"><b>{{ $t['label'] }}</b><small>{{ $t['count'] }} {{ \Illuminate\Support\Str::plural('service', $t['count']) }}</small></span>
                <span class="r"><b>{{ money_list($t['mrr']) }}</b><small class="muted">per month</small></span>
            </a>
        @empty<p class="muted">No billable services yet. Create a contract and add its Starlink, Inmarsat, VSAT or hosting services.</p>@endforelse
    </div>
    <div class="card">
        <h2>{{ icon('contract') }} Renewals and Endings <span class="sp"></span><a href="{{ route('contracts.index', ['expiring' => 60]) }}">All</a></h2>
        <table class="t">
            @forelse($expiring as $c)
                <tr class="rowlink" data-href="{{ route('contracts.show', $c) }}"><td><b style="font-weight:500">{{ $c->customer->name }}</b><br><span class="small muted">{{ $c->number }} · {{ $c->title }}</span></td>
                    <td class="nowrap">{{ $c->end_date->format('j M Y') }}<br><span class="small {{ $c->daysToEnd() < 0 ? 'neg' : 'muted' }}">{{ $c->daysToEnd() < 0 ? abs($c->daysToEnd()) . ' days ago' : 'in ' . $c->daysToEnd() . ' days' }}</span></td>
                    <td>{!! $c->auto_renew ? '<span class="pill green">Auto-Renews</span>' : '<span class="pill amber">Ends</span>' !!}</td></tr>
            @empty<tr><td class="empty">No contracts end in the next 60 days.</td></tr>@endforelse
        </table>
    </div>
</div>

<div class="grid g2" style="align-items:start">
    <div class="card">
        <h2>{{ icon('calendar') }} Due to Bill <span class="sp"></span><a href="{{ route('billing.upcoming') }}">Upcoming Billing</a></h2>
        <table class="t">
            @forelse($upcoming->take(8) as $g)
                <tr><td><b style="font-weight:500">{{ $g['customer']->name }}</b><br><span class="small muted">{{ count($g['lines']) }} {{ \Illuminate\Support\Str::plural('line', count($g['lines'])) }}@if(!empty($g['period_start'])) · from {{ \Illuminate\Support\Carbon::parse($g['period_start'])->format('j M') }}@endif</span></td>
                    <td class="r nowrap">{{ money($g['total'], $g['currency']) }}</td></tr>
            @empty<tr><td class="empty">Nothing is due in the next 14 days.</td></tr>@endforelse
        </table>
    </div>
    <div class="card">
        <h2>{{ icon('invoice') }} Latest Invoices <span class="sp"></span><a href="{{ route('invoices.index') }}">All Invoices</a></h2>
        <table class="t">
            @forelse($recentInvoices as $i)
                <tr class="rowlink" data-href="{{ route('invoices.show', $i) }}"><td class="nowrap"><b style="font-weight:500">{{ $i->number }}</b><br><span class="small muted">{{ d($i->date) }}</span></td>
                    <td>{{ $i->customer->name }}</td><td class="r nowrap">{{ money($i->total, $i->currency) }}</td><td>{{ status_badge($i->displayStatus()) }}</td></tr>
            @empty<tr><td class="empty">No invoices yet.</td></tr>@endforelse
        </table>
    </div>
</div>
@endsection
