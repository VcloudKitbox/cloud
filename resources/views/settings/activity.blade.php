@extends('layouts.app', ['title' => 'Activity Log'])
@section('content')
<div class="card flush">
    <form class="filters"><label class="f">Search<input name="q" value="{{ request('q') }}"></label><button class="btn">Filter</button></form>
    <table class="t">
        <thead><tr><th>When</th><th>Who</th><th>What</th><th>Detail</th></tr></thead>
        @forelse($items as $a)
            <tr><td class="nowrap small">{{ $a->created_at->format('j M Y H:i') }}</td><td class="small">{{ $a->actor }}</td>
                <td>{{ ucfirst($a->action) }}@if($a->subject_type)<span class="small muted"> · {{ str_replace('_', ' ', $a->subject_type) }} #{{ $a->subject_id }}</span>@endif</td>
                <td class="small wrap">{{ \Illuminate\Support\Str::limit($a->details, 200) }}</td></tr>
        @empty<tr><td colspan="4" class="empty">Nothing yet.</td></tr>@endforelse
    </table>
    {{ $items->links() }}
</div>
@endsection
