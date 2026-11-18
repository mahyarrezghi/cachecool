<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CronRun;
use App\Models\Site;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RetentionPruneTest extends TestCase
{
    use RefreshDatabase;

    private function configureRetention(int $days = 30): void
    {
        foreach ([
            'retention_form_submissions_days',
            'retention_closed_tickets_days',
            'retention_activity_logs_days',
            'retention_cron_runs_days',
            'retention_failed_jobs_days',
        ] as $key) {
            Settings::set($key, (string) $days);
        }
    }

    public function test_it_deletes_only_data_older_than_the_retention_period(): void
    {
        Storage::fake('local');
        $this->configureRetention();

        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'retention-site']);

        $oldSubmission = $site->submissions()->create(['page_path' => '/', 'data' => ['name' => 'Old']]);
        $oldSubmission->forceFill(['created_at' => now()->subDays(60)])->save();
        $newSubmission = $site->submissions()->create(['page_path' => '/', 'data' => ['name' => 'New']]);

        $oldTicket = Ticket::factory()->for($user)->create([
            'status' => Ticket::STATUS_CLOSED,
            'subject' => 'Old closed ticket',
        ]);
        $oldTicket->forceFill(['updated_at' => now()->subDays(60)])->save();
        Storage::disk('local')->put('tickets/'.$oldTicket->id.'/old.txt', 'old');

        $newTicket = Ticket::factory()->for($user)->create([
            'status' => Ticket::STATUS_CLOSED,
            'subject' => 'New closed ticket',
        ]);

        $openTicket = Ticket::factory()->for($user)->create([
            'status' => Ticket::STATUS_WAITING,
            'subject' => 'Open old ticket',
        ]);
        $openTicket->forceFill(['updated_at' => now()->subDays(60)])->save();

        $oldLog = ActivityLog::create(['user_id' => $user->id, 'action' => 'old.event']);
        $oldLog->forceFill(['created_at' => now()->subDays(60)])->save();
        $newLog = ActivityLog::create(['user_id' => $user->id, 'action' => 'new.event']);

        $oldRun = CronRun::create(['task' => 'old', 'status' => 'success', 'started_at' => now()->subDays(60)]);
        $newRun = CronRun::create(['task' => 'new', 'status' => 'success', 'started_at' => now()]);

        $this->insertFailedJob('old-failed', now()->subDays(60));
        $this->insertFailedJob('new-failed', now());

        $this->artisan('privacy:prune')->assertSuccessful();

        $this->assertModelMissing($oldSubmission);
        $this->assertModelExists($newSubmission);
        $this->assertModelMissing($oldTicket);
        $this->assertModelExists($newTicket);
        $this->assertModelExists($openTicket);
        $this->assertModelMissing($oldLog);
        $this->assertModelExists($newLog);
        $this->assertModelMissing($oldRun);
        $this->assertModelExists($newRun);
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => 'old-failed']);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => 'new-failed']);
        Storage::disk('local')->assertDirectoryEmpty('tickets/'.$oldTicket->id);
    }

    public function test_dry_run_reports_without_deleting(): void
    {
        $this->configureRetention();

        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'dry-run-site']);
        $submission = $site->submissions()->create(['page_path' => '/', 'data' => ['name' => 'Old']]);
        $submission->forceFill(['created_at' => now()->subDays(60)])->save();

        $this->artisan('privacy:prune', ['--dry-run' => true])
            ->expectsOutputToContain('would delete')
            ->assertSuccessful();

        $this->assertModelExists($submission);
    }

    public function test_zero_days_keeps_data_indefinitely(): void
    {
        $this->configureRetention(0);

        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'keep-site']);
        $submission = $site->submissions()->create(['page_path' => '/', 'data' => ['name' => 'Old']]);
        $submission->forceFill(['created_at' => now()->subYears(5)])->save();

        $this->artisan('privacy:prune')->assertSuccessful();

        $this->assertModelExists($submission);
    }

    private function insertFailedJob(string $uuid, \DateTimeInterface $failedAt): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Test failure',
            'failed_at' => $failedAt,
        ]);
    }
}
