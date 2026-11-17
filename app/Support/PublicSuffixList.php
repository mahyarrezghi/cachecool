<?php

namespace App\Support;

class PublicSuffixList
{
    private static ?array $rules = null;

    public static function isSuffix(string $domain): bool
    {
        $domain = strtolower(trim($domain, '.'));
        $labels = explode('.', $domain);

        $rules = self::rules();

        if (isset($rules['exceptions'][$domain])) {
            return false;
        }

        if (isset($rules['exact'][$domain])) {
            return true;
        }

        return isset($rules['wildcard']['*.'.implode('.', array_slice($labels, 1))]);
    }

    /**
     * @return array{exact: array<string, true>, wildcard: array<string, true>, exceptions: array<string, true>}
     */
    private static function rules(): array
    {
        if (self::$rules !== null) {
            return self::$rules;
        }

        $rules = ['exact' => [], 'wildcard' => [], 'exceptions' => []];
        $path = resource_path('data/public_suffix_list.dat');

        if (! is_file($path)) {
            return self::$rules = $rules;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '//')) {
                continue;
            }

            if (str_starts_with($line, '!')) {
                $rules['exceptions'][substr($line, 1)] = true;
            } elseif (str_starts_with($line, '*.')) {
                $rules['wildcard'][$line] = true;
            } elseif (preg_match('/^[a-z0-9.-]+$/i', $line)) {
                $rules['exact'][$line] = true;
            }
        }

        return self::$rules = $rules;
    }
}
