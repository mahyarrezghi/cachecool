<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Services\Templates\TemplateRepository;
use Illuminate\Validation\Rule;

class SiteBrief
{
    public const TEMPLATE_PREFIX = 'tpl_';

    /**
     * Questions every website answers, regardless of template.
     *
     * @var list<array<string, mixed>>
     */
    private const CORE = [
        [
            'group' => 'about',
            'key' => 'business_name',
            'label' => 'Business or website name',
            'type' => 'text',
            'required' => true,
            'prefill' => 'name',
            'max' => 120,
        ],
        [
            'group' => 'about',
            'key' => 'what_you_do',
            'label' => 'What do you do?',
            'type' => 'textarea',
            'required' => true,
            'hint' => 'One or two plain sentences a customer would understand.',
            'max' => 800,
        ],
        [
            'group' => 'about',
            'key' => 'audience',
            'label' => 'Who do you serve?',
            'type' => 'textarea',
            'hint' => 'For example: families in Bristol, small businesses, first-time buyers.',
            'max' => 500,
        ],
        [
            'group' => 'about',
            'key' => 'differentiators',
            'label' => 'What makes you different?',
            'type' => 'textarea',
            'hint' => 'Anything real you want a visitor to remember.',
            'max' => 800,
        ],
        [
            'group' => 'about',
            'key' => 'existing_copy',
            'label' => 'Paste any existing website copy',
            'type' => 'textarea',
            'hint' => 'Optional. We adapt it instead of starting from scratch.',
            'max' => 8000,
        ],
        [
            'group' => 'offer',
            'key' => 'offerings',
            'label' => 'Services or products',
            'type' => 'textarea',
            'hint' => 'One per line: name — short description.',
            'max' => 4000,
        ],
        [
            'group' => 'offer',
            'key' => 'primary_cta',
            'label' => 'Main call to action',
            'type' => 'text',
            'placeholder' => 'Book a call',
            'hint' => 'What should a visitor do next?',
            'max' => 80,
        ],
        [
            'group' => 'contact',
            'key' => 'contact_email',
            'label' => 'Contact email',
            'type' => 'email',
            'prefill' => 'contact_email',
            'max' => 255,
        ],
        [
            'group' => 'contact',
            'key' => 'contact_phone',
            'label' => 'Phone',
            'type' => 'text',
            'max' => 60,
        ],
        [
            'group' => 'contact',
            'key' => 'location',
            'label' => 'Where are you based, and which areas do you cover?',
            'type' => 'text',
            'max' => 240,
        ],
        [
            'group' => 'contact',
            'key' => 'address',
            'label' => 'Address',
            'type' => 'textarea',
            'max' => 500,
        ],
        [
            'group' => 'contact',
            'key' => 'hours',
            'label' => 'Opening hours',
            'type' => 'textarea',
            'hint' => 'One per line, for example: Monday–Friday 9am–5pm.',
            'max' => 1000,
        ],
        [
            'group' => 'contact',
            'key' => 'social_links',
            'label' => 'Social links',
            'type' => 'textarea',
            'hint' => 'One per line: label — https://...',
            'max' => 1000,
        ],
        [
            'group' => 'voice',
            'key' => 'tone',
            'label' => 'Tone of voice',
            'type' => 'select',
            'options' => ['Friendly', 'Professional', 'Bold', 'Warm', 'Minimal', 'Playful'],
            'max' => 40,
        ],
        [
            'group' => 'voice',
            'key' => 'language',
            'label' => 'Language',
            'type' => 'text',
            'placeholder' => 'English',
            'max' => 60,
        ],
        [
            'group' => 'voice',
            'key' => 'notes',
            'label' => 'Anything else we should know?',
            'type' => 'textarea',
            'max' => 2000,
        ],
    ];

    /**
     * @var array<string, string>
     */
    private const GROUPS = [
        'about' => 'About your business',
        'offer' => 'What you offer',
        'contact' => 'Contact and location',
        'voice' => 'Voice and goals',
        'template' => 'Template details',
    ];

    public function __construct(private TemplateRepository $templates) {}

    public function isComplete(Site $site): bool
    {
        foreach ($this->questions($site) as $question) {
            if (($question['required'] ?? false) && trim((string) ($question['value'] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    public function answers(Site $site): array
    {
        $brief = $site->settings['brief'] ?? [];
        $answers = is_array($brief) ? ($brief['answers'] ?? []) : [];

        if (! is_array($answers)) {
            return [];
        }

        return array_filter(array_map(
            fn ($value) => is_scalar($value) ? trim((string) $value) : '',
            $answers
        ), fn ($value) => $value !== '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function questions(Site $site): array
    {
        $answers = $this->answers($site);
        $questions = [];

        foreach (self::CORE as $question) {
            $value = $answers[$question['key']] ?? '';

            if ($value === '' && isset($question['prefill'])) {
                $value = (string) ($site->{$question['prefill']} ?? '');
            }

            $questions[] = $question + ['value' => $value];
        }

        $template = $this->templates->find($site->template_slug);
        $brief = $template['brief'] ?? null;

        if (is_array($brief)) {
            foreach ($brief['questions'] as $question) {
                $key = self::TEMPLATE_PREFIX.$question['key'];
                $questions[] = array_merge($question, [
                    'group' => 'template',
                    'key' => $key,
                    'value' => $answers[$key] ?? '',
                    'template_intro' => $brief['intro'] ?? null,
                ]);
            }
        }

        return $questions;
    }

    /**
     * @return list<array{key: string, label: string, intro: ?string, questions: list<array<string, mixed>>}>
     */
    public function groups(Site $site): array
    {
        $groups = [];

        foreach ($this->questions($site) as $question) {
            $key = (string) ($question['group'] ?? 'about');
            $groups[$key] ??= [
                'key' => $key,
                'label' => $key === 'template'
                    ? (($this->templates->find($site->template_slug)['name'] ?? 'Template').' details')
                    : (self::GROUPS[$key] ?? ucfirst($key)),
                'intro' => $key === 'template' ? ($question['template_intro'] ?? null) : null,
                'questions' => [],
            ];
            $groups[$key]['questions'][] = $question;
        }

        return array_values($groups);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(Site $site): array
    {
        $rules = [];

        foreach ($this->questions($site) as $question) {
            $key = (string) $question['key'];
            $fieldRules = [];

            if ($question['required'] ?? false) {
                $fieldRules[] = 'required';
            } else {
                $fieldRules[] = 'nullable';
            }

            $fieldRules[] = match ($question['type']) {
                'email' => 'email',
                'select' => Rule::in((array) ($question['options'] ?? [])),
                default => 'string',
            };

            if (! in_array($question['type'], ['email', 'select'], true)) {
                $fieldRules[] = 'max:'.(int) ($question['max'] ?? ($question['type'] === 'textarea' ? 5000 : 255));
            }

            $rules[$key] = $fieldRules;
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(Site $site, array $input): void
    {
        $settings = $site->settings ?? [];
        $brief = is_array($settings['brief'] ?? null) ? $settings['brief'] : [];
        $answers = is_array($brief['answers'] ?? null) ? $brief['answers'] : [];

        if (($brief['template_slug'] ?? null) !== $site->template_slug) {
            $answers = array_filter(
                $answers,
                fn ($key) => ! str_starts_with((string) $key, self::TEMPLATE_PREFIX),
                ARRAY_FILTER_USE_KEY
            );
        }

        foreach ($this->questions($site) as $question) {
            $key = (string) $question['key'];

            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = is_scalar($input[$key]) ? trim((string) $input[$key]) : '';

            if ($value === '') {
                unset($answers[$key]);

                continue;
            }

            $answers[$key] = mb_substr($value, 0, (int) ($question['max'] ?? 5000));
        }

        $settings['brief'] = [
            'answers' => $answers,
            'template_slug' => $site->template_slug,
            'updated_at' => now()->toIso8601String(),
        ];

        $site->settings = $settings;
        $site->save();
    }

    /**
     * Filled answers keyed by their question label, for the AI prompt.
     *
     * @return array<string, string>
     */
    public function payload(Site $site): array
    {
        $payload = [];

        foreach ($this->questions($site) as $question) {
            $value = trim((string) ($question['value'] ?? ''));
            $label = (string) $question['label'];

            if ($value === '' || isset($payload[$label])) {
                continue;
            }

            $payload[$label] = mb_substr($value, 0, 8000);
        }

        return $payload;
    }

    /**
     * Pages and the sections the assistant will try to write.
     *
     * @return list<array{title: string, path: string, sections: list<string>}>
     */
    public function outline(Site $site): array
    {
        $skip = ['skip', 'navigation', 'pages', 'product', 'footer nav'];

        return $site->pages->map(function ($page) use ($site, $skip) {
            $schema = $this->templates->schema($site->template_slug, $page->template_file);

            $sections = collect($schema['fields'])
                ->map(fn ($field) => trim((string) ($field['section_label'] ?? '')))
                ->filter(fn ($label) => $label !== '' && ! in_array(mb_strtolower($label), $skip, true))
                ->unique()
                ->take(8)
                ->values()
                ->all();

            return [
                'title' => $page->title,
                'path' => $page->path,
                'sections' => $sections,
            ];
        })->values()->all();
    }
}
