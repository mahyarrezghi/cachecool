<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_unread_messages_and_domain_status(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create([
            'name' => 'Acme',
            'slug' => 'acme',
            'custom_domain' => 'acme.test',
            'domain_status' => 'pending',
        ]);

        $site->submissions()->create(['page_path' => '/', 'data' => ['name' => 'A']]);
        $site->submissions()->create(['page_path' => '/', 'data' => ['name' => 'B'], 'read_at' => now()]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1 new message')
            ->assertSee('Pending')
            ->assertSee('Your websites —');
    }

    public function test_admin_overview_excludes_admins_and_counts_plans_without_end_dates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();

        Subscription::factory()
            ->for($customer)
            ->for(Plan::factory()->state(['price_cents' => 1200]))
            ->create(['status' => 'active', 'ends_at' => null]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('usersCount', 1)
            ->assertViewHas('activeSubscriptions', 1)
            ->assertViewHas('mrrCents', 1200)
            ->assertSee('Customers');
    }
}
