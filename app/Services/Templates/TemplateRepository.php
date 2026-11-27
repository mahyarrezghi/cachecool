<?php

namespace App\Services\Templates;

use App\Support\CssColor;
use App\Support\Settings;
use Illuminate\Support\Str;

class TemplateRepository
{
    private const DISABLED_KEY = 'disabled_templates';

    private const SCHEMA_VERSION = 2;

    private array $memo = [];

    public function basePath(): string
    {
        return config('sites.templates_path');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        if (isset($this->memo['all'])) {
            return $this->memo['all'];
        }

        $templates = [];
        $base = $this->basePath();

        if (is_dir($base)) {
            foreach (scandir($base) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.') || str_starts_with($entry, '_')) {
                    continue;
                }

                if (! is_dir($base.'/'.$entry)) {
                    continue;
                }

                $template = $this->describe($entry);

                if ($template !== null) {
                    $templates[$entry] = $template;
                }
            }
        }

        ksort($templates);

        return $this->memo['all'] = $templates;
    }

    public function find(string $slug): ?array
    {
        return $this->all()[$slug] ?? null;
    }

    public function exists(string $slug): bool
    {
        return $this->find($slug) !== null;
    }

    /**
     * @return list<string>
     */
    public function disabledSlugs(): array
    {
        $raw = Settings::get(self::DISABLED_KEY, '[]');
        $slugs = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($slugs) ? array_values(array_filter($slugs, 'is_string')) : [];
    }

    /**
     * Templates available for creating new sites.
     *
     * @return array<string, array<string, mixed>>
     */
    public function enabled(): array
    {
        return array_diff_key($this->all(), array_flip($this->disabledSlugs()));
    }

    public function isEnabled(string $slug): bool
    {
        return $this->exists($slug) && ! in_array($slug, $this->disabledSlugs(), true);
    }

    public function isDisabled(string $slug): bool
    {
        return in_array($slug, $this->disabledSlugs(), true);
    }

    public function setEnabled(string $slug, bool $enabled): void
    {
        $disabled = $this->disabledSlugs();

        if ($enabled) {
            $disabled = array_values(array_diff($disabled, [$slug]));
        } elseif (! in_array($slug, $disabled, true)) {
            $disabled[] = $slug;
        }

        $disabled = array_values(array_unique($disabled));
        sort($disabled);

        Settings::set(self::DISABLED_KEY, json_encode($disabled));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function describe(string $slug): ?array
    {
        if (isset($this->memo['describe'][$slug])) {
            return $this->memo['describe'][$slug];
        }

        $dir = $this->basePath().'/'.$slug;

        if (! is_dir($dir)) {
            return null;
        }

        $meta = [];
        $metaFile = $dir.'/template.json';

        if (is_file($metaFile)) {
            $meta = json_decode((string) file_get_contents($metaFile), true) ?: [];
        }

        $files = $this->htmlFiles($dir);

        if ($files === []) {
            return null;
        }

        $pages = [];
        $has404 = false;

        foreach ($files as $file) {
            if (strtolower(basename($file)) === '404.html') {
                $has404 = true;

                continue;
            }

            $path = $this->pathForFile($file);

            $pages[] = [
                'file' => $file,
                'path' => $path,
                'name' => $this->nameForPath($path),
                'title' => $this->titleForFile($dir.'/'.$file),
            ];
        }

        usort($pages, function (array $a, array $b) {
            if ($a['path'] === '/') {
                return -1;
            }

            if ($b['path'] === '/') {
                return 1;
            }

            return strcmp($a['path'], $b['path']);
        });

        if ($pages === []) {
            return null;
        }

        $thumbnail = $meta['thumbnail'] ?? null;

        if (! $thumbnail) {
            foreach (['thumbnail.jpg', 'thumbnail.png', 'thumbnail.webp', 'screenshot.jpg', 'screenshot.png'] as $candidate) {
                if (is_file($dir.'/'.$candidate)) {
                    $thumbnail = $candidate;
                    break;
                }
            }
        }

        return $this->memo['describe'][$slug] = [
            'slug' => $slug,
            'name' => $meta['name'] ?? Str::headline($slug),
            'description' => $meta['description'] ?? null,
            'category' => $meta['category'] ?? 'Other',
            'thumbnail' => $thumbnail ? '/template-assets/'.$slug.'/'.ltrim($thumbnail, '/') : null,
            'pages' => $pages,
            'has_404' => $has404,
            'brief' => $this->brief($slug),
            'mtime' => $this->maxMtime($dir),
        ];
    }

    /**
     * Template-specific questionnaire questions declared in template.json.
     *
     * @return array{intro: ?string, questions: list<array<string, mixed>>}|null
     */
    public function brief(string $slug): ?array
    {
        $memoKey = 'brief:'.$slug;

        if (array_key_exists($memoKey, $this->memo)) {
            return $this->memo[$memoKey];
        }

        $file = $this->basePath().'/'.$slug.'/template.json';

        if (! is_file($file)) {
            return $this->memo[$memoKey] = null;
        }

        $meta = json_decode((string) file_get_contents($file), true) ?: [];
        $raw = $meta['brief'] ?? null;

        if (! is_array($raw)) {
            return $this->memo[$memoKey] = null;
        }

        $questions = [];
        $seen = [];

        foreach ((array) ($raw['questions'] ?? []) as $question) {
            if (! is_array($question)) {
                continue;
            }

            $key = strtolower(trim((string) ($question['key'] ?? '')));
            $label = trim((string) ($question['label'] ?? ''));

            if ($key === '' || $label === '' || isset($seen[$key]) || ! preg_match('/^[a-z0-9_]{1,40}$/', $key)) {
                continue;
            }

            $type = (string) ($question['type'] ?? 'text');

            if (! in_array($type, ['text', 'textarea', 'select'], true)) {
                $type = 'text';
            }

            $options = array_values(array_filter(array_map(
                fn ($option) => trim((string) $option),
                (array) ($question['options'] ?? [])
            ), fn ($option) => $option !== ''));

            if ($type === 'select' && count($options) < 2) {
                $type = 'text';
            }

            $normalized = [
                'key' => $key,
                'label' => mb_substr($label, 0, 140),
                'type' => $type,
                'required' => (bool) ($question['required'] ?? false),
            ];

            if ($hint = trim((string) ($question['hint'] ?? ''))) {
                $normalized['hint'] = mb_substr($hint, 0, 240);
            }

            if ($placeholder = trim((string) ($question['placeholder'] ?? ''))) {
                $normalized['placeholder'] = mb_substr($placeholder, 0, 140);
            }

            if ($type === 'select') {
                $normalized['options'] = array_slice($options, 0, 20);
            }

            $questions[] = $normalized;
            $seen[$key] = true;

            if (count($questions) >= 8) {
                break;
            }
        }

        if ($questions === []) {
            return $this->memo[$memoKey] = null;
        }

        $intro = trim((string) ($raw['intro'] ?? ''));

        return $this->memo[$memoKey] = [
            'intro' => $intro !== '' ? mb_substr($intro, 0, 240) : null,
            'questions' => $questions,
        ];
    }

    /**
     * @return list<array{file: string, path: string, title: string}>
     */
    public function pages(string $slug): array
    {
        return $this->find($slug)['pages'] ?? [];
    }

    public function pageByPath(string $slug, string $path): ?array
    {
        foreach ($this->pages($slug) as $page) {
            if ($page['path'] === $path) {
                return $page;
            }
        }

        return null;
    }

    public function pageByFile(string $slug, string $file): ?array
    {
        foreach ($this->pages($slug) as $page) {
            if ($page['file'] === $file) {
                return $page;
            }
        }

        return null;
    }

    public function html(string $slug, string $file): ?string
    {
        $path = $this->assetPath($slug, $file);

        if (! $path || ! str_ends_with(strtolower($path), '.html') && ! str_ends_with(strtolower($path), '.htm')) {
            return null;
        }

        return (string) file_get_contents($path);
    }

    public function html404(string $slug): ?string
    {
        return $this->html($slug, '404.html');
    }

    /**
     * @return array{fields: list<array<string, mixed>>, meta: array<string, ?string>}
     */
    public function schema(string $slug, string $file): array
    {
        $path = $this->assetPath($slug, $file);

        if (! $path) {
            return ['fields' => [], 'meta' => ['title' => null, 'description' => null]];
        }

        $memoKey = $slug.'|'.$file;

        if (isset($this->memo['schema'][$memoKey])) {
            return $this->memo['schema'][$memoKey];
        }

        $cacheDir = storage_path('app/templates-cache');
        $cacheFile = $cacheDir.'/'.$slug.'-'.sha1($file).'-'.filemtime($path).'-v'.self::SCHEMA_VERSION.'.json';
        $schema = null;

        if (is_file($cacheFile)) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);

            if (is_array($cached) && isset($cached['fields'])) {
                $schema = $cached;
            }
        }

        if ($schema === null) {
            $schema = (new FieldExtractor)->extract((string) file_get_contents($path));

            if (! is_dir($cacheDir)) {
                mkdir($cacheDir, 0775, true);
            }

            file_put_contents($cacheFile, json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $schema['fields'] = array_merge($this->pricingFields($slug), $schema['fields']);

        return $this->memo['schema'][$memoKey] = $schema;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pricingFields(string $slug): array
    {
        $path = $this->basePath().'/'.$slug.'/template.json';

        if (! is_file($path)) {
            return [];
        }

        $meta = json_decode((string) file_get_contents($path), true);
        $entries = is_array($meta['pricing'] ?? null) ? $meta['pricing'] : [];
        $fields = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $key = trim((string) ($entry['key'] ?? ''));
            $default = $entry['default'] ?? null;

            if (! preg_match('/^[a-z][a-z0-9_.-]*$/', $key) || ! is_numeric($default)) {
                continue;
            }

            $fields[] = [
                'key' => 'price.'.$key,
                'price_key' => $key,
                'type' => 'price',
                'section_key' => 'pricing',
                'section_label' => 'Calculator prices',
                'label' => trim((string) ($entry['label'] ?? Str::headline(str_replace(['_', '.'], ' ', $key)))),
                'default' => (float) $default,
                'min' => isset($entry['min']) && is_numeric($entry['min']) ? (float) $entry['min'] : 0.0,
                'max' => isset($entry['max']) && is_numeric($entry['max']) ? (float) $entry['max'] : 1000000.0,
                'step' => isset($entry['step']) && is_numeric($entry['step']) && (float) $entry['step'] > 0 ? (float) $entry['step'] : 1.0,
                'editable' => true,
            ];
        }

        return $fields;
    }

    /**
     * @return list<array{key: string, label: string, default: string}>
     */
    public function colors(string $slug, string $file): array
    {
        $path = $this->assetPath($slug, $file);

        if (! $path) {
            return [];
        }

        $memoKey = $slug.'|'.$file;

        if (isset($this->memo['colors'][$memoKey])) {
            return $this->memo['colors'][$memoKey];
        }

        $html = (string) file_get_contents($path);
        $css = $this->inlineStyles($html);

        foreach ($this->linkedStylesheets($html) as $href) {
            $stylesheet = $this->resolveStylesheet($slug, $file, $href);

            if ($stylesheet !== null) {
                $css .= "\n".(string) file_get_contents($stylesheet);
            }
        }

        $colors = [];

        if (preg_match_all('/:root\s*\{(.*?)\}/is', $css, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (! preg_match_all('/--([\w-]+)\s*:\s*(#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6})\s*;/', $block, $matches, PREG_SET_ORDER)) {
                    continue;
                }

                foreach ($matches as $match) {
                    $hex = CssColor::sanitize($match[2]);

                    if ($hex === null) {
                        continue;
                    }

                    $key = '--'.$match[1];
                    $colors[$key] = [
                        'key' => $key,
                        'label' => Str::headline(str_replace(['-', '_'], ' ', $match[1])),
                        'default' => $hex,
                    ];
                }
            }
        }

        return $this->memo['colors'][$memoKey] = array_values($colors);
    }

    public function version(string $slug, string $file): string
    {
        $path = $this->assetPath($slug, $file);

        return $path ? (string) filemtime($path) : '0';
    }

    public function fileExists(string $slug, string $relative): bool
    {
        return $this->assetPath($slug, $relative) !== null;
    }

    public function assetPath(string $slug, string $relative): ?string
    {
        $base = realpath($this->basePath().'/'.$slug);

        if (! $base) {
            return null;
        }

        $candidate = realpath($base.'/'.ltrim($relative, '/'));
        $basePrefix = rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! $candidate || ! str_starts_with($candidate, $basePrefix) || ! is_file($candidate)) {
            return null;
        }

        return $candidate;
    }

    public function assetUrl(string $slug, string $relative): string
    {
        $segments = array_map('rawurlencode', explode('/', ltrim($relative, '/')));
        $encoded = implode('/', $segments);

        return '/template-assets/'.$slug.'/'.$encoded;
    }

    public function invalidate(): void
    {
        $this->memo = [];

        $cacheDir = storage_path('app/templates-cache');

        if (is_dir($cacheDir)) {
            foreach (glob($cacheDir.'/*.json') ?: [] as $file) {
                @unlink($file);
            }
        }
    }

    private function inlineStyles(string $html): string
    {
        if (! preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $matches)) {
            return '';
        }

        return implode("\n", $matches[1]);
    }

    /**
     * @return list<string>
     */
    private function linkedStylesheets(string $html): array
    {
        if (! preg_match_all('/<link\b[^>]*>/i', $html, $matches)) {
            return [];
        }

        $hrefs = [];

        foreach ($matches[0] as $tag) {
            if (! preg_match('/\brel\s*=\s*["\']?[^"\'>]*stylesheet/i', $tag)) {
                continue;
            }

            if (preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href)
                || preg_match('/\bhref\s*=\s*([^\s>]+)/i', $tag, $href)) {
                $hrefs[] = $href[1];
            }
        }

        return $hrefs;
    }

    private function resolveStylesheet(string $slug, string $file, string $href): ?string
    {
        $href = trim((string) parse_url($href, PHP_URL_PATH));

        if ($href === '' || preg_match('#^(https?:)?//#i', $href)) {
            return null;
        }

        $relative = str_starts_with($href, '/')
            ? ltrim($href, '/')
            : trim(dirname($file).'/'.$href, '/');

        return $this->assetPath($slug, $relative);
    }

    /**
     * @return list<string> relative paths
     */
    private function htmlFiles(string $dir, string $prefix = ''): array
    {
        $files = [];

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.') || str_starts_with($entry, '_')) {
                continue;
            }

            $full = $dir.'/'.$entry;
            $relative = ltrim($prefix.'/'.$entry, '/');

            if (is_dir($full)) {
                $files = array_merge($files, $this->htmlFiles($full, $relative));

                continue;
            }

            if (preg_match('/\.html?$/i', $entry)) {
                $files[] = $relative;
            }
        }

        sort($files);

        return $files;
    }

    private function pathForFile(string $file): string
    {
        $segments = explode('/', str_replace('\\', '/', $file));
        $basename = array_pop($segments);
        $name = preg_replace('/\.html?$/i', '', $basename) ?? $basename;
        $name = Str::slug($name) ?: $name;

        if (in_array(strtolower($name), ['index', 'home'], true)) {
            $segments = array_map(fn ($segment) => Str::slug($segment) ?: $segment, $segments);

            return $segments === [] ? '/' : '/'.implode('/', $segments);
        }

        $segments[] = $name;

        return '/'.implode('/', array_map(fn ($segment) => Str::slug($segment) ?: $segment, $segments));
    }

    private function nameForPath(string $path): string
    {
        if ($path === '/') {
            return 'Home';
        }

        $segments = explode('/', trim($path, '/'));
        $last = end($segments) ?: 'Page';

        return Str::headline($last);
    }

    private function titleForFile(string $path): string
    {
        $html = (string) file_get_contents($path);

        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches)) {
            $title = trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($title !== '') {
                return $title;
            }
        }

        return Str::headline(preg_replace('/\.html?$/i', '', basename($path)) ?? 'Page');
    }

    private function maxMtime(string $dir): int
    {
        $max = 0;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $max = max($max, $file->getMTime());
            }
        }

        return $max;
    }
}
