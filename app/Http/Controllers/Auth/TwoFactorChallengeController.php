<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);

        if (! $user || ! $user->hasEnabledTwoFactor()) {
            $request->session()->forget(['login.id', 'login.remember']);

            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge', ['email' => $user->email]);
    }

    public function store(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $this->user($request);

        if (! $user || ! $user->hasEnabledTwoFactor()) {
            $request->session()->forget(['login.id', 'login.remember']);

            return redirect()->route('login');
        }

        $key = 'two-factor:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $code = trim((string) ($data['code'] ?? ''));
        $recoveryCode = trim((string) ($data['recovery_code'] ?? ''));

        if ($code === '' && $recoveryCode === '') {
            throw ValidationException::withMessages(['code' => 'Enter an authentication code or a recovery code.']);
        }

        $valid = $code !== ''
            ? $twoFactor->verify((string) $user->two_factor_secret, $code)
            : $twoFactor->verifyRecoveryCode($user, $recoveryCode);

        if (! $valid) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'code' => 'That code is not valid.',
            ]);
        }

        RateLimiter::clear($key);

        Auth::loginUsingId($user->id, (bool) $request->session()->pull('login.remember', false));

        $request->session()->forget('login.id');
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function user(Request $request): ?User
    {
        $id = $request->session()->get('login.id');

        return is_numeric($id) ? User::find((int) $id) : null;
    }
}
