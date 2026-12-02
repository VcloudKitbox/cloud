<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Forgot Password · Vcloud-Kitbox</title>
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="stylesheet" href="{{ asset('css/app.css') }}?v=1"><meta name="robots" content="noindex"></head>
<body class="login">
<form class="card" method="post" action="{{ route('password.email') }}">@csrf
    <img src="{{ asset('images/logo.png') }}" alt="Vcloud-Kitbox Nigeria Ltd">
    <h2 style="justify-content:center">Reset Your Password</h2>
    @if(session('ok'))<div class="flash ok">{{ session('ok') }}</div>@endif
    @if($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
    <div class="grid">
        <label class="f">Email<input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
        <button class="btn p" style="justify-content:center">Email Me a Link</button>
        <a href="{{ route('login') }}" class="small" style="text-align:center">Back to Sign In</a>
    </div>
</form>
</body></html>
