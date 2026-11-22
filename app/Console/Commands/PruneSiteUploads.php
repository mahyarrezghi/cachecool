<?php

namespace App\Console\Commands;

use App\Services\Sites\SiteAssets;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PruneSiteUploads extends Command
{
    protected $signature = 'sites:prune-uploads
                            {--hours= : Grace period in hours for freshly uploaded files}
                            {--dry-run : Report what would be deleted without deleting}';

    protected $description = 'Delete uploaded site files that are no longer referenced';

    public function handle(SiteAssets $assets): int
    {
        $hours = $this->option('hours');
        $hours = $hours !== null && $hours !== '' ? (int) $hours : (int) (Settings::get('upload_prune_grace_hours') ?? config('sites.upload_prune_grace_hours', 24));
        $hours = max(0, $hours);

        $dryRun = (bool) $this->option('dry-run');

        $lock = Cache::lock('sites:prune-uploads', 600);

        if (! $lock->get()) {
            $this->components->warn('Another prune run is already in progress.');

            return self::SUCCESS;
        }

        try {
            $result = $assets->pruneUnused($hours, $dryRun);
        } finally {
            $lock->release();
        }

        $this->components->info(
            ($dryRun ? 'Would delete ' : 'Deleted ')
            .$result['deleted'].' file(s), '
            .($dryRun ? 'up to ' : '')
            .Format::fileSize($result['bytes'])
            .($dryRun ? ' would be freed.' : ' freed.')
        );

        $this->line('  Scanned '.$result['scanned'].' | referenced '.$result['referenced'].' | within '.$hours.'h grace '.$result['skipped_recent']);

        if ($result['directories'] > 0) {
            $this->line('  Removed '.$result['directories'].' empty site folder(s).');
        }

        if ($result['errors'] > 0) {
            $this->components->error('Failed to delete '.$result['errors'].' item(s); see the log.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
