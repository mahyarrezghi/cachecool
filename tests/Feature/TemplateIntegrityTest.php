<?php

namespace Tests\Feature;

use App\Services\Templates\HtmlDocument;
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
