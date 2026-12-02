@extends('layouts.app', ['title' => 'New One-Off Charge'])
@section('content')
@unless($customer)
<form class="card" method="get"><h2>Customer</h2><div class="actions"><select name="customer" required onchange="this.form.submit()"><option value="">Choose a customer…</option>@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select><button class="btn">Next</button></div></form>
@else
<form method="post" action="{{ route('charges.store') }}" class="card">@csrf
    <input type="hidden" name="customer_id" value="{{ $customer->id }}">
    <h2>{{ $customer->name }} <span class="sp"></span><a href="{{ route('charges.create') }}">Change</a></h2>
    <div class="grid g4">
        <label class="f">Contract<select name="contract_id"><option value="">None</option>@foreach($customer->contracts as $c)<option value="{{ $c->id }}" @selected(old('contract_id', $contractId) == $c->id)>{{ $c->number }} · {{ $c->title }}</option>@endforeach</select></label>
        <label class="f">For Service <span class="muted">(optional)</span><select name="subscription_id"><option value="">—</option>@foreach($subs as $s)<option value="{{ $s->id }}" @selected(old('subscription_id') == $s->id)>{{ $s->invoiceName() }}{{ $s->identifier ? ' · ' . $s->identifier : '' }}</option>@endforeach</select></label>
        <label class="f">Charge Date<input type="date" name="charge_date" value="{{ old('charge_date', today()->toDateString()) }}" required><span class="hint">Invoiced on or after this date.</span></label>
        <label class="f">Currency<select name="currency">@foreach(\App\Support\Settings::currencies() as $c)<option @selected(old('currency', $customer->currency) === $c)>{{ $c }}</option>@endforeach</select></label>
        <label class="f span2">Description (on the Invoice)<textarea name="description" rows="2" required placeholder="e.g. 50GB DATA TOP-UP - MV FINISHER&#10;NOVEMBER 2026">{{ old('description') }}</textarea></label>
        <label class="f">Unit Price<input type="number" step="0.01" name="unit_price" value="{{ old('unit_price') }}" required></label>
        <label class="f">Quantity<input type="number" step="0.01" min="0.01" name="quantity" value="{{ old('quantity', 1) }}" required></label>
        <label class="f">Books Product Code<input name="product_code" value="{{ old('product_code') }}"></label>
        <label class="f">VAT %<input type="number" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate') }}" placeholder="None"></label>
    </div>
    <div class="actions" style="margin-top:16px"><button class="btn p" name="then" value="next">Add to Next Invoice</button>
        <button class="btn" name="then" value="bill" onclick="return confirm('Add the charge and create its invoice in Books now (with anything else due today for this customer)?')">Add and Invoice Now</button>
        <a class="btn" href="{{ route('customers.show', $customer) }}">Cancel</a></div>
</form>
@endunless
@endsection
