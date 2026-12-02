@extends('layouts.app', ['title' => 'Customer Requests'])
@section('content')
<div class="card flush">
    <div class="tabs">@foreach(['' => 'Open and In Progress', 'done' => 'Done', 'declined' => 'Declined'] as $k => $v)<a href="{{ route('requests.index', array_filter(['status' => $k])) }}" class="{{ (string) request('status') === $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
    @forelse($requests as $rq)
        <div class="req">
            <div class="req-h"><b>{{ \App\Models\ServiceRequest::TYPES[$rq->type] ?? $rq->type }}</b> · <a href="{{ route('customers.show', $rq->customer) }}">{{ $rq->customer->name }}</a>
                <span class="small muted">{{ $rq->user?->name }} · {{ $rq->created_at->format('j M Y H:i') }}</span><span class="sp"></span>{{ status_badge($rq->status) }}</div>
            @if($rq->subscription)<div class="small muted">{{ $rq->subscription->invoiceName() }}{{ $rq->subscription->identifier ? ' · ' . $rq->subscription->identifier : '' }} · <a href="{{ route('contracts.show', $rq->subscription->contract_id) }}">contract</a></div>@endif
            <p style="white-space:pre-line;margin:6px 0">{{ $rq->details }}</p>
            @if(auth()->user()->canDo('requests'))
            <form method="post" action="{{ route('requests.update', $rq) }}" class="actions">@csrf @method('put')
                <select name="status">@foreach(\App\Models\ServiceRequest::STATUSES as $k => $v)<option value="{{ $k }}" @selected($rq->status === $k)>{{ $v }}</option>@endforeach</select>
                <input name="staff_note" value="{{ $rq->staff_note }}" placeholder="Note to the customer (emailed when the status changes)" style="flex:1;min-width:240px">
                <button class="btn s p">Update</button></form>
            @elseif($rq->staff_note)<p class="small">Note: {{ $rq->staff_note }}</p>@endif
        </div>
    @empty<p class="empty" style="padding:22px">No requests here.</p>@endforelse
    {{ $requests->links() }}
</div>
@endsection
