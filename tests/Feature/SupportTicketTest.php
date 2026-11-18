<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportTicketTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, string $slug = 'demo'): Site
    {
        return $user->sites()->create([
            'name' => 'Demo Site',
            'slug' => $slug,
            'template_slug' => 'northwind',
        ]);
    }

    public function test_users_can_open_account_and_website_tickets(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->post(route('support.store'), [
                'subject' => 'Billing question',
                'message' => 'How do I update my card?',
            ])
            ->assertRedirect();

        $accountTicket = Ticket::query()->latest('id')->firstOrFail();

        $this->assertSame($user->id, $accountTicket->user_id);
        $this->assertNull($accountTicket->site_id);
        $this->assertSame(Ticket::STATUS_WAITING, $accountTicket->status);
        $this->assertTrue($accountTicket->admin_unread);
        $this->assertFalse($accountTicket->tenant_unread);
        $this->assertMatchesRegularExpression('/^\d{8}$/', $accountTicket->ticket_number);

        $this->actingAs($user)
            ->post(route('support.store'), [
                'site_id' => $site->id,
                'subject' => 'Website problem',
                'message' => 'My homepage is blank.',
            ])
            ->assertRedirect();

        $this->assertSame($site->id, Ticket::query()->latest('id')->firstOrFail()->site_id);
    }

    public function test_users_cannot_open_a_ticket_for_someone_elses_website(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $site = $this->makeSite($owner);

        $this->actingAs($other)
            ->post(route('support.store'), [
                'site_id' => $site->id,
                'subject' => 'Not mine',
                'message' => 'Trying to use another website.',
            ])
            ->assertSessionHasErrors('site_id');

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_users_cannot_view_reply_to_or_close_another_users_ticket(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ticket = Ticket::factory()->for($owner)->create();

        $this->actingAs($other)->get(route('support.show', $ticket))->assertForbidden();
        $this->actingAs($other)->post(route('support.reply', $ticket), ['message' => 'Hi'])->assertForbidden();
        $this->actingAs($other)->post(route('support.close', $ticket))->assertForbidden();
    }

    public function test_replies_update_status_and_unread_flags(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = Ticket::factory()->for($owner)->create(['admin_unread' => true]);

        $this->actingAs($admin)
            ->post(route('admin.tickets.reply', $ticket), ['message' => 'We are looking into it.'])
            ->assertRedirect();

        $ticket->refresh();

        $this->assertSame(Ticket::STATUS_ANSWERED, $ticket->status);
        $this->assertTrue($ticket->tenant_unread);
        $this->assertFalse($ticket->admin_unread);
        $this->assertTrue($ticket->replies()->where('author_type', TicketReply::AUTHOR_ADMIN)->exists());

        $this->actingAs($owner)
            ->post(route('support.reply', $ticket), ['message' => 'Any update?'])
            ->assertRedirect();

        $ticket->refresh();

        $this->assertSame(Ticket::STATUS_WAITING, $ticket->status);
        $this->assertTrue($ticket->admin_unread);
        $this->assertFalse($ticket->tenant_unread);
        $this->assertTrue($ticket->replies()->where('author_type', TicketReply::AUTHOR_USER)->exists());
    }

    public function test_admins_can_keep_a_reply_in_progress(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = Ticket::factory()->for($owner)->create();

        $this->actingAs($admin)
            ->post(route('admin.tickets.reply', $ticket), [
                'message' => 'A fix is being deployed.',
                'in_progress' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(Ticket::STATUS_IN_PROGRESS, $ticket->refresh()->status);
    }

    public function test_opening_a_ticket_clears_the_correct_unread_flag(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = Ticket::factory()->for($owner)->create([
            'tenant_unread' => true,
            'admin_unread' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.tickets.show', $ticket))->assertOk();
        $ticket->refresh();
        $this->assertFalse($ticket->admin_unread);
        $this->assertTrue($ticket->tenant_unread);

        $this->actingAs($owner)->get(route('support.show', $ticket))->assertOk();
        $this->assertFalse($ticket->refresh()->tenant_unread);
    }

    public function test_closed_tickets_reject_replies_until_an_admin_reopens_them(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = Ticket::factory()->for($owner)->create(['status' => Ticket::STATUS_CLOSED]);

        $this->actingAs($owner)
            ->post(route('support.reply', $ticket), ['message' => 'Still broken.'])
            ->assertSessionHasErrors('message');

        $this->actingAs($admin)
            ->post(route('admin.tickets.reply', $ticket), ['message' => 'Reopening.'])
            ->assertSessionHasErrors('message');

        $this->assertSame(0, $ticket->replies()->count());

        $this->actingAs($admin)
            ->patch(route('admin.tickets.status', $ticket), ['status' => 'waiting'])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('support.reply', $ticket), ['message' => 'Still broken.'])
            ->assertRedirect();

        $this->assertSame(1, $ticket->replies()->count());
    }

    public function test_tickets_can_be_searched_by_number_and_filtered_by_status(): void
    {
        $owner = User::factory()->create();
        $open = Ticket::factory()->for($owner)->create(['subject' => 'Open ticket subject']);
        $closed = Ticket::factory()->for($owner)->create([
            'subject' => 'Closed ticket subject',
            'status' => Ticket::STATUS_CLOSED,
        ]);

        $this->actingAs($owner)
            ->get(route('support.index', ['q' => '#'.$open->ticket_number]))
            ->assertOk()
            ->assertSee('Open ticket subject')
            ->assertDontSee('Closed ticket subject');

        $this->actingAs($owner)
            ->get(route('support.index', ['status' => Ticket::STATUS_CLOSED]))
            ->assertOk()
            ->assertSee('Closed ticket subject')
            ->assertDontSee('Open ticket subject');

        $this->assertNotSame($open->ticket_number, $closed->ticket_number);
    }

    public function test_admins_see_every_ticket_and_clients_cannot_open_the_admin_desk(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = Ticket::factory()->for($owner)->create(['subject' => 'Help me']);

        $this->actingAs($owner)->get(route('admin.tickets.index'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.tickets.index'))
            ->assertOk()
            ->assertSee('Help me')
            ->assertSee($owner->email);
    }

    public function test_attachments_are_private_and_removed_with_the_ticket(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($owner)
            ->post(route('support.store'), [
                'subject' => 'Screenshot attached',
                'message' => 'See the screenshot.',
                'attachments' => [UploadedFile::fake()->image('screenshot.png')],
            ])
            ->assertRedirect();

        $ticket = Ticket::query()->latest('id')->firstOrFail();
        $attachment = $ticket->attachments()->firstOrFail();

        Storage::disk('local')->assertExists($attachment->path);

        $this->actingAs($other)
            ->get(route('tickets.attachments.show', $attachment))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('tickets.attachments.show', $attachment))
            ->assertDownload('screenshot.png');

        $this->actingAs($admin)
            ->delete(route('admin.tickets.destroy', $ticket))
            ->assertRedirect(route('admin.tickets.index'));

        Storage::disk('local')->assertDirectoryEmpty('tickets/'.$ticket->id);
    }

    public function test_the_auto_close_command_closes_only_stale_answered_tickets(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $stale = Ticket::factory()->for($owner)->create(['status' => Ticket::STATUS_ANSWERED]);
        $this->oldAdminReply($stale, $admin, 10);

        $fresh = Ticket::factory()->for($owner)->create(['status' => Ticket::STATUS_ANSWERED]);
        $this->oldAdminReply($fresh, $admin, 1);

        $waiting = Ticket::factory()->for($owner)->create(['status' => Ticket::STATUS_WAITING]);
        $waiting->replies()->create([
            'user_id' => $owner->id,
            'author_type' => TicketReply::AUTHOR_USER,
            'message' => 'Still waiting.',
        ]);

        $neverAnswered = Ticket::factory()->for($owner)->create(['status' => Ticket::STATUS_ANSWERED]);

        $this->artisan('tickets:auto-close')->assertSuccessful();

        $this->assertSame(Ticket::STATUS_CLOSED, $stale->refresh()->status);
        $this->assertSame(Ticket::STATUS_ANSWERED, $fresh->refresh()->status);
        $this->assertSame(Ticket::STATUS_WAITING, $waiting->refresh()->status);
        $this->assertSame(Ticket::STATUS_ANSWERED, $neverAnswered->refresh()->status);
    }

    public function test_the_auto_close_command_respects_the_disabled_setting(): void
    {
        Settings::set('ticket_auto_close_enabled', '0');

        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = Ticket::factory()->for($owner)->create(['status' => Ticket::STATUS_ANSWERED]);
        $this->oldAdminReply($ticket, $admin, 30);

        $this->artisan('tickets:auto-close')->assertSuccessful();

        $this->assertSame(Ticket::STATUS_ANSWERED, $ticket->refresh()->status);
    }

    public function test_admins_can_change_auto_close_settings_from_platform_settings(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($owner)
            ->patch(route('admin.settings.support.update'), ['ticket_auto_close_days' => 9])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Auto-close answered tickets');

        $this->actingAs($admin)
            ->patch(route('admin.settings.support.update'), ['ticket_auto_close_days' => 9])
            ->assertRedirect(route('admin.settings.edit').'#support');

        $this->assertSame('0', Settings::get('ticket_auto_close_enabled'));
        $this->assertSame('9', Settings::get('ticket_auto_close_days'));
    }

    public function test_admins_can_bulk_close_tickets(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $first = Ticket::factory()->for($owner)->create();
        $second = Ticket::factory()->for($owner)->create();

        $this->actingAs($admin)
            ->post(route('admin.tickets.bulk'), [
                'action' => 'close',
                'ids' => [$first->id, $second->id],
            ])
            ->assertRedirect();

        $this->assertSame(Ticket::STATUS_CLOSED, $first->refresh()->status);
        $this->assertSame(Ticket::STATUS_CLOSED, $second->refresh()->status);
    }

    private function oldAdminReply(Ticket $ticket, User $admin, int $days): void
    {
        $reply = $ticket->replies()->create([
            'user_id' => $admin->id,
            'author_type' => TicketReply::AUTHOR_ADMIN,
            'message' => 'We replied.',
        ]);

        TicketReply::query()->whereKey($reply->id)->update(['created_at' => now()->subDays($days)]);
        Ticket::query()->whereKey($ticket->id)->update(['updated_at' => now()->subDays($days)]);
    }
}
