<?php

namespace App\Services\Ai;

use App\Support\AiSettings;
use Illuminate\Support\Facades\Http;

class SystemOneClient
{
    public function __construct(private AiSettings $settings) {}

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, array<string, mixed>>  $questions
     * @return array<string, mixed>
     */
    public function ask(array $state, array $questions): array
    {
        $response = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout($this->settings->timeout())
            ->withToken((string) $this->settings->apiKey())
            ->post($this->settings->systemOneEndpoint(), [
                'model' => $this->settings->spamModel(),
                'state' => $state,
                'questions' => $questions,
            ]);

        if ($response->failed()) {
            $message = trim((string) ($response->json('error.message') ?: $response->body()));

            throw new AiException('The classifier returned an error: '.mb_substr($message, 0, 200));
        }

        $answers = $response->json('answers');

        if (! is_array($answers)) {
            throw new AiException('The classifier returned an invalid response.');
        }

        return $answers;
    }
}
