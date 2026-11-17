<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Settings
{
    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $value = Cache::rememberForever('setting:'.$key, function () use ($key) {
                return DB::table('settings')->where('key', $key)->value('value');
            });
        } catch (\Throwable) {
            return $default;
        }

        return $value ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now(), 'created_at' => now()]
        );

        Cache::forget('setting:'.$key);
    }
}
