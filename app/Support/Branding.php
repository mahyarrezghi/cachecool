<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class Branding
{
    public static function name(): string
    {
        $name = trim((string) Settings::get('app_name'));

        return $name !== '' ? $name : (string) config('app.name', 'Cachecool');
    }

    public static function logoUrl(): ?string
    {
        $path = Settings::get('app_logo');

        if (! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }
}
