<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Support\Audit;
use App\Support\Branding;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function terms(): View
    {
        return view('legal.terms', $this->data());
    }

    public function privacy(): View
    {
        return view('legal.privacy', $this->data());
    }

    public function cookies(): View
    {
        return view('legal.cookies', $this->data());
    }

    public function accept(Request $request): View|RedirectResponse
    {
        $version = $this->version();

        if ($version === null) {
            return redirect()->route('dashboard');
        }

        if ($this->accepted($request->user(), $version)) {
            return redirect()->intended(route('dashboard'));
        }

        return view('legal.accept', $this->data());
    }

    public function store(Request $request): RedirectResponse
    {
        $version = $this->version();

        if ($version === null) {
            return redirect()->route('dashboard');
        }

        $request->validate([
            'accept_terms' => ['accepted'],
        ], [
            'accept_terms.accepted' => 'Accept the Terms of Service and Privacy Policy to continue.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'terms_accepted_at' => now(),
            'terms_version' => $version,
        ])->save();

        Audit::record('legal.terms_accepted', $user, ['version' => $version]);

        return redirect()->intended(route('dashboard'));
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        $version = $this->version();
        $company = (string) (Settings::get('legal_company_name')
            ?: Settings::get('billing_company')
            ?: Branding::name());
        $contact = (string) (Settings::get('legal_contact_email')
            ?: config('mail.from.address')
            ?: 'support@example.com');

        return [
            'appName' => Branding::name(),
            'company' => $company,
            'contactEmail' => $contact,
            'jurisdiction' => (string) (Settings::get('legal_jurisdiction') ?: 'the operator jurisdiction'),
            'effectiveDate' => (string) (Settings::get('legal_effective_date') ?: 'Draft'),
            'version' => $version,
            'isDraft' => $version === null,
        ];
    }

    private function version(): ?string
    {
        $version = trim((string) Settings::get('legal_terms_version'));

        return $version === '' ? null : $version;
    }

    private function accepted(User $user, string $version): bool
    {
        return $user->terms_accepted_at !== null && $user->terms_version === $version;
    }
}
