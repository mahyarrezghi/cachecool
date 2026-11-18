<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_billing_actions_are_audited(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.billing.invoices.paid', $invoice), ['reference' => 'BANK-1'])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'billing.invoice_paid',
            'subject_id' => $invoice->id,
        ]);

        $this->actingAs($admin)->get(route('admin.activity.index'))
            ->assertOk()
            ->assertSee('billing.invoice_paid');
    }

    public function test_role_changes_are_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'client']);

        $this->actingAs($admin)
            ->patch(route('admin.users.role', $user), ['role' => 'admin'])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'user.role_updated',
            'subject_id' => $user->id,
        ]);
    }
}
