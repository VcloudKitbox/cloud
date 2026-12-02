@extends('layouts.app', ['title' => 'Billing Runs'])
@section('top-actions')<a class="btn p" href="{{ route('billing.upcoming') }}">{{ icon('calendar', 15) }} Upcoming Billing</a>@endsection
@section('content')
<div class="card flush">
    <table class="t">
        <thead><tr><th>Run</th><th>Billing Date</th><th>Started By</th><th class="r">Invoices</th><th class="r">Problems</th><th class="r">Total</th><th>Status</th></tr></thead>
        @forelse($runs as $r)
            <tr class="rowlink" data-href="{{ route('billing.runs.show', $r) }}"><td>#{{ $r->id }} <span class="small muted">{{ $r->created_at->format('j M Y H:i') }}</span></td><td>{{ d($r->run_date) }}</td>
                <td class="small">{{ $r->trigger === 'schedule' ? 'Schedule' : ($r->user?->name ?? 'Staff') }}</td><td class="r">{{ $r->invoices_count }}</td><td class="r {{ $r->errors_count ? 'neg' : '' }}">{{ $r->errors_count }}</td>
                <td class="r nowrap">{{ money_list($r->totals ?? []) }}</td><td>{{ status_badge($r->status === 'done' ? 'done' : ($r->status === 'running' ? 'pending' : 'failed'), ['done' => 'Done', 'running' => 'Running', 'done_with_errors' => 'Problems'][$r->status] ?? $r->status) }}</td></tr>
        @empty<tr><td colspan="7" class="empty">No billing runs yet.</td></tr>@endforelse
    </table>
    {{ $runs->links() }}
</div>
@endsection
