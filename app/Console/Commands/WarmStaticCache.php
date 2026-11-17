<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use Illuminate\Console\Command;

class WarmStaticCache extends Command
{
    protected $signature = 'sites:static-cache {site? : Site UUID or slug} {--clear : Remove cached files instead of warming}';

    protected $description = 'Render published website pages to static HTML files, or clear the cache';

    public function handle(StaticPageCache $cache, Renderer $renderer): int
    {
        if (! $cache->enabled()) {
            $this->components->warn('Static page cache is disabled (STATIC_CACHE_ENABLED=false).');

            return self::SUCCESS;
        }

        $site = null;

        if ($slug = $this->argument('site')) {
            $site = Site::query()->where('uuid', $slug)->orWhere('slug', $slug)->first();

            if (! $site) {
                $this->components->error('No website found for "'.$slug.'".');

                return self::FAILURE;
            }
        }

        if ($this->option('clear')) {
            if ($site) {
                $cache->forgetSite($site);
                $this->components->info('Static cache cleared for '.$site->name.'.');
            } else {
                $cache->forgetAll();
                $this->components->info('Static cache cleared for all websites.');
            }

            return self::SUCCESS;
        }

        $sites = $site ? collect([$site]) : Site::query()->orderBy('id')->get();

        if ($sites->isEmpty()) {
            $this->components->warn('No websites found.');

            return self::SUCCESS;
        }

        $totalFiles = 0;

        foreach ($sites as $website) {
            $result = $cache->warm($website, $renderer);
            $totalFiles += $result['files'];

            $this->components->info(
                $website->name.': '.$result['pages'].' pages across '.count($cache->hostsFor($website)).' hosts'
            );
        }

        $this->components->info('Wrote '.$totalFiles.' static files.');

        return self::SUCCESS;
    }
}
