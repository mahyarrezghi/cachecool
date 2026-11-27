<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Templates\CopyPrompt;
use App\Services\Templates\TemplateRepository;
use Tests\TestCase;

class CopyPromptFieldMapTest extends TestCase
{
    public function test_form_chrome_and_legal_text_are_not_treated_as_copy(): void
    {
        $visit = $this->page('/visit', 'visit.html');
        $defaults = $this->defaults($visit);

        $this->assertNotContains('Name', $defaults);
        $this->assertNotContains('Your question', $defaults);

        // CTA buttons are copy, so they stay writable.
        $this->assertContains('Send message', $defaults);

        foreach (app(CopyPrompt::class)->fieldMap($visit)['fields'] as $field) {
            $this->assertNotContains($field['tag'], ['label', 'legend', 'output', 'option']);
            $this->assertStringNotContainsString('©', $field['default']);
            $this->assertStringNotContainsString('never share', $field['default']);
        }

        $home = $this->page('/', 'index.html');
        $this->assertNotContains('Collection date', $this->defaults($home));
    }

    public function test_a_template_owner_credit_is_reported_not_hidden(): void
    {
        $home = $this->page('/', 'index.html');

        $this->assertContains('Nia Okafor, baker and owner', $this->defaults($home));
    }

    public function test_a_footer_tagline_is_still_written_but_footer_titles_are_not(): void
    {
        config(['sites.templates_path' => base_path('templates')]);
        app()->forgetInstance(TemplateRepository::class);

        $fields = app(CopyPrompt::class)->fieldMap($this->page('/', 'index.html', 'aperture'))['fields'];
        $defaults = collect($fields)->pluck('default')->all();

        $this->assertContains(
            'Portrait, editorial and wedding photography and film in East London. Considered light, documentary timing and a calm room.',
            $defaults
        );
        $this->assertNotContains('Explore', $defaults);
        $this->assertNotContains('Contact', $defaults);
    }

    private function page(string $path, string $file, string $slug = 'copper-crumb'): SitePage
    {
        $site = new Site([
            'name' => 'Example Site',
            'template_slug' => $slug,
            'settings' => [],
        ]);

        $page = new SitePage([
            'path' => $path,
            'template_file' => $file,
        ]);
        $page->setRelation('site', $site);

        return $page;
    }

    /**
     * @return list<string>
     */
    private function defaults(SitePage $page): array
    {
        return collect(app(CopyPrompt::class)->fieldMap($page)['fields'])->pluck('default')->all();
    }
}
