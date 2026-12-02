<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Activity;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Two-factor sign-in with an authenticator app: after the password, a 6-digit code (or a one-time recovery code);
 * the device can be trusted for 30 days. Set up, new recovery codes and moving to a new phone under Two-Factor Sign-In;
 * the Owner can reset it for someone who has lost their phone.
 */
class TwoFactorController extends Controller
{
    private const PENDING_MINUTES = 10;
    private const MAX_FAILS = 8;

    /** After a correct password: sign in now, or ask for the code first. */
    public static function afterPassword(Request $r, User $user, bool $remember): RedirectResponse
    {
        if ($user->hasTwoFactor() && !TwoFactor::trusts($r->cookie(TwoFactor::TRUST_COOKIE), $user)) {
            $r->session()->regenerate();
            $r->session()->put('two_factor.pending', ['id' => $user->id, 'remember' => $remember, 'at' => time(), 'fails' => 0]);
            return redirect()->route('two-factor.challenge');
        }
        return self::complete($r, $user, $remember, 'signed in');
    }

    private static function complete(Request $r, User $user, bool $remember, string $how): RedirectResponse
    {
        Auth::login($user, $remember);
        $r->session()->forget('two_factor.pending');
        $r->session()->regenerate();
        Activity::log($how);
        return redirect()->intended(route($user->isCustomer() ? 'customer.home' : 'dashboard'));
    }

    public function challenge(Request $r): View|RedirectResponse
    {
        if (!$this->pendingUser($r)) return redirect()->route('login')->withErrors(['email' => 'Please sign in again.']);
        return view('auth.two-factor-challenge', ['trustDays' => (int) config('security.two_factor.trust_days', 30)]);
    }

