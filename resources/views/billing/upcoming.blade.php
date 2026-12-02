@php $canBill = auth()->user()->canDo('billing'); @endphp
@extends('layouts.app', ['title' => 'Upcoming Billing'])
@section('subtitle')Invoices the daily billing run ({{ setting('billing.run_time') }}) will create in Vcloud-Kitbox Books. Nothing here is changed until a run.@endsection
@section('top-actions')
    <form class="actions" method="get"><label class="small muted">Due by</label><input type="date" name="date" value="{{ $asOf->toDateString() }}" onchange="this.form.submit()"></form>
@endsection
@section('content')
@unless($booksReady)<div class="flash err">{{ icon('alert') }} <div>Vcloud-Kitbox Books is not connected (VCLOUD_BOOKS_URL / VCLOUD_BOOKS_TOKEN in .env). Billing runs will fail until it is.</div></div>@endunless
<form method="post" action="{{ route('billing.run') }}" class="card flush" onsubmit="return confirm('Create these invoices in Books now?')">@csrf
    <input type="hidden" name="date" value="{{ $asOf->toDateString() }}">
    <h2>{{ icon('calendar') }} Due by {{ $asOf->format('j F Y') }} <span class="sp"></span>
        @php $tot = []; foreach ($groups as $g) $tot[$g['currency']] = ($tot[$g['currency']] ?? 0) + $g['total']; @endphp
        <span class="small muted">{{ $groups->count() }} {{ \Illuminate\Support\Str::plural('invoice', $groups->count()) }} · {{ money_list($tot, 'nothing') }}</span></h2>
    @forelse($groups as $g)
        <div class="bill-group">
            <div class="bill-head">
                @if($canBill && !$g['problems'])<input type="checkbox" name="customers[]" value="{{ $g['customer']->id }}" checked aria-label="Bill {{ $g['customer']->name }}">@endif
                <a href="{{ route('customers.show', $g['customer']) }}"><b>{{ $g['customer']->name }}</b></a>
                @if($g['contract'])<span class="small muted">{{ $g['contract']->number }}</span>@endif
                @foreach($g['problems'] as $p)<span class="pill red">{{ $p }}</span>@endforeach
                @if(!$g['customer']->books_client_id && !$g['problems'])<span class="pill grey">Client will be created in Books</span>@endif
                @if($g['customer']->autopayCard())<span class="pill blue">Card on File</span>@endif
                <span class="sp"></span><b>{{ money($g['total'], $g['currency']) }}</b>
            </div>
            <table class="t lines">
                @foreach($g['lines'] as $l)
                    <tr><td class="wrap" style="white-space:pre-line">{{ $l['description'] }}</td><td class="r nowrap small">{{ rtrim(rtrim(number_format($l['quantity'], 2), '0'), '.') }} × {{ money($l['unit_cost'], $g['currency']) }}</td><td class="r nowrap">{{ money($l['amount'], $g['currency']) }}</td></tr>
                @endforeach
            </table>
        </div>
    @empty
        <p class="empty" style="padding:22px">Nothing is due by {{ $asOf->format('j F Y') }}.</p>
    @endforelse
    @if($canBill && $groups->count())
        <div class="actions" style="padding:14px 18px;border-top:1px solid var(--line)"><button class="btn p">{{ icon('send', 15) }} Create Ticked Invoices in Books Now</button>
            <span class="small muted">Issued: {{ \App\Support\Settings::bool('billing.auto_issue') ? 'yes' : 'no, as drafts' }} · Emailed by Books: {{ \App\Support\Settings::bool('billing.auto_email') ? 'yes' : 'no' }}</span></div>
    @endif
</form>

@if($later->count())
<div class="card flush">
    <h2>{{ icon('calendar') }} Coming in the Next 30 Days</h2>
    <table class="t">
        <thead><tr><th>Customer</th><th>Lines</th><th>First Period</th><th class="r">Total</th></tr></thead>
        @foreach($later as $g)
            <tr><td>{{ $g['customer']->name }}</td><td>{{ count($g['lines']) }}</td><td class="small">{{ !empty($g['period_start']) ? \Illuminate\Support\Carbon::parse($g['period_start'])->format('j M Y') : 'Charges' }}</td><td class="r nowrap">{{ money($g['total'], $g['currency']) }}</td></tr>
        @endforeach
    </table>
</div>
@endif
@if($lastRun)<p class="small muted">Last run: <a href="{{ route('billing.runs.show', $lastRun) }}">{{ $lastRun->created_at->format('j M Y H:i') }}</a> — {{ $lastRun->invoices_count }} invoice(s), {{ $lastRun->errors_count }} problem(s).</p>@endif
@endsection
