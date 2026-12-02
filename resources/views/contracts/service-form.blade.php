@php
    $types = \App\Support\ServiceTypes::TYPES;
    $type = old('service_type', $sub->service_type);
    $planData = $plans->map(fn ($p) => ['id' => $p->id, 'type' => $p->service_type, 'price' => (float) $p->price, 'cycle' => $p->billing_cycle, 'currency' => $p->currency]);
@endphp
@extends('layouts.app', ['title' => $sub->exists ? 'Edit Service' : 'Add Service'])
@section('crumb')<a href="{{ route('contracts.show', $contract) }}">‹ {{ $contract->number }} · {{ $contract->customer->name }}</a>@endsection
@section('content')
<form method="post" action="{{ $sub->exists ? route('subscriptions.update', $sub) : route('subscriptions.store', $contract) }}" class="card" id="svc-form">
    @csrf @if($sub->exists) @method('put') @endif
    <h2>Service</h2>
    <div class="kind-pick" role="radiogroup" aria-label="Service type">
        @foreach($types as $k => $t)
            <label class="kind-opt"><input type="radio" name="service_type" value="{{ $k }}" @checked($type === $k)><span><i class="svc-ic sm t-{{ $k }}">{{ icon($t['icon'], 15) }}</i> {{ $t['label'] }}</span></label>
        @endforeach
    </div>
    <div class="grid g4" style="margin-top:14px">
        <label class="f span2">Plan<select name="plan_id" id="plan"><option value="">No Plan (Custom Price)</option>
            @foreach($plans as $p)<option value="{{ $p->id }}" data-type="{{ $p->service_type }}" @selected(old('plan_id', $sub->plan_id) == $p->id)>{{ $p->name }} — {{ money($p->price, $p->currency) }} {{ strtolower(\App\Models\Subscription::CYCLES[$p->billing_cycle]) }}{{ $p->currency !== $contract->currency ? ' (' . $p->currency . ')' : '' }}</option>@endforeach</select></label>
        <label class="f span2">Vessel / Site / Domain<input name="label" value="{{ old('label', $sub->label) }}" placeholder="e.g. MV FINISHER" style="text-transform:uppercase"><span class="hint">Printed after the plan name on the invoice.</span></label>
        <label class="f span2">Invoice Description <span class="muted">(optional)</span><input name="description" value="{{ old('description', $sub->description) }}" placeholder="Leave empty to use the plan name"></label>
        <label class="f span2" id="ident-label"><span>{{ \App\Support\ServiceTypes::identifier($type) }}</span><input name="identifier" value="{{ old('identifier', $sub->identifier) }}"></label>
    </div>
    @foreach($types as $k => $t)
        <div class="grid g4 svc-fields" data-type="{{ $k }}" @if($k !== $type) hidden @endif style="margin-top:12px">
            @foreach($t['fields'] as $f => $label)<label class="f">{{ $label }}<input name="details[{{ $f }}]" value="{{ old('details.' . $f, $k === $type ? $sub->detail($f) : '') }}" @if($k !== $type) disabled @endif></label>@endforeach
        </div>
    @endforeach

    <h3>Price and Billing ({{ $contract->currency }})</h3>
    <div class="grid g4">
        <label class="f">Unit Price<input type="number" step="0.01" min="0" name="unit_price" id="price" value="{{ old('unit_price', $sub->unit_price) }}" required></label>
        <label class="f">Quantity<input type="number" step="0.01" min="0.01" name="quantity" value="{{ old('quantity', $sub->quantity) }}" required></label>
        <label class="f">Billing Cycle<select name="billing_cycle" id="cycle">@foreach(\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}" @selected(old('billing_cycle', $sub->billing_cycle) === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="f">Bill<select name="billing_timing"><option value="advance" @selected(old('billing_timing', $sub->billing_timing) === 'advance')>In Advance (Start of Period)</option><option value="arrears" @selected(old('billing_timing', $sub->billing_timing) === 'arrears')>In Arrears (After the Period)</option></select></label>
        <label class="f">Service Start<input type="date" name="start_date" value="{{ old('start_date', $sub->start_date?->toDateString()) }}" required><span class="hint">Billing starts here.</span></label>
        <label class="f">Service End <span class="muted">(optional)</span><input type="date" name="end_date" value="{{ old('end_date', $sub->end_date?->toDateString()) }}"></label>
        @if($sub->exists && $sub->status !== 'pending')
            <label class="f">Next Period to Bill<input type="date" name="next_period_start" value="{{ old('next_period_start', $sub->next_period_start?->toDateString()) }}"><span class="hint">Move to skip or re-bill a period.</span></label>
            <div class="f small muted" style="align-self:end">Last billed {{ $sub->last_billed_at ? d($sub->last_billed_at) : 'never' }}</div>
        @endif
    </div>
    @if($contract->currency !== 'USD' || $plans->where('currency', '!=', $contract->currency)->count())<p class="hint">Plans priced in another currency fill in their number only: check the price in {{ $contract->currency }}.</p>@endif
    <div class="actions" style="margin-top:16px"><button class="btn p">Save Service</button>
        @unless($sub->exists)<button class="btn" name="another" value="1">Save and Add Another</button>@endunless
        <a class="btn" href="{{ route('contracts.show', $contract) }}">Cancel</a></div>
</form>
@push('scripts')
<script>
(function () {
    const form = document.getElementById('svc-form'), plans = @json($planData), idents = @json(collect($types)->map(fn ($t) => $t['identifier']));
    const plan = document.getElementById('plan'), price = document.getElementById('price'), cycle = document.getElementById('cycle');
    function setType(t) {
        form.querySelectorAll('.svc-fields').forEach(g => { const on = g.dataset.type === t; g.hidden = !on; g.querySelectorAll('input').forEach(i => i.disabled = !on); });
        document.querySelector('#ident-label span').textContent = idents[t] || 'Reference';
        plan.querySelectorAll('option[data-type]').forEach(o => o.hidden = o.dataset.type !== t);
    }
    form.querySelectorAll('input[name=service_type]').forEach(r => r.addEventListener('change', () => setType(r.value)));
    plan.addEventListener('change', () => { const p = plans.find(x => String(x.id) === plan.value); if (p) { price.value = p.price.toFixed(2); cycle.value = p.cycle; } });
    setType(form.querySelector('input[name=service_type]:checked').value);
})();
</script>
@endpush
@endsection
