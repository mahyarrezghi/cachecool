<?php

namespace Database\Factories;

use App\Models\Site;
use App\Models\SitePage;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Site>
 */
class SiteFactory extends Factory
{
    protected $model = Site::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(2),
            'template_slug' => 'northwind',
        ];
    }

    public function withPages(?string $template = null): static
    {
        return $this
            ->state($template ? ['template_slug' => $template] : [])
            ->afterCreating(function (Site $site) {
                foreach (app(TemplateRepository::class)->pages($site->template_slug) as $page) {
                    SitePage::factory()->for($site)->create([
                        'path' => $page['path'],
                        'template_file' => $page['file'],
                        'title' => $page['name'] ?? $page['title'],
                    ]);
                }
            });
    }
}
