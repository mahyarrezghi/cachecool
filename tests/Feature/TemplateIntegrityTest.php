<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Services\Templates\HtmlDocument;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use Tests\TestCase;

class TemplateIntegrityTest extends TestCase
{
    public function test_templates_have_editable_fields_and_no_demo_artifacts(): void
    {
        $repository = app(TemplateRepository::class);
        $templates = $repository->all();

        $this->assertNotEmpty($templates);

        $banned = [
            'mmrahmanbappi',
            '100-free-html-templates',
            'formspree',
            'your-form-id',
            'id="template-bar"',
            'application/ld+json',
            'images.unsplash.com',
            'unsplash.com',
            'fonts.googleapis.com',
            'fonts.gstatic.com',
            'Free template from',
            'More free templates',
            'See all free templates',
            'Free HTML Templates',
            'Free HTML template',
        ];

        foreach ($templates as $slug => $template) {
            $this->assertNotEmpty($template['pages'], "Template {$slug} has no pages.");
            $this->assertNotEmpty($template['category'], "Template {$slug} has no category.");
            $this->assertNotEmpty($template['thumbnail'], "Template {$slug} has no thumbnail.");

            $thumbnail = $repository->basePath().'/'.$slug.'/'.basename((string) parse_url($template['thumbnail'], PHP_URL_PATH));

            $this->assertFileExists($thumbnail, "Template {$slug} is missing its thumbnail.");
            $this->assertSame('RIFF', substr((string) file_get_contents($thumbnail), 0, 4), "Template {$slug} thumbnail is not a WebP image.");
            $this->assertSame('WEBP', substr((string) file_get_contents($thumbnail), 8, 4), "Template {$slug} thumbnail is not a WebP image.");

            foreach ($template['pages'] as $page) {
                $html = $repository->html($slug, $page['file']);

                $this->assertNotNull($html, "Template {$slug}/{$page['file']} is unreadable.");
                $this->assertStringContainsString('data-cc-app-credit', $html, "Template {$slug}/{$page['file']} has no app credit link.");
                $this->assertStringContainsString('data-cc-app-name', $html, "Template {$slug}/{$page['file']} has no app name placeholder.");
                $this->assertNotEmpty(
                    $repository->schema($slug, $page['file'])['fields'],
                    "Template {$slug}/{$page['file']} has no editable fields."
                );

                foreach ($banned as $needle) {
                    $this->assertStringNotContainsStringIgnoringCase(
                        $needle,
                        $html,
                        "Template {$slug}/{$page['file']} still contains '{$needle}'."
                    );
                }

                $this->assertDoesNotMatchRegularExpression(
                    '/<form[^>]+action="https?:\/\//i',
                    $html,
                    "Template {$slug}/{$page['file']} posts a form to an external endpoint."
                );

                preg_match_all('/(?:src|href)="(assets\/[^"?#]+)"/', $html, $matches);

                foreach (array_unique($matches[1]) as $asset) {
                    $this->assertFileExists(
                        $repository->basePath().'/'.$slug.'/'.$asset,
                        "Template {$slug} is missing {$asset}."
                    );
                }
            }
        }
    }

    public function test_lists_have_editable_items_and_no_unsafe_children(): void
    {
        $repository = app(TemplateRepository::class);

        foreach ($repository->all() as $slug => $template) {
            foreach ($template['pages'] as $page) {
                $dom = HtmlDocument::load((string) $repository->html($slug, $page['file']));
                $xpath = HtmlDocument::xpath($dom);
                $names = [];

                foreach ($xpath->query('//*[@data-cc-list]') as $container) {
                    if (! $container instanceof \DOMElement) {
                        continue;
                    }

                    $name = trim($container->getAttribute('data-cc-list'));
                    $this->assertNotSame('', $name, "Template {$slug}/{$page['file']} has an unnamed list.");

                    $nested = false;
                    $depth = 0;

                    for ($parent = $container->parentNode; $parent instanceof \DOMElement; $parent = $parent->parentNode) {
                        if ($parent->hasAttribute('data-cc-item')) {
                            $nested = true;
                        }

                        if ($parent->hasAttribute('data-cc-list')) {
                            $depth++;
                        }
                    }

                    $this->assertLessThanOrEqual(1, $depth, "Template {$slug}/{$page['file']} nests lists more than two levels deep.");

                    if (! $nested) {
                        $this->assertArrayNotHasKey($name, $names, "Template {$slug}/{$page['file']} repeats list name {$name} at the same level.");
                        $names[$name] = true;
                    }

                    $items = $xpath->query('./*[@data-cc-item]', $container);
                    $this->assertGreaterThan(0, $items->length, "Template {$slug}/{$page['file']} list {$name} has no items.");

                    foreach ($items as $item) {
                        if (! $item instanceof \DOMElement) {
                            continue;
                        }

                        $this->assertSame(0, $xpath->query('.//*[@id]', $item)->length, "Template {$slug}/{$page['file']} list {$name} contains an id.");
                        $this->assertSame(0, $xpath->query('.//script', $item)->length, "Template {$slug}/{$page['file']} list {$name} contains a script.");
                        $this->assertSame(0, $xpath->query('.//form', $item)->length, "Template {$slug}/{$page['file']} list {$name} contains a form.");
                    }
                }
            }
        }
    }

    public function test_wired_forms_collect_an_email_address(): void
    {
        $repository = app(TemplateRepository::class);

        foreach ($repository->all() as $slug => $template) {
            foreach ($template['pages'] as $page) {
                $dom = HtmlDocument::load((string) $repository->html($slug, $page['file']));
                $xpath = HtmlDocument::xpath($dom);

                foreach ($xpath->query('//form') as $form) {
                    if (! $form instanceof \DOMElement) {
                        continue;
                    }

                    if (preg_match('#^https?://#i', trim($form->getAttribute('action')))) {
                        continue;
                    }

                    if ($form->hasAttribute('data-cc-form-ignore')) {
                        continue;
                    }

                    if (strtolower($form->getAttribute('role')) === 'search') {
                        continue;
                    }

                    if ($xpath->query('.//input[@name="q" or @name="s" or @name="query" or @name="search"]', $form)->length > 0) {
                        continue;
                    }

                    $this->assertGreaterThan(
                        0,
                        $xpath->query('.//input[@name="email"]', $form)->length,
                        "Template {$slug}/{$page['file']} has a wired form without an email field."
                    );
                }
            }
        }
    }

    public function test_pages_follow_web_interface_guidelines(): void
    {
        $repository = app(TemplateRepository::class);
        $base = $repository->basePath();

        foreach ($repository->all() as $slug => $template) {
            foreach ($template['pages'] as $page) {
                $this->assertPageFollowsWebInterfaceGuidelines($base, $slug, $page['file']);
            }
        }
    }

    public function test_every_template_ships_a_404_page(): void
    {
        $repository = app(TemplateRepository::class);
        $base = $repository->basePath();

        foreach ($repository->all() as $slug => $template) {
            $html = $repository->html404($slug);
            $label = "{$slug}/404.html";

            $this->assertNotNull($html, "Template {$slug} has no 404.html.");
            $this->assertTrue($template['has_404'], "Template {$slug} does not report a 404 page.");
            $this->assertStringContainsString('name="robots" content="noindex"', $html, "{$label} is indexable.");
            $this->assertStringContainsString('data-cc-app-credit', $html, "{$label} has no app credit link.");
            $this->assertStringContainsString('data-cc-app-name', $html, "{$label} has no app name placeholder.");

            $this->assertPageFollowsWebInterfaceGuidelines($base, $slug, '404.html');

            preg_match_all('/(?:src|href)="(assets\/[^"?#]+)"/', $html, $matches);

            foreach (array_unique($matches[1]) as $asset) {
                $this->assertFileExists(
                    $base.'/'.$slug.'/'.$asset,
                    "Template {$slug} is missing {$asset}."
                );
            }
        }
    }

    public function test_every_template_404_renders_with_its_assets(): void
    {
        $renderer = app(Renderer::class);
        $repository = app(TemplateRepository::class);

        foreach (array_keys($repository->all()) as $slug) {
            $site = new Site(['template_slug' => $slug, 'settings' => []]);
            $html = $renderer->renderError($site);

            $this->assertStringContainsString('<h1', $html, "Template {$slug}/404.html does not render a heading.");
            $this->assertStringContainsString('data-cc-app-credit', $html, "Template {$slug}/404.html loses the app credit after rendering.");
            $this->assertStringContainsString('data-cc-app-name', $html, "Template {$slug}/404.html loses the app name after rendering.");
            $this->assertStringContainsString('/template-assets/'.$slug.'/', $html, "Template {$slug}/404.html does not rewrite its assets.");
        }
    }

