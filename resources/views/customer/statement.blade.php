@extends('customer.layout', ['title' => 'Statement'])
@section('content')
<h1 class="gp-h1">Statement of Account</h1>
<section class="gp-card">
    <form class="gp-actions" method="get" style="flex-wrap:wrap;gap:.6rem">
        @if(count($currencies) > 1)<select name="currency">@foreach($currencies as $c)<option @selected($c === $cur)>{{ $c }}</option>@endforeach</select>@endif
        <label class="gp-fine">From <input type="date" name="from" value="{{ $from->toDateString() }}"></label>
        <label class="gp-fine">To <input type="date" name="to" value="{{ $to->toDateString() }}"></label>
        <button class="gp-btn s">Show</button>
    </form>
    @if(!$st)
        <p class="gp-fine">The statement is not available right now. Please try again later.</p>
    @else
    <div class="gp-tw"><table class="gp-table"><thead><tr><th>Date</th><th>Reference</th><th>Detail</th><th class="r">Charges</th><th class="r">Payments</th><th class="r">Balance</th></tr></thead><tbody>
        <tr><td>{{ d($st['from']) }}</td><td colspan="4"><b>Opening Balance</b></td><td class="r">{{ money($st['opening'], $cur) }}</td></tr>
        @foreach($st['entries'] as $e)
            <tr><td style="white-space:nowrap">{{ d($e['date']) }}</td><td>{{ $e['reference'] }}</td><td>{{ $e['detail'] }}</td>
                <td class="r">{{ (float) $e['debit'] ? money($e['debit'], $cur) : '' }}</td><td class="r">{{ (float) $e['credit'] ? money($e['credit'], $cur) : '' }}</td><td class="r">{{ money($e['balance'], $cur) }}</td></tr>
        @endforeach
        <tr><td>{{ d($st['to']) }}</td><td colspan="4"><b>Balance Due</b></td><td class="r"><b>{{ money($st['closing'], $cur) }}</b></td></tr>
    </tbody></table></div>
    <p class="gp-fine"><a href="#" onclick="window.print();return false">{{ icon('download', 14) }} Print or Save as PDF</a></p>
    @endif
</section>
@endsection
