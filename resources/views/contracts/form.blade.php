@extends('layouts.app', ['title' => $contract->exists ? 'Edit ' . $contract->number : 'New Contract'])
@section('content')
<form method="post" action="{{ $contract->exists ? route('contracts.update', $contract) : route('contracts.store') }}" class="card">
    @csrf @if($contract->exists) @method('put') @endif
    <h2>{{ icon('contract') }} Contract</h2>
    <div class="grid g4">
        <label class="f span2">Customer<select name="customer_id" required>@unless($contract->customer_id)<option value="">Choose…</option>@endunless
            @foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id', $contract->customer_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></label>
        <label class="f span2">Title<input name="title" value="{{ old('title', $contract->title) }}" required placeholder="e.g. Starlink Maritime Data — 4 Vessels"></label>
        <label class="f">Start Date<input type="date" name="start_date" value="{{ old('start_date', $contract->start_date?->toDateString()) }}" required></label>
        <label class="f">Term (Months)<input type="number" name="term_months" min="1" max="120" value="{{ old('term_months', $contract->term_months) }}"><span class="hint">Sets the end date if left empty.</span></label>
        <label class="f">End Date<input type="date" name="end_date" value="{{ old('end_date', $contract->end_date?->toDateString()) }}"><span class="hint">Empty with no term = rolling.</span></label>
        <label class="f">Currency<select name="currency">@foreach(\App\Support\Settings::currencies() as $c)<option @selected(old('currency', $contract->currency) === $c)>{{ $c }}</option>@endforeach</select></label>
        <label class="f check"><input type="checkbox" name="auto_renew" value="1" @checked(old('auto_renew', $contract->auto_renew))> Renews Automatically</label>
        <label class="f">Renewal Term (Months)<input type="number" name="renewal_term_months" min="1" max="60" value="{{ old('renewal_term_months', $contract->renewal_term_months) }}" required></label>
        <label class="f">Notice Period (Days)<input type="number" name="notice_days" min="0" max="365" value="{{ old('notice_days', $contract->notice_days) }}" required></label>
        <label class="f">PO Number<input name="po_number" value="{{ old('po_number', $contract->po_number) }}"></label>
    </div>
    <h3>Billing</h3>
    <div class="grid g4">
        <label class="f">Billing Periods<select name="period_anchor"><option value="calendar" @selected(old('period_anchor', $contract->period_anchor) === 'calendar')>Calendar Months (from the 1st)</option><option value="anniversary" @selected(old('period_anchor', $contract->period_anchor) === 'anniversary')>From Each Service's Start Date</option></select></label>
        <label class="f check"><input type="checkbox" name="prorate" value="1" @checked(old('prorate', $contract->prorate))> Charge Part Periods by the Day</label>
        <label class="f">Payment Terms (Days)<input type="number" name="payment_terms" min="0" max="365" value="{{ old('payment_terms', $contract->payment_terms) }}" placeholder="Customer / Books default"></label>
        <label class="f">VAT % on Services<input type="number" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate', $contract->tax_rate) }}" placeholder="None / plan rate"></label>
        <label class="f span2">Bank Details Printed on Invoices
            @if($banks)<select name="bank_account_ids[]" multiple size="{{ min(5, count($banks)) }}">@foreach($banks as $b)<option value="{{ $b['id'] }}" @selected(in_array($b['id'], old('bank_account_ids', $contract->bank_account_ids ?? [])))>{{ $b['name'] }} · {{ $b['currency'] }}{{ !empty($b['account_number']) ? ' · ' . $b['account_number'] : '' }}</option>@endforeach</select>
            <span class="hint">None selected: the currency's default bank in Books.</span>
            @else<span class="hint">Books' default bank for the currency (connect Books to choose).</span>@endif</label>
        <label class="f span2">Notes on Every Invoice<textarea name="invoice_notes" rows="3" placeholder="Printed in the invoice's notes (e.g. service reference)">{{ old('invoice_notes', $contract->invoice_notes) }}</textarea></label>
    </div>
    <h3>Signature</h3>
    <div class="grid g4">
        <label class="f">Date Signed<input type="date" name="signed_at" value="{{ old('signed_at', $contract->signed_at?->toDateString()) }}"></label>
        <label class="f">Signed for the Customer By<input name="customer_signatory" value="{{ old('customer_signatory', $contract->customer_signatory) }}"></label>
        <label class="f">Signed for Vcloud-Kitbox By<input name="our_signatory" value="{{ old('our_signatory', $contract->our_signatory) }}"></label>
        <div></div>
        <label class="f span4">Internal Notes / Key Terms<textarea name="notes" rows="4">{{ old('notes', $contract->notes) }}</textarea></label>
    </div>
    <div class="actions" style="margin-top:16px"><button class="btn p">{{ $contract->exists ? 'Save' : 'Create Draft Contract' }}</button><a class="btn" href="{{ $contract->exists ? route('contracts.show', $contract) : route('contracts.index') }}">Cancel</a></div>
</form>
@endsection
