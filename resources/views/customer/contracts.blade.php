@extends('customer.layout', ['title' => 'Contracts'])
@section('content')
<h1 class="gp-h1">Contracts</h1>
<section class="gp-card">
    <div class="gp-tw"><table class="gp-table"><thead><tr><th>Contract</th><th>Term</th><th>Renewal</th><th>Services</th><th>Status</th></tr></thead><tbody>
    @forelse($contracts as $c)
        <tr data-href="{{ route('customer.contracts.show', $c) }}"><td><b>{{ $c->number }}</b><div class="gp-fine" style="margin:0">{{ $c->title }}</div></td>
            <td style="white-space:nowrap">{{ d($c->start_date) }} – {{ $c->end_date ? d($c->end_date) : 'Rolling' }}</td>
            <td>{{ $c->auto_renew ? 'Renews automatically' : 'Does not renew' }}</td><td>{{ $c->live }}</td>
            <td><span class="gp-pill {{ $c->status === 'active' ? 'green' : 'amber' }}">{{ \App\Models\Contract::STATUSES[$c->status] }}</span></td></tr>
    @empty<tr><td colspan="5" style="color:var(--gp-muted)">No contracts.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection
