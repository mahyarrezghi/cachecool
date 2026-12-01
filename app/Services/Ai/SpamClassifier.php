<?php

namespace App\Services\Ai;

use App\Models\FormSubmission;
use App\Support\AiSettings;
use Illuminate\Support\Facades\Http;

class SpamClassifier
{
    public function __construct(private AiSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->spamConfigured();
    }

    /**
     * @return array{spam: bool, score: float, intent: ?string, urgency: ?string}|null
     */
    public function classify(FormSubmission $submission): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $response = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout($this->settings->timeout())
            ->withToken((string) $this->settings->apiKey())
            ->post($this->settings->systemOneEndpoint(), [
                'model' => $this->settings->spamModel(),
                'state' => $this->state($submission),
                'questions' => $this->questions(),
            ]);

        if ($response->failed()) {
            $message = trim((string) ($response->json('error.message') ?: $response->body()));

            throw new AiException('The spam detector returned an error: '.mb_substr($message, 0, 200));
        }

        $answer = $response->json('answers.category');

        if (! is_array($answer) || ! is_string($answer['choice'] ?? null) || ! is_array($answer['probabilities'] ?? null)) {
            throw new AiException('The spam detector returned an invalid response.');
        }

        $score = max(0.0, min(1.0, (float) ($answer['probabilities']['spam'] ?? 0.0)));

        return [
            'spam' => $score >= $this->settings->spamThreshold(),
            'score' => $score,
            'intent' => $this->choice($response->json('answers.intent'), FormSubmission::INTENTS),
            'urgency' => $this->choice($response->json('answers.urgency'), FormSubmission::URGENCIES),
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    private function choice(mixed $answer, array $allowed): ?string
    {
        $choice = is_array($answer) ? ($answer['choice'] ?? null) : null;

        return is_string($choice) && in_array($choice, $allowed, true) ? $choice : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(FormSubmission $submission): array
    {
        $site = $submission->site;
        $page = $site->pages->firstWhere('path', $submission->page_path);

        return [
            'business' => [
                'name' => $site->name,
                'description' => (string) $site->description,
                'page' => $submission->page_path,
                'page_copy' => $this->pageCopy($page?->content),
            ],
            'submission' => [
                'fields' => $submission->data,
            ],
        ];
    }

    /**
     * Flatten the page's saved copy into plain text for context.
     */
    private function pageCopy(mixed $content, int $limit = 2500): string
    {
        $strings = [];

        $collect = function (mixed $value) use (&$collect, &$strings): void {
            if (is_string($value)) {
                $value = trim($value);

                if ($value !== '') {
                    $strings[] = $value;
                }

                return;
            }

            if (! is_array($value)) {
                return;
            }

            foreach ($value as $key => $item) {
                if (is_string($key) && str_starts_with($key, '_')) {
                    continue;
                }

                $collect($item);
            }
        };

        $collect($content);

        return mb_substr(implode("\n", array_unique($strings)), 0, $limit);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function questions(): array
    {
        return [
            'category' => [
                'type' => 'choice',
                'instructions' => 'Does this contact form submission come from a genuine person contacting this business, or is it unsolicited spam?',
                'criteria' => [
                    'legitimate' => [
                        'what' => 'A real message from a person with a genuine reason to contact this business, such as a question, quote or booking request, complaint, feedback, or job enquiry.',
                        'includes' => [
                            'messages that are short, informal, or do not mention the website copy',
                            'questions about services the website does not describe',
                            'messages from people or companies with a plausible reason to reach this business',
                        ],
                    ],
                    'spam' => [
                        'what' => 'Unsolicited advertising, outreach, or a scam that shows no genuine interest in this business.',
                        'includes' => [
                            'SEO, marketing, link-building or backlink offers and cold sales pitches',
                            'bulk advertising for products or services unrelated to the business',
                            'fake invoices, account warnings, or requests for credentials or payment',
                            'advance-fee, lottery, loan, crypto and get-rich-quick offers',
                            'messages padded with links or keywords to get past spam filters',
                        ],
                    ],
                ],
            ],
            'intent' => [
                'type' => 'choice',
                'instructions' => 'What is this message mainly about, from the business owner\'s point of view?',
                'criteria' => [
                    'quote' => [
                        'what' => 'A request for a price, quote, availability or a booking.',
                        'includes' => [
                            'asking how much something costs',
                            'asking whether a date or slot is free',
                            'asking to book, schedule or reserve',
                        ],
                    ],
                    'question' => [
                        'what' => 'A general question about the business or its services.',
                        'includes' => [
                            'asking whether the business serves an area or offers a service',
                            'asking for opening hours, directions or other practical details',
                        ],
                    ],
                    'complaint' => [
                        'what' => 'A complaint, a problem with work already done, or a request to put something right.',
                    ],
                    'job' => [
                        'what' => 'Someone asking about working for the business, or offering their services as a contractor.',
                    ],
                    'sales' => [
                        'what' => 'A supplier, agency or freelancer selling something to the business.',
                    ],
                    'other' => [
                        'what' => 'Anything that does not fit the categories above.',
                    ],
                ],
            ],
            'urgency' => [
                'type' => 'choice',
                'instructions' => 'How quickly does this message need a reply? Judge the writer\'s urgency, not the date.',
                'criteria' => [
                    'now' => [
                        'what' => 'An urgent problem or time-sensitive request that needs a reply today.',
                        'includes' => [
                            'emergencies such as a leak, outage, break-in or safety problem',
                            'a request tied to today or tomorrow',
                        ],
                    ],
                    'soon' => [
                        'what' => 'A normal request that should be answered within a few days.',
                    ],
                    'later' => [
                        'what' => 'A low-priority or informational message with no time pressure.',
                    ],
                ],
            ],
        ];
    }
}
