@extends('layouts.app', ['title' => $customer->exists ? 'Edit ' . $customer->name : 'New Customer'])
@section('content')
<form method="post" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}" class="card">
    @csrf @if($customer->exists) @method('put') @endif
    <div class="grid g4">
        <label class="f span2">Customer Name<input name="name" value="{{ old('name', $customer->name) }}" required placeholder="e.g. METRO VOLTS LIMITED"></label>
        <label class="f">Short Code<input name="code" value="{{ old('code', $customer->code) }}" maxlength="20" placeholder="e.g. METROV"></label>
        <label class="f">Status<select name="status">@foreach(\App\Models\Customer::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $customer->status) === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f">Accounts Email<input type="email" name="email" value="{{ old('email', $customer->email) }}"><span class="hint">Where billing notices go.</span></label>
        <label class="f">Phone<input name="phone" value="{{ old('phone', $customer->phone) }}"></label>
        <label class="f">Main Currency<select name="currency">@foreach(\App\Support\Settings::currencies() as $c)<option @selected(old('currency', $customer->currency) === $c)>{{ $c }}</option>@endforeach</select></label>
        <label class="f">Payment Terms (Days)<input type="number" name="payment_terms" min="0" max="365" value="{{ old('payment_terms', $customer->payment_terms) }}" placeholder="Books default"></label>
        <label class="f span2">Address<textarea name="address" rows="3">{{ old('address', $customer->address) }}</textarea></label>
        <label class="f span2">Internal Notes<textarea name="notes" rows="3">{{ old('notes', $customer->notes) }}</textarea></label>
        <label class="f check span3"><input type="checkbox" name="consolidate_billing" value="1" @checked(old('consolidate_billing', $customer->consolidate_billing))> One Invoice per Billing Date for All Contracts <span class="hint">(off: a separate invoice for each contract)</span></label>
    </div>
    <div class="actions" style="margin-top:16px"><button class="btn p">Save</button><a class="btn" href="{{ $customer->exists ? route('customers.show', $customer) : route('customers.index') }}">Cancel</a></div>
</form>
@endsection
