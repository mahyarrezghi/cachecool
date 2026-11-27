<?php

namespace Tests\Feature;

use App\Services\Templates\CopyPrompt;
use Tests\TestCase;

class CopyPromptTest extends TestCase
{
    public function test_the_prompt_protects_against_leftover_template_facts(): void
    {
        $prompt = app(CopyPrompt::class)->systemPrompt();

        $this->assertStringContainsString('fact about another person or business', $prompt);
        $this->assertStringContainsString('neutral wording', $prompt);
        $this->assertStringContainsString('category-level copy', $prompt);
    }
}
