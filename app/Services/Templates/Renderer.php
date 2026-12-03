<?php

namespace App\Services\Templates;

use App\Models\Site;
use App\Models\SitePage;
use App\Support\Branding;
use App\Support\CookieConsent;
use App\Support\CssColor;
use App\Support\CustomCode;
use App\Support\SiteSeo;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use Illuminate\Support\Facades\Storage;

class Renderer
{
    public function __construct(private TemplateRepository $templates) {}

    public function render(Site $site, SitePage $page, array $options = []): string
    {
        $html = $this->templates->html($site->template_slug, $page->template_file);

        if ($html === null) {
            return CustomCode::apply('<!doctype html><html><head><meta charset="utf-8"><title>Page unavailable</title></head><body><h1>Page unavailable</h1></body></html>', $site);
        }

        $schema = $this->templates->schema($site->template_slug, $page->template_file);

        return $this->build($html, $site, $page, $schema, $options);
    }

    public function renderError(Site $site): string
    {
        $html = $this->templates->html404($site->template_slug);

        if ($html === null) {
            return CustomCode::apply('<!doctype html><html><head><meta charset="utf-8"><title>Page not found</title></head><body style="font-family:sans-serif;padding:3rem"><h1>Page not found</h1><p>The page you are looking for does not exist.</p></body></html>', $site);
        }

        $schema = $this->templates->schema($site->template_slug, '404.html');

        return $this->build($html, $site, null, $schema, [
            'wire_forms' => false,
            'template_file' => '404.html',
        ]);
    }

    public function renderTemplatePreview(string $slug, string $file, ?string $previewLinksBase = null): string
    {
        $html = $this->templates->html($slug, $file);

        if ($html === null) {
            return '<!doctype html><html><body><p>Template preview unavailable.</p></body></html>';
        }

        $schema = $this->templates->schema($slug, $file);

        return $this->build($html, null, null, $schema, [
            'preview' => true,
            'wire_forms' => false,
            'template_slug' => $slug,
            'template_file' => $file,
            'preview_links_base' => $previewLinksBase,
        ]);
    }

    /**
     * @param  array{fields: list<array<string, mixed>>, meta: array<string, ?string>}  $schema
     */
    private function build(string $html, ?Site $site, ?SitePage $page, array $schema, array $options): string
    {
        [$html, $scripts] = $this->protectScripts($html);
        $dom = HtmlDocument::load($html);
        $xpath = HtmlDocument::xpath($dom);

        $preview = $options['preview'] ?? false;
        $listTemplates = $preview ? $this->collectListTemplates($xpath, $schema['fields']) : [];

        $this->applyOverrides($dom, $xpath, $schema['fields'], $page?->content ?? [], $preview);
        $this->applyLists($xpath, $schema['fields'], $page?->content ?? [], $preview);
        $this->applyActiveLinks($dom, $page, $preview);
        $this->applyAppCredit($dom, $xpath);

        if ($site) {
            $this->applyColors($dom, $site);
            $this->applySiteLogo($dom, $xpath, $site);
        }

        $slug = $site?->template_slug ?? ($options['template_slug'] ?? '');

        if ($slug !== '') {
            $file = $page?->template_file ?? ($options['template_file'] ?? '');

            if ($file !== '') {
                $this->rewriteAssets($dom, $slug, $file);
                $this->rewriteInternalLinks($dom, $slug, $file, $options['preview_links_base'] ?? null);
            }
        }

        if ($preview && $listTemplates !== []) {
            $this->appendListTemplates($dom, $listTemplates);
        }

        $this->applyPricing($dom, $xpath, $schema['fields'], $page?->content ?? [], $preview);

        if ($options['preview'] ?? false) {
            foreach ($dom->getElementsByTagName('form') as $form) {
                $form->setAttribute('onsubmit', 'return false');
            }
        } elseif ($options['wire_forms'] ?? true) {
            $this->wireForms($dom, $options, $page);
        }

        if ($site && $page) {
            $this->applySeo($dom, $site, $page, $schema);
            $this->applyStructuredData($dom, $site, $page);
        }

        if ($site) {
            $this->applyCookieConsent($dom, $site);
        }

        $html = $this->decodeUnicodeEntities($this->restoreScripts((string) $dom->saveHTML(), $scripts));

        if ($site) {
            $html = CustomCode::apply($html, $site);
        }

        return $html;
    }

    /**
     * libxml parses the contents of <script> as HTML, dropping closing tags
     * inside JS template literals. Swap the content for a token and put it
     * back after saving.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function protectScripts(string $html): array
    {
        $scripts = [];

        $html = preg_replace_callback(
            '/(<script\b[^>]*>)(.*?)(<\/script>)/is',
            function (array $matches) use (&$scripts): string {
                if (trim($matches[2]) === '') {
                    return $matches[0];
                }

                $token = 'CC_SCRIPT_'.count($scripts).'_CC';
                $scripts[$token] = $matches[2];

                return $matches[1].$token.$matches[3];
            },
            $html
        );

        return [$html ?? '', $scripts];
    }

    /**
     * @param  array<string, string>  $scripts
     */
    private function restoreScripts(string $html, array $scripts): string
    {
        return $scripts === [] ? $html : str_replace(array_keys($scripts), array_values($scripts), $html);
    }

