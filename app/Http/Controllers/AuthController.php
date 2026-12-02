<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function form()
    {
        if (Auth::check()) return redirect()->route(Auth::user()->isCustomer() ? 'customer.home' : 'dashboard');
        return view('auth.login');
    }

    public function login(Request $r)
    {
        $cred = $r->validate(['email' => 'required|email', 'password' => 'required']);
        $cred['email'] = strtolower($cred['email']);
        if (!Auth::validate($cred + ['active' => true])) {
            return back()->withInput($r->only('email'))->withErrors(['email' => 'Those details are not correct, or the account is inactive.']);
        }
        $user = User::where('email', $cred['email'])->where('active', true)->firstOrFail();
        if ($user->isCustomer() && (!$user->customer || $user->customer->status === 'archived')) return back()->withErrors(['email' => 'This account is closed. Please contact Vcloud-Kitbox.']);
        $user->forceFill(['last_login_at' => now()])->save();
        return \App\Http\Controllers\Auth\TwoFactorController::afterPassword($r, $user, $r->boolean('remember'));
    }

    public function logout(Request $r)
    {
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function forgot() { return view('auth.forgot'); }

    /** Always the same answer, so the form cannot be used to find out who has an account. */
    public function sendLink(Request $r)
    {
        $r->validate(['email' => 'required|email']);
        $u = User::where('email', strtolower($r->email))->where('active', true)->first();
        if ($u) self::mailLink($u, false);
        return back()->with('ok', 'If that address has an account, a link to set a new password is on its way.');
    }

    /** Email a one-time link to set a password: an invitation (valid 7 days) or a reset (valid 60 minutes). */
    public static function mailLink(User $u, bool $invite): void
    {
        $token = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(['email' => $u->email], ['token' => Hash::make($token), 'created_at' => now()]);
        $url = route('password.reset', ['token' => $token, 'email' => $u->email]);
        if ($invite) {
            $u->forceFill(['invited_at' => now()])->save();
            Notifier::send($u->email, $u->isCustomer() ? 'Your Vcloud-Kitbox Customer Account' : 'Your Vcloud-Kitbox Contracts Portal Account', array_filter([
                'Hello ' . Str::before($u->name, ' ') . ',',
                $u->isCustomer()
                    ? 'An account has been opened for you in the Vcloud-Kitbox customer area for ' . $u->customer?->name . '. There you can see your services and contracts, view and pay invoices, save a card for automatic payments and send us requests.'
                    : 'An account has been opened for you in the Vcloud-Kitbox Contracts Portal (' . (User::ROLES[$u->role] ?? $u->role) . ').',
                'Use the button below to choose your password. The link works once and expires in 7 days.',
            ]), $url, 'Set My Password');
        } else {
            Notifier::send($u->email, 'Reset Your Vcloud-Kitbox Password', ['Someone asked to reset the password for this account. If it was you, use the button below within 60 minutes. If not, ignore this email.'], $url, 'Set a New Password');
        }
    }

    public function resetForm(Request $r, string $token) { return view('auth.reset', ['token' => $token, 'email' => $r->query('email')]); }

    public function reset(Request $r)
    {
        $data = $r->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(10)->letters()->numbers()]]);
        $row = DB::table('password_reset_tokens')->where('email', strtolower($data['email']))->first();
        $u = User::where('email', strtolower($data['email']))->where('active', true)->first();
        $ttl = $u && $u->invited_at && !$u->last_login_at ? 7 * 1440 : 60;
        if (!$row || !$u || !Hash::check($data['token'], $row->token) || now()->diffInMinutes($row->created_at, true) > $ttl) {
            return back()->withErrors(['email' => 'That link is not valid or has expired. Ask for a new one.']);
        }
        $u->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        DB::table('password_reset_tokens')->where('email', $u->email)->delete();
        \App\Services\Activity::log('set a password', $u);
        return redirect()->route('login')->with('ok', 'Password saved. Sign in with it now.');
    }
}
