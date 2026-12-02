@php $u = auth()->user(); @endphp
@extends('layouts.app', ['title' => $customer->name])
@section('title-extra'){{ status_badge($customer->status, \App\Models\Customer::STATUSES[$customer->status] ?? null) }}@endsection
@section('crumb')<a href="{{ route('customers.index') }}">‹ Customers</a>@endsection
@section('top-actions')
    @if($u->canDo('billing'))<a class="btn" href="{{ route('charges.create', ['customer' => $customer->id]) }}">{{ icon('plus-circle', 16) }} One-Off Charge</a>@endif
    @if($u->canDo('customers'))<a class="btn" href="{{ route('customers.edit', $customer) }}">{{ icon('edit', 16) }} Edit</a>@endif
    @if($u->canDo('contracts'))<a class="btn p" href="{{ route('contracts.create', ['customer' => $customer->id]) }}">{{ icon('plus', 16) }} New Contract</a>@endif
@endsection
@section('content')
<div class="grid g3" style="align-items:start">
    <div class="card">
        <h2>{{ icon('user') }} Details</h2>
        @if($customer->address)<div style="white-space:pre-line;margin-bottom:8px">{{ $customer->address }}</div>@endif
        <dl class="kv">
            <dt>Code</dt><dd>{{ $customer->code ?: '—' }}</dd>
            <dt>Accounts Email</dt><dd>{{ $customer->email ?: '—' }}</dd>
            <dt>Phone</dt><dd>{{ $customer->phone ?: '—' }}</dd>
            <dt>Currency</dt><dd>{{ $customer->currency }}</dd>
            <dt>Payment Terms</dt><dd>{{ $customer->payment_terms !== null ? $customer->payment_terms . ' days' : 'Books default' }}</dd>
            <dt>Invoicing</dt><dd>{{ $customer->consolidate_billing ? 'One invoice for all contracts' : 'One invoice per contract' }}</dd>
            <dt>Monthly Value</dt><dd><b>{{ money_list($customer->mrr()) }}</b></dd>
            <dt>Owed</dt><dd><b class="{{ $balance ? 'neg' : '' }}">{{ money_list($balance, 'Nothing') }}</b></dd>
        </dl>
        @if($customer->notes)<p class="small muted" style="white-space:pre-line;margin-top:10px">{{ $customer->notes }}</p>@endif
    </div>

    <div class="card">
        <h2>{{ icon('link') }} Vcloud-Kitbox Books</h2>
        @if($customer->books_client_id)
            <p><span class="pill green">Linked</span> Client #{{ $customer->books_client_id }} in Books. Invoices for this customer are created there; all its Books invoices show here and in the customer area.</p>
            @if($u->canDo('customers'))<form method="post" action="{{ route('customers.books-link', $customer) }}" onsubmit="return confirm('Unlink from Books? Billing will stop until it is linked again.')">@csrf<input type="hidden" name="action" value="unlink"><button class="btn s">Unlink</button></form>@endif
        @else
            <p class="small">Not linked yet. Link to the existing client in Books (its client ID is in the Books address bar), or create the client there.</p>
            @if($u->canDo('customers'))
            <form method="post" action="{{ route('customers.books-link', $customer) }}" class="actions">@csrf
                <input name="books_client_id" type="number" placeholder="Books client ID" style="width:150px" required><button class="btn s p">Link</button></form>
            <form method="post" action="{{ route('customers.books-link', $customer) }}" style="margin-top:8px">@csrf<input type="hidden" name="action" value="create"><button class="btn s">{{ icon('plus', 14) }} Create Client in Books</button></form>
            @endif
        @endif
        <h3>Cards for Automatic Payment</h3>
        @forelse($customer->cards as $card)
            <div class="small">{{ $card->label() }} @if($card->autopay)<span class="pill green">Automatic Payments</span>@endif @if($card->expired())<span class="pill red">Expired</span>@elseif($card->expiresSoon())<span class="pill amber">Expires Soon</span>@endif</div>
        @empty<p class="small muted">No saved card. The customer adds one in the customer area (Payment Methods) or by ticking "save card" when paying online.</p>@endforelse
    </div>

    <div class="card">
        <h2>{{ icon('users') }} Customer Area Contacts</h2>
        @forelse($customer->contacts as $c)
            <div style="padding:8px 0;border-bottom:1px solid var(--line-2)">
                <b style="font-weight:500">{{ $c->name }}</b> @if($c->is_billing_contact)<span class="badge">Billing</span>@endif @unless($c->active)<span class="badge b-cancelled">Disabled</span>@endunless<br>
                <span class="small">{{ $c->email }} {{ $c->phone }}</span><br>
                <span class="small muted">@if($c->last_login_at)Last signed in {{ $c->last_login_at->diffForHumans() }}@elseif($c->invited_at)Invited {{ $c->invited_at->diffForHumans() }}, not signed in yet @else Not invited @endif</span>
                @if($u->canDo('customers'))
                <div class="actions small" style="margin-top:4px">
                    <form method="post" action="{{ route('contacts.invite', $c) }}" style="display:inline">@csrf<button class="link">{{ icon('send', 13) }} {{ $c->invited_at ? 'Send Invite Again' : 'Invite' }}</button></form>
                    <a href="#" onclick="document.getElementById('ct{{ $c->id }}').toggleAttribute('hidden');return false">{{ icon('edit', 13) }} Edit</a>
                </div>
                <form method="post" action="{{ route('contacts.update', $c) }}" id="ct{{ $c->id }}" class="grid g2" style="margin-top:8px" hidden>@csrf @method('put')
                    <input name="name" value="{{ $c->name }}" required><input type="email" name="email" value="{{ $c->email }}" required><input name="phone" value="{{ $c->phone }}" placeholder="Phone">
                    <label class="small"><input type="checkbox" name="is_billing_contact" value="1" @checked($c->is_billing_contact)> Billing Contact</label>
                    <label class="small"><input type="checkbox" name="active" value="1" @checked($c->active)> Can Sign In</label>
                    <div class="actions"><button class="btn s p">Save</button></div>
                </form>
                @endif
            </div>
        @empty<p class="muted small">No one from this customer can sign in yet.</p>@endforelse
        @if($u->canDo('customers'))
        <details style="margin-top:10px" @if($customer->contacts->isEmpty()) open @endif><summary class="btn s">{{ icon('plus', 14) }} Add Contact</summary>
            <form method="post" action="{{ route('customers.contacts.store', $customer) }}" class="grid g2" style="margin-top:8px">@csrf
                <input name="name" placeholder="Full name" required value="{{ old('name') }}"><input type="email" name="email" placeholder="Email" required value="{{ old('email') }}">
                <input name="phone" placeholder="Phone" value="{{ old('phone') }}">
                <label class="small"><input type="checkbox" name="is_billing_contact" value="1" checked> Billing Contact</label>
                <label class="small span2"><input type="checkbox" name="invite" value="1" checked> Email an invitation to the customer area now</label>
                <div class="actions"><button class="btn s p">Add Contact</button></div>
            </form>
        </details>
        @endif
    </div>
