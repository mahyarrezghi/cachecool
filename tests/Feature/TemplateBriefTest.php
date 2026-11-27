<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Services\Sites\SiteBrief;
use App\Services\Templates\TemplateRepository;
use Tests\TestCase;

class TemplateBriefTest extends TestCase
{
    /**
     * Core answer keys the template questions must not shadow.
     *
     * @var list<string>
     */
    private const CORE_KEYS = [
        'business_name', 'what_you_do', 'audience', 'differentiators', 'existing_copy',
        'offerings', 'primary_cta', 'contact_email', 'contact_phone', 'location',
        'address', 'hours', 'social_links', 'tone', 'language', 'notes',
    ];

    public function test_every_template_ships_a_valid_brief(): void
    {
        $templates = app(TemplateRepository::class)->all();

        $this->assertNotEmpty($templates);

        foreach ($templates as $slug => $template) {
            $brief = $template['brief'] ?? null;

            $this->assertIsArray($brief, "Template {$slug} has no brief block.");
            $this->assertGreaterThanOrEqual(2, count($brief['questions']), "Template {$slug} needs at least two questions.");
            $this->assertLessThanOrEqual(8, count($brief['questions']), "Template {$slug} has too many questions.");
            $this->assertLessThanOrEqual(240, mb_strlen((string) ($brief['intro'] ?? '')), "Template {$slug} intro is too long.");

            $keys = [];

            foreach ($brief['questions'] as $question) {
                $key = $question['key'];

                $this->assertMatchesRegularExpression('/^[a-z0-9_]{1,40}$/', $key, "Template {$slug} has an invalid key {$key}.");
                $this->assertArrayNotHasKey($key, $keys, "Template {$slug} repeats key {$key}.");
                $this->assertNotContains($key, self::CORE_KEYS, "Template {$slug} shadows core key {$key}.");
                $this->assertContains($question['type'], ['text', 'textarea', 'select'], "Template {$slug} key {$key} has an invalid type.");
                $this->assertNotSame('', trim((string) $question['label']), "Template {$slug} key {$key} has no label.");
                $this->assertLessThanOrEqual(140, mb_strlen((string) $question['label']));
                $this->assertLessThanOrEqual(240, mb_strlen((string) ($question['hint'] ?? '')));

                if ($question['type'] === 'select') {
                    $this->assertGreaterThanOrEqual(2, count((array) ($question['options'] ?? [])), "Template {$slug} key {$key} needs options.");
                }

                $keys[$key] = true;
            }

            $this->assertContains(true, array_map(fn (array $question) => $question['required'] ?? false, $brief['questions']), "Template {$slug} has no required question.");
        }
    }

    public function test_template_questions_are_loaded_into_the_brief_groups(): void
    {
        $brief = app(SiteBrief::class);
        $templates = app(TemplateRepository::class)->all();

        foreach (['copper-crumb', 'ardent-legal', 'lotus-room', 'relay'] as $slug) {
            $site = new Site(['template_slug' => $slug]);
            $groups = collect($brief->groups($site))->keyBy('key');

            $this->assertTrue($groups->has('template'), "Template {$slug} questions missing from the brief.");
            $this->assertNotEmpty($groups->get('template')['questions']);
            $this->assertSame($templates[$slug]['brief']['questions'][0]['label'], $groups->get('template')['questions'][0]['label']);
        }
    }
}
