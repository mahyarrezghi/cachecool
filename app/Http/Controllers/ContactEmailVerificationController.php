<?php

namespace App\Http\Controllers;

use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactEmailVerificationController extends Controller
{
    public function verify(Request $request, Site $site): RedirectResponse
    {
        if (! $site->contact_email) {
            abort(404);
        }

        $expected = hash('sha256', strtolower(trim($site->contact_email)));

        if (! hash_equals($expected, (string) $request->query('email'))) {
            abort(403);
        }

        $site->forceFill(['contact_email_verified_at' => now()])->save();

        return redirect()
            ->route('sites.show', $site)
            ->with('status', 'Contact email verified.');
    }
}
