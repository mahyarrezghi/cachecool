<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Support\Audit;
use App\Support\Branding;
use App\Support\LegalDocuments;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function terms(): View
    {
        return $this->document(LegalDocuments::TERMS, 'Terms of Service');
    }

    public function privacy(): View
    {
        return $this->document(LegalDocuments::PRIVACY, 'Privacy Policy');
    }

    public function cookies(): View
    {
        return $this->document(LegalDocuments::COOKIES, 'Cookie Policy');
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
        ];
    }

    private function document(string $key, string $title): View
    {
        $data = $this->data();
        $data['title'] = $title;
        $data['html'] = LegalDocuments::html($key, [
            ':app_name' => $data['appName'],
            ':company' => $data['company'],
            ':contact_email' => $data['contactEmail'],
            ':jurisdiction' => $data['jurisdiction'],
            ':effective_date' => $data['effectiveDate'],
        ]);

        return view('legal.document', $data);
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
