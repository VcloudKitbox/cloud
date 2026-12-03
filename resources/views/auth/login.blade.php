<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sign In · Vcloud-Kitbox</title>
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="stylesheet" href="{{ asset('css/app.css') }}?v=1"><meta name="robots" content="noindex"></head>
<body class="login">
<form class="card" method="post" action="{{ url('/login') }}">@csrf
    <img src="{{ asset('images/logo.png') }}" alt="Vcloud-Kitbox Nigeria Ltd">
    <h2 style="justify-content:center">Sign In</h2>
    <p class="small muted" style="text-align:center;margin:-6px 0 14px">Customers: your services, contracts and invoices. Staff: the contracts portal.</p>
    @if(session('ok'))<div class="flash ok">{{ session('ok') }}</div>@endif
    @if($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
    <div class="grid">
        <label class="f">Email<input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
        <label class="f">Password<input type="password" name="password" required autocomplete="current-password"></label>
        <label class="f check"><input type="checkbox" name="remember" value="1"> Keep Me Signed In</label>
        <button class="btn p" style="justify-content:center">Sign In</button>
        <a href="{{ route('password.request') }}" class="small" style="text-align:center">Forgot Your Password?</a>
        @if(\App\Support\Settings::bool('store.enabled') && app(\App\Services\ResellerClub::class)->configured())<a href="{{ route('store.home') }}" class="small" style="text-align:center">New here? Buy domains, hosting &amp; email online</a>@endif
    </div>
</form>
</body></html>
