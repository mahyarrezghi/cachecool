<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class AiSettings
{
    public const ENABLED = 'ai_enabled';

    public const BASE_URL = 'ai_base_url';

    public const API_KEY = 'ai_api_key';

    public const MODEL = 'ai_model';

    public const TIMEOUT = 'ai_timeout';

    public const SPAM_ENABLED = 'ai_spam_enabled';

    public const SPAM_MODEL = 'ai_spam_model';

    public function enabled(): bool
    {
        return Settings::get(self::ENABLED, '0') !== '0';
    }

    public function baseUrl(): string
    {
        return trim((string) (Settings::get(self::BASE_URL) ?: config('ai.base_url', '')));
    }

    public function model(): string
    {
        return trim((string) (Settings::get(self::MODEL) ?: config('ai.model', '')));
    }

    public function timeout(): int
    {
        return max(5, min(300, (int) (Settings::get(self::TIMEOUT) ?: config('ai.timeout', 60))));
    }

    public function apiKey(): ?string
    {
        $stored = Settings::get(self::API_KEY);

        if (is_string($stored) && $stored !== '') {
            try {
                return Crypt::decryptString($stored);
            } catch (\Throwable) {
                Log::warning('The stored AI API key could not be decrypted.');

                return null;
            }
        }

        $fallback = config('ai.api_key');

        return is_string($fallback) && $fallback !== '' ? $fallback : null;
    }

    public function hasApiKey(): bool
    {
        return filled($this->apiKey());
    }

    public function storeApiKey(?string $key): void
    {
        $key = trim((string) $key);

        Settings::set(self::API_KEY, $key === '' ? null : Crypt::encryptString($key));
    }

    public function isConfigured(): bool
    {
        return $this->enabled() && $this->baseUrl() !== '' && $this->model() !== '';
    }

    public function endpoint(): string
    {
        $base = rtrim($this->baseUrl(), '/');

        if ($base === '') {
            return '';
        }

        return str_ends_with($base, '/chat/completions') ? $base : $base.'/chat/completions';
    }

    public function spamEnabled(): bool
    {
        return Settings::get(self::SPAM_ENABLED, '1') !== '0';
    }

    public function spamModel(): string
    {
        return trim((string) (Settings::get(self::SPAM_MODEL) ?: config('ai.spam_model', 'jev-1.14.0')));
    }

    public function spamThreshold(): float
    {
        return max(0.0, min(1.0, (float) config('ai.spam_threshold', 0.7)));
    }

    public function classifierConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->spamModel() !== '' && $this->hasApiKey();
    }

    public function spamConfigured(): bool
    {
        return $this->spamEnabled() && $this->classifierConfigured();
    }

    public function systemOneEndpoint(): string
    {
        $base = rtrim($this->baseUrl(), '/');

        if ($base === '') {
            return '';
        }

        return str_ends_with($base, '/systemone') ? $base : $base.'/systemone';
    }

    /**
     * @return array{enabled: bool, base_url: string, model: string, timeout: int, has_key: bool, spam_enabled: bool, spam_model: string}
     */
    public function formValues(): array
    {
        return [
            'enabled' => $this->enabled(),
            'base_url' => $this->baseUrl(),
            'model' => $this->model(),
            'timeout' => $this->timeout(),
            'has_key' => $this->hasApiKey(),
            'spam_enabled' => $this->spamEnabled(),
            'spam_model' => $this->spamModel(),
        ];
    }
}
