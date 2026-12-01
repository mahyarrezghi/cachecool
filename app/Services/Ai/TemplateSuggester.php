<?php

namespace App\Services\Ai;

use App\Services\Templates\TemplateRepository;
use App\Support\AiSettings;
use Illuminate\Support\Str;

class TemplateSuggester
{
    public function __construct(
        private AiSettings $settings,
        private SystemOneClient $client,
        private TemplateRepository $templates,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->classifierConfigured();
    }

    /**
     * Pick the template category that best fits a short business description.
     */
    public function suggest(string $description): ?string
    {
        $labels = [];
        $criteria = [];

        foreach ($this->templates->enabled() as $template) {
            $category = (string) ($template['category'] ?? 'Other');
            $key = Str::slug($category, '_');
            $labels[$key] = $category;
            $criteria[$key] ??= [
                'what' => 'A business that fits the '.$category.' template category.',
                'includes' => [],
            ];

            $example = trim((string) ($template['description'] ?? ''));

            if ($example !== '' && count($criteria[$key]['includes']) < 4) {
                $criteria[$key]['includes'][] = $example;
            }
        }

        if (count($criteria) < 2) {
            return null;
        }

        $answers = $this->client->ask(
            ['business' => ['description' => $description]],
            [
                'category' => [
                    'type' => 'choice',
                    'instructions' => 'Which website template category best fits this business? Pick the closest category even if it is not exact.',
                    'criteria' => $criteria,
                ],
            ],
        );

        $answer = $answers['category'] ?? null;

        if (! is_array($answer) || ! is_string($answer['choice'] ?? null)) {
            throw new AiException('The template suggestion returned an invalid response.');
        }

        return $labels[$answer['choice']] ?? null;
    }
}
