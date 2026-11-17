<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Services\Sites\SiteLocator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TenantFormController extends Controller
{
    public function store(Request $request, SiteLocator $locator): RedirectResponse
    {
        $site = $locator->locate($request);
        abort_if(! $site, 404);

        $pagePath = '/'.ltrim((string) $request->input('_cc_page', '/'), '/');
        $target = $pagePath === '/' ? '/?sent=1' : $pagePath.'?sent=1';

        if (trim((string) $request->input('_cc_hp')) !== '') {
            return redirect($target);
        }

        $data = [];

        foreach ($request->except(['_token', '_cc_page', '_cc_redirect', '_cc_hp']) as $key => $value) {
            if (! is_scalar($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value !== '') {
                $data[(string) $key] = mb_substr($value, 0, 2000);
            }
        }

        if ($data === []) {
            return redirect($target);
        }

        $submission = $site->submissions()->create([
            'page_path' => $pagePath,
            'data' => $data,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);

        $recipient = $site->contact_email ?: $site->user?->email;

        if ($recipient) {
            try {
                Mail::to($recipient)->send(new ContactFormMail($site, $submission));
            } catch (\Throwable $e) {
                Log::error('Could not send contact form email', [
                    'site' => $site->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect($target);
    }
}
