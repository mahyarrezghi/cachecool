<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use App\Support\CronTokens;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(StaticPageCache $cache): View
    {
        $cacheSites = Site::query()
            ->with('user')
            ->withCount(['pages as published_pages_count' => fn ($query) => $query->where('is_published', true)])
            ->orderBy('name')
            ->get()
            ->map(fn (Site $site) => [
                'site' => $site,
                'stats' => $cache->statsFor($site),
                'published' => (int) $site->published_pages_count,
            ]);

        $cronTasks = collect((array) config('cron.tasks', []))->map(function (array $task, string $key): array {
            return [
                'key' => $key,
                'label' => (string) ($task['label'] ?? $key),
                'description' => (string) ($task['description'] ?? ''),
                'url' => route('cron.run', ['token' => CronTokens::tokenFor($key)]),
            ];
        })->values();

        return view('admin.settings', [
            'sitesDomain' => Site::baseDomain(),
            'cacheSites' => $cacheSites,
            'cacheTotals' => $cache->totals(),
            'cacheEnabled' => $cache->enabled(),
            'cacheMaxAge' => $cache->maxAge(),
            'cronTasks' => $cronTasks,
        ]);
    }

    public function updateCache(Request $request, StaticPageCache $cache): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'max_age' => ['required', 'integer', 'min:0', 'max:86400'],
        ]);

        $enabled = $request->boolean('enabled');

        Settings::set('static_cache_enabled', $enabled ? '1' : '0');
        Settings::set('static_cache_max_age', (string) $data['max_age']);

        if ($enabled) {
            $cache->ensureHeadersFile();
        } else {
            $cache->forgetAll();
        }

        return $this->cacheTabRedirect('Cache settings saved.');
    }

    public function regenerateCronToken(string $task): RedirectResponse
    {
        abort_unless(array_key_exists($task, (array) config('cron.tasks', [])), 404);

        CronTokens::regenerate($task);

        return redirect()
            ->to(route('admin.settings.edit').'#maintenance')
            ->with('status', 'Cron token regenerated. Update the cPanel command for this task.');
    }

    public function rebuildCacheSite(Site $site, StaticPageCache $cache, Renderer $renderer): RedirectResponse
    {
        $result = $cache->warm($site, $renderer);

        return $this->cacheTabRedirect($site->name.': rebuilt '.$result['files'].' files for '.$result['pages'].' pages.');
    }

    public function clearCacheSite(Site $site, StaticPageCache $cache): RedirectResponse
    {
        $cache->forgetSite($site);

        return $this->cacheTabRedirect('Cache cleared for '.$site->name.'.');
    }

    public function rebuildCacheAll(StaticPageCache $cache, Renderer $renderer): RedirectResponse
    {
        $files = 0;
        $pages = 0;

        foreach (Site::query()->orderBy('id')->get() as $site) {
            $result = $cache->warm($site, $renderer);
            $files += $result['files'];
            $pages += $result['pages'];
        }

        return $this->cacheTabRedirect('Rebuilt '.$files.' files for '.$pages.' pages.');
    }

    public function clearCacheAll(StaticPageCache $cache): RedirectResponse
    {
        $cache->forgetAll();

        return $this->cacheTabRedirect('Static page caches cleared.');
    }

    private function cacheTabRedirect(string $message): RedirectResponse
    {
        return redirect()
            ->to(route('admin.settings.edit').'#cache')
            ->with('status', $message);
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
}