    private function applyAppCredit(DOMDocument $dom, DOMXPath $xpath): void
    {
        $credits = $xpath->query('//*[@data-cc-app-credit]');

        if (! $credits || ! $credits->length) {
            return;
        }

        foreach ($credits as $credit) {
            if ($credit instanceof DOMElement) {
                $credit->setAttribute('href', Site::urlFor(Site::appHost()).'/');
            }
        }

        $names = $xpath->query('//*[@data-cc-app-name]');

        if ($names) {
            foreach ($names as $name) {
                if ($name instanceof DOMElement) {
                    $name->textContent = Branding::name();
                }
            }
        }

        $head = $dom->getElementsByTagName('head')->item(0);

        if ($head instanceof DOMElement) {
            $style = $dom->createElement('style');
            $style->setAttribute('id', 'cc-app-credit-style');
            $style->textContent = '[data-cc-app-credit]{color:inherit;text-decoration:none}[data-cc-app-credit]:hover{text-decoration:underline}';
            $head->appendChild($style);
        }
    }

    private function decodeUnicodeEntities(string $html): string
    {
        return preg_replace_callback('/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]+);/i', function (array $matches) {
            $decoded = html_entity_decode($matches[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return $decoded !== $matches[0] && preg_match('/[^\x00-\x7F]/', $decoded) ? $decoded : $matches[0];
        }, $html) ?? $html;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function applyOverrides(DOMDocument $dom, DOMXPath $xpath, array $fields, array $content, bool $preview): void
    {
        foreach ($fields as $field) {
            if (! isset($field['xpath'])) {
                continue;
            }

            $nodes = $xpath->query($field['xpath']);
            $node = $nodes && $nodes->length ? $nodes->item(0) : null;

            if (! $node) {
                continue;
            }

            $key = $field['key'];
            $hasOverride = array_key_exists($key, $content);

            switch ($field['type']) {
                case 'text':
                    if ($node instanceof DOMText && $hasOverride) {
                        $node->nodeValue = (string) $content[$key];
                    }

                    if ($preview && $node->parentNode instanceof DOMElement) {
                        $node->parentNode->setAttribute('data-cc-t'.$field['text_index'], $key);
                    }
                    break;

                case 'image':
                    if (! $node instanceof DOMElement) {
                        break;
                    }

                    $override = is_array($content[$key] ?? null) ? $content[$key] : [];
                    $src = (string) ($override['src'] ?? $field['default']['src']);
                    $alt = (string) ($override['alt'] ?? $field['default']['alt'] ?? '');

                    if ($hasOverride && $src !== '') {
                        $node->setAttribute('src', $src);
                        $node->removeAttribute('srcset');

                        foreach ($field['sources'] ?? [] as $sourcePath) {
                            $sourceNodes = $xpath->query($sourcePath);

                            if ($sourceNodes && $sourceNodes->length && $sourceNodes->item(0) instanceof DOMElement) {
                                $sourceNodes->item(0)->setAttribute('srcset', $src);
                            }
                        }
                    }

                    if ($hasOverride) {
                        $node->setAttribute('alt', $alt);
                    }

                    if ($preview) {
                        $node->setAttribute('data-cc-img', $key);
                        $node->setAttribute('data-cc-img-alt', $key);
                    }
                    break;

                case 'link':
                    if ($node instanceof DOMElement && $hasOverride) {
                        $node->setAttribute('href', (string) $content[$key]);
                    }

                    if ($preview && $node instanceof DOMElement) {
                        $node->setAttribute('data-cc-link', $key);
                    }
                    break;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array{key: string, variant: string, node: DOMElement}>
     */
    private function collectListTemplates(DOMXPath $xpath, array $fields): array
    {
        $bank = [];
        $this->collectListTemplatesInto($xpath, $fields, null, $bank);

        return $bank;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  list<array{key: string, variant: string, node: DOMElement}>  $bank
     */
    private function collectListTemplatesInto(DOMXPath $xpath, array $fields, ?DOMNode $context, array &$bank): void
    {
        foreach ($fields as $field) {
            if (($field['type'] ?? '') !== 'list') {
                continue;
            }

            $nodes = $xpath->query($field['xpath'], $context);
            $container = $nodes && $nodes->length ? $nodes->item(0) : null;

            if (! $container instanceof DOMElement) {
                continue;
            }

            $container->setAttribute('data-cc-list-key', $field['key']);
            $items = $this->directItems($container);

            foreach ($field['variants'] as $variant) {
                $source = $items[$variant['source_index']] ?? ($items[0] ?? null);

                if (! $source instanceof DOMElement) {
                    continue;
                }

                $clone = $source->cloneNode(true);

                if (! $clone instanceof DOMElement) {
                    continue;
                }

                foreach ($variant['fields'] as $sub) {
                    if (($sub['type'] ?? '') === 'list') {
                        $this->collectListTemplatesInto($xpath, [$sub], $clone, $bank);
                    } else {
                        $this->markTemplateField($xpath, $clone, $sub);
                    }
                }

                $bank[] = ['key' => $field['key'], 'variant' => $variant['id'], 'node' => $clone];
            }
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function markTemplateField(DOMXPath $xpath, DOMElement $context, array $field): void
    {
        $nodes = $xpath->query($field['xpath'], $context);
        $node = $nodes && $nodes->length ? $nodes->item(0) : null;

        if (! $node) {
            return;
        }

        switch ($field['type']) {
            case 'text':
                if ($node instanceof DOMText && $node->parentNode instanceof DOMElement) {
                    $node->parentNode->setAttribute('data-cc-t'.$field['text_index'], $field['key']);
                }
                break;

            case 'image':
                if ($node instanceof DOMElement) {
                    $node->setAttribute('data-cc-img', $field['key']);
                    $node->setAttribute('data-cc-img-alt', $field['key']);
                }
                break;

            case 'link':
                if ($node instanceof DOMElement) {
                    $node->setAttribute('data-cc-link', $field['key']);
                }
                break;
        }
    }

    /**
     * @param  list<array{key: string, variant: string, node: DOMElement}>  $bank
     */
    private function appendListTemplates(DOMDocument $dom, array $bank): void
    {
        $body = HtmlDocument::body($dom);

        if (! $body instanceof DOMElement) {
            return;
        }

        $wrap = $dom->createElement('div');
        $wrap->setAttribute('data-cc-list-templates', '');
        $wrap->setAttribute('hidden', 'hidden');

        foreach ($bank as $template) {
            $node = $dom->createElement('template');
            $node->setAttribute('data-cc-list-template', $template['key']);
            $node->setAttribute('data-cc-variant', $template['variant']);
            $node->appendChild($template['node']);
            $wrap->appendChild($node);
        }

        $body->appendChild($wrap);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $content
     */
    private function applyLists(DOMXPath $xpath, array $fields, array $content, bool $preview): void
    {
        foreach ($fields as $field) {
            if (($field['type'] ?? '') !== 'list') {
                continue;
            }

            $value = array_key_exists($field['key'], $content) ? $content[$field['key']] : null;
            $this->applyListField($xpath, $field, $value, $preview);
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function applyListField(DOMXPath $xpath, array $field, mixed $value, bool $preview, ?DOMNode $context = null, string $pathPrefix = ''): void
    {
        $nodes = $xpath->query($field['xpath'], $context);
        $container = $nodes && $nodes->length ? $nodes->item(0) : null;

        if (! $container instanceof DOMElement) {
            return;
        }

        if ($preview) {
            $container->setAttribute('data-cc-list-key', $field['key']);
        }

        $items = $this->directItems($container);

        if (! is_array($value)) {
            if ($preview) {
                foreach ($items as $index => $item) {
                    $variantId = $field['default_items'][$index]['_variant'] ?? (($field['variants'][0] ?? [])['id'] ?? '');
                    $itemKey = ($pathPrefix !== '' ? $pathPrefix.'|' : '').$field['key'].'|'.$index;
                    $item->setAttribute('data-cc-list-item', '');
                    $item->setAttribute('data-cc-list-index', (string) $index);
                    $item->setAttribute('data-cc-list-variant', (string) $variantId);
                    $item->setAttribute('data-cc-list-item-key', $itemKey);
                }
            }

            return;
        }

        $sources = [];

        foreach ($items as $index => $item) {
            $sources[$index] = $item->cloneNode(true);
            $container->removeChild($item);
        }

        foreach ($value as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $variant = $this->listVariant($field, is_string($item['_variant'] ?? null) ? $item['_variant'] : null);

            if ($variant === null) {
                continue;
            }

            $source = $sources[$variant['source_index']] ?? ($sources[0] ?? null);

            if (! $source instanceof DOMElement) {
                continue;
            }

            $clone = $source->cloneNode(true);

            if (! $clone instanceof DOMElement) {
                continue;
            }

            $itemKey = ($pathPrefix !== '' ? $pathPrefix.'|' : '').$field['key'].'|'.$index;
            $this->applyItemFields($xpath, $clone, $variant['fields'], $item, $preview, $itemKey);

            if ($preview) {
                $clone->setAttribute('data-cc-list-item', '');
                $clone->setAttribute('data-cc-list-index', (string) $index);
                $clone->setAttribute('data-cc-list-variant', $variant['id']);
                $clone->setAttribute('data-cc-list-item-key', $itemKey);
            }

            $container->appendChild($clone);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $item
     */
    private function applyItemFields(DOMXPath $xpath, DOMElement $clone, array $fields, array $item, bool $preview, string $itemPath = ''): void
    {
        foreach ($fields as $field) {
            if (($field['type'] ?? '') === 'list') {
                $value = array_key_exists($field['key'], $item) ? $item[$field['key']] : null;
                $this->applyListField($xpath, $field, $value, $preview, $clone, $itemPath);

                continue;
            }

            if (! array_key_exists($field['key'], $item)) {
                continue;
            }

            $this->applyListValue($xpath, $clone, $field, $item[$field['key']]);
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function applyListValue(DOMXPath $xpath, DOMElement $context, array $field, mixed $value): void
    {
        $nodes = $xpath->query($field['xpath'], $context);
        $node = $nodes && $nodes->length ? $nodes->item(0) : null;

        if (! $node) {
            return;
        }

        switch ($field['type']) {
            case 'text':
                if ($node instanceof DOMText && is_scalar($value)) {
                    $node->nodeValue = (string) $value;
                }
                break;

            case 'image':
                if (! $node instanceof DOMElement || ! is_array($value)) {
                    break;
                }

                $src = (string) ($value['src'] ?? '');

                if ($src !== '') {
                    $node->setAttribute('src', $src);
                    $node->removeAttribute('srcset');

                    foreach ($field['sources'] ?? [] as $sourcePath) {
                        $sourceNodes = $xpath->query($sourcePath, $context);

                        if ($sourceNodes && $sourceNodes->length && $sourceNodes->item(0) instanceof DOMElement) {
                            $sourceNodes->item(0)->setAttribute('srcset', $src);
                        }
                    }
                }

                $node->setAttribute('alt', (string) ($value['alt'] ?? ''));
                break;

            case 'link':
                if ($node instanceof DOMElement && is_scalar($value)) {
                    $node->setAttribute('href', (string) $value);
                }
                break;
        }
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
     * @return list<DOMElement>
     */
    private function directItems(DOMElement $container): array
    {
        $items = [];

        foreach ($container->childNodes as $child) {
            if ($child instanceof DOMElement && $child->hasAttribute('data-cc-item')) {
                $items[] = $child;
            }
        }

        return $items;
    }

    private function applyActiveLinks(DOMDocument $dom, ?SitePage $page, bool $preview): void
    {
        if (! $page) {
            return;
        }

        $xpath = HtmlDocument::xpath($dom);
        $containers = $xpath->query('//*[@data-cc-list]');

        if (! $containers) {
            return;
        }

        $map = [];
        $paths = [];

        foreach ($this->templates->pages($page->site->template_slug) as $templatePage) {
            $map[$this->normalize($templatePage['file'])] = $templatePage['path'];
            $paths[$templatePage['path']] = true;
        }

        $baseDir = $this->baseDir($page->template_file);

        foreach ($containers as $container) {
            if (! $container instanceof DOMElement) {
                continue;
            }

            if ($preview) {
                $container->setAttribute('data-cc-list-current', $page->path);
            }

            $activeClass = trim($container->getAttribute('data-cc-active-class'));

            if ($activeClass === '') {
                continue;
            }

            $tokens = preg_split('/\s+/', $activeClass) ?: [];

            foreach ($container->getElementsByTagName('a') as $anchor) {
                $classes = preg_split('/\s+/', trim($anchor->getAttribute('class'))) ?: [];
                $classes = array_values(array_filter(array_diff($classes, $tokens), fn ($class) => $class !== ''));

                if ($classes === []) {
                    $anchor->removeAttribute('class');
                } else {
                    $anchor->setAttribute('class', implode(' ', $classes));
                }

                $anchor->removeAttribute('aria-current');
            }

            foreach ($container->getElementsByTagName('a') as $anchor) {
                $target = $this->resolveInternalPath(trim($anchor->getAttribute('href')), $map, $paths, $baseDir);

                if ($target !== $page->path) {
                    continue;
                }

                $classes = preg_split('/\s+/', trim($anchor->getAttribute('class'))) ?: [];
                $classes = array_values(array_unique(array_filter(array_merge($classes, $tokens), fn ($class) => $class !== '')));
                $anchor->setAttribute('class', implode(' ', array_filter($classes)));
                $anchor->setAttribute('aria-current', 'page');
            }
        }
    }

    /**
     * @param  array<string, string>  $map
     * @param  array<string, bool>  $paths
     */
    private function resolveInternalPath(string $href, array $map, array $paths, string $baseDir): ?string
    {
        if ($href === '' || str_starts_with($href, '#') || preg_match('#^(https?:)?//|^(mailto|tel|javascript):#i', $href)) {
            return null;
        }

        [$path] = $this->splitSuffix($href);

        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, '/') && isset($paths[$path])) {
            return $path;
        }

        $candidate = str_starts_with($path, '/')
            ? ltrim($path, '/')
            : $this->normalize($baseDir.$path);

        foreach ([$candidate, rtrim($candidate, '/').'/index.html', rtrim($candidate, '/').'/index.htm'] as $option) {
            $option = $this->normalize($option);

            if (isset($map[$option])) {
                return $map[$option];
            }
        }

        return null;
    }

    private function rewriteAssets(DOMDocument $dom, string $slug, string $file): void
    {
        $baseDir = $this->baseDir($file);

        foreach ([['link', 'href'], ['script', 'src'], ['img', 'src'], ['source', 'src'], ['video', 'src'], ['video', 'poster'], ['audio', 'src'], ['iframe', 'src']] as [$tag, $attribute]) {
            foreach ($dom->getElementsByTagName($tag) as $element) {
                if (! $element->hasAttribute($attribute)) {
                    continue;
                }

                $element->setAttribute($attribute, $this->rewriteUrl($element->getAttribute($attribute), $slug, $baseDir));
            }
        }

        foreach ($dom->getElementsByTagName('use') as $element) {
            foreach (['href', 'xlink:href'] as $attribute) {
                $value = $element->getAttribute($attribute);

                if ($value !== '') {
                    $element->setAttribute($attribute, $this->rewriteUrl($value, $slug, $baseDir));
                }
            }
        }

        foreach ($dom->getElementsByTagName('img') as $img) {
            $this->rewriteSrcset($img, $slug, $baseDir);
        }

        foreach ($dom->getElementsByTagName('source') as $source) {
            $this->rewriteSrcset($source, $slug, $baseDir);
        }

        foreach ($dom->getElementsByTagName('*') as $element) {
            if ($element->hasAttribute('style') && str_contains($element->getAttribute('style'), 'url(')) {
                $element->setAttribute('style', $this->rewriteCssUrls($element->getAttribute('style'), $slug, $baseDir));
            }
        }

        foreach ($dom->getElementsByTagName('style') as $style) {
            if (str_contains($style->textContent ?? '', 'url(') || str_contains($style->textContent ?? '', '@import')) {
                $style->nodeValue = $this->rewriteCssUrls($style->textContent ?? '', $slug, $baseDir);
            }
        }
    }

    private function rewriteSrcset(DOMElement $element, string $slug, string $baseDir): void
    {
        if (! $element->hasAttribute('srcset')) {
            return;
        }

        $parts = explode(',', $element->getAttribute('srcset'));
        $rewritten = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $pieces = preg_split('/\s+/', $part, 2);
            $pieces[0] = $this->rewriteUrl($pieces[0], $slug, $baseDir);
            $rewritten[] = implode(' ', $pieces);
        }

        $element->setAttribute('srcset', implode(', ', $rewritten));
    }

    private function rewriteCssUrls(string $css, string $slug, string $baseDir): string
    {
        $css = preg_replace_callback('/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i', function (array $matches) use ($slug, $baseDir) {
            return 'url('.$matches[1].$this->rewriteUrl($matches[2], $slug, $baseDir).$matches[1].')';
        }, $css) ?? $css;

        return preg_replace_callback('/@import\s+([\'"])([^\'"]+)\1/i', function (array $matches) use ($slug, $baseDir) {
            return '@import '.$matches[1].$this->rewriteUrl($matches[2], $slug, $baseDir).$matches[1];
        }, $css) ?? $css;
    }

    private function rewriteUrl(string $value, string $slug, string $baseDir): string
    {
        $value = trim($value);

        if ($value === '' || str_starts_with($value, '#') || preg_match('#^(https?:)?//|^(data|mailto|tel|javascript|blob):#i', $value)) {
            return $value;
        }

        [$path, $suffix] = $this->splitSuffix($value);

        if ($path === '') {
            return $value;
        }

        $candidate = str_starts_with($path, '/')
            ? ltrim($path, '/')
            : $this->normalize($baseDir.$path);

        if ($this->templates->fileExists($slug, $candidate)) {
            return $this->templates->assetUrl($slug, $candidate).$suffix;
        }

        return $value;
    }

    private function rewriteInternalLinks(DOMDocument $dom, string $slug, string $file, ?string $previewBase = null): void
    {
        $map = [];
        $paths = [];

        foreach ($this->templates->pages($slug) as $page) {
            $map[$this->normalize($page['file'])] = $page['path'];
            $paths[$page['path']] = true;
        }

        $baseDir = $this->baseDir($file);

        foreach ($dom->getElementsByTagName('a') as $anchor) {
            $href = trim($anchor->getAttribute('href'));

            if ($href === '' || str_starts_with($href, '#') || preg_match('#^(https?:)?//|^(mailto|tel|javascript):#i', $href)) {
                continue;
            }

            [$path, $suffix] = $this->splitSuffix($href);

            if ($path === '') {
                continue;
            }

            if (str_starts_with($path, '/') && isset($paths[$path])) {
                if ($previewBase !== null) {
                    $anchor->setAttribute('href', $this->previewHref($previewBase, $path, $suffix));
                }

                continue;
            }

            $candidate = str_starts_with($path, '/')
                ? ltrim($path, '/')
                : $this->normalize($baseDir.$path);

            $candidates = [$candidate, rtrim($candidate, '/').'/index.html', rtrim($candidate, '/').'/index.htm'];

            foreach ($candidates as $option) {
                if (isset($map[$this->normalize($option)])) {
                    $target = $map[$this->normalize($option)];
                    $href = $previewBase !== null
                        ? $this->previewHref($previewBase, $target, $suffix)
                        : ($target === '/' ? '/'.$suffix : $target.$suffix);

                    $anchor->setAttribute('href', $href);
                    break;
                }
            }
        }
    }

    private function previewHref(string $base, string $target, string $suffix): string
    {
        $separator = str_contains($base, '?') ? '&' : '?';

        return $base.$separator.'page='.rawurlencode($target).$suffix;
    }

    private function wireForms(DOMDocument $dom, array $options, ?SitePage $page): void
    {
        if ($options['preview'] ?? false) {
            return;
        }

        $firstForm = null;
        $index = 0;

        foreach ($dom->getElementsByTagName('form') as $form) {
            $action = trim($form->getAttribute('action'));

            if (preg_match('#^https?://#i', $action)) {
                continue;
            }

            if ($this->looksLikeSearch($form)) {
                continue;
            }

            if ($form->hasAttribute('data-cc-form-ignore')) {
                continue;
            }

            $firstForm ??= $form;
            $index++;

            $formId = $form->getAttribute('id') ?: 'form_'.$index;

            $form->setAttribute('method', 'post');
            $form->setAttribute('action', '/_cc/forms');
            $form->setAttribute('data-cc-form', '1');
            $form->setAttribute('data-cc-form-id', $formId);

            $this->appendHidden($dom, $form, '_cc_page', $page?->path ?? '/');
            $this->appendHidden($dom, $form, '_cc_redirect', $page?->path ?? '/');
            $this->appendHidden($dom, $form, '_cc_form', $formId);

            if (! $this->hasControl($form, '_cc_hp')) {
                $honeypot = $this->appendHidden($dom, $form, '_cc_hp', '');
                $honeypot->setAttribute('autocomplete', 'off');
                $honeypot->setAttribute('tabindex', '-1');
                $honeypot->setAttribute('style', 'display:none !important');
            }
        }

        if ($options['sent'] ?? false) {
            $target = $this->sentForm($dom, $options) ?? $firstForm;

            if ($target) {
                while ($target->firstChild) {
                    $target->removeChild($target->firstChild);
                }

                $success = $dom->createElement('div');
                $success->setAttribute('role', 'status');
                $success->setAttribute('aria-live', 'polite');
                $success->setAttribute('tabindex', '-1');
                $success->setAttribute('style', 'padding:1rem 1.25rem;border-radius:.5rem;border:1px solid #10b981;background:#ecfdf5;color:#065f46;font-family:inherit;line-height:1.5');
                $success->textContent = $target->getAttribute('data-cc-success')
                    ?: ($options['success_message'] ?? 'Thanks! Your message has been sent.');
                $target->appendChild($success);

                $focus = $dom->createElement('script');
                $focus->textContent = 'document.currentScript.previousElementSibling.focus({preventScroll:true});';
                $target->appendChild($focus);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function sentForm(DOMDocument $dom, array $options): ?DOMElement
    {
        $id = (string) ($options['sent_form'] ?? '');

        if ($id === '') {
            return null;
        }

        foreach ($dom->getElementsByTagName('form') as $form) {
            if ($form->getAttribute('data-cc-form-id') === $id) {
                return $form;
            }
        }

        return null;
    }

    private function looksLikeSearch(DOMElement $form): bool
    {
        if (strtolower($form->getAttribute('role')) === 'search') {
            return true;
        }

        foreach (['q', 's', 'query', 'search'] as $name) {
            if ($this->hasControl($form, $name)) {
                return true;
            }
        }

        return false;
    }

    private function hasControl(DOMElement $form, string $name): bool
    {
        foreach ($form->getElementsByTagName('*') as $element) {
            if (in_array(strtolower($element->nodeName), ['input', 'textarea', 'select'], true) && $element->getAttribute('name') === $name) {
                return true;
            }
        }

        return false;
    }

    private function appendHidden(DOMDocument $dom, DOMElement $form, string $name, string $value): DOMElement
    {
        $input = $dom->createElement('input');
        $input->setAttribute('type', 'hidden');
        $input->setAttribute('name', $name);
        $input->setAttribute('value', $value);
        $form->appendChild($input);

        return $input;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $content
     */
    private function applyPricing(DOMDocument $dom, DOMXPath $xpath, array $fields, array $content, bool $preview): void
    {
        $prices = [];
        $fieldKeys = [];

        foreach ($fields as $field) {
            if (($field['type'] ?? '') !== 'price') {
                continue;
            }

            $key = (string) ($field['price_key'] ?? '');
            $value = array_key_exists($field['key'], $content) ? $content[$field['key']] : $field['default'];

            if ($key !== '' && is_numeric($value)) {
                $prices[$key] = (float) $value;
                $fieldKeys[$key] = $field['key'];
            }
        }

        if ($prices === []) {
            return;
        }

        $body = HtmlDocument::body($dom);

        if ($body instanceof DOMElement) {
            $body->setAttribute('data-cc-pricing', (string) json_encode(
                $prices,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
            ));
        }

        $nodes = $xpath->query('//*[@data-cc-price-text]');

        if (! $nodes) {
            return;
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $key = $node->getAttribute('data-cc-price-text');

            if (! array_key_exists($key, $prices)) {
                continue;
            }

            $node->textContent = str_replace('{value}', $this->formatPrice($prices[$key]), $node->getAttribute('data-cc-price-format') ?: '{value}');

            if ($preview && isset($fieldKeys[$key])) {
                $node->setAttribute('data-cc-price', $fieldKeys[$key]);
            }
        }
    }

    private function formatPrice(float $value): string
    {
        return floor($value) === $value
            ? number_format($value, 0, '.', '')
            : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function applyColors(DOMDocument $dom, Site $site): void
    {
        $colors = $site->settings['colors'] ?? [];

        if (! is_array($colors) || $colors === []) {
            return;
        }

        $head = $dom->getElementsByTagName('head')->item(0);

        if (! $head instanceof DOMElement) {
            return;
        }

        $css = '';

        foreach ($colors as $key => $value) {
            $value = CssColor::sanitize(is_string($value) ? $value : null);

            if (! is_string($key) || ! preg_match('/^--[a-z0-9_-]+$/i', $key) || $value === null) {
                continue;
            }

            $css .= $key.':'.$value.';';
        }

        if ($css === '') {
            return;
        }

        $style = $dom->createElement('style');
        $style->setAttribute('id', 'cc-colors');
        $style->textContent = ':root{'.$css.'}';
        $head->appendChild($style);
    }

    private function applySiteLogo(DOMDocument $dom, DOMXPath $xpath, Site $site): void
    {
        $headerLogo = $this->existingLogoPath($site->settings['logo'] ?? null);
        $footerLogo = $this->existingLogoPath($site->settings['footer_logo'] ?? null) ?: $headerLogo;

        if ($headerLogo === '' && $footerLogo === '') {
            return;
        }

        $alt = trim((string) $site->name) ?: Branding::name();

        if ($headerLogo !== '') {
            $target = $this->logoBrandTarget($xpath, 'header', ['brand', 'logo']);

            if ($target) {
                $this->replaceBrandWithLogo($dom, $target, $this->absoluteAssetUrl($site, $headerLogo), $alt, '2.5rem');
            }
        }

        if ($footerLogo !== '') {
            $target = $this->logoBrandTarget($xpath, 'footer', ['footer-brand']);

            if ($target) {
                $this->replaceBrandWithLogo($dom, $target, $this->absoluteAssetUrl($site, $footerLogo), $alt, '2rem');
            }
        }
    }

    /**
     * Keep the template's built-in brand when a local logo file is missing.
     */
    private function existingLogoPath(mixed $value): string
    {
        $path = trim((string) $value);

        if (! str_starts_with($path, '/storage/')) {
            return $path;
        }

        $file = ltrim(substr($path, strlen('/storage/')), '/');

        return Storage::disk('public')->exists($file) ? $path : '';
    }

    /**
     * @param  list<string>  $classes
     */
    private function logoBrandTarget(DOMXPath $xpath, string $region, array $classes): ?DOMElement
    {
        $checks = array_map(
            fn (string $class) => "contains(concat(' ', normalize-space(@class), ' '), ' ".$class." ')",
            $classes
        );
        $condition = implode(' or ', $checks);
        $queries = [
            '//'.$region.'//*[@data-cc-logo]',
            '//'.$region.'//a['.$condition.']',
            '//'.$region.'//*['.$condition.']',
        ];

        foreach ($queries as $query) {
            $nodes = $xpath->query($query);
            $node = $nodes && $nodes->length ? $nodes->item(0) : null;

            if ($node instanceof DOMElement) {
                return $node;
            }
        }

        return null;
    }

    private function replaceBrandWithLogo(DOMDocument $dom, DOMElement $target, string $src, string $alt, string $height): void
    {
        while ($target->firstChild) {
            $target->removeChild($target->firstChild);
        }

        $image = $dom->createElement('img');
        $image->setAttribute('src', $src);
        $image->setAttribute('alt', $alt);
        $image->setAttribute('class', 'cc-site-logo');
        $image->setAttribute('style', 'height:'.$height.';width:auto;max-width:12rem;object-fit:contain');
        $target->appendChild($image);
    }

    private function absoluteAssetUrl(Site $site, string $value): string
    {
        return str_starts_with($value, '/') ? rtrim($site->primaryUrl(), '/').$value : $value;
    }

    private function applySeo(DOMDocument $dom, Site $site, SitePage $page, array $schema = []): void
    {
        $head = $dom->getElementsByTagName('head')->item(0);

        if (! $head instanceof DOMElement) {
            return;
        }

        $xpath = HtmlDocument::xpath($dom);
        $seo = $page->seo ?? [];
        $siteDescription = trim((string) $site->description);
        $siteName = trim((string) $site->name);

        $fallbackTitle = $site->isMainSite()
            ? Branding::name()
            : (($siteDescription !== '' && $page->path === '/' && $siteName !== '')
                ? $siteName
                : trim((string) ($schema['meta']['title'] ?? '')));

        $title = trim((string) ($seo['title'] ?? '')) ?: $fallbackTitle ?: $page->title;

        if ($siteDescription !== '') {
            $title .= ' — '.$siteDescription;
        }

        $titleNode = $xpath->query('//head/title')->item(0);

        if ($titleNode) {
            $titleNode->textContent = $title;
        } else {
            $titleElement = $dom->createElement('title');
            $titleElement->textContent = $title;
            $head->appendChild($titleElement);
        }

        $description = trim((string) ($seo['description'] ?? '')) ?: $siteDescription;
        $canonical = $site->pathUrl($page->path);
        $ogImage = trim((string) ($seo['og_image'] ?? ''));

        if ($ogImage !== '' && str_starts_with($ogImage, '/')) {
            $ogImage = rtrim($site->primaryUrl(), '/').$ogImage;
        }

        $this->upsertMeta($dom, $head, 'name', 'description', $description);
        $this->upsertLink($dom, $head, 'canonical', $canonical);
        $this->upsertMeta($dom, $head, 'property', 'og:type', 'website');
        $this->upsertMeta($dom, $head, 'property', 'og:title', $title);
        $this->upsertMeta($dom, $head, 'property', 'og:description', $description);
        $this->upsertMeta($dom, $head, 'property', 'og:url', $canonical);

        if ($ogImage !== '') {
            $this->upsertMeta($dom, $head, 'property', 'og:image', $ogImage);
            $this->upsertMeta($dom, $head, 'name', 'twitter:card', 'summary_large_image');
            $this->upsertMeta($dom, $head, 'name', 'twitter:image', $ogImage);
        }

        if (! empty($seo['noindex'])) {
            $this->upsertMeta($dom, $head, 'name', 'robots', 'noindex, nofollow');
        }

        $favicon = trim((string) ($site->settings['favicon'] ?? ''));

        if ($favicon !== '') {
            if (str_starts_with($favicon, '/')) {
                $favicon = rtrim($site->primaryUrl(), '/').$favicon;
            }

            $this->upsertLink($dom, $head, 'icon', $favicon);
        }
    }

    private function applyStructuredData(DOMDocument $dom, Site $site, SitePage $page): void
    {
        if (! SiteSeo::isEnabled($site, 'json_ld')) {
            return;
        }

        $head = $dom->getElementsByTagName('head')->item(0);

        if (! $head instanceof DOMElement) {
            return;
        }

        $xpath = HtmlDocument::xpath($dom);
        $existing = $xpath->query('//*[@data-cc-jsonld]');

        if ($existing !== false && $existing->length > 0) {
            return;
        }

        $script = $dom->createElement('script');
        $script->setAttribute('type', 'application/ld+json');
        $script->setAttribute('data-cc-jsonld', '');
        $script->textContent = SiteSeo::jsonLd($site, $page);
        $head->appendChild($script);
    }

    private function applyCookieConsent(DOMDocument $dom, Site $site): void
    {
        $settings = CookieConsent::settings($site);

        if (! $settings['enabled']) {
            return;
        }

        $head = $dom->getElementsByTagName('head')->item(0);
        $body = $dom->getElementsByTagName('body')->item(0);

        if (! $head instanceof DOMElement || ! $body instanceof DOMElement) {
            return;
        }

        $xpath = HtmlDocument::xpath($dom);
        $existing = $xpath->query('//*[@id="cc-cookie-banner"]');

        if ($existing !== false && $existing->length > 0) {
            return;
        }

        $style = $dom->createElement('style');
        $style->setAttribute('id', 'cc-cookie-banner-style');
        $style->textContent = $this->cookieConsentCss();
        $head->appendChild($style);

        $script = $dom->createElement('script');
        $script->setAttribute('id', 'cc-cookie-banner-script');
        $script->textContent = $this->cookieConsentScript($site);
        $head->appendChild($script);

        $banner = $dom->createElement('div');
        $banner->setAttribute('id', 'cc-cookie-banner');
        $banner->setAttribute('class', 'cc-cookie-banner');
        $banner->setAttribute('role', 'region');
        $banner->setAttribute('aria-label', 'Cookie consent');
        $banner->setAttribute('data-cc-ignore', '');

        $text = $dom->createElement('p');
        $text->setAttribute('class', 'cc-cookie-banner__text');
        $text->appendChild($dom->createTextNode($settings['message']));

        if ($settings['policy_url'] !== null) {
            $text->appendChild($dom->createTextNode(' '));

            $link = $dom->createElement('a');
            $link->setAttribute('class', 'cc-cookie-banner__link');
            $link->setAttribute('href', $settings['policy_url']);
            $link->appendChild($dom->createTextNode($settings['policy_label']));
            $text->appendChild($link);
        }

        $banner->appendChild($text);

        $button = $dom->createElement('button');
        $button->setAttribute('type', 'button');
        $button->setAttribute('class', 'cc-cookie-banner__button');
        $button->setAttribute('data-cc-cookie-accept', '');
        $button->appendChild($dom->createTextNode($settings['accept_label']));
        $banner->appendChild($button);

        $body->appendChild($banner);
    }

    private function cookieConsentCss(): string
    {
        return <<<'CSS'
#cc-cookie-banner{position:fixed;inset:auto 1rem 1rem;z-index:2147483000;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem 1.25rem;max-width:56rem;margin:0 auto;padding:1rem 1.25rem;border-radius:.75rem;background:#111827;color:#f9fafb;font:14px/1.5 ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;box-shadow:0 18px 50px rgba(0,0,0,.32)}
#cc-cookie-banner .cc-cookie-banner__text{margin:0;max-width:44rem}
#cc-cookie-banner .cc-cookie-banner__link{color:inherit;text-decoration:underline;text-underline-offset:2px}
#cc-cookie-banner .cc-cookie-banner__button{appearance:none;border:0;border-radius:.5rem;background:#fff;color:#111827;cursor:pointer;font:inherit;font-weight:600;padding:.55rem 1rem;min-height:2.5rem}
#cc-cookie-banner .cc-cookie-banner__button:hover{background:#e5e7eb}
#cc-cookie-banner .cc-cookie-banner__button:focus-visible,#cc-cookie-banner .cc-cookie-banner__link:focus-visible{outline:2px solid #fff;outline-offset:3px}
html.cc-cookie-accepted #cc-cookie-banner{display:none!important}
@media(max-width:640px){#cc-cookie-banner{left:.75rem;right:.75rem;bottom:.75rem;padding:.9rem}#cc-cookie-banner .cc-cookie-banner__button{width:100%}}
CSS;
    }

    private function cookieConsentScript(Site $site): string
    {
        $key = json_encode('cc-cookie-consent:'.$site->uuid, JSON_THROW_ON_ERROR);

        return <<<JS
(function(){var key={$key};var root=document.documentElement;function accept(){try{window.localStorage.setItem(key,'accepted');}catch(e){}root.classList.add('cc-cookie-accepted');}try{if(window.localStorage.getItem(key)==='accepted'){root.classList.add('cc-cookie-accepted');}}catch(e){}
document.addEventListener('DOMContentLoaded',function(){var button=document.querySelector('[data-cc-cookie-accept]');if(button){button.addEventListener('click',accept);}});})();
JS;
    }

    private function upsertMeta(DOMDocument $dom, DOMElement $head, string $attribute, string $key, string $content): void
    {
        if ($content === '') {
            return;
        }

        foreach ($head->getElementsByTagName('meta') as $meta) {
            if (strtolower($meta->getAttribute($attribute)) === $key) {
                $meta->setAttribute('content', $content);

                return;
            }
        }

        $meta = $dom->createElement('meta');
        $meta->setAttribute($attribute, $key);
        $meta->setAttribute('content', $content);
        $head->appendChild($meta);
    }

    private function upsertLink(DOMDocument $dom, DOMElement $head, string $rel, string $href): void
    {
        if ($href === '') {
            return;
        }

        foreach ($head->getElementsByTagName('link') as $link) {
            if (strtolower($link->getAttribute('rel')) === $rel) {
                $link->setAttribute('href', $href);

                return;
            }
        }

        $link = $dom->createElement('link');
        $link->setAttribute('rel', $rel);
        $link->setAttribute('href', $href);
        $head->appendChild($link);
    }

    private function baseDir(string $file): string
    {
        $dir = dirname(str_replace('\\', '/', $file));

        return $dir === '.' ? '' : rtrim($dir, '/').'/';
    }

    private function normalize(string $path): string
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
     * @return array{0: string, 1: string}
     */
    private function splitSuffix(string $value): array
    {
        $suffix = '';

        if (preg_match('/[?#]/', $value, $matches, PREG_OFFSET_CAPTURE)) {
            $position = $matches[0][1];
            $suffix = substr($value, $position);
            $value = substr($value, 0, $position);
        }

        return [$value, $suffix];
    }
}
