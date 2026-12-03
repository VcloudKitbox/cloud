@extends('customer.layout', ['title' => $s->domain])
@php $hide = ['ns', 'privacy', 'locked']; $termLabel = fn ($m) => $m % 12 === 0 ? ($m / 12) . ' ' . str('year')->plural($m / 12) : $m . ' ' . str('month')->plural($m); @endphp
@section('content')
<p class="gp-fine" style="margin:0 0 .4rem"><a href="{{ route('customer.hosting') }}">← Domains &amp; Hosting</a></p>
<h1 class="gp-h1"><span class="svc-ic t-hosting">{{ icon($s->icon(), 18) }}</span> {{ $s->domain }} <span class="gp-pill {{ $s->status === 'active' ? 'green' : 'amber' }}">{{ \App\Models\StoreService::STATUSES[$s->status] ?? $s->status }}</span></h1>

@if($s->product === 'domain')
<section class="gp-card">
    <h2>{{ icon('server', 18) }} Nameservers</h2>
    <p class="gp-fine" style="margin-top:0">Nameservers decide where your website and email are hosted. Change them only if your host asks you to. Changes can take a few hours to reach everyone.</p>
    <form method="post" action="{{ route('customer.hosting.nameservers', $s) }}" class="st-form">@csrf @method('put')
        <label>One per line<textarea name="ns" rows="4" style="font:inherit;padding:.6rem .7rem;border:1px solid #C3C7CE;border-radius:8px">{{ old('ns', implode("\n", $s->nameservers())) }}</textarea></label>
        <div class="gp-actions"><button class="gp-btn p">Save Nameservers</button></div>
    </form>
</section>
@endif

@if($terms && $s->status !== 'deleted')
<section class="gp-card">
    <h2>{{ icon('repeat', 18) }} Renew</h2>
    <form method="post" action="{{ route('customer.hosting.renew', $s) }}" class="st-form" style="display:flex;gap:.7rem;flex-wrap:wrap;align-items:end">@csrf
        <label style="flex:1 1 260px">Add<select name="months">@foreach($terms as $m => $p)<option value="{{ $m }}">{{ $termLabel($m) }} — {{ money($p, $currency) }}</option>@endforeach</select></label>
        <button class="gp-btn p">{{ icon('cart', 16) }} Renew Online</button>
    </form>
    <p class="gp-fine">The new period is added to the current expiry date.</p>
</section>
@endif

@php $extra = collect($s->details ?? [])->except($hide)->filter(fn ($v) => is_scalar($v)); @endphp
@if($extra->isNotEmpty())
<section class="gp-card"><h2>{{ icon('list', 18) }} Details</h2>
    <dl class="st-kv">@foreach($extra as $k => $v)<dt>{{ ucwords(str_replace(['_', '-'], ' ', $k)) }}</dt><dd>@if(is_string($v) && str_starts_with($v, 'http'))<a href="{{ $v }}" target="_blank" rel="noopener">{{ $v }}</a>@else{{ $v }}@endif</dd>@endforeach</dl>
</section>
@endif
@endsection
@section('aside')
<div class="gp-block"><h2>{{ $s->label() }}</h2><dl>
    @if($s->plan_name)<div><dt>Plan</dt><dd>{{ $s->plan_name }}</dd></div>@endif
    @if($s->product === 'email')<div><dt>Mailboxes</dt><dd>{{ $s->quantity }}</dd></div>@endif
    <div><dt>Expires</dt><dd class="big">{{ $s->expires_at ? d($s->expires_at) : '—' }}</dd></div>
    @if($s->product === 'domain' && isset($s->details['privacy']))<div><dt>Privacy Protection</dt><dd>{{ in_array($s->details['privacy'], [true, 'true', 1, '1'], true) ? 'On' : 'Off' }}</dd></div>@endif
    <div><dt>Last Checked</dt><dd>{{ $s->synced_at?->diffForHumans() ?? 'never' }}</dd></div>
</dl>
<form method="post" action="{{ route('customer.hosting.refresh', $s) }}" style="margin-top:.8rem">@csrf<button class="gp-btn s">{{ icon('refresh', 15) }} Refresh</button></form>
</div>
<div class="gp-block"><h2>Need help?</h2><p class="gp-fine" style="margin:0">Send us a <a href="{{ route('customer.requests') }}">support request</a> and quote {{ $s->domain }}.</p></div>
@endsection
