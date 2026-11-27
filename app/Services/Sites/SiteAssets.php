<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Support\Settings;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SiteAssets
{
    public function __construct(private ImageOptimizer $optimizer) {}

    public function store(Site $site, UploadedFile $file, string $prefix = 'img', string $errorKey = 'file'): string
    {
        if ($this->optimizer->exceedsPixelBudget($file->getRealPath())) {
            $megapixels = max(1, (int) round($this->optimizer->maxPixels() / 1_000_000));

            throw ValidationException::withMessages([
                $errorKey => "That image is too large to process. Resize it below {$megapixels} megapixels and try again.",
            ]);
        }

        $sourceExtension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $optimize = filter_var(Settings::get('image_optimize', config('sites.image_optimize', true)), FILTER_VALIDATE_BOOLEAN);
        $format = $optimize && in_array($sourceExtension, ['jpg', 'jpeg', 'png', 'webp'], true) ? 'webp' : null;
        $optimized = $optimize
            ? $this->optimizer->optimize($file->getRealPath(), true, $format)
            : null;
        $extension = $format === 'webp' && $optimized !== null ? 'webp' : $sourceExtension;

        if (! in_array($extension, $allowed, true)) {
            $extension = 'jpg';
        }

        $name = Str::slug($prefix).'-'.Str::lower(Str::random(16)).'.'.$extension;

        try {
            $path = $optimized
                ? Storage::disk('public')->putFileAs('sites/'.$site->id, new File($optimized), $name)
                : $file->storeAs('sites/'.$site->id, $name, 'public');

            if (! is_string($path)) {
                $path = $file->storeAs('sites/'.$site->id, $name, 'public');
            }
        } finally {
            if ($optimized) {
                @unlink($optimized);
            }
        }

        $bytes = (int) Storage::disk('public')->size((string) $path);

        if ($bytes > 0) {
            $site->increment('bytes_used', $bytes);
        }

        return '/storage/'.ltrim((string) $path, '/');
    }

    public function deleteAll(Site $site): void
    {
        Storage::disk('public')->deleteDirectory('sites/'.$site->id);
    }

    /**
     * Copy the media referenced by a site's settings into another site's
     * folder and rewrite the URLs. References that no longer exist are
     * dropped so the copy never inherits a broken image.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function copySettingsAssets(Site $source, Site $target, array $settings): array
    {
        foreach (['logo', 'footer_logo', 'favicon'] as $key) {
            $url = $settings[$key] ?? null;

            if (! is_string($url) || $url === '') {
                continue;
            }

            $path = parse_url($url, PHP_URL_PATH);
            $pattern = '~^/storage/sites/'.preg_quote((string) $source->id, '~').'/([^/]+)$~';

            if (! is_string($path) || ! preg_match($pattern, $path, $matches)) {
                continue;
            }

            $name = basename(rawurldecode($matches[1]));

            if ($name === '' || $name === '.' || $name === '..') {
                unset($settings[$key]);

                continue;
            }

            $from = 'sites/'.$source->id.'/'.$name;
            $to = 'sites/'.$target->id.'/'.$name;
            $disk = Storage::disk('public');

            if (! $disk->exists($from)) {
                unset($settings[$key]);

                continue;
            }

            if (! $disk->exists($to)) {
                $disk->copy($from, $to);
                $target->increment('bytes_used', (int) $disk->size($to));
            }

            $settings[$key] = '/storage/'.$to;
        }

        return $settings;
    }

    public function bytesFor(Site $site): int
    {
        $disk = Storage::disk('public');
        $bytes = 0;

        foreach ($disk->allFiles('sites/'.$site->id) as $file) {
            $bytes += (int) $disk->size($file);
        }

        return $bytes;
    }

    /**
     * Delete uploaded files that no website content references anymore.
     *
     * @return array{scanned: int, referenced: int, skipped_recent: int, deleted: int, bytes: int, directories: int, errors: int}
     */
    public function pruneUnused(int $graceHours = 24, bool $dryRun = false): array
    {
        $disk = Storage::disk('public');
        $used = $this->referencedFiles();
        $cutoff = now()->subHours(max(0, $graceHours))->getTimestamp();
        $deletedBytesBySite = [];

        $result = [
            'scanned' => 0,
            'referenced' => 0,
            'skipped_recent' => 0,
            'deleted' => 0,
            'bytes' => 0,
            'directories' => 0,
            'errors' => 0,
        ];

        foreach ($disk->allFiles('sites') as $file) {
            if (! preg_match('#^sites/\d+/#', $file)) {
                continue;
            }

            $result['scanned']++;

            if (isset($used[$file])) {
                $result['referenced']++;

                continue;
            }

            $modified = $disk->lastModified($file);

            if ($modified === null) {
                continue;
            }

            if ($modified >= $cutoff) {
                $result['skipped_recent']++;

                continue;
            }

            try {
                $size = (int) $disk->size($file);

                if (! $dryRun) {
                    $disk->delete($file);

                    if (preg_match('#^sites/(\d+)/#', $file, $matches)) {
                        $deletedBytesBySite[(int) $matches[1]] = ($deletedBytesBySite[(int) $matches[1]] ?? 0) + $size;
                    }
                }

                $result['deleted']++;
                $result['bytes'] += $size;
            } catch (\Throwable $e) {
                $result['errors']++;
                Log::warning('Could not delete an unused site upload', [
                    'file' => $file,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (! $dryRun) {
            foreach ($deletedBytesBySite as $siteId => $bytes) {
                Site::query()
                    ->whereKey($siteId)
                    ->where('bytes_used', '>=', $bytes)
                    ->decrement('bytes_used', $bytes);
            }

            $result['directories'] = $this->removeEmptyDirectories($disk, $result);
        }

        return $result;
    }

    /**
     * @return array<string, true>
     */
    private function referencedFiles(): array
    {
        $used = [];

        Site::query()->with('pages')->chunkById(100, function ($sites) use (&$used) {
            foreach ($sites as $site) {
                $this->collectReferences([
                    $site->settings,
                    $site->pages->pluck('content')->all(),
                    $site->pages->pluck('seo')->all(),
                ], $used);
            }
        });

        return $used;
    }

    /**
     * @param  array<string, true>  $used
     */
    private function collectReferences(mixed $value, array &$used): void
    {
        if (is_string($value)) {
            if (! str_contains($value, 'sites/')) {
                return;
            }

            if (preg_match_all('~sites/(\d+)/([^"\'\s?#\\\\]+)~', $value, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $used['sites/'.$match[1].'/'.rawurldecode($match[2])] = true;
                }
            }

            return;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                $this->collectReferences($item, $used);
            }
        }
    }

    /**
     * @param  array<string, int>  $result
     */
    private function removeEmptyDirectories(Filesystem $disk, array &$result): int
    {
        $removed = 0;
        $directories = $disk->allDirectories('sites');

        usort($directories, fn (string $a, string $b) => substr_count($b, '/') <=> substr_count($a, '/'));

        foreach ($directories as $directory) {
            try {
                if ($disk->files($directory) !== [] || $disk->directories($directory) !== []) {
                    continue;
                }

                $disk->deleteDirectory($directory);
                $removed++;
            } catch (\Throwable $e) {
                $result['errors']++;
                Log::warning('Could not remove an empty site upload directory', [
                    'directory' => $directory,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $removed;
    }
}