</div>

<div class="card flush">
    <h2>{{ icon('contract') }} Contracts</h2>
    <table class="t">
        <thead><tr><th>Contract</th><th>Term</th><th>Services</th><th>Status</th></tr></thead>
        @forelse($customer->contracts as $c)
            <tr class="rowlink" data-href="{{ route('contracts.show', $c) }}"><td><b style="font-weight:500">{{ $c->number }}</b> · {{ $c->title }}</td>
                <td class="nowrap">{{ d($c->start_date) }} – {{ $c->end_date ? d($c->end_date) : 'Rolling' }} @if($c->auto_renew && $c->end_date)<span class="small muted">· auto-renews</span>@endif</td>
                <td>{{ $c->live }}</td><td>{{ status_badge($c->status) }}</td></tr>
        @empty<tr><td colspan="4" class="empty">No contracts yet.</td></tr>@endforelse
    </table>
</div>

<div class="card flush">
    <h2>{{ icon('satellite') }} Services</h2>
    @include('contracts._services-table', ['subs' => $subs, 'showContract' => true, 'currency' => null])
</div>

<div class="grid g2" style="align-items:start">
<div class="card flush">
    <h2>{{ icon('invoice') }} Invoices in Books <span class="sp"></span><a href="{{ route('invoices.index', ['customer' => $customer->id]) }}">All</a></h2>
    <table class="t">
        @forelse($invoices as $i)
            <tr class="rowlink" data-href="{{ route('invoices.show', $i) }}"><td class="nowrap"><b style="font-weight:500">{{ $i->number }}</b></td><td class="nowrap">{{ d($i->date) }}</td>
                <td class="r nowrap">{{ money($i->total, $i->currency) }}</td><td class="r nowrap">{{ (float) $i->balance > 0 ? money($i->balance, $i->currency) : '' }}</td><td>{{ status_badge($i->displayStatus()) }}</td></tr>
        @empty<tr><td class="empty">No invoices yet.</td></tr>@endforelse
    </table>
</div>
<div class="card flush">
    <h2>{{ icon('plus-circle') }} One-Off Charges</h2>
    <table class="t">
        @forelse($customer->charges as $ch)
            <tr><td>{{ $ch->description }}<br><span class="small muted">{{ d($ch->charge_date) }}{{ $ch->contract ? ' · ' . $ch->contract->number : '' }}</span></td>
                <td class="r nowrap">{{ money($ch->amount(), $ch->currency) }}</td>
                <td>@if($ch->invoice_id)<span class="pill green">Invoiced</span>@else<span class="pill amber">Next Invoice</span>@endif</td>
                <td>@if(!$ch->invoice_id && $u->canDo('billing'))<form method="post" action="{{ route('charges.destroy', $ch) }}" onsubmit="return confirm('Remove this charge?')">@csrf @method('delete')<button class="link d">Remove</button></form>@endif</td></tr>
        @empty<tr><td class="empty">No one-off charges.</td></tr>@endforelse
    </table>
</div>
</div>

@if($customer->requests->count())
<div class="card flush">
    <h2>{{ icon('inbox') }} Recent Requests <span class="sp"></span><a href="{{ route('requests.index') }}">All Requests</a></h2>
    <table class="t">@foreach($customer->requests as $rq)<tr><td class="nowrap">{{ d($rq->created_at) }}</td><td>{{ \App\Models\ServiceRequest::TYPES[$rq->type] ?? $rq->type }}</td><td class="wrap">{{ \Illuminate\Support\Str::limit($rq->details, 120) }}</td><td>{{ status_badge($rq->status) }}</td></tr>@endforeach</table>
</div>
@endif
@endsection
