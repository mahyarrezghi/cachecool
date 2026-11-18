<?php

namespace Database\Factories;

use App\Models\Site;
use App\Models\SitePage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SitePage>
 */
class SitePageFactory extends Factory
{
    protected $model = SitePage::class;

    public function definition(): array
    {
        return [
            'site_id' => Site::factory(),
            'path' => '/'.fake()->unique()->slug(2),
            'template_file' => 'index.html',
            'title' => fake()->sentence(3),
        ];
    }
}
