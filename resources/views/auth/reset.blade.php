<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Set Password · Vcloud-Kitbox</title>
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="stylesheet" href="{{ asset('css/app.css') }}?v=1"><meta name="robots" content="noindex"></head>
<body class="login">
<form class="card" method="post" action="{{ route('password.update') }}">@csrf
    <img src="{{ asset('images/logo.png') }}" alt="Vcloud-Kitbox Nigeria Ltd">
    <h2 style="justify-content:center">Choose Your Password</h2>
    @if($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="grid">
        <label class="f">Email<input type="email" name="email" value="{{ old('email', $email) }}" required></label>
        <label class="f">New Password<input type="password" name="password" required minlength="10" autocomplete="new-password"><span class="hint">At least 10 characters, with letters and numbers.</span></label>
        <label class="f">Repeat Password<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
        <button class="btn p" style="justify-content:center">Save Password</button>
    </div>
</form>
</body></html>
