<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\AdminNewUser;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Support\MailNotifier;
use App\Support\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register', [
            'termsVersion' => $this->termsVersion(),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, MailNotifier $notifier): RedirectResponse
    {
        $termsVersion = $this->termsVersion();

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'accept_terms' => $termsVersion ? ['accepted'] : ['nullable'],
        ], [
            'accept_terms.accepted' => 'Accept the Terms of Service and Privacy Policy to create an account.',
        ]);

        $user = Cache::lock('first-user-registration', 10)->block(5, function () use ($request, $termsVersion) {
            return DB::transaction(function () use ($request, $termsVersion) {
                $isFirstUser = User::query()->count() === 0;

                $user = new User([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => Hash::make($request->password),
                ]);
                $user->role = $isFirstUser ? 'admin' : 'client';

                if ($isFirstUser) {
                    $user->email_verified_at = now();
                }

                if ($termsVersion) {
                    $user->terms_accepted_at = now();
                    $user->terms_version = $termsVersion;
                }

                $user->save();

                return $user;
            });
        });

        event(new Registered($user));

        app(BillingService::class)->startFree($user);

        $notifier->toAdmins(new AdminNewUser($user), $user);

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    private function termsVersion(): ?string
    {
        $version = trim((string) Settings::get('legal_terms_version'));

        return $version === '' ? null : $version;
    }
}
