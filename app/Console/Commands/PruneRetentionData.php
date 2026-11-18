<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\CronRun;
use App\Models\FormSubmission;
use App\Models\Ticket;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PruneRetentionData extends Command
{
    protected $signature = 'privacy:prune {--dry-run : Report what would be deleted without deleting}';

    protected $description = 'Delete personal data older than the configured retention periods';

    public function handle(): int
    {
        $lock = Cache::lock('privacy:prune', 600);

        if (! $lock->get()) {
            $this->components->warn('Another retention run is already in progress.');

            return self::SUCCESS;
        }

        try {
            return $this->prune((bool) $this->option('dry-run'));
        } finally {
            $lock->release();
        }
    }

    private function prune(bool $dryRun): int
    {
        $this->pruneFormSubmissions($this->days('retention_form_submissions_days', 365), $dryRun);
        $this->pruneTickets($this->days('retention_closed_tickets_days', 730), $dryRun);
        $this->pruneActivityLogs($this->days('retention_activity_logs_days', 365), $dryRun);
        $this->pruneCronRuns($this->days('retention_cron_runs_days', 90), $dryRun);
        $this->pruneFailedJobs($this->days('retention_failed_jobs_days', 30), $dryRun);

        return self::SUCCESS;
    }

    private function days(string $key, int $default): int
    {
        return max(0, (int) (Settings::get($key) ?? $default));
    }

    private function pruneFormSubmissions(int $days, bool $dryRun): void
    {
        if ($days === 0) {
            return;
        }

        $query = FormSubmission::query()->where('created_at', '<', now()->subDays($days));
        $count = $query->count();

        if (! $dryRun) {
            $query->delete();
        }

        $this->report('Form submissions', $count, $days, $dryRun);
    }

    private function pruneTickets(int $days, bool $dryRun): void
    {
        if ($days === 0) {
            return;
        }

        $query = Ticket::query()
            ->where('status', Ticket::STATUS_CLOSED)
            ->where('updated_at', '<', now()->subDays($days));

        $count = $query->count();

        if (! $dryRun) {
            $query->chunkById(100, fn ($tickets) => $tickets->each->delete());
        }

        $this->report('Closed tickets', $count, $days, $dryRun);
    }

    private function pruneActivityLogs(int $days, bool $dryRun): void
    {
        if ($days === 0) {
            return;
        }

        $query = ActivityLog::query()->where('created_at', '<', now()->subDays($days));
        $count = $query->count();

        if (! $dryRun) {
            $query->delete();
        }

        $this->report('Activity logs', $count, $days, $dryRun);
    }

    private function pruneCronRuns(int $days, bool $dryRun): void
    {
        if ($days === 0) {
            return;
        }

        $query = CronRun::query()->where('started_at', '<', now()->subDays($days));
        $count = $query->count();

        if (! $dryRun) {
            $query->delete();
        }

        $this->report('Cron runs', $count, $days, $dryRun);
    }

    private function pruneFailedJobs(int $days, bool $dryRun): void
    {
        if ($days === 0) {
            return;
        }

        $query = DB::table('failed_jobs')->where('failed_at', '<', now()->subDays($days));
        $count = $query->count();

        if (! $dryRun) {
            $query->delete();
        }

        $this->report('Failed jobs', $count, $days, $dryRun);
    }

    private function report(string $label, int $count, int $days, bool $dryRun): void
    {
        $this->line(sprintf(
            '%s: %s %d row(s) older than %d day(s).',
            $label,
            $dryRun ? 'would delete' : 'deleted',
            $count,
            $days
        ));
    }
}
