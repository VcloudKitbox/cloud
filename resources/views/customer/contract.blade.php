@extends('customer.layout', ['title' => $contract->number])
@section('content')
<p class="gp-fine"><a href="{{ route('customer.contracts') }}">‹ Contracts</a></p>
<h1 class="gp-h1">{{ $contract->title }} <span class="gp-pill {{ $contract->status === 'active' ? 'green' : 'amber' }}">{{ \App\Models\Contract::STATUSES[$contract->status] }}</span></h1>
<section class="gp-card">
    <h2>Services</h2>
    <div class="gp-tw"><table class="gp-table"><thead><tr><th>Service</th><th>Reference</th><th class="r">Price</th><th>Billing</th><th>Status</th></tr></thead><tbody>
    @foreach($contract->subscriptions as $s)
        <tr><td><b>{{ $s->label ?: $s->typeLabel() }}</b><div class="gp-fine" style="margin:0">{{ $s->typeLabel() }} · {{ $s->description ?: $s->plan?->name }}</div></td><td>{{ $s->identifier ?: '—' }}</td>
            <td class="r" style="white-space:nowrap">{{ money($s->amount(), $contract->currency) }}</td><td>{{ \App\Models\Subscription::CYCLES[$s->billing_cycle] }}, {{ $s->billing_timing === 'arrears' ? 'in arrears' : 'in advance' }}</td>
            <td><span class="gp-pill {{ $s->status === 'active' ? 'green' : 'amber' }}">{{ \App\Models\Subscription::STATUSES[$s->status] }}</span></td></tr>
    @endforeach
    </tbody></table></div>
</section>
@if($contract->documents->count())
<section class="gp-card"><h2>Documents</h2>
    @foreach($contract->documents as $doc)<p><a href="{{ route('customer.documents.show', $doc) }}" target="_blank" rel="noopener">{{ icon('paperclip', 15) }} {{ $doc->name }}</a> <span class="gp-fine">{{ d($doc->created_at) }}</span></p>@endforeach
</section>
@endif
@endsection
@section('aside')
<section class="gp-block"><h2>Contract {{ $contract->number }}</h2><dl>
    <div><dt>Starts</dt><dd>{{ $contract->start_date->format('j F Y') }}</dd></div>
    <div><dt>Ends</dt><dd>{{ $contract->end_date ? $contract->end_date->format('j F Y') : 'Rolling' }}</dd></div>
    <div><dt>Renewal</dt><dd>{{ $contract->auto_renew ? 'Automatic, ' . $contract->renewal_term_months . ' months' : 'Does not renew' }}</dd></div>
    <div><dt>Notice Period</dt><dd>{{ $contract->notice_days }} days{{ $contract->noticeDeadline() ? ' (by ' . $contract->noticeDeadline()->format('j M Y') . ')' : '' }}</dd></div>
    <div><dt>Currency</dt><dd>{{ $contract->currency }}</dd></div>
    @if($contract->po_number)<div><dt>Your PO</dt><dd>{{ $contract->po_number }}</dd></div>@endif
</dl></section>
@endsection
