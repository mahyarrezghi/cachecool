<?php

namespace App\Services\Ai;

use App\Support\AiSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiClient
{
    public function __construct(private AiSettings $settings) {}

    public function isConfigured(): bool
    {
        return $this->settings->isConfigured();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function generate(string $system, array $payload, ?int $maxTokens = null): array
    {
        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}'],
        ];

        $attempts = 0;

        while (true) {
            $attempts++;
            $content = $this->request($messages, $maxTokens);

            try {
                return $this->decode($content);
            } catch (AiException $e) {
                if ($attempts >= 2) {
                    throw $e;
                }

                $messages[] = ['role' => 'assistant', 'content' => mb_substr($content, 0, 4000)];
                $messages[] = [
                    'role' => 'user',
                    'content' => 'That reply was not valid JSON. Reply again with one valid JSON object only, no markdown and no code fences.',
                ];
            }
        }
    }

    /**
     * @return array{model: string, ms: int}
     */
    public function test(): array
    {
        $started = microtime(true);

        $content = $this->request([
            ['role' => 'system', 'content' => 'You reply with JSON only.'],
            ['role' => 'user', 'content' => 'Reply with exactly {"ok":true}'],
        ], 30);

        $decoded = $this->decode($content);

        if (($decoded['ok'] ?? null) !== true) {
            throw new AiException('The AI provider replied, but not with the expected JSON.');
        }

        return [
            'model' => $this->settings->model(),
            'ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    private function request(array $messages, ?int $maxTokens): string
    {
        if (! $this->settings->isConfigured()) {
            throw new AiException('The AI copy assistant is not configured.');
        }

        $request = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout($this->settings->timeout());

        if ($key = $this->settings->apiKey()) {
            $request = $request->withToken($key);
        }

        $body = [
            'model' => $this->settings->model(),
            'messages' => $messages,
            'temperature' => 0.6,
            'response_format' => ['type' => 'json_object'],
        ];

        if ($maxTokens !== null && $maxTokens > 0) {
            $body['max_tokens'] = $maxTokens;
        }

        try {
            $response = $request->post($this->settings->endpoint(), $body);

            // Reasoning models can spend an explicit cap entirely on reasoning
            // tokens and return no copy. Retry once without the cap.
            if (
                isset($body['max_tokens'])
                && $response->successful()
                && $response->json('choices.0.finish_reason') === 'length'
                && $this->isEmptyContent($response->json('choices.0.message.content'))
            ) {
                Log::info('AI reply hit the token cap before writing copy; retrying without a cap', [
                    'model' => $this->settings->model(),
                ]);

                unset($body['max_tokens']);
                $response = $request->post($this->settings->endpoint(), $body);
            }
        } catch (\Throwable $e) {
            Log::warning('AI request failed', [
                'model' => $this->settings->model(),
                'error' => $e->getMessage(),
            ]);

            throw new AiException('Could not reach the AI provider. Check the base URL and try again.', 0, $e);
        }

        if ($response->failed()) {
            $message = trim((string) ($response->json('error.message') ?: $response->body()));

            Log::warning('AI provider returned an error', [
                'model' => $this->settings->model(),
                'status' => $response->status(),
                'error' => mb_substr($message, 0, 500),
            ]);

            throw new AiException(match (true) {
                $response->status() === 401 || $response->status() === 403 => 'The AI provider rejected the API key.',
                $response->status() === 404 => 'The AI endpoint was not found. Check the base URL and model.',
                $response->status() === 429 => 'The AI provider is rate limiting requests. Try again shortly.',
                default => 'The AI provider returned an error: '.mb_substr($message, 0, 200),
            });
        }

        $content = $response->json('choices.0.message.content');

        if ($this->isEmptyContent($content)) {
            $reason = $response->json('choices.0.finish_reason') === 'length'
                ? ' The model ran out of output tokens. Try another model or remove the AI_MAX_TOKENS cap.'
                : '';

            throw new AiException('The AI provider returned an empty reply.'.$reason);
        }

        return $content;
    }

    private function isEmptyContent(mixed $content): bool
    {
        return ! is_string($content) || trim($content) === '';
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $content): array
    {
        $content = trim($content);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?? $content;
        $content = preg_replace('/\s*```$/', '', $content) ?? $content;

        try {
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new AiException('The AI provider returned an invalid response. Try again.');
        }

        if (! is_array($decoded)) {
            throw new AiException('The AI provider returned an invalid response. Try again.');
        }

        return $decoded;
    }
}
