@extends('customer.layout', ['title' => 'Overview'])
@php $pill = fn ($i) => match ($i->displayStatus()) { 'paid' => 'green', 'overdue' => 'red', 'partial' => 'amber', default => '' }; @endphp
@section('band')
<section class="gp-band"><div class="in">
    <p class="gp-from">Customer Area · Vcloud-Kitbox Nigeria Ltd</p>
    <h1>{{ $c->name }}</h1>
    <dl class="gp-facts">
        @forelse($balance as $cur => $v)<div><dt>Amount Due · {{ $cur }}</dt><dd>{{ money($v, $cur) }}</dd></div>@empty<div><dt>Amount Due</dt><dd>Nothing — thank you</dd></div>@endforelse
        <div><dt>Active Services</dt><dd>{{ $subs->where('status', 'active')->count() }}</dd></div>
        <div><dt>Automatic Payment</dt><dd>{{ $card ? $card->label() : 'Off' }}</dd></div>
        @if($next)<div><dt>Next Billing</dt><dd>{{ $next->billDateFor($next->next_period_start)->format('j M Y') }}</dd></div>@endif
    </dl>
</div></section>
@endsection
@section('content')
@if($overdue->count())<div class="gp-flash err" style="margin:0 0 1rem">{{ icon('alert', 18) }} <div>{{ $overdue->count() }} {{ \Illuminate\Support\Str::plural('invoice', $overdue->count()) }} past due. Please pay to keep your services running.</div></div>@endif
@foreach($cards->filter->expiresSoon() as $cd)<div class="gp-flash warn" style="margin:0 0 1rem">{{ icon('alert', 18) }} <div>Your card {{ $cd->label() }} {{ $cd->expired() ? 'has expired' : 'expires soon' }}. <a href="{{ route('customer.cards') }}">Add a new card</a>.</div></div>@endforeach

@if($open->count())
<section class="gp-card">
    <h2>Invoices To Pay</h2>
    <div class="gp-tw"><table class="gp-table"><thead><tr><th>Invoice</th><th>Due</th><th>Status</th><th class="r">Balance</th><th></th></tr></thead><tbody>
    @foreach($open as $i)
        <tr data-href="{{ route('customer.invoices.show', $i) }}"><td><b>{{ $i->number }}</b><div class="gp-fine" style="margin:0">{{ \Illuminate\Support\Str::limit($i->summary(), 60) }}</div></td><td style="white-space:nowrap">{{ d($i->due_date) }}</td>
            <td><span class="gp-pill {{ $pill($i) }}">{{ ucwords($i->displayStatus()) }}</span></td><td class="r"><b>{{ money($i->balance, $i->currency) }}</b></td>
            <td class="r"><a class="gp-btn p s" href="{{ route('customer.invoices.show', $i) }}">View and Pay</a></td></tr>
    @endforeach
    </tbody></table></div>
</section>
@endif

<section class="gp-card">
    <h2>My Services <span class="sp"></span><a class="gp-btn s" href="{{ route('customer.services') }}">All Services</a></h2>
    <div class="svc-grid">
    @forelse($subs->take(8) as $s)
        <div class="svc-card"><span class="svc-ic t-{{ $s->service_type }}">{{ icon(\App\Support\ServiceTypes::icon($s->service_type), 18) }}</span>
            <div><b>{{ $s->label ?: $s->typeLabel() }}</b><small>{{ $s->description ?: $s->plan?->name ?: $s->typeLabel() }}</small>
                <small>{{ money($s->amount(), $s->contract->currency) }} {{ strtolower(\App\Models\Subscription::CYCLES[$s->billing_cycle]) }}</small></div>
            @if($s->status !== 'active')<span class="gp-pill amber">{{ \App\Models\Subscription::STATUSES[$s->status] }}</span>@endif</div>
    @empty<p class="gp-fine">No active services.</p>@endforelse
    </div>
</section>

<section class="gp-card">
    <h2>Recent Invoices <span class="sp"></span><a class="gp-btn s" href="{{ route('customer.invoices') }}">All Invoices</a></h2>
    <div class="gp-tw"><table class="gp-table"><tbody>
    @forelse($recent as $i)
        <tr data-href="{{ route('customer.invoices.show', $i) }}"><td><b>{{ $i->number }}</b></td><td>{{ d($i->date) }}</td><td><span class="gp-pill {{ $pill($i) }}">{{ ucwords($i->displayStatus()) }}</span></td><td class="r">{{ money($i->total, $i->currency) }}</td></tr>
    @empty<tr><td style="color:var(--gp-muted)">No invoices yet.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection
@section('aside')
<section class="gp-block"><h2>Quick Actions</h2>
    <p><a class="gp-btn p" href="{{ route('customer.requests') }}?type=top_up">{{ icon('zap', 15) }} Request a Data Top-Up</a></p>
    <p><a class="gp-btn s" href="{{ route('customer.requests') }}">{{ icon('inbox', 15) }} Ask for a Change or Support</a>@if($requests)<br><span class="gp-fine">{{ $requests }} open {{ \Illuminate\Support\Str::plural('request', $requests) }}</span>@endif</p>
    <p><a class="gp-btn s" href="{{ route('customer.statement') }}">{{ icon('list', 15) }} Statement of Account</a></p>
</section>
<section class="gp-block"><h2>Automatic Payments</h2>
    @if($card)<p>Invoices are charged to <b>{{ $card->label() }}</b>{{ setting('autopay.timing') === 'due' ? ' on their due date' : ' when issued' }}.</p>
    @else<p class="gp-fine" style="margin-top:0">Save a card and your invoices are paid automatically — no transfers to remember.</p>@endif
    <p><a class="gp-btn s" href="{{ route('customer.cards') }}">Manage Payment Methods</a></p>
</section>
@endsection
