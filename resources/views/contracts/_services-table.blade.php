@php $canEdit = auth()->user()->canDo('contracts'); @endphp
<div class="tw"><table class="t">
    <thead><tr><th>Service</th><th>Identifier</th>@if($showContract ?? false)<th>Contract</th>@endif<th class="r">Price</th><th>Cycle</th><th>Next Billing</th><th>Status</th>@if($canEdit && empty($showContract))<th></th>@endif</tr></thead>
    @forelse($subs as $s)
        @php $cur = $currency ?? $s->contract?->currency; @endphp
        <tr>
            <td><span class="svc-ic sm t-{{ $s->service_type }}">{{ icon(\App\Support\ServiceTypes::icon($s->service_type), 14) }}</span>
                <b style="font-weight:500">{{ $s->label ?: $s->typeLabel() }}</b><br><span class="small muted">{{ $s->description ?: $s->plan?->name ?: $s->typeLabel() }}@if($s->plan?->allowance) · {{ $s->plan->allowance }}@endif</span></td>
            <td class="small">{{ $s->identifier ?: '—' }}@if($s->details)<br><span class="muted">{{ collect($s->details)->take(3)->join(' · ') }}</span>@endif</td>
            @if($showContract ?? false)<td class="small"><a href="{{ route('contracts.show', $s->contract_id) }}">{{ $s->contract?->number }}</a></td>@endif
            <td class="r nowrap">{{ money($s->amount(), $cur) }}@if((float) $s->quantity != 1)<br><span class="small muted">{{ rtrim(rtrim(number_format($s->quantity, 2), '0'), '.') }} × {{ money($s->unit_price, $cur) }}</span>@endif</td>
            <td class="small">{{ \App\Models\Subscription::CYCLES[$s->billing_cycle] ?? $s->billing_cycle }}<br><span class="muted">{{ $s->billing_timing === 'arrears' ? 'In arrears' : 'In advance' }}</span></td>
            <td class="nowrap small">@if($s->status === 'pending')<span class="muted">From {{ d($s->start_date) }}</span>@elseif($s->next_period_start && (!$s->effectiveEnd() || $s->next_period_start->lte($s->effectiveEnd())))
                {{ d($s->billDateFor($s->next_period_start)) }}<br><span class="muted">for period from {{ $s->next_period_start->format('j M') }}</span>@else<span class="muted">Fully billed</span>@endif
                @if($s->end_date)<br><span class="muted">Ends {{ d($s->end_date) }}</span>@endif</td>
            <td>{{ status_badge($s->status, \App\Models\Subscription::STATUSES[$s->status] ?? null) }}@if($s->status === 'suspended' && $s->bill_while_suspended)<br><span class="small muted">still billed</span>@endif</td>
            @if($canEdit && empty($showContract))
            <td class="nowrap">
                <a class="btn s" href="{{ route('subscriptions.edit', $s) }}">Edit</a>
                <details class="newmenu" style="display:inline-block"><summary class="btn s ghost">More</summary><div class="menu">
                    @if($s->status === 'active')
                        <form method="post" action="{{ route('subscriptions.status', $s) }}">@csrf<input type="hidden" name="action" value="suspend"><button>Suspend (Stop Billing)</button></form>
                        <form method="post" action="{{ route('subscriptions.status', $s) }}">@csrf<input type="hidden" name="action" value="suspend"><input type="hidden" name="bill_while_suspended" value="1"><button>Suspend, Keep Billing</button></form>
                    @elseif($s->status === 'suspended')
                        <form method="post" action="{{ route('subscriptions.status', $s) }}">@csrf<input type="hidden" name="action" value="resume"><button>Resume</button></form>
                    @elseif($s->status === 'pending' && $s->contract->status === 'active')
                        <form method="post" action="{{ route('subscriptions.status', $s) }}">@csrf<input type="hidden" name="action" value="activate"><button>Activate</button></form>
                    @endif
                    @if($s->status !== 'cancelled')
                        <form method="post" action="{{ route('subscriptions.status', $s) }}" onsubmit="var d=prompt('Last day of service (YYYY-MM-DD):', '{{ ($s->next_period_start ?? today())->copy()->subDay()->max(today())->toDateString() }}'); if(!d) return false; this.date.value=d;">@csrf<input type="hidden" name="action" value="cancel"><input type="hidden" name="date"><button>Cancel Service…</button></form>
                    @endif
                    @if(!$s->last_billed_at)<form method="post" action="{{ route('subscriptions.destroy', $s) }}" onsubmit="return confirm('Delete this service? It has never been billed.')">@csrf @method('delete')<button class="d">Delete</button></form>@endif
                </div></details>
            </td>
            @endif
        </tr>
    @empty<tr><td colspan="8" class="empty">No services.</td></tr>@endforelse
</table></div>
