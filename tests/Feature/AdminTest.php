<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user, string $slug = 'client-site'): Site
    {
        return Site::factory()->for($user)->withPages()->create([
            'name' => 'Client Site',
            'slug' => $slug,
        ]);
    }

    public function test_first_registered_user_becomes_admin_and_later_users_are_clients(): void
    {
        $this->post('/register', [
            'name' => 'First User',
            'email' => 'first@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->post('/logout');

        $this->post('/register', [
            'name' => 'Second User',
            'email' => 'second@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertTrue(User::where('email', 'first@example.com')->first()->isAdmin());
        $this->assertFalse(User::where('email', 'second@example.com')->first()->isAdmin());
    }

    public function test_clients_cannot_access_admin_routes(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get('/admin')->assertForbidden();
        $this->actingAs($client)->get('/admin/sites')->assertForbidden();
        $this->actingAs($client)->get('/admin/users')->assertForbidden();
        $this->actingAs($client)->get('/admin/templates')->assertForbidden();
        $this->actingAs($client)->post('/admin/templates/refresh')->assertForbidden();
    }

    public function test_admins_can_access_admin_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);
        $site = $this->makeSite($client);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee($site->name);
        $this->actingAs($admin)->get('/admin/sites')->assertOk()->assertSee($client->email);
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee($client->email);
        $this->actingAs($admin)->get('/admin/templates')->assertOk();
    }

    public function test_admins_can_edit_any_site(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);
        $site = $this->makeSite($client);

        $this->actingAs($admin)->get(route('sites.editor', $site))->assertOk();
        $this->actingAs($admin)->get(route('sites.show', $site))->assertOk();
        $this->actingAs($admin)->get(route('sites.preview', [$site, $site->pages()->first()]))->assertOk();
    }

    public function test_admins_cannot_read_client_form_submissions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);
        $site = $this->makeSite($client);

        $submission = $site->submissions()->create([
            'page_path' => '/contact',
            'data' => ['name' => 'Jane', 'message' => 'Hello'],
        ]);

        $this->actingAs($admin)->get(route('sites.submissions.index', $site))->assertForbidden();
        $this->actingAs($admin)->delete(route('sites.submissions.destroy', [$site, $submission]))->assertForbidden();

        $this->actingAs($client)->get(route('sites.submissions.index', $site))->assertOk()->assertSee('Hello');
    }

    public function test_clients_can_still_preview_templates_for_site_creation(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)
            ->get(route('templates.preview', ['template' => 'northwind', 'file' => 'index.html']))
            ->assertOk();

        $this->actingAs($client)->get(route('sites.create'))->assertOk();
    }

    public function test_admins_can_view_and_change_the_sites_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertSee('dev.cache.cool');

        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), ['sites_domain' => 'https://sites.example.com/path'])
            ->assertRedirect();

        $this->assertSame('sites.example.com', Site::baseDomain());
        $this->assertSame('sites.example.com', Site::appHost());
        $this->assertSame('sites.example.com', Settings::get('app_host'));

        $client = User::factory()->create(['role' => 'client']);
        $site = $this->makeSite($client);

        $this->assertStringContainsString($site->slug.'.sites.example.com', $site->subdomainUrl());
        $this->get('http://'.$site->slug.'.sites.example.com/')->assertOk();
    }

    public function test_invalid_sites_domain_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), ['sites_domain' => 'not a domain'])
            ->assertSessionHasErrors('sites_domain');

        $this->assertSame('dev.cache.cool', Site::baseDomain());
        $this->assertSame('dev.cache.cool', Site::appHost());
    }

    public function test_admins_can_configure_reserved_subdomains(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), [
                'sites_domain' => 'dev.cache.cool',
                'reserved_subdomains' => "promo\n admin \n\npromo",
            ])
            ->assertRedirect();

        $this->assertSame(['admin', 'promo'], Site::reservedSubdomains());

        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)
            ->post('/sites', [
                'template' => 'northwind',
                'name' => 'Promo Site',
                'slug' => 'promo',
            ])
            ->assertSessionHasErrors('slug');
    }

    public function test_reserved_subdomain_list_replaces_built_in_defaults(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), [
                'sites_domain' => 'dev.cache.cool',
                'reserved_subdomains' => 'promo',
            ])
            ->assertRedirect();

        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)
            ->post('/sites', [
                'template' => 'northwind',
                'name' => 'Admin Site',
                'slug' => 'admin',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sites', ['slug' => 'admin']);
    }

    public function test_invalid_reserved_subdomains_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), [
                'sites_domain' => 'dev.cache.cool',
                'reserved_subdomains' => "promo\nbad name!",
            ])
            ->assertSessionHasErrors('reserved_subdomains');

        $this->assertContains('admin', Site::reservedSubdomains());
    }

    public function test_saving_the_domain_alone_keeps_the_reserved_subdomain_list(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), [
                'sites_domain' => 'dev.cache.cool',
                'reserved_subdomains' => 'promo',
            ]);

        $this->actingAs($admin)
            ->patch(route('admin.settings.update'), ['sites_domain' => 'sites.example.com'])
            ->assertRedirect();

        $this->assertSame(['promo'], Site::reservedSubdomains());
    }

    public function test_clients_cannot_change_platform_settings(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get('/admin/settings')->assertForbidden();
        $this->actingAs($client)->patch(route('admin.settings.update'), ['sites_domain' => 'evil.example.com'])->assertForbidden();
    }

    public function test_admin_can_change_user_roles_but_not_demote_the_last_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($admin)
            ->patch(route('admin.users.role', $admin), ['role' => 'client'])
            ->assertSessionHasErrors('role');

        $this->assertTrue($admin->fresh()->isAdmin());

        $this->actingAs($admin)
            ->patch(route('admin.users.role', $client), ['role' => 'admin'])
            ->assertRedirect();

        $this->assertTrue($client->fresh()->isAdmin());
    }

    public function test_admin_can_search_sites_and_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Ada Admin']);
        $match = User::factory()->create(['name' => 'Zoe Match', 'email' => 'zoe@example.com']);
        $other = User::factory()->create(['name' => 'Bob Other', 'email' => 'bob@example.com']);

        $this->makeSite($match, 'match-studio')->update(['name' => 'Match Studio']);
        $this->makeSite($other, 'other-shop')->update(['name' => 'Other Shop']);

        $this->actingAs($admin)->get(route('admin.sites.index', ['q' => 'Match Studio']))
            ->assertOk()
            ->assertSee('Match Studio')
            ->assertDontSee('Other Shop');

        $this->actingAs($admin)->get(route('admin.users.index', ['q' => 'zoe@example.com']))
            ->assertOk()
            ->assertSee('zoe@example.com')
            ->assertDontSee('bob@example.com');
    }

    public function test_admin_can_suspend_and_reactivate_a_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);

        DB::table('sessions')->insert([
            'id' => 'client-session',
            'user_id' => $client->id,
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $client))
            ->assertRedirect()
            ->assertSessionHas('status', $client->name.' has been suspended.');

        $this->assertNotNull($client->fresh()->suspended_at);
        $this->assertDatabaseMissing('sessions', ['user_id' => $client->id]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'user.suspended',
            'subject_id' => $client->id,
        ]);

        $this->actingAs($client->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($admin)
            ->post(route('admin.users.reactivate', $client))
            ->assertRedirect();

        $this->assertNull($client->fresh()->suspended_at);
        $this->actingAs($client->fresh())->get('/dashboard')->assertOk();
    }

    public function test_suspended_users_cannot_log_in(): void
    {
        $user = User::factory()->create(['role' => 'client', 'suspended_at' => now()]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_suspended_owner_websites_go_offline(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);
        $this->ensurePaidPlan($client);

        Site::factory()->for($client)->withPages()->create([
            'name' => 'Suspended Site',
            'slug' => 'suspended-site',
        ]);

        $url = 'http://suspended-site.'.Site::baseDomain().'/';

        $this->get($url)->assertOk();

        $this->actingAs($admin)->post(route('admin.users.suspend', $client))->assertRedirect();

        $this->get($url)->assertStatus(503);
    }

    public function test_admin_cannot_suspend_or_delete_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $admin))
            ->assertSessionHasErrors('user');

        $this->assertNull($admin->fresh()->suspended_at);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('user');

        $this->assertModelExists($admin);
    }

    public function test_admin_can_delete_a_client_and_their_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);
        $site = Site::factory()->for($client)->withPages()->create();
        $clientId = $client->id;

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $client))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', $client->name.' and their data have been deleted.');

        $this->assertDatabaseMissing('users', ['id' => $clientId]);
        $this->assertModelMissing($site);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'user.deleted',
            'subject_id' => $clientId,
        ]);
    }

    public function test_admin_can_send_password_reset_and_verification_links(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $verified = User::factory()->create(['role' => 'client']);
        $unverified = User::factory()->unverified()->create(['role' => 'client']);

        $this->actingAs($admin)
            ->post(route('admin.users.password-reset', $verified))
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($verified, ResetPassword::class);

        $this->actingAs($admin)
            ->post(route('admin.users.password-reset', $unverified))
            ->assertRedirect();

        Notification::assertSentTo($unverified, ResetPassword::class);

        $this->actingAs($admin)
            ->post(route('admin.users.verify-email', $unverified))
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($unverified, VerifyEmail::class);

        $this->actingAs($admin)
            ->post(route('admin.users.verify-email', $verified))
            ->assertSessionHasErrors('user');
    }

    public function test_clients_cannot_suspend_delete_or_send_links_to_users(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $other = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->post(route('admin.users.suspend', $other))->assertForbidden();
        $this->actingAs($client)->post(route('admin.users.password-reset', $other))->assertForbidden();
        $this->actingAs($client)->delete(route('admin.users.destroy', $other))->assertForbidden();
    }
}
