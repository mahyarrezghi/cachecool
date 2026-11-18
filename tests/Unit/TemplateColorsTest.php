<?php

namespace Tests\Unit;

use App\Services\Templates\TemplateRepository;
use Tests\TestCase;

class TemplateColorsTest extends TestCase
{
    public function test_inline_root_colors_are_discovered(): void
    {
        $colors = collect(app(TemplateRepository::class)->colors('nimbus', 'index.html'));

        $this->assertSame([
            'key' => '--blue',
            'label' => 'Blue',
            'default' => '#0b3d91',
        ], $colors->firstWhere('key', '--blue'));

        $this->assertFalse($colors->contains('key', '--font'));
        $this->assertTrue($colors->every(fn (array $color) => preg_match('/^#[0-9a-f]{6}$/', $color['default']) === 1));
    }

    public function test_linked_stylesheet_colors_are_discovered(): void
    {
        $colors = collect(app(TemplateRepository::class)->colors('northwind', 'index.html'));

        $this->assertSame([
            'key' => '--accent',
            'label' => 'Accent',
            'default' => '#c1552d',
        ], $colors->firstWhere('key', '--accent'));

        $this->assertFalse($colors->contains('key', '--serif'));
    }
}
