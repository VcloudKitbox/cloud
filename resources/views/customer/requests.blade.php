@extends('customer.layout', ['title' => 'Requests'])
@section('content')
<h1 class="gp-h1">Requests</h1>
<section class="gp-card">
    <h2>New Request</h2>
    <form method="post" action="{{ route('customer.requests.store') }}" class="req-form">@csrf
        <label class="gp-label">What do you need?<select name="type" required>@foreach(\App\Models\ServiceRequest::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', request('type', request('service') ? 'upgrade' : 'top_up')) === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="gp-label">For Which Service?<select name="subscription_id"><option value="">Not about one service</option>@foreach($subs as $s)<option value="{{ $s->id }}" @selected(old('subscription_id', request('service')) == $s->id)>{{ $s->label ?: $s->typeLabel() }} · {{ $s->description ?: $s->plan?->name ?: $s->typeLabel() }}{{ $s->identifier ? ' · ' . $s->identifier : '' }}</option>@endforeach</select></label>
        <label class="gp-label full">Details<textarea name="details" rows="4" required placeholder="e.g. 50GB extra data for MV FINISHER this month">{{ old('details') }}</textarea></label>
        <div><button class="gp-btn p">{{ icon('send', 15) }} Send Request</button></div>
    </form>
</section>
<section class="gp-card">
    <h2>My Requests</h2>
    <div class="gp-tw"><table class="gp-table"><thead><tr><th>Date</th><th>Request</th><th>Status</th><th>Our Reply</th></tr></thead><tbody>
    @forelse($requests as $r)
        <tr><td style="white-space:nowrap">{{ d($r->created_at) }}</td><td><b>{{ \App\Models\ServiceRequest::TYPES[$r->type] ?? $r->type }}</b>@if($r->subscription) · {{ $r->subscription->label }}@endif<div class="gp-fine" style="margin:0;white-space:pre-line">{{ \Illuminate\Support\Str::limit($r->details, 200) }}</div></td>
            <td><span class="gp-pill {{ ['done' => 'green', 'declined' => 'red', 'in_progress' => 'amber'][$r->status] ?? '' }}">{{ \App\Models\ServiceRequest::STATUSES[$r->status] }}</span></td><td>{{ $r->staff_note }}</td></tr>
    @empty<tr><td colspan="4" style="color:var(--gp-muted)">No requests yet.</td></tr>@endforelse
    </tbody></table></div>
    {{ $requests->links() }}
</section>
@endsection
