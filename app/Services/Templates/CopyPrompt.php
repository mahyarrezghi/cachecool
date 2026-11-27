<?php

namespace App\Services\Templates;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Sites\SiteContent;

class CopyPrompt
{
    private const NAV_SECTIONS = ['skip', 'navigation', 'pages', 'product', 'footer nav'];

    /**
     * Tags that belong to form chrome rather than website copy.
     *
     * @var list<string>
     */
    private const CHROME_TAGS = ['label', 'legend', 'output', 'option', 'optgroup'];

    private const LEGAL_PATTERN = '/\b(we never share|privacy policy|terms and conditions|terms of service|all rights reserved)\b|©/iu';

    public function __construct(
        private SiteContent $content,
        private TemplateRepository $templates,
    ) {}

    public function systemPrompt(): string
    {
        return <<<'PROMPT'
You are a senior website copywriter for small businesses. You write concise, concrete copy that sounds like the business owner, not like an agency.

Rules:
- Use only facts from the client's brief. Never invent testimonials, awards, statistics, prices, dates, certifications, guarantees, team members or years in business.
- If the brief does not give you enough for a field, return null and keep the template default, unless the default contains a fact about another person or business (owner or founder names, testimonials, author credits, addresses, phone numbers, prices, statistics, dates or claims). For those fields write short neutral wording, or the client's business name where it suits, instead of keeping the sample fact.
- When the brief is thin, write plain category-level copy rather than inventing detail to fill the gap.
- If the brief includes existing website copy, reuse its facts and prefer its wording.
- Keep the same language as the brief. Match the requested tone.
- Plain text only. No HTML, markdown, quotes around the whole value, emoji or hashtags.
- Respect max_chars for every value. Shorter is better and layouts break with long copy.
- Do not mention AI, templates or the questionnaire.
- Keep navigation, footer links, legal text, price fields and image alt text unchanged.
- Return one valid JSON object and nothing else.

Response shape:
{
  "seo_title": "page title for search results, max 70 characters",
  "description": "meta description for this page, max 160 characters",
  "tagline": "optional one-line site tagline",
  "fields": { "<field key>": "new text or null" },
  "lists": { "<list key>": [ { "_variant": "<variant id>", "<text field key>": "new text" } ] }
}
PROMPT;
    }

    /**
     * @return array{fields: list<array<string, mixed>>, lists: list<array<string, mixed>>}
     */
    public function fieldMap(SitePage $page): array
    {
        $fields = [];
        $lists = [];

        foreach ($this->content->fieldsFor($page) as $field) {
            if ($this->isNavigationSection($field['section_label'] ?? null)) {
                continue;
            }

            if ($this->isChrome($field)) {
                continue;
            }

            if (($field['type'] ?? '') === 'list') {
                if (($field['shared'] ?? false) === true) {
                    continue;
                }

                $list = $this->listField($field);

                if ($list !== null) {
                    $lists[] = $list;
                }

                continue;
            }

            if (($field['type'] ?? '') !== 'text') {
                continue;
            }

            $default = (string) ($field['default'] ?? '');
            $tag = mb_strtolower((string) ($field['tag'] ?? ''));

            if ($default === '' || $tag === 'a' || $this->looksNumeric($default)) {
                continue;
            }

            $fields[] = [
                'key' => (string) $field['key'],
                'label' => (string) ($field['label'] ?? ''),
                'section' => (string) ($field['section_label'] ?? ''),
                'tag' => $tag,
                'max_chars' => $this->maxChars($tag, $default),
                'default' => $default,
            ];
        }

        return ['fields' => $fields, 'lists' => $lists];
    }

    /**
     * Fields that are identical on every page and should be written once.
     *
     * @return list<string>
     */
    public function sharedKeys(Site $site): array
    {
        if ($site->pages->count() < 2) {
            return [];
        }

        $common = null;

        foreach ($site->pages as $page) {
            $map = [];

            foreach ($this->content->fieldsFor($page) as $field) {
                if (! in_array($field['type'] ?? '', ['text', 'list'], true)) {
                    continue;
                }

                if (($field['type'] ?? '') === 'list' && ! ($field['shared'] ?? false)) {
                    continue;
                }

                $map[(string) $field['key']] = $field['type'].'|'.json_encode(
                    $field['default'] ?? $field['default_items'] ?? null,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                );
            }

            $common = $common === null ? $map : array_intersect_assoc($common, $map);
        }

        return array_keys($common ?? []);
    }

