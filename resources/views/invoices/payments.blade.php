@extends('layouts.app', ['title' => 'Card Payments'])
@section('subtitle')Online payments and saved-card charges taken through Paystack. Books records each one from Paystack against the invoice.@endsection
@section('content')
<div class="card flush">
    <div class="tabs">@foreach(['' => 'All', 'success' => 'Successful', 'failed' => 'Declined', 'pending' => 'Pending', 'unconfirmed' => 'Not Yet in Books'] as $k => $v)
        <a href="{{ route('payments.index', array_filter(['status' => $k])) }}" class="{{ (string) request('status') === $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
    <table class="t">
        <thead><tr><th>When</th><th>Customer</th><th>Invoice</th><th>How</th><th>Card</th><th class="r">Amount</th><th>Result</th></tr></thead>
        @forelse($attempts as $a)
            <tr><td class="nowrap small">{{ $a->created_at->format('j M Y H:i') }}</td><td>{{ $a->customer->name }}</td>
                <td>@if($a->invoice)<a href="{{ route('invoices.show', $a->invoice) }}">{{ $a->invoice->number }}</a>@endif</td>
                <td class="small">{{ \App\Models\PaymentAttempt::KINDS[$a->kind] ?? $a->kind }}{{ $a->user ? ' · ' . $a->user->name : '' }}</td><td class="small">{{ $a->card?->label() }}</td>
                <td class="r nowrap">{{ money($a->amount, $a->currency) }}</td>
                <td>{{ status_badge($a->status) }}@if($a->status === 'success' && !$a->books_confirmed_at) <span class="pill amber">Not Yet in Books</span>@endif @if($a->message)<br><span class="small muted">{{ \Illuminate\Support\Str::limit($a->message, 60) }}</span>@endif</td></tr>
        @empty<tr><td colspan="7" class="empty">No card payments.</td></tr>@endforelse
    </table>
    {{ $attempts->links() }}
</div>
<p class="small muted">"Not Yet in Books": Paystack took the money but Books has not recorded it. Check that Paystack's webhook URL points at Books (Books → Settings → Payments), then use Update From Books on the invoice.</p>
@endsection
