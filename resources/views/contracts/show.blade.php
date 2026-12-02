@php $u = auth()->user(); $can = $u->canDo('contracts'); $c = $contract; @endphp
@extends('layouts.app', ['title' => $c->number . ' · ' . $c->title])
@section('title-extra'){{ status_badge($c->status) }}@endsection
@section('crumb')<a href="{{ route('customers.show', $c->customer) }}">‹ {{ $c->customer->name }}</a>@endsection
@section('top-actions')
    @if($can)
        @if($c->status === 'draft')
            <form method="post" action="{{ route('contracts.status', $c) }}" onsubmit="return confirm('Activate {{ $c->number }}? Its services will be billed from their start dates.')">@csrf<input type="hidden" name="action" value="activate"><button class="btn p">{{ icon('play', 15) }} Activate</button></form>
        @endif
        @if($c->status === 'active')<a class="btn p" href="{{ route('subscriptions.create', $c) }}">{{ icon('plus', 15) }} Add Service</a>@endif
        <a class="btn" href="{{ route('contracts.edit', $c) }}">{{ icon('edit', 15) }} Edit</a>
        <details class="newmenu"><summary class="btn">More {{ icon('chevron', 14) }}</summary><div class="menu">
            @if($c->status === 'draft')<a href="{{ route('subscriptions.create', $c) }}">Add Service</a>@endif
            @if($u->canDo('billing'))<a href="{{ route('charges.create', ['customer' => $c->customer_id, 'contract' => $c->id]) }}">Add One-Off Charge</a>@endif
            @if($c->status === 'active')
                <form method="post" action="{{ route('contracts.status', $c) }}" onsubmit="return confirm('Suspend all services on this contract and stop billing them?')">@csrf<input type="hidden" name="action" value="suspend"><button>Suspend (Stop Billing)</button></form>
                <form method="post" action="{{ route('contracts.status', $c) }}" onsubmit="return confirm('Suspend all services but keep billing them?')">@csrf<input type="hidden" name="action" value="suspend"><input type="hidden" name="bill_while_suspended" value="1"><button>Suspend, Keep Billing</button></form>
            @endif
            @if($c->status === 'suspended')<form method="post" action="{{ route('contracts.status', $c) }}">@csrf<input type="hidden" name="action" value="resume"><button>Resume</button></form>@endif
            @if(in_array($c->status, ['active', 'suspended', 'expired']))
                <form method="post" action="{{ route('contracts.status', $c) }}" onsubmit="return confirm('Renew for {{ $c->renewal_term_months }} months from {{ $c->end_date ? $c->end_date->format('j M Y') : 'today' }}?')">@csrf<input type="hidden" name="action" value="renew"><button>Renew Now ({{ $c->renewal_term_months }} Months)</button></form>
            @endif
            @if(in_array($c->status, ['active', 'suspended']))
                <form method="post" action="{{ route('contracts.status', $c) }}" onsubmit="var d=prompt('Termination date — last day of service (YYYY-MM-DD):', '{{ today()->toDateString() }}'); if(!d) return false; this.date.value=d; this.reason.value=prompt('Reason (optional):') || '';">@csrf<input type="hidden" name="action" value="terminate"><input type="hidden" name="date"><input type="hidden" name="reason"><button class="d">Terminate…</button></form>
            @endif
            @if($c->status === 'draft')<form method="post" action="{{ route('contracts.destroy', $c) }}" onsubmit="return confirm('Delete this draft contract?')">@csrf @method('delete')<button class="d">Delete Draft</button></form>@endif
        </div></details>
    @endif
@endsection
@section('content')
@if($c->status === 'draft')<div class="flash warn">{{ icon('alert') }} <div>Draft: nothing is billed until the contract is activated. Add its services, upload the signed contract, then click Activate.</div></div>@endif