    /**
     * @param  array<string, string>  $brief
     * @param  array{fields: list<array<string, mixed>>, lists: list<array<string, mixed>>}  $fieldMap
     * @return array<string, mixed>
     */
    public function payload(Site $site, SitePage $page, array $brief, array $fieldMap): array
    {
        $template = $this->templates->find($site->template_slug);

        return [
            'task' => 'Write the copy for this page of the website.',
            'site' => [
                'name' => $site->name,
                'description' => $site->description,
                'template' => $template['name'] ?? $site->template_slug,
                'category' => $template['category'] ?? null,
            ],
            'brief' => $brief,
            'page' => [
                'title' => $page->title,
                'path' => $page->path,
                'is_home' => $page->path === '/',
            ],
            'fields' => $fieldMap['fields'],
            'lists' => $fieldMap['lists'],
            'instructions' => [
                'Return a value for every field you can support with the brief.',
                'Use null for fields the brief does not cover.',
                'Write seo_title and description for this specific page.',
                'For lists, keep the same _variant ids and the same number of items unless the brief clearly provides a different list.',
                'Do not invent prices, numbers, testimonials or credentials.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>|null
     */
    private function listField(array $field): ?array
    {
        $variants = [];
        $maxItems = max(1, min(12, (int) ($field['max_items'] ?? 50)));

        foreach ((array) ($field['variants'] ?? []) as $variant) {
            $subfields = [];

            foreach ((array) ($variant['fields'] ?? []) as $sub) {
                if (($sub['type'] ?? '') !== 'text') {
                    continue;
                }

                $default = (string) ($sub['default'] ?? '');
                $tag = mb_strtolower((string) ($sub['tag'] ?? ''));

                if ($default === '' || $this->looksNumeric($default)) {
                    continue;
                }

                $subfields[] = [
                    'key' => (string) $sub['key'],
                    'label' => (string) ($sub['label'] ?? ''),
                    'tag' => $tag,
                    'max_chars' => $this->maxChars($tag, $default),
                    'default' => $default,
                ];
            }

            if ($subfields === [] || ! is_string($variant['id'] ?? null)) {
                continue;
            }

            $variants[] = [
                'id' => $variant['id'],
                'label' => (string) ($variant['label'] ?? $variant['id']),
                'fields' => $subfields,
            ];
        }

        if ($variants === []) {
            return null;
        }

        $items = [];

        foreach (array_slice((array) ($field['default_items'] ?? []), 0, $maxItems) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $clean = [];

            if (is_string($item['_variant'] ?? null)) {
                $clean['_variant'] = $item['_variant'];
            }

            foreach ($variants as $variant) {
                foreach ($variant['fields'] as $sub) {
                    if (isset($item[$sub['key']])) {
                        $clean[$sub['key']] = (string) $item[$sub['key']];
                    }
                }
            }

            if ($clean !== []) {
                $items[] = $clean;
            }
        }

        return [
            'key' => (string) $field['key'],
            'label' => (string) ($field['label'] ?? ''),
            'section' => (string) ($field['section_label'] ?? ''),
            'max_items' => $maxItems,
            'variants' => $variants,
            'items' => $items,
        ];
    }

    public function maxChars(string $tag, string $default): int
    {
        $length = mb_strlen(trim($default));

        $cap = match ($tag) {
            'h1' => 80,
            'h2', 'h3', 'h4', 'h5', 'h6' => 110,
            'button' => 50,
            'th' => 40,
            'p', 'blockquote' => 380,
            'li', 'td' => 240,
            'span', 'div', 'strong', 'em', 'small', 'figcaption' => 240,
            default => 240,
        };

        return max(32, min($cap, max((int) ceil($length * 1.6), $length + 16)));
    }

    public function clamp(string $value, int $max): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) <= $max) {
            return $value;
        }

        $cut = mb_substr($value, 0, $max);
        $space = mb_strrpos($cut, ' ');

        if ($space !== false && $space > (int) ($max * 0.6)) {
            $cut = mb_substr($cut, 0, $space);
        }

        $cut = rtrim($cut, " \t\n\r\0\x0B.,;:—-");

        return $cut === '' ? null : $cut;
    }

    private function looksNumeric(string $value): bool
    {
        return preg_match('#^[\s\d.,+%$€£¥:/-]+$#u', $value) === 1;
    }

    /**
     * Form controls, legal boilerplate and footer column titles are never copy.
     *
     * @param  array<string, mixed>  $field
     */
    private function isChrome(array $field): bool
    {
        $tag = mb_strtolower((string) ($field['tag'] ?? ''));

        if (in_array($tag, self::CHROME_TAGS, true)) {
            return true;
        }

        if (
            in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)
            && str_contains((string) ($field['xpath'] ?? ''), '/footer')
        ) {
            return true;
        }

        $default = is_scalar($field['default'] ?? null) ? trim((string) $field['default']) : '';

        return $default !== '' && preg_match(self::LEGAL_PATTERN, $default) === 1;
    }

    private function isNavigationSection(?string $label): bool
    {
        return in_array(mb_strtolower(trim((string) $label)), self::NAV_SECTIONS, true);
    }
}
