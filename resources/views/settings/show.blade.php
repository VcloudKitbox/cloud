@extends('layouts.app', ['title' => 'Settings'])
@section('content')
<div class="tabs">@foreach($tabs as $k => $v)<a href="{{ route('settings.show', $k) }}" class="{{ $tab === $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
@php $f = fn ($k) => str_replace('.', '_', $k); $on = fn ($k) => \App\Support\Settings::bool($k); @endphp

@if($tab === 'billing')
<form method="post" action="{{ route('settings.update', 'billing') }}" class="card">@csrf
    <h2>{{ icon('repeat') }} Recurring Billing</h2>
    <div class="grid g4">
        <label class="f">Daily Billing Run At<input type="time" name="billing_run_time" value="{{ setting('billing.run_time') }}"><span class="hint">Lagos time. Changes apply from the next minute.</span></label>
        <label class="f">Invoice Advance Periods Early By (Days)<input type="number" min="0" max="31" name="billing_lead_days" value="{{ setting('billing.lead_days') }}"><span class="hint">0 = on the first day of the period.</span></label>
    </div>
    <div class="grid" style="margin-top:12px">
        <label class="f check"><input type="checkbox" name="billing_auto_issue" value="1" @checked($on('billing.auto_issue'))> Issue invoices in Books straight away (posts them to the ledger). Off: they wait in Books as drafts for review.</label>
        <label class="f check"><input type="checkbox" name="billing_auto_email" value="1" @checked($on('billing.auto_email'))> Ask Books to email each new invoice to the client's contacts</label>
        <label class="f check"><input type="checkbox" name="billing_create_clients" value="1" @checked($on('billing.create_clients'))> Create the client in Books when a customer is not linked yet (off: skip and report)</label>
        <label class="f check"><input type="checkbox" name="billing_show_identifier" value="1" @checked($on('billing.show_identifier'))> Print the kit ID / SIM / serial under each service line</label>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn p">Save</button></div>
