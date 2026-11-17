<?php

namespace App\Support;

use Illuminate\Support\Str;

class CronTokens
{
    private const PREFIX = 'cron_token:';

    public static function tokenFor(string $task): string
    {
        $token = Settings::get(self::PREFIX.$task);

        if (is_string($token) && $token !== '') {
            return $token;
        }

        return self::regenerate($task);
    }

    public static function regenerate(string $task): string
    {
        $token = Str::random(48);

        Settings::set(self::PREFIX.$task, $token);

        return $token;
    }

    public static function taskForToken(string $token): ?string
    {
        if ($token === '') {
            return null;
        }

        $found = null;

        foreach (array_keys((array) config('cron.tasks', [])) as $task) {
            $expected = Settings::get(self::PREFIX.$task);

            if (is_string($expected) && $expected !== '' && hash_equals($expected, $token)) {
                $found = $task;
            }
        }

        return $found;
    }
}
