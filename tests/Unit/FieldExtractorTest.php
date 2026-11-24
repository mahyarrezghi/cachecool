<?php

namespace Tests\Unit;

use App\Services\Templates\FieldExtractor;
use PHPUnit\Framework\TestCase;

class FieldExtractorTest extends TestCase
{
    private function html(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head><title>Example page</title><meta name="description" content="A description"></head>
<body>
<header><a href="index.html">Home</a></header>
<main>
    <section>
        <h1>Welcome to <span>Example</span></h1>
        <p data-cc-ignore="1">Do not touch this</p>
        <p style="display:none">Hidden text</p>
        <img src="assets/hero.jpg" alt="Hero image" width="1600" height="900">
        <a href="about.html">About us</a>
        <p>Café — naïve résumé</p>
    </section>
</main>
</body>
</html>
HTML;
    }

    public function test_detects_text_image_and_link_fields(): void
    {
        $schema = (new FieldExtractor)->extract($this->html());
        $fields = collect($schema['fields']);

        $this->assertContains('Welcome to', $fields->where('type', 'text')->pluck('default')->all());
        $this->assertContains('Example', $fields->where('type', 'text')->pluck('default')->all());
        $this->assertSame('Example page', $schema['meta']['title']);
        $this->assertSame('A description', $schema['meta']['description']);

        $image = $fields->firstWhere('type', 'image');
        $this->assertSame('assets/hero.jpg', $image['default']['src']);
        $this->assertSame('Hero image', $image['default']['alt']);
        $this->assertSame(1600, $image['width']);
        $this->assertSame(900, $image['height']);

        $links = $fields->where('type', 'link')->pluck('default')->all();
        $this->assertContains('about.html', $links);
        $this->assertContains('index.html', $links);
    }

    public function test_image_dimensions_are_null_without_size_attributes(): void
    {
        $schema = (new FieldExtractor)->extract('<html><body><img src="assets/hero.jpg" alt="Hero image"></body></html>');
        $image = collect($schema['fields'])->firstWhere('type', 'image');

        $this->assertNull($image['width']);
        $this->assertNull($image['height']);
    }

    public function test_skips_ignored_hidden_and_empty_nodes(): void
    {
        $schema = (new FieldExtractor)->extract($this->html());
        $defaults = collect($schema['fields'])->pluck('default')->map(fn ($value) => is_array($value) ? json_encode($value) : $value);

        $this->assertFalse($defaults->contains('Do not touch this'));
        $this->assertFalse($defaults->contains('Hidden text'));
    }

    public function test_keeps_utf8_text_intact(): void
    {
        $schema = (new FieldExtractor)->extract($this->html());
        $defaults = collect($schema['fields'])->pluck('default');

        $this->assertTrue($defaults->contains('Café — naïve résumé'));
    }

    public function test_keys_are_stable_between_runs(): void
    {
        $first = collect((new FieldExtractor)->extract($this->html())['fields'])->pluck('key');
        $second = collect((new FieldExtractor)->extract($this->html())['fields'])->pluck('key');

        $this->assertSame($first->all(), $second->all());
    }
}
