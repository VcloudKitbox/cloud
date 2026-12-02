@extends('layouts.app', ['title' => 'Plans & Prices'])
@section('subtitle')The catalogue: plan names print on invoices; the code links each plan to its product in Books.@endsection
@section('top-actions')
    <a class="btn" href="{{ route('plans.index', request()->boolean('all') ? [] : ['all' => 1]) }}">{{ request()->boolean('all') ? 'Hide Retired' : 'Show Retired' }}</a>
    @if(auth()->user()->canDo('contracts'))<a class="btn p" href="{{ route('plans.create') }}">{{ icon('plus', 16) }} New Plan</a>@endif
@endsection
@section('content')
@forelse($plans as $type => $group)
<div class="card flush">
    <h2><span class="svc-ic sm t-{{ $type }}">{{ icon(\App\Support\ServiceTypes::icon($type), 14) }}</span> {{ \App\Support\ServiceTypes::label($type) }} <span class="sp"></span>@if(auth()->user()->canDo('contracts'))<a href="{{ route('plans.create', ['type' => $type]) }}">{{ icon('plus', 14) }} Add</a>@endif</h2>
    <table class="t">
        <thead><tr><th>Plan</th><th>Books Code</th><th>Allowance</th><th class="r">Price</th><th>Cycle</th><th class="r">In Use</th><th></th></tr></thead>
        @foreach($group as $p)
            <tr @class(['muted' => !$p->active])><td><b style="font-weight:500">{{ $p->name }}</b>@unless($p->active) <span class="badge b-draft">Retired</span>@endunless</td><td class="small">{{ $p->code ?: '—' }}</td><td class="small">{{ $p->allowance }}</td>
                <td class="r nowrap">{{ money($p->price, $p->currency) }}</td><td class="small">{{ \App\Models\Subscription::CYCLES[$p->billing_cycle] }}</td><td class="r">{{ $p->live }}</td>
                <td>@if(auth()->user()->canDo('contracts'))<a class="btn s" href="{{ route('plans.edit', $p) }}">Edit</a>@endif</td></tr>
        @endforeach
    </table>
</div>
@empty
<div class="card"><p>No plans yet. Add your Starlink, Inmarsat, VSAT and hosting plans, or bring in your products from Books below.</p></div>
@endforelse
@if(auth()->user()->canDo('contracts'))
<form method="post" action="{{ route('plans.import') }}" class="card">@csrf
    <h2>{{ icon('download') }} Bring In Products From Books</h2>
    <p class="small muted">Adds Books products whose code is not in the catalogue yet. Filter by a word in the code or description to import one service type at a time.</p>
    <div class="actions"><select name="service_type">@foreach(\App\Support\ServiceTypes::options() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
        <input name="match" placeholder="Only codes/descriptions containing… (e.g. STL)"><button class="btn">Import</button></div>
</form>
@endif
@endsection
