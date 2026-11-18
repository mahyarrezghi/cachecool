<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class PlanQuotaTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    public function test_ticket_attachment_storage_quota_blocks_new_uploads(): void
    {
        Storage::fake('local');
        Mail::fake();

        $user = User::factory()->create();
        $this->ensurePaidPlan($user)->update(['ticket_storage_mb' => 0]);

        $this->actingAs($user)->post(route('support.store'), [
            'subject' => 'Need help',
            'message' => 'Please check this.',
            'attachments' => [UploadedFile::fake()->create('log.zip', 10, 'application/zip')],
        ])->assertSessionHasErrors('attachments');

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_max_open_tickets_is_enforced(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->ensurePaidPlan($user)->update(['max_open_tickets' => 1]);

        $this->actingAs($user)->post(route('support.store'), [
            'subject' => 'First',
            'message' => 'First ticket',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('support.store'), [
            'subject' => 'Second',
            'message' => 'Second ticket',
        ])->assertSessionHasErrors('subject');

        $this->assertSame(1, Ticket::query()->where('user_id', $user->id)->count());
    }

    public function test_admin_can_save_plan_quota_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plan = Plan::query()->where('slug', 'free')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.plans.update', $plan), [
            'name' => $plan->name,
            'slug' => $plan->slug,
            'price' => 0,
            'max_sites' => 1,
            'storage_mb' => 300,
            'ticket_storage_mb' => 60,
            'max_open_tickets' => 6,
            'is_active' => 1,
        ])->assertRedirect();

        $plan->refresh();

        $this->assertSame(300, $plan->storage_mb);
        $this->assertSame(60, $plan->ticket_storage_mb);
        $this->assertSame(6, $plan->max_open_tickets);
    }
}
