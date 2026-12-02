@extends('customer.layout', ['title' => 'My Account'])
@section('content')
<h1 class="gp-h1">My Account</h1>
<section class="gp-card">
    <form method="post" action="{{ route('customer.account.update') }}" class="req-form">@csrf @method('put')
        <label class="gp-label">Name<input name="name" value="{{ old('name', $u->name) }}" required></label>
        <label class="gp-label">Phone<input name="phone" value="{{ old('phone', $u->phone) }}"></label>
        <label class="gp-label">Email<input value="{{ $u->email }}" disabled></label><div></div>
        <label class="gp-label">Current Password<input type="password" name="current_password" autocomplete="current-password"><span class="gp-fine">Only to change your password.</span></label><div></div>
        <label class="gp-label">New Password<input type="password" name="password" autocomplete="new-password"></label>
        <label class="gp-label">Repeat New Password<input type="password" name="password_confirmation" autocomplete="new-password"></label>
        <div><button class="gp-btn p">Save</button></div>
    </form>
</section>
<section class="gp-card"><h2>Two-Factor Sign-In</h2>
    <p>{{ $u->hasTwoFactor() ? 'On: you sign in with your password and a code from your phone.' : 'Add a code from your phone to your password, so a stolen password alone cannot open your account.' }}</p>
    <a class="gp-btn s" href="{{ route('two-factor.show') }}">{{ $u->hasTwoFactor() ? 'Manage' : 'Set Up' }}</a></section>
@endsection
