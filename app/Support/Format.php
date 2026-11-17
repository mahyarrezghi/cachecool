<?php

namespace App\Support;

class Format
{
    public static function fileSize(int|float $bytes, int $precision = 1): string
    {
        $bytes = max(0, (float) $bytes);
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;

        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }

        return ($index === 0 ? (string) (int) $bytes : number_format($bytes, $precision)).' '.$units[$index];
    }
}
