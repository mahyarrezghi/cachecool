<?php

namespace App\Support;

use App\Models\Site;
use App\Models\SitePage;
use Illuminate\Support\Collection;

class SiteSeo
{
    /**
     * @return array{json_ld: bool, llms_txt: bool, sitemap: bool, sitemap_index: bool}
     */
    public static function settings(Site $site): array
    {
        $settings = $site->settings['seo'] ?? [];
        $settings = is_array($settings) ? $settings : [];

        return [
            'json_ld' => self::boolean($settings, 'json_ld', true),
            'llms_txt' => self::boolean($settings, 'llms_txt', true),
            'sitemap' => self::boolean($settings, 'sitemap', true),
            'sitemap_index' => self::boolean($settings, 'sitemap_index', false),
        ];
    }

    public static function isEnabled(Site $site, string $key): bool
    {
        return self::settings($site)[$key] ?? false;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{json_ld: bool, llms_txt: bool, sitemap: bool, sitemap_index: bool}
     */
    public static function fromInput(array $input): array
    {
        return [
            'json_ld' => (bool) ($input['json_ld'] ?? false),
            'llms_txt' => (bool) ($input['llms_txt'] ?? false),
            'sitemap' => (bool) ($input['sitemap'] ?? false),
            'sitemap_index' => (bool) ($input['sitemap_index'] ?? false),
        ];
    }

    /**
     * @return Collection<int, SitePage>
     */
    public static function indexablePages(Site $site): Collection
    {
        return $site->pages()
            ->where('is_published', true)
            ->orderBy('id')
            ->get()
            ->reject(fn (SitePage $page) => (bool) $page->seo('noindex'))
            ->values();
    }

    public static function jsonLd(Site $site, SitePage $page): string
    {
        $base = rtrim($site->primaryUrl(), '/');
        $name = trim((string) $site->name) ?: $site->slug;
        $siteDescription = self::oneLine($site->description);
        $pageTitle = self::oneLine($page->seo('title') ?: $page->title) ?: $name;
        $pageDescription = self::oneLine($page->seo('description') ?: '') ?: $siteDescription;
        $pageUrl = $site->pathUrl($page->path);
        $language = str_replace('_', '-', app()->getLocale());

        $websiteId = $base.'/#website';
        $organizationId = $base.'/#organization';
        $pageId = $pageUrl.'#webpage';
        $breadcrumbId = $pageUrl.'#breadcrumb';

        $organization = [
            '@type' => 'Organization',
            '@id' => $organizationId,
            'name' => $name,
            'url' => $base.'/',
        ];

        if ($siteDescription !== '') {
            $organization['description'] = $siteDescription;
        }

        if ($logo = self::logoUrl($site)) {
            $organization['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
        }

        if ($site->contact_email) {
            $organization['email'] = $site->contact_email;
        }

        $website = [
            '@type' => 'WebSite',
            '@id' => $websiteId,
            'url' => $base.'/',
            'name' => $name,
            'publisher' => ['@id' => $organizationId],
            'inLanguage' => $language,
        ];

        if ($siteDescription !== '') {
            $website['description'] = $siteDescription;
        }

        $webPage = [
            '@type' => 'WebPage',
            '@id' => $pageId,
            'url' => $pageUrl,
            'name' => $pageTitle,
            'isPartOf' => ['@id' => $websiteId],
            'about' => ['@id' => $organizationId],
            'inLanguage' => $language,
        ];

        if ($pageDescription !== '') {
            $webPage['description'] = $pageDescription;
        }

        $breadcrumb = null;

        if ($page->path !== '/') {
            $breadcrumb = [
                '@type' => 'BreadcrumbList',
                '@id' => $breadcrumbId,
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $base.'/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $pageTitle, 'item' => $pageUrl],
                ],
            ];

            $webPage['breadcrumb'] = ['@id' => $breadcrumbId];
        }

        $graph = [$website, $organization, $webPage];

        if ($breadcrumb) {
            $graph[] = $breadcrumb;
        }

        return json_encode([
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    public static function llmsTxt(Site $site): string
    {
        $name = trim((string) $site->name) ?: $site->slug;
        $description = self::oneLine($site->description);
        $lines = ['# '.$name];

        if ($description !== '') {
            $lines[] = '';
            $lines[] = '> '.$description;
        }

        $lines[] = '';
        $lines[] = '## Pages';
        $lines[] = '';

        foreach (self::indexablePages($site) as $page) {
            $title = self::oneLine($page->seo('title') ?: $page->title) ?: 'Untitled';
            $line = '- ['.self::markdownLinkText($title).']('.$site->pathUrl($page->path).')';

            if ($pageDescription = self::oneLine($page->seo('description') ?: '')) {
                $line .= ': '.$pageDescription;
            }

            $lines[] = $line;
        }

        return implode("\n", $lines)."\n";
    }

    public static function sitemapXml(Site $site): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach (self::indexablePages($site) as $page) {
            $xml .= '  <url><loc>'.e($site->pathUrl($page->path)).'</loc>';

            if ($page->updated_at) {
                $xml .= '<lastmod>'.e($page->updated_at->toAtomString()).'</lastmod>';
            }

            $xml .= '</url>'."\n";
        }

        $xml .= '</urlset>';

        return $xml;
    }

    public static function sitemapIndexXml(Site $site): string
    {
        $lastModified = self::indexablePages($site)
            ->map(fn (SitePage $page) => $page->updated_at)
            ->filter()
            ->sortDesc()
            ->first();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        $xml .= '  <sitemap>'."\n";
        $xml .= '    <loc>'.e(rtrim($site->primaryUrl(), '/').'/sitemap-pages.xml').'</loc>'."\n";

        if ($lastModified) {
            $xml .= '    <lastmod>'.e($lastModified->toAtomString()).'</lastmod>'."\n";
        }

        $xml .= '  </sitemap>'."\n";
        $xml .= '</sitemapindex>';

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function boolean(array $settings, string $key, bool $default): bool
    {
        if (! array_key_exists($key, $settings)) {
            return $default;
        }

        return filter_var($settings[$key], FILTER_VALIDATE_BOOLEAN);
    }

    private static function logoUrl(Site $site): ?string
    {
        $logo = trim((string) ($site->settings['logo'] ?? $site->settings['footer_logo'] ?? $site->settings['favicon'] ?? ''));

        if ($logo === '') {
            return null;
        }

        return str_starts_with($logo, '/') ? rtrim($site->primaryUrl(), '/').$logo : $logo;
    }

    private static function oneLine(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    }

    private static function markdownLinkText(string $value): string
    {
        return str_replace(['\\', '[', ']'], ['\\\\', '\[', '\]'], $value);
    }
}
