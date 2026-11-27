<?php

namespace App\Support;

use App\Models\Site;

class CookieConsent
{
    public const DEFAULT_MESSAGE = 'We use cookies to improve your experience on this website. By continuing to browse, you agree to our use of cookies.';

    public const DEFAULT_ACCEPT_LABEL = 'Accept';

    public const DEFAULT_POLICY_LABEL = 'Cookie policy';

    /**
     * @return array{enabled: bool, message: string, accept_label: string, policy_url: ?string, policy_label: string}
     */
    public static function settings(Site $site): array
    {
        $settings = $site->settings['cookie_consent'] ?? [];
        $settings = is_array($settings) ? $settings : [];

        $message = trim((string) ($settings['message'] ?? ''));
        $acceptLabel = trim((string) ($settings['accept_label'] ?? ''));
        $policyLabel = trim((string) ($settings['policy_label'] ?? ''));

        return [
            'enabled' => (bool) ($settings['enabled'] ?? false),
            'message' => $message !== '' ? $message : self::DEFAULT_MESSAGE,
            'accept_label' => $acceptLabel !== '' ? $acceptLabel : self::DEFAULT_ACCEPT_LABEL,
            'policy_label' => $policyLabel !== '' ? $policyLabel : self::DEFAULT_POLICY_LABEL,
            'policy_url' => self::safeUrl($settings['policy_url'] ?? null),
        ];
    }

    public static function isEnabled(Site $site): bool
    {
        return self::settings($site)['enabled'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{enabled: bool, message: string, accept_label: string, policy_url: string, policy_label: string}
     */
    public static function fromInput(array $input): array
    {
        return [
            'enabled' => (bool) ($input['enabled'] ?? false),
            'message' => trim((string) ($input['message'] ?? '')),
            'accept_label' => trim((string) ($input['accept_label'] ?? '')),
            'policy_url' => self::safeUrl($input['policy_url'] ?? null) ?? '',
            'policy_label' => trim((string) ($input['policy_label'] ?? '')),
        ];
    }

    public static function safeUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || preg_match('/[\x00-\x20]/', $value)) {
            return null;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return $value;
        }

        return preg_match('#^https?://#i', $value) ? $value : null;
    }
}
