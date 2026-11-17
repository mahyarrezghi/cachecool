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

    /**
     * @return array{fields: list<array<string, mixed>>, meta: array<string, ?string>}
     */
    public function extract(string $html): array
    {
        $dom = HtmlDocument::load($html);
        $body = HtmlDocument::body($dom);
        $fields = [];

        if ($body) {
            $this->walk($body, $fields, null, false);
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
    private function walk(DOMNode $node, array &$fields, ?array $section, bool $ignored): void
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            if (! $ignored) {
                $this->addTextField($node, $fields, $section);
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

        if ($element->hasAttribute('data-cc-ignore') || $this->isHidden($element)) {
            return;
        }

        if ($tag !== 'body' && $tag !== 'html' && ($section === null || $this->isLandmark($element))) {
            $section = $this->sectionFor($element);
        }

        if (! $ignored) {
            if ($tag === 'img') {
                $this->addImageField($element, $fields, $section);
            }

            if ($tag === 'a' && $element->hasAttribute('href')) {
                $this->addLinkField($element, $fields, $section);
            }
        }

        foreach ($element->childNodes as $child) {
            $this->walk($child, $fields, $section, $ignored);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array{key: string, label: string}|null  $section
     */
    private function addTextField(DOMNode $node, array &$fields, ?array $section): void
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

        $xpath = HtmlDocument::pathOf($node);
        preg_match('/\/text\(\)\[(\d+)\]$/', $xpath, $matches);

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
    private function addImageField(DOMElement $element, array &$fields, ?array $section): void
    {
        $src = trim($element->getAttribute('src') ?: $element->getAttribute('data-src'));

        if ($src === '') {
            return;
        }

        $xpath = HtmlDocument::pathOf($element);
        $alt = trim($element->getAttribute('alt'));
        $sources = [];

        $parent = $element->parentNode;

        if ($parent instanceof DOMElement && strtolower($parent->nodeName) === 'picture') {
            foreach ($parent->getElementsByTagName('source') as $source) {
                $sources[] = HtmlDocument::pathOf($source);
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
            'sources' => $sources,
            'editable' => true,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array{key: string, label: string}|null  $section
     */
    private function addLinkField(DOMElement $element, array &$fields, ?array $section): void
    {
        $href = trim($element->getAttribute('href'));

        if ($href === '' || $href === '#' || str_starts_with(strtolower($href), 'javascript:')) {
            return;
        }

        $xpath = HtmlDocument::pathOf($element);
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
