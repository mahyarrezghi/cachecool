<?php

namespace App\Support;

use App\Models\Site;

class CustomCode
{
    public const MAX_LENGTH = 50000;

    /**
     * @return array{head: string, body: string}
     */
    public static function settings(Site $site): array
    {
        $settings = $site->settings['custom_code'] ?? [];
        $settings = is_array($settings) ? $settings : [];

        return [
            'head' => is_string($settings['head'] ?? null) ? $settings['head'] : '',
            'body' => is_string($settings['body'] ?? null) ? $settings['body'] : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{head: string, body: string}
     */
    public static function fromInput(array $input): array
    {
        return [
            'head' => trim((string) ($input['head'] ?? '')),
            'body' => trim((string) ($input['body'] ?? '')),
        ];
    }

    public static function apply(string $html, Site $site): string
    {
        $settings = self::settings($site);

        if ($settings['head'] !== '') {
            $html = self::insertBefore($html, 'head', $settings['head']);
        }

        if ($settings['body'] !== '') {
            $html = self::insertBefore($html, 'body', $settings['body']);
        }

        return $html;
    }

    private static function insertBefore(string $html, string $tag, string $code): string
    {
        $position = strripos($html, '</'.$tag.'>');

        if ($position === false) {
            return $html.$code;
        }

        return substr($html, 0, $position).$code.substr($html, $position);
    }
}
