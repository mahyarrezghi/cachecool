<?php

namespace Tests\Feature;

use App\Mail\TicketOpened;
use App\Mail\TicketReplied;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_a_ticket_notifies_admins_but_not_the_actor(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();

        $this->actingAs($client)->post(route('support.store'), [
            'subject' => 'Need help',
            'message' => 'Please look at this.',
        ])->assertRedirect();

        Mail::assertQueued(TicketOpened::class, fn (TicketOpened $mail) => $mail->hasTo($admin->email));
        Mail::assertQueued(TicketOpened::class, fn (TicketOpened $mail) => $mail->hasTo($otherAdmin->email));
        Mail::assertNotQueued(TicketOpened::class, fn (TicketOpened $mail) => $mail->hasTo($client->email));
    }

    public function test_admin_opening_a_ticket_does_not_notify_themselves(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('support.store'), [
            'subject' => 'Admin ticket',
            'message' => 'Internal note.',
        ])->assertRedirect();

        Mail::assertNotQueued(TicketOpened::class, fn (TicketOpened $mail) => $mail->hasTo($admin->email));
        Mail::assertQueued(TicketOpened::class, fn (TicketOpened $mail) => $mail->hasTo($otherAdmin->email));
    }

    public function test_customer_reply_notifies_admins(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $ticket = Ticket::factory()->for($client)->create();

        $this->actingAs($client)->post(route('support.reply', $ticket), [
            'message' => 'Any update?',
        ])->assertRedirect();

        Mail::assertQueued(TicketReplied::class, fn (TicketReplied $mail) => $mail->forAdmin && $mail->hasTo($admin->email));
    }

    public function test_admin_reply_notifies_the_ticket_owner(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $ticket = Ticket::factory()->for($client)->create();

        $this->actingAs($admin)->post(route('admin.tickets.reply', $ticket), [
            'message' => 'We fixed it.',
        ])->assertRedirect();

        Mail::assertQueued(TicketReplied::class, fn (TicketReplied $mail) => ! $mail->forAdmin && $mail->hasTo($client->email));
        Mail::assertNotQueued(TicketReplied::class, fn (TicketReplied $mail) => $mail->hasTo($admin->email));
    }
}
