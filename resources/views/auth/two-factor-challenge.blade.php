<!DOCTYPE html>
<html lang="en"><head>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}?v=2"><link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}?v=2"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Two-Factor Sign-In · Vcloud-Kitbox Contracts</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=30"></head>
<body class="login">
<form class="card" method="post" action="{{ route('two-factor.verify') }}">@csrf
    <img src="{{ asset('images/logo.png') }}" alt="Vcloud-Kitbox Nigeria Ltd">
    <h2 style="justify-content:center">Two-Factor Sign-In</h2>
    @if($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
    <div class="grid">
        <div id="tf-code" @if($errors->has('recovery_code')) hidden @endif>
            <p class="small muted" style="margin:0 0 6px">Open your authenticator app and enter the 6-digit code for Vcloud-Kitbox Contracts.</p>
            <label class="f">Authentication Code<input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" placeholder="123 456" autofocus></label>
        </div>
        <div id="tf-rec" @unless($errors->has('recovery_code')) hidden @endunless>
            <p class="small muted" style="margin:0 0 6px">Lost your phone? Enter one of the recovery codes you saved. Each works once.</p>
            <label class="f">Recovery Code<input name="recovery_code" type="text" autocomplete="off" placeholder="ABCDE-12345"></label>
        </div>
        <label class="f check"><input type="checkbox" name="trust_device" value="1"> Trust This Device For {{ $trustDays }} Days</label>
        <button class="btn p" style="justify-content:center">Verify And Sign In</button>
        <p class="small" style="text-align:center;margin:0"><a href="#" onclick="var a=document.getElementById('tf-code'),b=document.getElementById('tf-rec');a.hidden=!a.hidden;b.hidden=!b.hidden;return false;">Use A Recovery Code Instead</a> · <a href="{{ route('login') }}">Back To Sign In</a></p>
    </div>
</form>
</body></html>
