@extends('store.layout', ['title' => 'Check Out'])
@php $pf = $customer?->profile ?? []; $v = fn ($k, $d = '') => old($k, $pf[$k] ?? $d); @endphp
@section('content')
<h1 class="gp-h1" style="margin-top:0">Check out</h1>
<form method="post" action="{{ route('store.checkout.place') }}" class="st-form" novalidate>@csrf
<ol class="gp-track">
    @guest
    <li class="gp-step">
        <h2>Your account</h2>
        <p class="help">You'll use this to manage your domains and hosting and to renew them. Already a customer? <a href="{{ route('login') }}">Sign in</a> and you'll come back here.</p>
        <div class="row">
            <label>Your Name<input name="name" value="{{ old('name') }}" required autocomplete="name">@error('name')<span class="err">{{ $message }}</span>@enderror</label>
            <label>Company (Optional)<input name="company" value="{{ old('company') }}" autocomplete="organization"></label>
            <label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email">@error('email')<span class="err">{{ $message }}</span>@enderror</label>
        </div>
        <div class="row" style="margin-top:.9rem">
            <label>Password<input type="password" name="password" required autocomplete="new-password" minlength="10">@error('password')<span class="err">{{ $message }}</span>@enderror<span class="gp-fine" style="margin:0;font-weight:400">At least 10 characters, with letters and numbers.</span></label>
            <label>Confirm Password<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
        </div>
    </li>
    @endguest
    <li class="gp-step">
        <h2>Registrant details</h2>
        <p class="help">Domain registries require the owner's postal address and phone number. They are kept with your domain records.</p>
        <div class="row">
            <label style="grid-column:1/-1">Street Address<input name="address1" value="{{ $v('address1') }}" required autocomplete="street-address">@error('address1')<span class="err">{{ $message }}</span>@enderror</label>
            <label>City<input name="city" value="{{ $v('city') }}" required autocomplete="address-level2">@error('city')<span class="err">{{ $message }}</span>@enderror</label>
            <label>State<input name="state" value="{{ $v('state') }}" required autocomplete="address-level1">@error('state')<span class="err">{{ $message }}</span>@enderror</label>
            <label>Postcode<input name="zipcode" value="{{ $v('zipcode', '100001') }}" required autocomplete="postal-code">@error('zipcode')<span class="err">{{ $message }}</span>@enderror</label>
            <label>Country<select name="country" id="country" autocomplete="country">@foreach($countries as $iso => [$name, $dial])<option value="{{ $iso }}" data-dial="{{ $dial }}" @selected($v('country', 'NG') === $iso)>{{ $name }}</option>@endforeach</select></label>
            <label>Phone<span class="st-phone"><input name="phone_cc" id="phone_cc" value="{{ $v('phone_cc', '234') }}" aria-label="Country code" inputmode="numeric"><input name="phone" value="{{ $v('phone') }}" required autocomplete="tel-national" inputmode="tel" placeholder="8031234567"></span>@error('phone')<span class="err">{{ $message }}</span>@enderror</label>
        </div>
    </li>
    <li class="gp-step">
        <h2>Pay</h2>
        <p class="help">You'll go to Paystack to pay {{ money($cart['total'], $cart['currency']) }} by card, bank transfer or USSD. Your services are set up as soon as the payment is confirmed, and the invoice is emailed to you.</p>
        <label class="gp-check"><input type="checkbox" name="terms" value="1" @checked(old('terms'))> <span>I confirm the details above are correct, and I agree that domain registrations are governed by the registry's rules and cannot be refunded once registered.</span></label>
        @error('terms')<p class="err">{{ $message }}</p>@enderror
        <div class="gp-actions"><button class="gp-btn p wide">{{ icon('lock', 18) }} Pay {{ money($cart['total'], $cart['currency']) }}</button></div>
    </li>
</ol>
</form>
@endsection
@section('aside')
<div class="gp-block">
    <h2>Order summary</h2>
    <dl>
    @foreach($cart['items'] as $i)
        @php $m = new \App\Models\StoreOrderItem(['action' => $i['action'], 'product' => $i['product'], 'plan_name' => $i['plan_name'], 'domain' => $i['domain'], 'months' => $i['months'], 'quantity' => $i['quantity']]); @endphp
        <div><dt>{{ $m->title() }}</dt><dd>{{ money($i['amount'], $cart['currency']) }}</dd></div>
    @endforeach
        <div><dt>Total</dt><dd class="big">{{ money($cart['total'], $cart['currency']) }}</dd></div>
    </dl>
    <p class="gp-fine"><a href="{{ route('store.cart') }}">Change cart</a></p>
</div>
@endsection
@push('scripts')
<script>document.getElementById('country')?.addEventListener('change', function () { var o = this.selectedOptions[0]; if (o) document.getElementById('phone_cc').value = o.dataset.dial; });</script>
@endpush
