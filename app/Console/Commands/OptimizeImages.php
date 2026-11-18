<?php

namespace App\Console\Commands;

use App\Services\Sites\ImageOptimizer;
use App\Support\Format;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class OptimizeImages extends Command
{
    protected $signature = 'sites:optimize-images
                            {--dry-run : Report what would change without rewriting files}
                            {--force : Re-encode small images as well}';

    protected $description = 'Resize and re-encode existing website and branding images';

    public function handle(ImageOptimizer $optimizer): int
    {
        $lock = Cache::lock('sites:optimize-images', 3600);

        if (! $lock->get()) {
            $this->components->warn('Another image optimization run is already in progress.');

            return self::SUCCESS;
        }

        try {
            return $this->optimize($optimizer, (bool) $this->option('dry-run'), (bool) $this->option('force'));
        } finally {
            $lock->release();
        }
    }

    private function optimize(ImageOptimizer $optimizer, bool $dryRun, bool $force): int
    {
        $disk = Storage::disk('public');
        $files = array_merge($disk->allFiles('sites'), $disk->allFiles('branding'));
        $changed = 0;
        $saved = 0;
        $failed = 0;

        foreach ($files as $file) {
            if (! preg_match('/\.(jpe?g|png|webp)$/i', $file)) {
                continue;
            }

            $absolute = $disk->path($file);
            $before = (int) (@filesize($absolute) ?: 0);
            $temporary = $optimizer->optimize($absolute, $force);

            if ($temporary === null) {
                continue;
            }

            $after = (int) (@filesize($temporary) ?: 0);
            $changed++;
            $saved += max(0, $before - $after);

            if ($dryRun) {
                @unlink($temporary);

                continue;
            }

            $contents = @file_get_contents($temporary);
            @unlink($temporary);

            if ($contents === false || ! $disk->put($file, $contents)) {
                $failed++;

                continue;
            }
        }

        $this->components->info(sprintf(
            '%s %d image(s), %s %s.',
            $dryRun ? 'Would optimize' : 'Optimized',
            $changed,
            $dryRun ? 'up to' : '',
            Format::fileSize($saved)
        ));

        if ($failed > 0) {
            $this->components->error($failed.' image(s) could not be written.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
