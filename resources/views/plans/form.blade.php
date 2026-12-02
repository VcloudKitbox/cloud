@extends('layouts.app', ['title' => $plan->exists ? 'Edit ' . $plan->name : 'New Plan'])
@section('crumb')<a href="{{ route('plans.index') }}">‹ Plans & Prices</a>@endsection
@section('content')
<form method="post" action="{{ $plan->exists ? route('plans.update', $plan) : route('plans.store') }}" class="card">
    @csrf @if($plan->exists) @method('put') @endif
    <div class="grid g4">
        <label class="f">Service<select name="service_type">@foreach(\App\Support\ServiceTypes::options() as $k => $v)<option value="{{ $k }}" @selected(old('service_type', $plan->service_type) === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f span2">Plan Name (on Invoices)<input name="name" value="{{ old('name', $plan->name) }}" required placeholder="e.g. 50GB GLOBAL PRIORITY"></label>
        <label class="f">Books Product Code<input name="code" value="{{ old('code', $plan->code) }}" placeholder="e.g. STL-GP50"><span class="hint">Links to the product (income account, VAT) in Books.</span></label>
        <label class="f">Currency<select name="currency">@foreach(\App\Support\Settings::currencies() as $c)<option @selected(old('currency', $plan->currency) === $c)>{{ $c }}</option>@endforeach</select></label>
        <label class="f">Price<input type="number" step="0.01" min="0" name="price" value="{{ old('price', $plan->price) }}" required></label>
        <label class="f">Billing Cycle<select name="billing_cycle">@foreach(\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}" @selected(old('billing_cycle', $plan->billing_cycle) === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f">VAT %<input type="number" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate', $plan->tax_rate) }}" placeholder="Books product / none"></label>
        <label class="f">Allowance / Speed<input name="allowance" value="{{ old('allowance', $plan->allowance) }}" placeholder="e.g. 50 GB, 2/1 Mbps CIR"></label>
        <label class="f span3">Description<textarea name="description" rows="2">{{ old('description', $plan->description) }}</textarea></label>
        <label class="f check"><input type="checkbox" name="active" value="1" @checked(old('active', $plan->active))> Available for New Services</label>
        @if($plan->exists)<label class="f check span3"><input type="checkbox" name="reprice" value="1"> Also move services on this plan at the old price ({{ money($plan->price, $plan->currency) }}) to the new price, from their next period</label>@endif
    </div>
    <div class="actions" style="margin-top:16px"><button class="btn p">Save</button><a class="btn" href="{{ route('plans.index') }}">Cancel</a>
        @if($plan->exists)<span class="sp" style="flex:1"></span>@endif</div>
</form>
@if($plan->exists)<form method="post" action="{{ route('plans.destroy', $plan) }}" onsubmit="return confirm('Delete (or retire, if in use) this plan?')">@csrf @method('delete')<button class="btn d s">Delete Plan</button></form>@endif
@endsection
