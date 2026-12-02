@extends('customer.layout', ['title' => 'Invoices'])
@php $pill = fn ($i) => match ($i->displayStatus()) { 'paid' => 'green', 'overdue' => 'red', 'partial' => 'amber', default => '' }; @endphp
@section('content')
<h1 class="gp-h1">Invoices</h1>
<section class="gp-card">
    <h2><span class="sp"></span><nav class="gp-seg" aria-label="Filter"><a href="?" class="{{ !request('status') ? 'on' : '' }}">All</a><a href="?status=open" class="{{ request('status') === 'open' ? 'on' : '' }}">Unpaid</a><a href="?status=paid" class="{{ request('status') === 'paid' ? 'on' : '' }}">Paid</a></nav></h2>
    <div class="gp-tw"><table class="gp-table" style="min-width:600px"><thead><tr><th>Invoice</th><th>Date</th><th>Due</th><th>Status</th><th class="r">Total</th><th class="r">Balance</th><th></th></tr></thead><tbody>
    @forelse($invoices as $i)
        <tr data-href="{{ route('customer.invoices.show', $i) }}"><td><b>{{ $i->number }}</b><div class="gp-fine" style="margin:0">{{ \Illuminate\Support\Str::limit($i->summary(), 60) }}</div></td>
            <td style="white-space:nowrap">{{ d($i->date) }}</td><td style="white-space:nowrap">{{ d($i->due_date) }}</td>
            <td><span class="gp-pill {{ $pill($i) }}">{{ ucwords($i->displayStatus()) }}</span></td>
            <td class="r">{{ money($i->total, $i->currency) }}</td><td class="r"><b>{{ money($i->balance, $i->currency) }}</b></td>
            <td class="r"><a class="gp-btn s" href="{{ route('customer.invoices.pdf', [$i, 'download' => 1]) }}">{{ icon('download', 14) }} PDF</a></td></tr>
    @empty<tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--gp-muted)">No invoices.</td></tr>@endforelse
    </tbody></table></div>
    {{ $invoices->links() }}
</section>
@endsection
