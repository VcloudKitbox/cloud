@php $canBill = auth()->user()->canDo('billing'); $i = $invoice; @endphp
@extends('layouts.app', ['title' => 'Invoice ' . $i->label()])
@section('title-extra'){{ status_badge($i->displayStatus()) }}@endsection
@section('crumb')<a href="{{ route('customers.show', $i->customer) }}">‹ {{ $i->customer->name }}</a>@endsection
@section('top-actions')
    <a class="btn" href="{{ route('invoices.pdf', [$i, 'download' => 1]) }}">{{ icon('download', 15) }} PDF</a>
    @if($canBill)
        <form method="post" action="{{ route('invoices.refresh', $i) }}">@csrf<button class="btn">{{ icon('refresh', 15) }} Update From Books</button></form>
        @if($i->status !== 'draft' && $i->status !== 'cancelled')<form method="post" action="{{ route('invoices.email', $i) }}" onsubmit="return confirm('Ask Books to email this invoice to the client\'s contacts?')">@csrf<button class="btn">{{ icon('mail', 15) }} Email</button></form>@endif
        @if($i->isOpen() && $cards->count())
            <form method="post" action="{{ route('invoices.charge', $i) }}" onsubmit="return confirm('Charge {{ money($i->balance, $i->currency) }} to the customer\'s saved card now?')">@csrf
                @if($cards->count() > 1)<select name="card">@foreach($cards as $cd)<option value="{{ $cd->id }}" @selected($cd->autopay)>{{ $cd->label() }}</option>@endforeach</select>@endif
                <button class="btn p">{{ icon('payment', 15) }} Charge Saved Card</button></form>
        @endif
    @endif
@endsection
@section('content')
<div class="grid g3" style="align-items:start">
    <div class="card">
        <h2>{{ icon('invoice') }} Summary</h2>
        <dl class="kv">
            <dt>Date</dt><dd>{{ $i->date?->format('j F Y') }}</dd>
            <dt>Due</dt><dd class="{{ $i->isOverdue() ? 'neg' : '' }}">{{ $i->due_date?->format('j F Y') ?? '—' }}</dd>
            <dt>Total</dt><dd><b>{{ money($i->total, $i->currency) }}</b>@if((float) $i->tax_total) <span class="small muted">incl. VAT {{ money($i->tax_total, $i->currency) }}</span>@endif</dd>
            <dt>Paid</dt><dd>{{ money($i->paid_to_date, $i->currency) }}</dd>
            <dt>Balance</dt><dd><b class="{{ (float) $i->balance > 0 ? 'neg' : '' }}">{{ money($i->balance, $i->currency) }}</b></dd>
            @if($i->contract)<dt>Contract</dt><dd><a href="{{ route('contracts.show', $i->contract) }}">{{ $i->contract->number }}</a></dd>@endif
            @if($i->period_start)<dt>Period</dt><dd>{{ $i->period_start->format('j M Y') }} – {{ $i->period_end?->format('j M Y') }}</dd>@endif
            <dt>Raised</dt><dd>{{ $i->source === 'books' ? 'Directly in Books' : 'By this portal' }}@if($i->run) · <a href="{{ route('billing.runs.show', $i->run) }}">run #{{ $i->run->id }}</a>@endif</dd>
            <dt>Books</dt><dd>#{{ $i->books_id }} · updated {{ $i->synced_at?->diffForHumans() ?? 'never' }}</dd>
        </dl>
        @if($i->portal_url)<p class="small" style="margin-top:10px"><a href="{{ $i->portal_url }}" target="_blank" rel="noopener">{{ icon('link', 13) }} Books client portal link</a></p>@endif
    </div>
    <div class="card">
        <h2>{{ icon('payment') }} Automatic Payment</h2>
        @if($card)
            <p>{{ $card->label() }} <span class="pill green">On File</span></p>
            <p class="small muted">@if(!\App\Support\Settings::bool('autopay.enabled'))Automatic payments are switched off in Settings.@elseif(setting('autopay.timing') === 'due')Charged on the due date{{ $i->due_date ? ' (' . $i->due_date->format('j M') . ')' : '' }} if still unpaid.@else Charged on the invoice date.@endif</p>
        @else<p class="small muted">No card on file: the customer pays by bank transfer or online from the customer area.</p>@endif
        <h3>Attempts</h3>
        @forelse($i->attempts as $a)
            <div class="small" style="padding:6px 0;border-bottom:1px solid var(--line-2)">{{ $a->created_at->format('j M H:i') }} · {{ \App\Models\PaymentAttempt::KINDS[$a->kind] ?? $a->kind }} · {{ money($a->amount, $a->currency) }} {{ status_badge($a->status) }}
                @if($a->status === 'success' && !$a->books_confirmed_at)<span class="pill amber">Not Yet in Books</span>@endif
                @if($a->message)<br><span class="muted">{{ $a->message }}</span>@endif</div>
        @empty<p class="small muted">None.</p>@endforelse
    </div>
    <div class="card">
        <h2>{{ icon('list') }} Lines</h2>
        @foreach($i->lines ?? [] as $l)
            <div style="padding:6px 0;border-bottom:1px solid var(--line-2);display:flex;gap:10px"><span class="small" style="white-space:pre-line;flex:1">{{ $l['description'] }}</span><span class="nowrap small">{{ money($l['line_total'] ?? 0, $i->currency) }}</span></div>
        @endforeach
    </div>
</div>
@if($i->books_id)<div class="card flush"><iframe class="pdf-frame" src="{{ route('invoices.pdf', $i) }}" title="Invoice {{ $i->number }}"></iframe></div>@endif
@endsection
