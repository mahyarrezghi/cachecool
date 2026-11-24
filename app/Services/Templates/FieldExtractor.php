<?php

namespace App\Services\Templates;

use DOMDocument;
use DOMElement;
use DOMNode;

class FieldExtractor
{
    private const SKIP_TAGS = [
        'script', 'style', 'noscript', 'template', 'svg', 'head', 'meta', 'link',
        'option', 'textarea', 'select', 'iframe', 'canvas', 'object',
    ];

    private const LANDMARK_TAGS = ['header', 'footer', 'nav', 'section', 'article', 'aside', 'main'];

    public const MAX_LIST_DEPTH = 2;

    private const IGNORED_VARIANT_CLASSES = ['active', 'current', 'on', 'reveal', 'is-visible', 'open'];

    /**
     * @return array{fields: list<array<string, mixed>>, meta: array<string, ?string>}
     */
    public function extract(string $html): array
    {
        $dom = HtmlDocument::load($html);
        $body = HtmlDocument::body($dom);
        $fields = [];

        if ($body) {
            $this->walk($body, $fields, null, false, null, 0, null);
        }

        return [
            'fields' => array_values($fields),
            'meta' => $this->meta($dom),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array{key: string, label: string}|null  $section
     */
    private function walk(DOMNode $node, array &$fields, ?array $section, bool $ignored, ?string $rootPath, int $depth, ?string $listScope): void
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            if (! $ignored) {
                $this->addTextField($node, $fields, $section, $rootPath);
            }

            return;
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return;
        }

        /** @var DOMElement $element */
        $element = $node;
        $tag = strtolower($element->nodeName);

        if (in_array($tag, self::SKIP_TAGS, true)) {
            return;
        }

        if ($element->hasAttribute('data-cc-ignore') || $element->hasAttribute('data-cc-price-text') || $this->isHidden($element)) {
            return;
        }

        if ($depth === 0 && $tag !== 'body' && $tag !== 'html' && ($section === null || $this->isLandmark($element))) {
            $section = $this->sectionFor($element);
        }

        if (! $ignored && $element->hasAttribute('data-cc-list') && $depth < self::MAX_LIST_DEPTH) {
            if ($this->addListField($element, $fields, $section, $rootPath, $depth, $listScope ?? '')) {
                foreach ($element->childNodes as $child) {
                    if ($child instanceof DOMElement && $child->hasAttribute('data-cc-item')) {
                        continue;
                    }

                    $this->walk($child, $fields, $section, $ignored, $rootPath, $depth, $listScope);
                }

                return;
            }
        }

        if (! $ignored) {
            if ($tag === 'img') {
                $this->addImageField($element, $fields, $section, $rootPath);
            }

            if ($tag === 'a' && $element->hasAttribute('href')) {
                $this->addLinkField($element, $fields, $section, $rootPath);
            }
        }

        foreach ($element->childNodes as $child) {
            $this->walk($child, $fields, $section, $ignored, $rootPath, $depth, $listScope);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array{key: string, label: string}|null  $section
     */
    private function addListField(DOMElement $container, array &$fields, ?array $section, ?string $rootPath, int $depth, string $scope): bool
    {
        $items = $this->directItems($container);

        if ($items === []) {
            return false;
        }

        $name = trim($container->getAttribute('data-cc-list')) ?: 'list';
        $key = $this->listKey($name, $scope);
        $activeClass = trim($container->getAttribute('data-cc-active-class'));
        $variants = [];
        $variantIds = [];
        $defaultItems = [];

        foreach ($items as $index => $item) {
            $root = HtmlDocument::pathOf($item);
            $itemFields = [];
            $this->walk($item, $itemFields, $section, false, $root, $depth + 1, $key);

            $signature = $this->itemSignature($item, $itemFields, $activeClass);
            $explicit = trim($item->getAttribute('data-cc-variant'));
            $variantId = $explicit !== ''
                ? $this->slug($explicit)
                : substr(sha1($signature), 0, 10);

            if ($variantId === '') {
                $variantId = substr(sha1($signature), 0, 10);
            }

            if (! isset($variantIds[$variantId])) {
                $variantIds[$variantId] = $signature;
                $variants[] = [
                    'id' => $variantId,
                    'label' => $explicit !== '' ? $explicit : $this->variantLabel($item, count($variants), $activeClass),
                    'source_index' => $index,
                    'tag' => strtolower($item->nodeName),
                    'class' => trim($item->getAttribute('class')),
                    'fields' => $itemFields,
                    'defaults' => $this->defaultsFromFields($itemFields),
                ];
            }

            $defaultItems[] = ['_variant' => $variantId] + $this->defaultsFromFields($itemFields);
        }

        if ($variants === []) {
            return false;
        }

        $fields[] = [
            'key' => $key,
            'type' => 'list',
            'name' => $name,
            'xpath' => $this->relativePath(HtmlDocument::pathOf($container), $rootPath),
            'relative_xpath' => $this->relativePath(HtmlDocument::pathOf($container), $rootPath),
            'section_key' => $section['key'] ?? 'page',
            'section_label' => $section['label'] ?? 'Page',
            'label' => ucwords(str_replace(['-', '_'], ' ', $name)),
            'shared' => $container->hasAttribute('data-cc-shared'),
            'active_class' => $activeClass !== '' ? $activeClass : null,
            'variants' => $variants,
            'default_items' => $defaultItems,
            'max_items' => 50,
            'max_depth' => self::MAX_LIST_DEPTH,
            'editable' => true,
        ];

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function addTextField(DOMNode $node, array &$fields, ?array $section, ?string $rootPath): void
    {
        $text = trim((string) $node->nodeValue);

        if ($text === '' || ! preg_match('/[\p{L}\p{N}]/u', $text)) {
            return;
        }

        $parent = $node->parentNode;

        if (! $parent instanceof DOMElement) {
            return;
        }

        if (in_array(strtolower($parent->nodeName), self::SKIP_TAGS, true)) {
            return;
        }

        $absolute = HtmlDocument::pathOf($node);
        $xpath = $this->relativePath($absolute, $rootPath);
        preg_match('/\/text\(\)\[(\d+)\]$/', $absolute, $matches);

        $fields[] = [
            'key' => $this->key('text', $xpath),
            'type' => 'text',
            'xpath' => $xpath,
            'text_index' => (int) ($matches[1] ?? 1),
            'tag' => strtolower($parent->nodeName),
            'section_key' => $section['key'] ?? 'page',
            'section_label' => $section['label'] ?? 'Page',
            'label' => $this->label($parent, $text),
            'default' => preg_replace('/\s+/u', ' ', $text) ?? $text,
            'long' => mb_strlen($text) > 120,
            'editable' => true,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array{key: string, label: string}|null  $section
     */
    private function addImageField(DOMElement $element, array &$fields, ?array $section, ?string $rootPath): void
    {
        $src = trim($element->getAttribute('src') ?: $element->getAttribute('data-src'));

        if ($src === '') {
            return;
        }

        $absolute = HtmlDocument::pathOf($element);
        $xpath = $this->relativePath($absolute, $rootPath);
        $alt = trim($element->getAttribute('alt'));
        $width = (int) $element->getAttribute('width');
        $height = (int) $element->getAttribute('height');
        $sources = [];

        $parent = $element->parentNode;

        if ($parent instanceof DOMElement && strtolower($parent->nodeName) === 'picture') {
            foreach ($parent->getElementsByTagName('source') as $source) {
                $sources[] = $this->relativePath(HtmlDocument::pathOf($source), $rootPath);
            }
        }

        $fields[] = [
            'key' => $this->key('image', $xpath),
            'type' => 'image',
            'xpath' => $xpath,
            'tag' => 'img',
            'section_key' => $section['key'] ?? 'page',
            'section_label' => $section['label'] ?? 'Page',
            'label' => $alt !== '' ? $alt : 'Image: '.basename(parse_url($src, PHP_URL_PATH) ?: $src),
            'default' => ['src' => $src, 'alt' => $element->getAttribute('alt')],
            'width' => $width > 0 ? $width : null,
            'height' => $height > 0 ? $height : null,
            'sources' => $sources,
            'editable' => true,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array{key: string, label: string}|null  $section
     */
    private function addLinkField(DOMElement $element, array &$fields, ?array $section, ?string $rootPath): void
    {
        $href = trim($element->getAttribute('href'));

        if ($href === '' || $href === '#' || str_starts_with(strtolower($href), 'javascript:')) {
            return;
        }

        $absolute = HtmlDocument::pathOf($element);
        $xpath = $this->relativePath($absolute, $rootPath);
        $text = HtmlDocument::textOf($element, 60);

        $fields[] = [
            'key' => $this->key('link', $xpath),
            'type' => 'link',
            'xpath' => $xpath,
            'tag' => 'a',
            'section_key' => $section['key'] ?? 'page',
            'section_label' => $section['label'] ?? 'Page',
            'label' => $text !== '' ? 'Link: '.$text : 'Link target',
            'default' => $href,
            'editable' => true,
        ];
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

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function itemSignature(DOMElement $item, array $fields, string $activeClass): string
    {
        $classes = $this->variantClasses($item, $activeClass);

        return strtolower($item->nodeName).'|'.implode(' ', $classes).'|'.$this->fieldsSignature($fields);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function fieldsSignature(array $fields): string
    {
        $parts = [];

        foreach ($fields as $field) {
            $parts[] = $field['type'].':'.($field['xpath'] ?? '').':'.($field['name'] ?? '');
        }

        sort($parts);

        return implode(';', $parts);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function defaultsFromFields(array $fields): array
    {
        $defaults = [];

        foreach ($fields as $field) {
            $defaults[$field['key']] = $field['type'] === 'list'
                ? $field['default_items']
                : $field['default'];
        }

        return $defaults;
    }

    private function variantLabel(DOMElement $item, int $index, string $activeClass): string
    {
        return $index === 0 ? 'Default' : 'Style '.($index + 1);
    }

    /**
     * @return list<string>
     */
    private function variantClasses(DOMElement $item, string $activeClass): array
    {
        $classes = preg_split('/\s+/', trim($item->getAttribute('class'))) ?: [];
        $ignored = self::IGNORED_VARIANT_CLASSES;

        if ($activeClass !== '') {
            $ignored[] = $activeClass;
        }

        return array_values(array_filter(
            $classes,
            fn ($class) => $class !== '' && ! in_array($class, $ignored, true)
        ));
    }

    private function listKey(string $name, string $scope): string
    {
        return 'list-'.substr(sha1(($scope !== '' ? $scope.'|' : '').$name), 0, 16);
    }

    private function slug(string $value): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $value) ?? '', '-'));

        return $slug !== '' ? $slug : substr(sha1($value), 0, 10);
    }

    private function relativePath(string $absolute, ?string $root): string
    {
        if ($root === null || $root === '') {
            return $absolute;
        }

        if ($absolute === $root) {
            return '.';
        }

        if (str_starts_with($absolute, $root.'/')) {
            return '.'.substr($absolute, strlen($root));
        }

        return $absolute;
    }

    private function key(string $type, string $xpath): string
    {
        return substr(sha1($type.'|'.$xpath), 0, 16);
    }

    private function label(DOMElement $parent, string $text): string
    {
        $clean = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return mb_strlen($clean) > 80 ? mb_substr($clean, 0, 80).'…' : $clean;
    }

    private function isLandmark(DOMElement $element): bool
    {
        return in_array(strtolower($element->nodeName), self::LANDMARK_TAGS, true)
            || $element->hasAttribute('data-cc-section');
    }

    /**
     * @return array{key: string, label: string}
     */
    private function sectionFor(DOMElement $element): array
    {
        $key = HtmlDocument::pathOf($element);
        $label = trim($element->getAttribute('data-cc-section'));

        if ($label === '') {
            foreach ($element->getElementsByTagName('*') as $child) {
                if (! in_array(strtolower($child->nodeName), ['h1', 'h2', 'h3', 'h4'], true)) {
                    continue;
                }

                $text = HtmlDocument::textOf($child, 40);

                if ($text !== '') {
                    $label = $text;
                    break;
                }
            }
        }

        if ($label === '' && $element->getAttribute('id') !== '') {
            $label = ucwords(str_replace(['-', '_'], ' ', $element->getAttribute('id')));
        }

        if ($label === '' && $element->getAttribute('class') !== '') {
            $classes = preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];
            $words = array_values(array_filter($classes, fn ($class) => mb_strlen($class) > 2));

            if ($words !== []) {
                $label = ucwords(str_replace(['-', '_'], ' ', $words[0]));
            }
        }

        if ($label === '') {
            $label = ucfirst(strtolower($element->nodeName));
        }

        return ['key' => $key, 'label' => $label];
    }

    private function isHidden(DOMElement $element): bool
    {
        if ($element->hasAttribute('hidden') || strtolower($element->getAttribute('aria-hidden')) === 'true') {
            return true;
        }

        $style = strtolower(str_replace(' ', '', $element->getAttribute('style')));

        return str_contains($style, 'display:none') || str_contains($style, 'visibility:hidden');
    }

    /**
     * @return array<string, ?string>
     */
    private function meta(DOMDocument $dom): array
    {
        $title = $dom->getElementsByTagName('title')->item(0);
        $description = null;

        foreach ($dom->getElementsByTagName('meta') as $meta) {
            if (strtolower($meta->getAttribute('name')) === 'description') {
                $description = $meta->getAttribute('content');
                break;
            }
        }

        return [
            'title' => $title ? trim($title->textContent) : null,
            'description' => $description,
        ];
    }
}
