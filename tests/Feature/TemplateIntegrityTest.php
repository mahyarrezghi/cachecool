<?php

namespace Tests\Feature;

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
}
