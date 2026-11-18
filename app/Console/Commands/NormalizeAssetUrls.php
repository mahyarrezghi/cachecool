<?php

namespace App\Console\Commands;

use App\Models\Site;
use Illuminate\Console\Command;

class NormalizeAssetUrls extends Command
{
    protected $signature = 'sites:normalize-asset-urls {--dry-run : Report changes without saving}';

    protected $description = 'Rewrite absolute app-host storage URLs in site content to relative /storage URLs';

    public function handle(): int
    {
        $hosts = array_values(array_unique(array_filter([
            Site::appHost(),
            parse_url((string) config('app.url'), PHP_URL_HOST),
        ])));

        if ($hosts === []) {
            $this->components->warn('No app host could be detected.');

            return self::SUCCESS;
        }

        $hostPattern = implode('|', array_map(fn (string $host) => preg_quote($host, '~'), $hosts));
        $pattern = '~https?://(?:'.$hostPattern.')(?::\d+)?/storage/~i';
        $dryRun = (bool) $this->option('dry-run');
        $updated = 0;

        Site::query()->with('pages')->chunkById(50, function ($sites) use ($pattern, $dryRun, &$updated) {
            foreach ($sites as $site) {
                $settings = $this->replace($site->settings, $pattern);
                $siteChanged = $settings !== $site->settings;

                if ($siteChanged && ! $dryRun) {
                    $site->settings = $settings;
                    $site->save();
                }

                foreach ($site->pages as $page) {
                    $content = $this->replace($page->content, $pattern);
                    $seo = $this->replace($page->seo, $pattern);

                    if ($content === $page->content && $seo === $page->seo) {
                        continue;
                    }

                    $updated++;

                    if (! $dryRun) {
                        $page->content = $content;
                        $page->seo = $seo;
                        $page->save();
                    }
                }

                if ($siteChanged) {
                    $updated++;
                }
            }
        });

        $this->components->info(($dryRun ? 'Would update ' : 'Updated ').$updated.' record(s).');

        return self::SUCCESS;
    }

    private function replace(mixed $value, string $pattern): mixed
    {
        if (is_string($value)) {
            return preg_replace($pattern, '/storage/', $value) ?? $value;
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->replace($item, $pattern);
            }
        }

        return $value;
    }
}
