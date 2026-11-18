<?php

namespace App\Http\Controllers;

use App\Services\Auth\TwoFactorAuthentication;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    public function enable(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasEnabledTwoFactor()) {
            return back()->withErrors(['two_factor' => 'Two-factor authentication is already enabled.']);
        }

        $user->forceFill([
            'two_factor_secret' => $twoFactor->generateSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Audit::record('security.two_factor_setup_started', $user);

        return redirect()
            ->route('profile.edit')
            ->with('status', 'Scan the QR code, then confirm with a 6-digit code.');
    }

    public function confirm(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $user = $request->user();

        if (blank($user->two_factor_secret)) {
            throw ValidationException::withMessages(['code' => 'Start two-factor setup first.']);
        }

        $codes = $twoFactor->confirm($user, $data['code']);

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is not valid. Try the current code from your authenticator app.']);
        }

        Audit::record('security.two_factor_enabled', $user);

        return redirect()
            ->route('profile.edit')
            ->with('status', 'Two-factor authentication is enabled.')
            ->with('two_factor_recovery_codes', $codes);
    }

    public function cancel(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $twoFactor->disable($request->user());

        return redirect()
            ->route('profile.edit')
            ->with('status', 'Two-factor setup cancelled.');
    }

    public function disable(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $twoFactor->disable($request->user());

        Audit::record('security.two_factor_disabled', $request->user());

        return redirect()
            ->route('profile.edit')
            ->with('status', 'Two-factor authentication is disabled.');
    }
}