    private function assertPageFollowsWebInterfaceGuidelines(string $base, string $slug, string $file): void
    {
        $repository = app(TemplateRepository::class);
        $html = (string) $repository->html($slug, $file);
        $label = "{$slug}/{$file}";
        $dom = HtmlDocument::load($html);
        $xpath = HtmlDocument::xpath($dom);
        $css = $html.$this->linkedStylesheets($base.'/'.$slug.'/'.$file, $html);

        $this->assertMatchesRegularExpression('/<html\b[^>]*\blang="[^"]+"/i', $html, "{$label} has no html lang.");
        $this->assertStringContainsString('name="theme-color"', $html, "{$label} has no theme-color meta.");
        $this->assertStringContainsString('name="color-scheme"', $html, "{$label} has no color-scheme meta.");
        $this->assertMatchesRegularExpression('/<a\b[^>]*class="skip"[^>]*>/i', $html, "{$label} has no skip link.");
        $this->assertSame(1, preg_match_all('/<h1\b/i', $html), "{$label} must have exactly one h1.");

        preg_match_all('/<h([1-6])\b/i', $html, $headings);
        $previous = null;

        foreach (array_map('intval', $headings[1]) as $level) {
            if ($previous !== null) {
                $this->assertLessThanOrEqual($previous + 1, $level, "{$label} skips a heading level.");
            }

            $previous = $level;
        }

        $this->assertSame(
            0,
            $xpath->query('//img[not(@width) or not(@height)]')->length,
            "{$label} has an image without explicit dimensions."
        );
        $this->assertSame(0, $xpath->query('//img[not(@alt)]')->length, "{$label} has an image without alt text.");
        $this->assertSame(
            0,
            $xpath->query('//img[not(@loading) and not(@fetchpriority)]')->length,
            "{$label} has an image without a loading or fetchpriority hint."
        );
        $this->assertDoesNotMatchRegularExpression(
            '/user-scalable\s*=\s*no|maximum-scale\s*=\s*1/i',
            $html,
            "{$label} disables browser zoom."
        );

        $this->assertSame(
            0,
            $xpath->query('//input[@type!="hidden" and @type!="submit" and @type!="button" and @type!="checkbox" and @type!="radio" and @type!="file" and @type!="image" and @type!="range" and not(@autocomplete)]')->length,
            "{$label} has an input without autocomplete."
        );

        foreach ($xpath->query('//*[@placeholder]') as $element) {
            if (! $element instanceof \DOMElement) {
                continue;
            }

            $this->assertStringEndsWith(
                '…',
                trim($element->getAttribute('placeholder')),
                "{$label} placeholder should end with an ellipsis."
            );
        }

        $this->assertMatchesRegularExpression('/color-scheme\s*:/i', $css, "{$label} has no color-scheme declaration.");
        $this->assertMatchesRegularExpression('/:focus-visible/i', $css, "{$label} has no :focus-visible styles.");
        $this->assertMatchesRegularExpression('/touch-action\s*:/i', $css, "{$label} has no touch-action declaration.");
        $this->assertMatchesRegularExpression('/font-variant-numeric\s*:/i', $css, "{$label} has no tabular numeral styles.");
        $this->assertMatchesRegularExpression('/text-wrap\s*:/i', $css, "{$label} has no text-wrap declaration.");
        $this->assertMatchesRegularExpression('/scroll-padding-top\s*:/i', $css, "{$label} has no scroll padding for anchors.");
        $this->assertMatchesRegularExpression('/select\s*\{[^}]*background-color/i', $css, "{$label} has no explicit select styling.");
        $this->assertDoesNotMatchRegularExpression('/outline\s*:\s*(?:none|0)\b/i', $css, "{$label} removes the focus outline.");
        $this->assertDoesNotMatchRegularExpression('/transition\s*:\s*all\b/i', $css, "{$label} animates all properties.");

        if (preg_match('/@keyframes|\banimation\s*:/i', $css) === 1) {
            $this->assertStringContainsString('prefers-reduced-motion', $css, "{$label} animates without prefers-reduced-motion.");
        }

        $markup = preg_replace(['/href="data:[^"]*"/i', '/<link\b[^>]*>/i'], '', $html);
        preg_match_all('/<svg\b[^>]*>/i', $markup, $svgs);

        foreach ($svgs[0] as $svg) {
            $this->assertMatchesRegularExpression(
                '/aria-hidden="true"|role="(?:img|presentation)"/i',
                $svg,
                "{$label} exposes a decorative SVG to assistive technology."
            );
        }

        if ($xpath->query('//*[@aria-pressed]')->length > 0) {
            $this->assertMatchesRegularExpression(
                '/aria-live="(?:polite|assertive)"|role="status"/i',
                $html,
                "{$label} updates visible state without an aria-live region."
            );
        }

        if ($xpath->query('//*[@data-cc-price-text]')->length > 0) {
            $this->assertMatchesRegularExpression(
                '/aria-live="(?:polite|assertive)"/i',
                $html,
                "{$label} updates pricing without an aria-live region."
            );
        }

        if (str_contains($html, 'class="burger"')) {
            $this->assertStringContainsString('Escape', $html, "{$label} menu cannot be closed with Escape.");
        }
    }

    private function linkedStylesheets(string $pagePath, string $html): string
    {
        $css = '';

        preg_match_all('/<link\b[^>]*href="([^"]+\.css)"[^>]*>/i', $html, $matches);

        foreach (array_unique($matches[1]) as $href) {
            $path = str_starts_with($href, '/') ? $href : dirname($pagePath).'/'.$href;

            if (is_file($path)) {
                $css .= (string) file_get_contents($path);
            }
        }

        return $css;
    }

    public function test_donation_form_collects_contact_and_gift_details(): void
    {
        $html = (string) app(TemplateRepository::class)->html('charity', 'index.html');

        foreach ([
            'name="name"',
            'name="email"',
            'name="amount"',
            'name="frequency"',
            'name="gift_aid"',
            'data-cc-success=',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_widget_forms_opt_out_of_wiring(): void
    {
        $repository = app(TemplateRepository::class);

        foreach (['plumber', 'prismo'] as $slug) {
            $this->assertStringContainsString(
                'data-cc-form-ignore',
                (string) $repository->html($slug, 'index.html')
            );
        }
    }
}
