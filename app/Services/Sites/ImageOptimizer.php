<?php

namespace App\Services\Sites;

use App\Support\Settings;

class ImageOptimizer
{
    /**
     * Re-encode an image, resizing it down when needed. Returns a temporary
     * file path, or null when the original should be kept. Pass "webp" as the
     * format to convert the image to WebP; PNG sources are encoded losslessly.
     */
    public function optimize(string $path, bool $force = true, ?string $format = null): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesize($path);

        if (! is_array($info)) {
            return null;
        }

        [$width, $height, $type] = $info;

        if (($width * $height) > $this->maxPixels()) {
            return null;
        }

        if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }

        $outputType = $format === 'webp' ? IMAGETYPE_WEBP : $type;

        if ($outputType === IMAGETYPE_WEBP && ! function_exists('imagewebp')) {
            return null;
        }

        $converting = $outputType !== $type;
        $max = max(1, (int) (Settings::get('image_max_dimension') ?? config('sites.image_max_dimension', 2400)));
        $quality = max(1, min(100, (int) (Settings::get('image_quality') ?? config('sites.image_quality', 82))));
        $minimumKb = (int) (Settings::get('image_optimize_min_kb') ?? ((int) config('sites.image_optimize_min_bytes', 300 * 1024) / 1024));
        $minimumBytes = max(0, $minimumKb * 1024);
        $originalBytes = (int) (@filesize($path) ?: 0);
        $needsResize = $width > $max || $height > $max;

        if (! $force && ! $needsResize && ! $converting && $originalBytes < $minimumBytes) {
            return null;
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            return null;
        }

        $source = @imagecreatefromstring($contents);

        if (! $source) {
            return null;
        }

        $scale = $needsResize ? min($max / $width, $max / $height) : 1;
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = $source;

        if ($needsResize) {
            $target = imagecreatetruecolor($targetWidth, $targetHeight);

            if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
                imagealphablending($target, false);
                imagesavealpha($target, true);
                $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
                imagefill($target, 0, 0, $transparent);
            }

            imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        } elseif ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
            imagealphablending($target, false);
            imagesavealpha($target, true);
        }

        $temporary = tempnam(sys_get_temp_dir(), 'cachecool-image-');

        if ($temporary === false) {
            $this->destroy($source, $target);

            return null;
        }

        $written = match ($outputType) {
            IMAGETYPE_JPEG => imagejpeg($target, $temporary, $quality),
            IMAGETYPE_PNG => imagepng($target, $temporary, 9),
            IMAGETYPE_WEBP => imagewebp(
                $target,
                $temporary,
                $type === IMAGETYPE_PNG ? (defined('IMG_WEBP_LOSSLESS') ? IMG_WEBP_LOSSLESS : 100) : $quality
            ),
            default => false,
        };

        $this->destroy($source, $target);

        if (! $written) {
            @unlink($temporary);

            return null;
        }

        if (! $converting && ! $needsResize && (int) (@filesize($temporary) ?: 0) >= $originalBytes) {
            @unlink($temporary);

            return null;
        }

        return $temporary;
    }

    /**
     * True when decoding the image would exceed the configured pixel budget.
     * Header-only check: safe to call before GD touches the file.
     */
    public function exceedsPixelBudget(string $path): bool
    {
        $size = @getimagesize($path);

        if (! is_array($size) || $size[0] < 1 || $size[1] < 1) {
            return false;
        }

        return ($size[0] * $size[1]) > $this->maxPixels();
    }

    public function maxPixels(): int
    {
        return max(1, (int) (Settings::get('image_max_pixels') ?? config('sites.image_max_pixels', 24_000_000)));
    }

    private function destroy(\GdImage $source, \GdImage $target): void
    {
        if ($target !== $source) {
            imagedestroy($target);
        }

        imagedestroy($source);
    }
}
