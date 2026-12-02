@extends('layouts.app', ['title' => 'Staff Users'])
@section('subtitle')Customer contacts are managed on each customer's page.@endsection
@section('content')
<div class="card flush">
    <table class="t">
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Two-Factor</th><th>Last Sign-In</th><th></th></tr></thead>
        @foreach($users as $u)
            <tr><td colspan="6" style="padding:0">
                <form method="post" action="{{ route('users.update', $u) }}" class="user-row">@csrf @method('put')
                    <input name="name" value="{{ $u->name }}" required>
                    <span class="small">{{ $u->email }}</span>
                    <select name="role">@foreach(\Illuminate\Support\Arr::except(\App\Models\User::ROLES, 'customer') as $k => $v)<option value="{{ $k }}" @selected($u->role === $k)>{{ $v }}</option>@endforeach</select>
                    <span class="small">{!! $u->hasTwoFactor() ? '<span class="pill green">On</span>' : '<span class="pill amber">Not Set Up</span>' !!}</span>
                    <span class="small muted">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</span>
                    <label class="small"><input type="checkbox" name="active" value="1" @checked($u->active)> Active</label>
                    <button class="btn s">Save</button>
                </form>
                @if($u->hasTwoFactor() && $u->id !== auth()->id())<form method="post" action="{{ route('users.two-factor-reset', $u) }}" style="padding:0 18px 8px" onsubmit="return confirm('Reset two-factor sign-in for {{ addslashes($u->name) }}?')">@csrf<button class="link small">Reset two-factor (lost phone)</button></form>@endif
            </td></tr>
        @endforeach
    </table>
</div>
<form method="post" action="{{ route('users.store') }}" class="card">@csrf
    <h2>{{ icon('plus') }} Add a Staff User</h2>
    <div class="grid g4"><label class="f">Name<input name="name" required></label><label class="f">Email<input type="email" name="email" required></label>
        <label class="f">Role<select name="role">@foreach(\Illuminate\Support\Arr::except(\App\Models\User::ROLES, 'customer') as $k => $v)<option value="{{ $k }}" @selected($k === 'manager')>{{ $v }}</option>@endforeach</select></label>
        <div class="f" style="align-self:end"><button class="btn p">Add and Email Invitation</button></div></div>
    <p class="small muted" style="margin-top:10px">Administrator: everything. Contracts Manager: customers, contracts, plans, billing and requests. Billing Officer: billing runs, charges, invoices, card charges and requests. Read Only: view.</p>
</form>
@endsection
