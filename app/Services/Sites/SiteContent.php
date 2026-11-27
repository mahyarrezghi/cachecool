<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Templates\TemplateRepository;
use App\Support\CssColor;

class SiteContent
{
    public function __construct(private TemplateRepository $templates) {}

    /**
     * @return array<string, mixed> key => value
     */
    public function valuesFor(SitePage $page): array
    {
        $fields = $this->fieldsFor($page);
        $content = $page->content ?? [];
        $values = [];

        foreach ($fields as $field) {
            if ($field['type'] === 'list') {
                $items = array_key_exists($field['key'], $content) && is_array($content[$field['key']])
                    ? $content[$field['key']]
                    : ($field['default_items'] ?? []);

                $values[$field['key']] = $this->listValues($page, $field, $items);

                continue;
            }

            $value = array_key_exists($field['key'], $content)
                ? $content[$field['key']]
                : $field['default'];

            if ($field['type'] === 'image' && is_array($value)) {
                $value = $this->resolveImageSrc($page, $value);
            }

            $values[$field['key']] = $value;
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    private function listValues(SitePage $page, array $field, array $items): array
    {
        $values = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $variant = $this->listVariant($field, is_string($item['_variant'] ?? null) ? $item['_variant'] : null);

            if ($variant === null) {
                continue;
            }

            $row = ['_variant' => $variant['id']];

            foreach ($variant['fields'] as $sub) {
                if ($sub['type'] === 'list') {
                    $nested = array_key_exists($sub['key'], $item) && is_array($item[$sub['key']])
                        ? $item[$sub['key']]
                        : ($sub['default_items'] ?? []);

                    $row[$sub['key']] = $this->listValues($page, $sub, $nested);

                    continue;
                }

                $value = array_key_exists($sub['key'], $item) ? $item[$sub['key']] : $sub['default'];

                if ($sub['type'] === 'image' && is_array($value)) {
                    $value = $this->resolveImageSrc($page, $value);
                }

                $row[$sub['key']] = $value;
            }

            $values[] = $row;
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>|null
     */
    private function listVariant(array $field, ?string $id): ?array
    {
        foreach ($field['variants'] ?? [] as $variant) {
            if ($variant['id'] === $id) {
                return $variant;
            }
        }

        return $field['variants'][0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function resolveImageSrc(SitePage $page, array $value): array
    {
        $src = trim((string) ($value['src'] ?? ''));

        if ($src === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|/)#i', $src)) {
            return $value;
        }

        preg_match('/^([^?#]+)([?#].*)?$/', $src, $matches);
        $path = $matches[1] ?? $src;
        $suffix = $matches[2] ?? '';

        $dir = dirname(str_replace('\\', '/', $page->template_file));
        $path = $this->normalizePath(($dir === '.' ? '' : $dir.'/').$path);
        $template = $page->site->template_slug;

        if (! $this->templates->fileExists($template, $path)) {
            return $value;
        }

        $value['src'] = $this->templates->assetUrl($template, $path).$suffix;

        return $value;
    }

    private function normalizePath(string $path): string
    {
        $segments = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fieldsFor(SitePage $page): array
    {
        $site = $page->site;

        return $this->templates->schema($site->template_slug, $page->template_file)['fields'];
    }

    /**
     * @return list<array{key: string, label: string, default: string, value: string}>
     */
    public function colorsFor(Site $site, SitePage $page): array
    {
        $saved = $site->settings['colors'] ?? [];
        $saved = is_array($saved) ? $saved : [];

        return array_map(function (array $color) use ($saved) {
            $value = CssColor::sanitize(is_string($saved[$color['key']] ?? null) ? $saved[$color['key']] : null);

            return $color + ['value' => $value ?? $color['default']];
        }, $this->templates->colors($site->template_slug, $page->template_file));
    }

    /**
     * @param  array<string, mixed>  $colors
     */
    public function saveColors(Site $site, SitePage $page, array $colors): void
    {
        $palette = collect($this->templates->colors($site->template_slug, $page->template_file))->keyBy('key');
        $clean = [];

        foreach ($colors as $key => $value) {
            $default = $palette->get($key);

            if (! is_string($key) || ! $default || ! is_string($value)) {
                continue;
            }

            $value = CssColor::sanitize($value);

            if ($value === null || $value === $default['default']) {
                continue;
            }

            $clean[$key] = $value;
        }

        $settings = $site->settings ?? [];

        if ($clean === []) {
            unset($settings['colors']);
        } else {
            $settings['colors'] = $clean;
        }

        $site->settings = $settings;
        $site->save();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(SitePage $page, array $values, bool $shared = false): void
    {
        $site = $page->site;
        $fields = collect($this->fieldsFor($page))->keyBy('key');
        $clean = [];

        foreach ($values as $key => $value) {
            $field = $fields->get($key);

            if (! $field) {
                continue;
            }

            $clean[$key] = $this->cleanValue($field, $value);
        }

        $content = array_merge($page->content ?? [], array_filter($clean, fn ($value) => $value !== null));
        $page->content = array_intersect_key($content, $fields->all());
        $page->saveQuietly();

        if ($shared) {
            foreach ($site->pages()->where('id', '!=', $page->id)->get() as $other) {
                $otherFields = collect($this->fieldsFor($other))->keyBy('key');
                $sharedValues = [];

                foreach ($clean as $key => $value) {
                    $ownField = $fields->get($key);
                    $otherField = $otherFields->get($key);

                    if (! $ownField || ! $otherField) {
                        continue;
                    }

                    if (($ownField['type'] ?? '') === 'list') {
                        if ($otherField['type'] === 'list' && ($ownField['shared'] ?? false)) {
                            $sharedValues[$key] = $value;
                        }

                        continue;
                    }

                    if ($ownField['default'] === $otherField['default']) {
                        $sharedValues[$key] = $value;
                    }
                }

                if ($sharedValues === []) {
                    continue;
                }

                $other->content = array_merge($other->content ?? [], $sharedValues);
                $other->saveQuietly();
            }
        }

        $site->touchQuietly();

        if ($shared) {
            app(StaticPageCache::class)->forgetForSiteId($site->id);

            return;
        }

        app(StaticPageCache::class)->forgetPage($site->id, $page->path);
    }

    /**
     * @param  array<string, mixed>  $seo
     */
    public function saveSeo(SitePage $page, array $seo): void
    {
        $existing = $page->seo ?? [];

        $page->seo = array_filter([
            'title' => trim((string) ($seo['title'] ?? '')),
            'description' => trim((string) ($seo['description'] ?? '')),
            'og_image' => $this->cleanAssetUrl((string) ($seo['og_image'] ?? '')),
            'noindex' => (bool) ($seo['noindex'] ?? false),
        ], fn ($value) => $value !== '' && $value !== false);

        if (($existing['noindex'] ?? false) && ! ($seo['noindex'] ?? false)) {
            unset($page->seo['noindex']);
        }

        $page->saveQuietly();
        $page->site->touchQuietly();

        app(StaticPageCache::class)->forgetPage($page->site_id, $page->path);
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function cleanValue(array $field, mixed $value): mixed
    {
        return match ($field['type']) {
            'text' => is_scalar($value) ? mb_substr((string) $value, 0, 20000) : null,
            'link' => $this->cleanLink(is_scalar($value) ? (string) $value : ''),
            'image' => $this->cleanImage(is_array($value) ? $value : []),
            'price' => $this->cleanPrice($field, $value),
            'list' => $this->cleanList($field, $value),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function cleanPrice(array $field, mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        if (! is_finite($number)) {
            return null;
        }

        $min = (float) ($field['min'] ?? 0);
        $max = (float) ($field['max'] ?? 1000000);

        return round(min(max($number, $min), $max), 4);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<array<string, mixed>>|null
     */
    private function cleanList(array $field, mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $items = [];
        $max = (int) ($field['max_items'] ?? 50);

        foreach (array_slice(array_values($value), 0, $max) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $variant = $this->listVariant($field, is_string($item['_variant'] ?? null) ? $item['_variant'] : null);

            if ($variant === null) {
                continue;
            }

            $clean = ['_variant' => $variant['id']];

            foreach ($variant['fields'] as $sub) {
                if (! array_key_exists($sub['key'], $item)) {
                    continue;
                }

                $cleanValue = $this->cleanValue($sub, $item[$sub['key']]);

                if ($cleanValue !== null) {
                    $clean[$sub['key']] = $cleanValue;
                }
            }

            $items[] = $clean;
        }

        return $items;
    }

    private function cleanLink(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if ($this->rejectsScheme($value, ['http', 'https', 'mailto', 'tel'])) {
            return null;
        }

        return mb_substr($value, 0, 2048);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{src: string, alt: string}|null
     */
    private function cleanImage(array $value): ?array
    {
        $src = $this->cleanAssetUrl((string) ($value['src'] ?? ''));
        $alt = mb_substr(trim((string) ($value['alt'] ?? '')), 0, 500);

        if ($src === null) {
            return null;
        }

        if ($src === '') {
            return ['src' => '', 'alt' => $alt];
        }

        return ['src' => $src, 'alt' => $alt];
    }

    private function cleanAssetUrl(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if ($this->rejectsScheme($value, ['http', 'https'])) {
            return null;
        }

        return mb_substr($value, 0, 2048);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function rejectsScheme(string $value, array $allowed): bool
    {
        $probe = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $value) ?? $value);

        if (! preg_match('/^([a-z][a-z0-9+.-]*):/', $probe, $matches)) {
            return false;
        }

        return ! in_array($matches[1], $allowed, true);
    }
}
