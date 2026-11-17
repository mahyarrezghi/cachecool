<?php

namespace App\Services\Sites;

use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SiteLocator
{
    public function locate(Request $request): ?Site
    {
        $host = $this->normalizeHost($request->getHost());
        $base = $this->normalizeHost(Site::baseDomain());

        if ($host === '' || $host === $base) {
            return null;
        }

        $id = Cache::remember('site-host:'.$host, 120, function () use ($host, $base) {
            $candidate = Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host;

            $site = Site::query()->where('custom_domain', $candidate)->first();

            if (! $site && str_ends_with($host, '.'.$base)) {
                $prefix = substr($host, 0, -strlen('.'.$base));

                if ($prefix !== '' && ! str_contains($prefix, '.')) {
                    $site = Site::query()->where('slug', $prefix)->first();
                }
            }

            return $site?->id ?? 0;
        });

        return $id ? Site::find($id) : null;
    }

    public function forget(Site $site): void
    {
        $base = $this->normalizeHost(Site::baseDomain());

        Cache::forget('site-host:'.$this->normalizeHost($site->slug.'.'.$base));

        if ($site->custom_domain) {
            Cache::forget('site-host:'.Site::normalizeDomain($site->custom_domain));
        }
    }

    public function isAppHost(Request $request): bool
    {
        return $this->locate($request) === null;
    }

    private function normalizeHost(?string $host): string
    {
        return Str::lower(rtrim(trim((string) $host), '.'));
    }
}
