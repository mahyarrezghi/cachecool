<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\SiteAssets;
use App\Support\Format;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReconcileStorageUsage extends Command
{
    protected $signature = 'storage:reconcile
                            {--dry-run : Report mismatches without updating the counters}';

    protected $description = 'Recount site and ticket storage and repair drifted counters';

    public function handle(SiteAssets $assets): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $sitesFixed = 0;
        $sitesChecked = 0;
        $siteBytes = 0;
        $ticketsFixed = 0;
        $usersChecked = 0;
        $ticketBytes = 0;

        Site::query()->select(['id', 'bytes_used'])->chunkById(100, function ($sites) use ($assets, $dryRun, &$sitesFixed, &$sitesChecked, &$siteBytes) {
            foreach ($sites as $site) {
                $sitesChecked++;
                $actual = $assets->bytesFor($site);
                $siteBytes += $actual;

                if ((int) $site->bytes_used === $actual) {
                    continue;
                }

                $sitesFixed++;

                Log::warning('Site storage counter mismatch', [
                    'site_id' => $site->id,
                    'stored' => (int) $site->bytes_used,
                    'actual' => $actual,
                ]);

                if (! $dryRun) {
                    Site::query()->whereKey($site->id)->update(['bytes_used' => $actual]);
                }
            }
        });

        $ticketTotals = DB::table('ticket_attachments')
            ->join('tickets', 'tickets.id', '=', 'ticket_attachments.ticket_id')
            ->selectRaw('tickets.user_id, SUM(ticket_attachments.size) as total')
            ->groupBy('tickets.user_id')
            ->pluck('total', 'user_id');

        User::query()->select(['id', 'ticket_bytes_used'])->chunkById(100, function ($users) use ($ticketTotals, $dryRun, &$ticketsFixed, &$usersChecked, &$ticketBytes) {
            foreach ($users as $user) {
                $usersChecked++;
                $actual = (int) ($ticketTotals[$user->id] ?? 0);
                $ticketBytes += $actual;

                if ((int) $user->ticket_bytes_used === $actual) {
                    continue;
                }

                $ticketsFixed++;

                Log::warning('Ticket storage counter mismatch', [
                    'user_id' => $user->id,
                    'stored' => (int) $user->ticket_bytes_used,
                    'actual' => $actual,
                ]);

                if (! $dryRun) {
                    User::query()->whereKey($user->id)->update(['ticket_bytes_used' => $actual]);
                }
            }
        });

        $this->line('  Checked '.$sitesChecked.' site(s) using '.Format::fileSize($siteBytes).' of uploads.');
        $this->line('  Checked '.$usersChecked.' account(s) using '.Format::fileSize($ticketBytes).' of ticket attachments.');

        if ($sitesFixed === 0 && $ticketsFixed === 0) {
            $this->components->info('Storage counters are consistent.');

            return self::SUCCESS;
        }

        $verb = $dryRun ? 'Would repair' : 'Repaired';

        $this->components->warn($verb.' '.$sitesFixed.' site counter(s) and '.$ticketsFixed.' ticket counter(s).');

        return self::SUCCESS;
    }
}