<div class="grid g3" style="align-items:start">
    <div class="card">
        <h2>{{ icon('calendar') }} Term</h2>
        <dl class="kv">
            <dt>Customer</dt><dd><a href="{{ route('customers.show', $c->customer) }}">{{ $c->customer->name }}</a></dd>
            <dt>Starts</dt><dd>{{ $c->start_date->format('j F Y') }}</dd>
            <dt>Ends</dt><dd>{{ $c->end_date ? $c->end_date->format('j F Y') : 'Rolling (no end date)' }}@if($c->end_date && $c->isLive()) <span class="small muted">· {{ $c->daysToEnd() >= 0 ? 'in ' . $c->daysToEnd() . ' days' : abs($c->daysToEnd()) . ' days ago' }}</span>@endif</dd>
            <dt>Renewal</dt><dd>{{ $c->auto_renew ? 'Automatic, ' . $c->renewal_term_months . ' months at a time' : 'Does not renew' }}</dd>
            <dt>Notice</dt><dd>{{ $c->notice_days }} days{{ $c->noticeDeadline() ? ' · by ' . $c->noticeDeadline()->format('j M Y') : '' }}</dd>
            @if($c->terminated_at)<dt>Terminated</dt><dd>{{ d($c->terminated_at) }}{{ $c->termination_reason ? ' · ' . $c->termination_reason : '' }}</dd>@endif
        </dl>
    </div>
    <div class="card">
        <h2>{{ icon('invoice') }} Billing</h2>
        <dl class="kv">
            <dt>Currency</dt><dd>{{ $c->currency }}</dd>
            <dt>Monthly Value</dt><dd><b>{{ money_list(\App\Models\Subscription::mrrBy($c->subscriptions->filter->isEarning())) }}</b></dd>
            <dt>Periods</dt><dd>{{ $c->period_anchor === 'calendar' ? 'Calendar months' : 'From each start date' }}{{ $c->prorate ? ', part periods by the day' : '' }}</dd>
            <dt>Payment Terms</dt><dd>{{ $c->payment_terms ?? $c->customer->payment_terms ?? 'Books default' }}{{ ($c->payment_terms ?? $c->customer->payment_terms) !== null ? ' days' : '' }}</dd>
            <dt>VAT</dt><dd>{{ $c->tax_rate !== null ? rtrim(rtrim($c->tax_rate, '0'), '.') . '%' : 'Per plan / none' }}</dd>
            @if($c->po_number)<dt>PO Number</dt><dd>{{ $c->po_number }}</dd>@endif
            <dt>Bank Details</dt><dd>{{ $c->bank_account_ids ? count($c->bank_account_ids) . ' selected account(s)' : 'Books default for ' . $c->currency }}</dd>
        </dl>
    </div>
    <div class="card">
        <h2>{{ icon('paperclip') }} Documents</h2>
        @forelse($c->documents as $doc)
            <div class="doc-row">
                <a href="{{ route('documents.show', $doc) }}" data-preview="{{ $doc->previewable() ? route('documents.show', $doc) : '' }}">{{ icon('paperclip', 14) }} {{ $doc->name }}</a>
                <span class="small muted">{{ number_format($doc->size / 1024) }} KB · {{ d($doc->created_at) }}{{ $doc->customer_visible ? ' · customer can see' : ' · staff only' }}</span>
                @if($can)<form method="post" action="{{ route('documents.destroy', $doc) }}" onsubmit="return confirm('Delete {{ addslashes($doc->name) }}?')">@csrf @method('delete')<button class="link d">{{ icon('trash', 13) }}</button></form>@endif
            </div>
        @empty<p class="muted small">No documents. Upload the signed contract, SLA or order form.</p>@endforelse
        @if($can)
        <form method="post" action="{{ route('documents.store', $c) }}" enctype="multipart/form-data" style="margin-top:10px" class="grid">@csrf
            <input type="file" name="files[]" multiple required accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx">
            <label class="small"><input type="checkbox" name="customer_visible" value="1" checked> Customer can see it in the customer area</label>
            <div><button class="btn s">{{ icon('upload', 14) }} Upload</button></div>
        </form>
        @endif
        @if($c->signed_at || $c->customer_signatory)<p class="small" style="margin-top:10px">Signed {{ $c->signed_at ? $c->signed_at->format('j M Y') : '' }}{{ $c->customer_signatory ? ' by ' . $c->customer_signatory : '' }}{{ $c->our_signatory ? ' and ' . $c->our_signatory . ' for Vcloud-Kitbox' : '' }}.</p>@endif
    </div>
</div>

<div class="card flush">
    <h2>{{ icon('satellite') }} Services <span class="sp"></span>@if($can && $c->status !== 'terminated' && $c->status !== 'expired')<a href="{{ route('subscriptions.create', $c) }}">{{ icon('plus', 14) }} Add Service</a>@endif</h2>
    @include('contracts._services-table', ['subs' => $c->subscriptions, 'currency' => $c->currency])
</div>

<div class="grid g2" style="align-items:start">
    <div class="card flush">
        <h2>{{ icon('invoice') }} Invoices</h2>
        <table class="t">
            @forelse($invoices as $i)
                <tr class="rowlink" data-href="{{ route('invoices.show', $i) }}"><td class="nowrap"><b style="font-weight:500">{{ $i->number }}</b></td><td class="nowrap">{{ d($i->date) }}</td>
                    <td class="small">{{ $i->period_start ? $i->period_start->format('j M') . ' – ' . $i->period_end?->format('j M Y') : '' }}</td>
                    <td class="r nowrap">{{ money($i->total, $i->currency) }}</td><td>{{ status_badge($i->displayStatus()) }}</td></tr>
            @empty<tr><td class="empty">No invoices from this contract yet.</td></tr>@endforelse
        </table>
        @if($c->charges->count())
        <h2 style="border-top:1px solid var(--line-2)">{{ icon('plus-circle') }} One-Off Charges</h2>
        <table class="t">@foreach($c->charges as $ch)<tr><td>{{ $ch->description }}</td><td class="nowrap">{{ d($ch->charge_date) }}</td><td class="r nowrap">{{ money($ch->amount(), $ch->currency) }}</td><td>{!! $ch->invoice_id ? '<span class="pill green">Invoiced</span>' : '<span class="pill amber">Next Invoice</span>' !!}</td></tr>@endforeach</table>
        @endif
    </div>
    <div class="card">
        <h2>{{ icon('activity') }} History</h2>
        @if($c->notes)<p class="small" style="white-space:pre-line;border-bottom:1px solid var(--line-2);padding-bottom:10px">{{ $c->notes }}</p>@endif
        <ul class="timeline">@foreach($activity as $a)<li><span class="small muted">{{ $a->created_at->format('j M Y H:i') }} · {{ $a->actor }}</span><br>{{ ucfirst($a->action) }}@if($a->details)<span class="small muted"> — {{ \Illuminate\Support\Str::limit($a->details, 140) }}</span>@endif</li>@endforeach
            <li><span class="small muted">{{ $c->created_at->format('j M Y H:i') }}</span><br>Created{{ $c->creator ? ' by ' . $c->creator->name : '' }}</li></ul>
    </div>
</div>
@endsection
