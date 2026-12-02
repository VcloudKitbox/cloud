@extends('layouts.app', ['title' => 'Billing Run #' . $run->id])
@section('crumb')<a href="{{ route('billing.runs') }}">‹ Billing Runs</a>@endsection
@section('subtitle')Billing date {{ $run->run_date->format('j F Y') }} · started {{ $run->created_at->format('j M Y H:i') }} by {{ $run->trigger === 'schedule' ? 'the daily schedule' : ($run->user?->name ?? 'staff') }}@endsection
@section('content')
<div class="card flush">
    <table class="t">
        <thead><tr><th>Customer</th><th>Invoice</th><th class="r">Amount</th><th>Result</th><th>Detail</th></tr></thead>
        @forelse($run->items as $i)
            <tr><td>@if($i->customer)<a href="{{ route('customers.show', $i->customer) }}">{{ $i->customer->name }}</a>@endif</td>
                <td>@if($i->invoice)<a href="{{ route('invoices.show', $i->invoice) }}">{{ $i->invoice->number }}</a>@else — @endif</td>
                <td class="r nowrap">{{ money($i->amount, $i->currency) }}</td><td>{{ status_badge($i->status, ['pushed' => 'Created', 'failed' => 'Failed', 'skipped' => 'Skipped'][$i->status] ?? null) }}</td>
                <td class="wrap small">{{ $i->message }}</td></tr>
        @empty<tr><td colspan="5" class="empty">Nothing was due.</td></tr>@endforelse
    </table>
</div>
@if($run->errors_count)<p class="small muted">Failed and skipped items are not marked as billed: fix the problem (e.g. link the customer to Books) and they are picked up by the next run, or run billing again from Upcoming Billing.</p>@endif
@endsection