    public function verify(Request $r): RedirectResponse
    {
        $user = $this->pendingUser($r);
        if (!$user) return redirect()->route('login')->withErrors(['email' => 'That took too long — please sign in again.']);
        $data = $r->validate(['code' => 'nullable|string|max:20', 'recovery_code' => 'nullable|string|max:40']);
        $key = '2fa|' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Wait ' . RateLimiter::availableIn($key) . ' seconds and try again.']);
        }
        $how = null;
        if (filled($data['recovery_code'] ?? null)) {
            if (TwoFactor::useRecoveryCode($user, $data['recovery_code'])) $how = 'signed in with a recovery code';
        } elseif (filled($data['code'] ?? null)) {
            $step = TwoFactor::verify((string) $user->two_factor_secret, $data['code'], $user->two_factor_last_step !== null ? (int) $user->two_factor_last_step : null);
            if ($step !== null) { $user->forceFill(['two_factor_last_step' => $step])->save(); $how = 'signed in'; }
        }
        if (!$how) {
            RateLimiter::hit($key, 60);
            $pending = $r->session()->get('two_factor.pending');
            $pending['fails'] = (int) ($pending['fails'] ?? 0) + 1;
            if ($pending['fails'] >= self::MAX_FAILS) {
                $r->session()->forget('two_factor.pending');
                return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Sign in again with your password.']);
            }
            $r->session()->put('two_factor.pending', $pending);
            $rec = filled($data['recovery_code'] ?? null);
            throw ValidationException::withMessages([$rec ? 'recovery_code' : 'code' => $rec ? 'That recovery code is not valid or has already been used.' : 'That code is not right. Use the current 6-digit code from your authenticator app.']);
        }
        RateLimiter::clear($key);
        $response = self::complete($r, $user, (bool) ($r->session()->get('two_factor.pending')['remember'] ?? false), $how);
        if ($r->boolean('trust_device')) {
            $days = max(1, (int) config('security.two_factor.trust_days', 30));
            $expires = now()->addDays($days)->timestamp;
            $response->withCookie(cookie(TwoFactor::TRUST_COOKIE, TwoFactor::trustToken($user, $expires), $days * 1440, null, null, null, true, false, 'lax'));
        }
        if ($how !== 'signed in' && TwoFactor::recoveryCodesLeft($user) <= 2) {
            $response->with('warn', 'You have ' . TwoFactor::recoveryCodesLeft($user) . ' recovery codes left. Make new ones under Two-Factor Sign-In.');
        }
        return $response;
    }

    private function pendingUser(Request $r): ?User
    {
        $p = $r->session()->get('two_factor.pending');
        if (!is_array($p) || empty($p['id']) || (time() - (int) ($p['at'] ?? 0)) > self::PENDING_MINUTES * 60) return null;
        $user = User::where('id', $p['id'])->where('active', true)->first();
        return $user && $user->hasTwoFactor() ? $user : null;
    }

    // ---- my account
    public function show(Request $r): View
    {
        $user = $r->user();
        $secret = null;
        if (!$user->hasTwoFactor()) {
            $secret = $r->session()->get('two_factor.setup_secret') ?: TwoFactor::newSecret();
            $r->session()->put('two_factor.setup_secret', $secret);
        }
        return view('account.two-factor', [
            'user' => $user, 'secret' => $secret, 'otpauth' => $secret ? TwoFactor::otpauthUrl($user->email, $secret) : null,
            'required' => $user->requiresTwoFactor(), 'codesLeft' => $user->hasTwoFactor() ? TwoFactor::recoveryCodesLeft($user) : 0,
            'newCodes' => $r->session()->get('two_factor.new_codes'),
        ]);
    }

    public function confirm(Request $r): RedirectResponse
    {
        $user = $r->user();
        $r->validate(['code' => 'required|string|max:20'], ['code.required' => 'Enter the 6-digit code your authenticator app shows.']);
        if ($user->hasTwoFactor()) return redirect()->route('two-factor.show');
        $secret = (string) $r->session()->get('two_factor.setup_secret');
        $step = $secret !== '' ? TwoFactor::verify($secret, (string) $r->input('code')) : null;
        if ($step === null) throw ValidationException::withMessages(['code' => 'That code does not match. Check the phone\'s time is set automatically, then enter the code currently shown.']);
        [$plain, $hashes] = TwoFactor::newRecoveryCodes();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step, 'two_factor_recovery_codes' => json_encode($hashes)])->save();
        $r->session()->forget('two_factor.setup_secret');
        Activity::log('switched on two-factor sign-in', $user);
        return redirect()->route('two-factor.show')->with('two_factor.new_codes', $plain)->with('ok', 'Two-factor sign-in is on. Save your recovery codes now — they are shown only once.');
    }

    public function recoveryCodes(Request $r): RedirectResponse
    {
        $user = $r->user();
        $this->checkPassword($r);
        abort_unless($user->hasTwoFactor(), 422);
        [$plain, $hashes] = TwoFactor::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => json_encode($hashes)])->save();
        Activity::log('made new two-factor recovery codes', $user);
        return redirect()->route('two-factor.show')->with('two_factor.new_codes', $plain)->with('ok', 'New recovery codes made. The old ones no longer work.');
    }

    /** Start again on a new phone (or switch off, where it is not required). */
    public function disable(Request $r): RedirectResponse
    {
        $user = $r->user();
        $this->checkPassword($r);
        $this->clear($user);
        $r->session()->forget('two_factor.setup_secret');
        Activity::log($user->requiresTwoFactor() ? 'reset two-factor sign-in (new phone)' : 'switched off two-factor sign-in', $user);
        return redirect()->route('two-factor.show')->withCookie(cookie()->forget(TwoFactor::TRUST_COOKIE))
            ->with('ok', $user->requiresTwoFactor() ? 'Scan the new QR code with your new phone to finish.' : 'Two-factor sign-in is off.');
    }

    /** The Owner resets it for someone who has lost their phone and recovery codes. */
    public function reset(Request $r, User $user): RedirectResponse
    {
        abort_unless($r->user()->canDo('settings'), 403);
        if ($r->user()->id === $user->id) return back()->withErrors(['user' => 'Use Two-Factor Sign-In on your own account instead.']);
        $this->clear($user);
        Activity::log('reset two-factor sign-in', $user, $user->email);
        return back()->with('ok', "Two-factor sign-in reset for {$user->name}. They set it up again at their next sign-in.");
    }

    private function clear(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
    }

    private function checkPassword(Request $r): void
    {
        $r->validate(['password' => 'required|string'], ['password.required' => 'Enter your password to confirm.']);
        if (!Hash::check((string) $r->input('password'), (string) $r->user()->password)) throw ValidationException::withMessages(['password' => 'That password is not right.']);
    }
}
