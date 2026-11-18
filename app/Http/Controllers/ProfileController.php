<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Auth\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request, TwoFactorAuthentication $twoFactor): View
    {
        $user = $request->user();
        $pending = filled($user->two_factor_secret) && ! $user->two_factor_confirmed_at;

        return view('profile.edit', [
            'user' => $user,
            'twoFactorEnabled' => $user->hasEnabledTwoFactor(),
            'twoFactorPending' => $pending,
            'twoFactorQrCode' => $pending ? $twoFactor->qrCodeSvg($user, (string) $user->two_factor_secret) : null,
            'twoFactorSecret' => $pending ? (string) $user->two_factor_secret : null,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());
        $emailChanged = $request->user()->isDirty('email');

        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($emailChanged) {
            $request->user()->sendEmailVerificationNotification();
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->isAdmin() && User::query()->where('role', 'admin')->whereKeyNot($user->id)->doesntExist()) {
            return back()->withErrors(
                ['account' => 'You cannot delete the last admin account.'],
                'userDeletion'
            );
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
