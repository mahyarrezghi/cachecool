<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class LegalDocuments
{
    public const TERMS = 'terms';

    public const PRIVACY = 'privacy';

    public const COOKIES = 'cookies';

    public const KEYS = [self::TERMS, self::PRIVACY, self::COOKIES];

    public static function markdown(string $key): string
    {
        if (! in_array($key, self::KEYS, true)) {
            return '';
        }

        $saved = Settings::get('legal_'.$key.'_content');

        if (is_string($saved) && trim($saved) !== '') {
            return $saved;
        }

        $path = resource_path('legal/'.$key.'.md');

        return File::exists($path) ? (string) File::get($path) : '';
    }

    /**
     * @param  array<string, string>  $context
     */
    public static function html(string $key, array $context = []): string
    {
        return Str::markdown(strtr(self::markdown($key), $context), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }
}
