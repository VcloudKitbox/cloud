@extends('customer.layout', ['title' => 'Invoice ' . $invoice->number])
@section('band')
<section class="gp-band"><div class="in">
    <p class="gp-from"><a href="{{ route('customer.invoices') }}" style="color:inherit">‹ Invoices</a></p>
    <h1>Invoice {{ $invoice->number }}</h1>
    <dl class="gp-facts">
        <div><dt>Date</dt><dd>{{ d($invoice->date) }}</dd></div><div><dt>Due</dt><dd>{{ d($invoice->due_date) ?: '—' }}</dd></div>
        <div><dt>Total</dt><dd>{{ money($invoice->total, $invoice->currency) }}</dd></div>
        <div><dt>Balance</dt><dd>{{ money($invoice->balance, $invoice->currency) }}</dd></div>
        <div><dt>Status</dt><dd>{{ ucwords($invoice->displayStatus()) }}</dd></div>
    </dl>
</div></section>
@endsection
@section('content')
<section class="gp-card" style="padding:0;overflow:hidden">
    <iframe class="pdf-frame" src="{{ route('customer.invoices.pdf', $invoice) }}" title="Invoice {{ $invoice->number }}"></iframe>
</section>
<p><a class="gp-btn" href="{{ route('customer.invoices.pdf', [$invoice, 'download' => 1]) }}">{{ icon('download', 15) }} Download PDF</a></p>
@endsection
@section('aside')
<section class="gp-block">
    <h2>{{ $invoice->isOpen() ? 'Pay This Invoice' : 'Paid' }}</h2>
    @if($pending)
        <p>We have received your card payment and are recording it. This page updates shortly.</p>
    @elseif($invoice->isOpen())
        <p class="big" style="font-size:1.6rem;margin:.2rem 0 .8rem"><b>{{ money($invoice->balance, $invoice->currency) }}</b></p>
        @if($canPay)
        <form method="post" action="{{ route('customer.invoices.pay', $invoice) }}">@csrf
            <label class="gp-check"><input type="checkbox" name="save_card" value="1" @checked(!$card)> Save my card and pay future Vcloud-Kitbox invoices automatically</label>
            <button class="gp-btn p" style="width:100%;justify-content:center;margin-top:.6rem">{{ icon('payment', 16) }} Pay Online Now</button>
            <p class="gp-fine">Secure card or bank payment through Paystack.</p>
        </form>
        @endif
        @if($card)<p class="gp-fine">{{ $card->label() }} is set for automatic payment{{ setting('autopay.timing') === 'due' && $invoice->due_date ? ' and will be charged on ' . $invoice->due_date->format('j M Y') : '' }} if this is still unpaid.</p>@endif
        <p class="gp-fine">Or pay by bank transfer to the account on the invoice, quoting <b>{{ $invoice->number }}</b>.</p>
    @else
        <p>Thank you — nothing is owed on this invoice.</p>
    @endif
</section>
@endsection
