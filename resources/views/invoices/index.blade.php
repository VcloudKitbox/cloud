@extends('layouts.app', ['title' => 'Invoices'])
@section('subtitle')Invoices held in Vcloud-Kitbox Books for customers linked here, kept in step by Books webhooks and an hourly check.@endsection
@section('top-actions')@if(auth()->user()->canDo('billing'))<form method="post" action="{{ route('invoices.sync') }}">@csrf<button class="btn">{{ icon('refresh', 15) }} Update From Books</button></form>@endif @endsection
@section('content')
<div class="card flush">
    <div class="tabs">@foreach(['' => 'All', 'open' => 'Open', 'overdue' => 'Overdue', 'paid' => 'Paid', 'draft' => 'Draft', 'cancelled' => 'Cancelled'] as $k => $v)
        <a href="{{ route('invoices.index', array_filter(['status' => $k, 'q' => request('q'), 'customer' => request('customer')])) }}" class="{{ (string) request('status') === $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
    <form class="filters"><input type="hidden" name="status" value="{{ request('status') }}"><label class="f">Search<input name="q" value="{{ request('q') }}" placeholder="Number or customer"></label>
        <label class="f">Raised<select name="source"><option value="">Anywhere</option><option value="billing" @selected(request('source') === 'billing')>By This Portal</option><option value="books" @selected(request('source') === 'books')>Directly in Books</option></select></label>
        <button class="btn">Filter</button><span class="sp"></span><span class="small muted">Open: {{ money_list($sum, 'nothing') }}</span></form>
    <table class="t">
        <thead><tr><th>Invoice</th><th>Customer</th><th>For</th><th>Due</th><th class="r">Total</th><th class="r">Balance</th><th>Status</th></tr></thead>
        @forelse($invoices as $i)
            <tr class="rowlink" data-href="{{ route('invoices.show', $i) }}">
                <td class="nowrap"><b style="font-weight:500">{{ $i->number }}</b><br><span class="small muted">{{ d($i->date) }}</span></td>
                <td>{{ $i->customer->name }}</td>
                <td class="small wrap">{{ \Illuminate\Support\Str::limit($i->summary(), 80) }}@if($i->source === 'books')<br><span class="muted">raised in Books</span>@endif</td>
                <td class="nowrap {{ $i->isOverdue() ? 'neg' : '' }}">{{ d($i->due_date) }}</td>
                <td class="r nowrap">{{ money($i->total, $i->currency) }}</td><td class="r nowrap">{{ (float) $i->balance > 0 ? money($i->balance, $i->currency) : '' }}</td>
                <td>{{ status_badge($i->displayStatus()) }}</td>
            </tr>
        @empty<tr><td colspan="7" class="empty">No invoices.</td></tr>@endforelse
    </table>
    {{ $invoices->links() }}
</div>
@endsection
