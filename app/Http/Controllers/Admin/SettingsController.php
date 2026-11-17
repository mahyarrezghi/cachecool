<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\Sites\StaticPageCache;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'sitesDomain' => Site::baseDomain(),
        ]);
    }

    public function update(Request $request, StaticPageCache $staticCache): RedirectResponse
    {
        $data = $request->validate([
            'sites_domain' => ['required', 'string', 'max:253'],
        ]);

        $domain = Site::normalizeDomain($data['sites_domain']);

        if (! $domain || ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $domain)) {
            return back()->withInput()->withErrors([
                'sites_domain' => 'Enter a valid domain without protocol or path, for example example.com.',
            ]);
        }

        Settings::set('sites_domain', $domain);
        $staticCache->forgetAll();

        return back()->with('status', 'Sites domain updated. New website URLs now use '.$domain.'.');
    }

    public function clearStaticCache(StaticPageCache $staticCache): RedirectResponse
    {
        $staticCache->forgetAll();

        return back()->with('status', 'Static page caches cleared.');
    }
}
