@extends(auth()->user()->isCustomer() ? 'customer.layout' : 'layouts.app', ['title' => 'Two-Factor Sign-In'])
@section('subtitle')Your password and a 6-digit code from your phone: a stolen password alone cannot open Vcloud-Kitbox Contracts.@endsection
@section('content')
<style>
    .tf { max-width: 760px; }
    .tf .codes { columns: 2; font-family: ui-monospace, Menlo, monospace; font-size: 15.8px; line-height: 1.9; margin: 8px 0 14px; }
    .tf .qrbox { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; margin: 10px 0; }
    .tf .qr { width: 180px; height: 180px; background: #fff; border: 1px solid var(--line); border-radius: 8px; padding: 6px; }
    .tf .qr svg { width: 100%; height: 100%; }
    .tf .key { font-family: ui-monospace, Menlo, monospace; font-size: 15.8px; letter-spacing: .04em; background: var(--bg-2, #f4f5f5); padding: 6px 10px; border-radius: 6px; display: inline-block; }
    .tf ol.steps { padding-left: 20px; } .tf ol.steps > li { margin-bottom: 14px; }
</style>
<div class="tf">
@if($newCodes)
    <div class="card" style="padding:16px 18px;margin-bottom:16px">
        <h2>Your Recovery Codes <span class="pill amber">Shown Once</span></h2>
        <p class="small">Keep these somewhere safe (your password manager, or printed and locked away). If you lose your phone, each code signs you in once.</p>
        <ol class="codes">@foreach($newCodes as $c)<li>{{ $c }}</li>@endforeach</ol>
        <button type="button" class="btn s" onclick="navigator.clipboard.writeText({{ json_encode(implode("\n", $newCodes)) }});this.textContent='Copied'">Copy Codes</button>
        <button type="button" class="btn s" onclick="window.print()">Print</button>
    </div>
@endif
@if($user->hasTwoFactor())
    <div class="card" style="padding:16px 18px">
        <h2>Two-Factor Sign-In Is On <span class="pill green">Protected</span></h2>
        <p>Since {{ $user->two_factor_confirmed_at->format('j M Y') }}, signing in needs your password and the code from your authenticator app. You have <b>{{ $codesLeft }}</b> unused recovery {{ \Illuminate\Support\Str::plural('code', $codesLeft) }}.</p>
        <div class="grid g2">
            <form method="post" action="{{ route('two-factor.recovery-codes') }}">@csrf
                <h3>New Recovery Codes</h3><p class="small muted">The old codes stop working.</p>
                <label class="f">Your Password<input type="password" name="password" required></label>
                <button class="btn">Make New Codes</button>
            </form>
            <form method="post" action="{{ route('two-factor.disable') }}" onsubmit="return confirm('{{ $required ? 'Reset two-factor sign-in so you can set it up on a new phone?' : 'Switch off two-factor sign-in?' }}')">@csrf @method('delete')
                <h3>{{ $required ? 'Moving To A New Phone' : 'Switch Off' }}</h3><p class="small muted">{{ $required ? 'This clears the old phone; you then scan a new QR code.' : 'Your account is safer with it on.' }}</p>
                <label class="f">Your Password<input type="password" name="password" required></label>
                <button class="btn {{ $required ? '' : 'd' }}">{{ $required ? 'Set Up On A New Phone' : 'Switch Off' }}</button>
            </form>
        </div>
    </div>
@else
    <div class="card" style="padding:16px 18px">
        <h2>Set Up Two-Factor Sign-In @if($required)<span class="pill amber">Required</span>@endif</h2>
        <ol class="steps">
            <li><b>Install an authenticator app</b> on your phone: Google Authenticator, Microsoft Authenticator or Authy (free).</li>
            <li><b>Scan this QR code</b> in the app (Add account › Scan a QR code).
                <div class="qrbox">
                    <div class="qr" data-qr="{{ $otpauth }}" role="img" aria-label="QR code for your authenticator app"></div>
                    <div><p class="small muted" style="margin:0 0 4px">Can't scan it? Choose “Enter a setup key” and type:</p>
                        <span class="key">{{ \App\Support\TwoFactor::grouped($secret) }}</span>
                        <p class="small muted" style="margin:4px 0 0">Account: {{ $user->email }} · Time-based</p></div>
                </div></li>
            <li><b>Enter the 6-digit code</b> the app now shows for Vcloud-Kitbox Contracts.
                <form method="post" action="{{ route('two-factor.confirm') }}" style="display:flex;gap:10px;align-items:flex-end;margin-top:8px">@csrf
                    <label class="f" style="max-width:200px">Code From The App<input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123 456" required></label>
                    <button class="btn p">Switch On</button>
                </form></li>
        </ol>
    </div>
@endif
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/vendor/qrcode.js') }}"></script>
<script>
document.querySelectorAll('[data-qr]').forEach(function (el) {
  if (typeof window.qrcode !== 'function') { el.textContent = 'Type the key instead.'; return; }
  var qr = window.qrcode(0, 'M'); qr.addData(el.getAttribute('data-qr')); qr.make();
  el.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 2, scalable: true });
});
</script>
@endpush
