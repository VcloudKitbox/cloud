@extends('customer.layout', ['title' => 'Payment Methods'])
@section('content')
<h1 class="gp-h1">Payment Methods</h1>
<section class="gp-card">
    <h2>Saved Cards</h2>
    @forelse($cards as $card)
        <div class="card-row">
            <span class="svc-ic">{{ icon('payment', 18) }}</span>
            <div><b>{{ $card->label() }}</b>@if($card->bank)<div class="gp-fine" style="margin:0">{{ $card->bank }}</div>@endif
                @if($card->expired())<span class="gp-pill red">Expired</span>@elseif($card->expiresSoon())<span class="gp-pill amber">Expires Soon</span>@endif</div>
            <span class="sp"></span>
            <form method="post" action="{{ route('customer.cards.update', $card) }}">@csrf @method('put')<input type="hidden" name="autopay" value="{{ $card->autopay ? 0 : 1 }}">
                @if($card->autopay)<span class="gp-pill green">Pays Automatically</span> <button class="gp-btn s">Switch Off</button>@else<button class="gp-btn s">Use for Automatic Payments</button>@endif</form>
            <form method="post" action="{{ route('customer.cards.remove', $card) }}" onsubmit="return confirm('Remove this card? It will not be charged again.')">@csrf @method('delete')<button class="gp-btn s">Remove</button></form>
        </div>
    @empty<p class="gp-fine">No saved cards.</p>@endforelse
</section>
@if($paystack)
<section class="gp-card">
    <h2>Add a Card for Automatic Payments</h2>
    <form method="post" action="{{ route('customer.cards.add') }}">@csrf
        <p>Paystack checks the card with a ₦{{ number_format((int) setting('paystack.card_setup_amount', 50)) }} charge that is refunded straight away. You can also save a card while paying an invoice.</p>
        <label class="gp-check"><input type="checkbox" name="consent" value="1" required> I authorise Vcloud-Kitbox Nigeria Ltd to charge this card for my Vcloud-Kitbox invoices{{ $timing === 'due' ? ' on their due date' : ' when they are issued' }}, until I remove the card or switch automatic payment off here.</label>
        <button class="gp-btn p" style="margin-top:.6rem">{{ icon('plus', 15) }} Add Card</button>
    </form>
</section>
@endif
@endsection
@section('aside')
<section class="gp-block"><h2>How Automatic Payment Works</h2>
    <p class="gp-fine" style="margin-top:0">@if($autopayOn)Each invoice is charged to the card marked "Pays Automatically" {{ $timing === 'due' ? 'on its due date' : 'when it is issued' }}. You get the invoice by email first. If a charge is declined we email you and try again a few days later.@else Automatic payment is not available at the moment; please pay each invoice online or by transfer.@endif</p>
    <p class="gp-fine">Card details are held by Paystack, never by Vcloud-Kitbox.</p>
</section>
@endsection
