<?php

namespace App\Support;

class CssColor
{
    public static function sanitize(?string $value): ?string
    {
        $value = strtolower(trim((string) $value));

        if (! preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value, $matches)) {
            return null;
        }

        $hex = $matches[1];

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return '#'.$hex;
    }
}