</form>
@elseif($tab === 'payments')
<form method="post" action="{{ route('settings.update', 'payments') }}" class="card">@csrf
    <h2>{{ icon('payment') }} Card Payments (Paystack)</h2>
    @unless($paystack)<div class="flash warn">{{ icon('alert') }} <div>PAYSTACK_SECRET_KEY is not set in .env: online payment and saved cards are unavailable.</div></div>@endunless
    <div class="grid g4">
        <label class="f check span4"><input type="checkbox" name="autopay_enabled" value="1" @checked($on('autopay.enabled'))> Charge saved cards automatically for open invoices</label>
        <label class="f">Charge On<select name="autopay_timing"><option value="due" @selected(setting('autopay.timing') === 'due')>The Due Date</option><option value="issue" @selected(setting('autopay.timing') === 'issue')>The Invoice Date</option></select></label>
        <label class="f">Tries per Invoice<input type="number" min="1" max="10" name="autopay_max_attempts" value="{{ setting('autopay.max_attempts') }}"></label>
        <label class="f">Days Between Tries<input type="number" min="1" max="14" name="autopay_retry_days" value="{{ setting('autopay.retry_days') }}"></label>
        <label class="f">Card Check Charge (₦)<input type="number" min="50" name="paystack_card_setup_amount" value="{{ setting('paystack.card_setup_amount') }}"><span class="hint">Refunded at once.</span></label>
        <label class="f span2">Currencies Paystack Accepts<input name="paystack_currencies" value="{{ setting('paystack.currencies') }}"><span class="hint">e.g. NGN,USD — USD needs a Paystack account enabled for USD.</span></label>
    </div>
    <p class="small muted" style="margin-top:12px">Payments are recorded in Books by Books' own Paystack webhook (the same Paystack account): every charge carries the Books invoice ID. Paystack's webhook URL must point to Books (https://books.kitbox.cloud/paystack/webhook).</p>
    <div class="actions" style="margin-top:14px"><button class="btn p">Save</button></div>
</form>
@elseif($tab === 'books')
<div class="card">
    <h2>{{ icon('link') }} Connection</h2>
    @if($configured)
        <p>Connected to <b>{{ config('services.books.url') }}</b>.@if($me) <span class="pill green">Working</span> {{ $me['banks'] }} bank account(s) found.@endif</p>
        <form method="post" action="{{ route('settings.books-test') }}">@csrf<button class="btn">{{ icon('zap', 15) }} Test Connection</button></form>
    @else
        <div class="flash err">{{ icon('alert') }} <div>Not connected. In Books: Settings → API &amp; Webhooks → create a Full Access token named "Contracts Portal". Put it in this server's .env as VCLOUD_BOOKS_TOKEN (and VCLOUD_BOOKS_URL), then run <code>php artisan config:cache</code>.</div></div>
    @endif
    <h3>Webhook (Books → This Portal)</h3>
    <p class="small">In Books: Settings → API &amp; Webhooks → add a webhook with URL <code>{{ $webhookUrl }}</code> and events <code>invoice.*,payment.*</code>. Copy the secret into .env as VCLOUD_BOOKS_WEBHOOK_SECRET{{ config('services.books.webhook_secret') ? '' : ' (not set yet)' }}. Then click Send Test in Books.</p>
    <p class="small muted">Last full update from Books: {{ $lastSync ? \Illuminate\Support\Carbon::parse($lastSync)->diffForHumans() : 'never' }} (runs hourly).</p>
</div>
<form method="post" action="{{ route('settings.import-clients') }}" class="card">@csrf
    <h2>{{ icon('users') }} Link Customers to Books Clients</h2>
    <p class="small">{{ $unlinked->count() }} customer(s) are not linked: {{ $unlinked->take(8)->pluck('name')->join(', ') }}{{ $unlinked->count() > 8 ? '…' : '' }}</p>
    <label class="f check"><input type="checkbox" name="create_customers" value="1"> Also add every Books client that has no customer here yet (to start the portal from Books' client list)</label>
    <div class="actions" style="margin-top:10px"><button class="btn p">Match by Name and Bring In Invoices</button></div>
</form>
@elseif($tab === 'store')
<div class="card">
    <h2>{{ icon('globe') }} ResellerClub Connection</h2>
    @if($rc['configured'])
        <p>Reseller <b>{{ config('services.resellerclub.reseller_id') }}</b> on the {!! $rc['test'] ? '<span class="pill amber">Demo API</span> (test.httpapi.com — nothing real is ordered)' : '<span class="pill green">Live API</span>' !!}.</p>
        <form method="post" action="{{ route('settings.store-test') }}">@csrf<button class="btn">{{ icon('zap', 15) }} Test Connection &amp; Refresh Prices</button></form>
        @if($rc['report'])
            <table class="t" style="margin-top:12px"><thead><tr><th>Product</th><th>On Sale</th><th>RC Product Key</th><th class="r">Plans Found</th></tr></thead>
            @foreach($rc['report']['products'] as $code => $p)<tr><td>{{ $p['label'] }}</td><td>{{ $p['enabled'] ? 'Yes' : 'No' }}</td>
                <td>{!! $p['key'] ? e($p['key']) : '<span class="neg">not in your RC account (tried ' . e(implode(', ', $p['candidates'])) . ')</span>' !!}</td><td class="r">{{ $p['plans'] }}</td></tr>@endforeach</table>
            <p class="small muted">{{ $rc['report']['domain_keys'] }} domain extensions priced. Other product keys in the account: {{ implode(', ', $rc['report']['all_keys']) }}</p>
        @endif
    @else
        <div class="flash err">{{ icon('alert') }} <div>Not connected. In ResellerClub: Settings → API → View API Key, and whitelist this server's public IP on the same page. Put RESELLERCLUB_RESELLER_ID and RESELLERCLUB_API_KEY in this server's .env (RESELLERCLUB_TEST=true to try the demo API first), then run <code>php artisan config:cache</code>.</div></div>
    @endif
    <p class="small muted" style="margin-top:10px">Orders are placed with your RC account's funds as soon as the customer's card payment is confirmed. Keep the RC balance topped up; if funds run out, the order shows under Store Orders → Needs Attention and staff are emailed.</p>
</div>
<form method="post" action="{{ route('settings.update', 'store') }}" class="card">@csrf
    <h2>{{ icon('cart') }} Hosting Store</h2>
    <div class="grid g4">
        <label class="f check span4"><input type="checkbox" name="store_enabled" value="1" @checked($on('store.enabled'))> Open the public store at <a href="{{ url('/store') }}" target="_blank" rel="noopener">{{ url('/store') }}</a></label>
        <label class="f">Selling Currency<input name="store_currency" value="{{ setting('store.currency') }}" maxlength="3"><span class="hint">Must be the selling currency of your RC account, and one Paystack accepts.</span></label>
        <label class="f">Order Number Prefix<input name="store_order_prefix" value="{{ setting('store.order_prefix') }}"></label>
        <label class="f">Renewal Reminder (Days Before)<input type="number" min="1" max="90" name="store_reminder_days" value="{{ setting('store.reminder_days') }}"></label>
        <div class="f span4"><span>Products On Sale</span><div style="display:flex;gap:14px;flex-wrap:wrap;margin-top:4px">
            @php $onSale = explode(',', (string) setting('store.products')); @endphp
            @foreach(config('store.products') as $code => $p)<label class="check"><input type="checkbox" name="store_products[]" value="{{ $code }}" @checked(in_array($code, $onSale))> {{ $p['label'] }}</label>@endforeach
        </div></div>
        <label class="f span2">Domain Extensions in Search<input name="store_tlds" value="{{ setting('store.tlds') }}"><span class="hint">Comma-separated, most popular first, e.g. com,com.ng,ng,net,org</span></label>
        <label class="f span2">Default Nameservers for New Domains<input name="store_default_ns" value="{{ setting('store.default_ns') }}" placeholder="ns1.example.com, ns2.example.com"><span class="hint">From RC: Settings → Default Name Servers (or your hosting nameservers). Required to register domains.</span></label>
        <label class="f check span4"><input type="checkbox" name="store_privacy" value="1" @checked($on('store.privacy'))> Switch on privacy protection for new domains where the registry allows it</label>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn p">Save</button></div>
</form>
@elseif($tab === 'contracts')
<form method="post" action="{{ route('settings.update', 'contracts') }}" class="card">@csrf
    <h2>{{ icon('contract') }} Contracts</h2>
    <div class="grid g4">
        <label class="f">Contract Number Prefix<input name="contracts_prefix" value="{{ setting('contracts.prefix') }}"></label>
        <label class="f">Renewal Reminder (Days Before End)<input type="number" min="0" max="365" name="contracts_reminder_days" value="{{ setting('contracts.reminder_days') }}"></label>
        <label class="f span2">Currencies<input name="currencies" value="{{ setting('currencies') }}"><span class="hint">Comma-separated, e.g. USD,NGN</span></label>
        <label class="f check span4"><input type="checkbox" name="contracts_notify_customer" value="1" @checked($on('contracts.notify_customer'))> Also email the customer's billing contact before their contract renews or ends</label>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn p">Save</button></div>
</form>
@else
<form method="post" action="{{ route('settings.update', 'company') }}" class="card">@csrf
    <h2>{{ icon('user') }} Company</h2>
    <div class="grid g4">
        <label class="f span2">Name<input name="company_name" value="{{ setting('company.name') }}"></label>
        <label class="f">RC Number<input name="company_rc" value="{{ setting('company.rc') }}"></label>
        <label class="f">Phone<input name="company_phone" value="{{ setting('company.phone') }}"></label>
        <label class="f span2">Notices Email<input type="email" name="company_email" value="{{ setting('company.email') }}"><span class="hint">Also receives staff alerts (failed billing, declined cards, new requests).</span></label>
        <label class="f span2">Address<textarea name="company_address" rows="3">{{ setting('company.address') }}</textarea></label>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn p">Save</button></div>
</form>
@endif
@endsection
