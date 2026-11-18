<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlanAccessTest extends TestCase
{
    use RefreshDatabase;

    private function access(): PlanAccess
    {
        return app(PlanAccess::class);
    }

    private function subscribe(User $user, Plan $plan, string $status = 'active', ?string $endsAt = null): Subscription
    {
        return Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => $status,
            'ends_at' => $endsAt ? Carbon::parse($endsAt) : now()->addMonth(),
        ]);
    }

    private function site(User $user, string $slug): Site
    {
        return $user->sites()->create([
            'name' => $slug,
            'slug' => $slug,
            'template_slug' => 'northwind',
        ]);
    }

    public function test_active_paid_plan_grants_features(): void
    {
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $this->subscribe($user, $pro);

        $this->assertSame(5, $this->access()->maxSites($user));
        $this->assertTrue($this->access()->allowsCustomDomain($user));
    }

    public function test_past_due_plan_keeps_features_during_grace(): void
    {
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $this->subscribe($user, $pro, 'past_due', '-2 days');

        $this->assertSame(5, $this->access()->maxSites($user));
    }

    public function test_plan_falls_back_to_free_after_grace(): void
    {
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $this->subscribe($user, $pro, 'active', '-10 days');

        $this->assertSame(1, $this->access()->maxSites($user));
        $this->assertFalse($this->access()->allowsCustomDomain($user));
    }

    public function test_expired_status_falls_back_to_free(): void
    {
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $this->subscribe($user, $pro, 'expired', '+5 days');

        $this->assertSame(1, $this->access()->maxSites($user));
    }

    public function test_admins_bypass_billing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->assertNull($this->access()->maxSites($admin));
        $this->assertTrue($this->access()->allowsCustomDomain($admin));
        $this->assertTrue($this->access()->canCreateSite($admin));
    }

    public function test_access_is_closed_when_no_default_plan_is_configured(): void
    {
        Plan::query()->update(['is_default' => false]);
        $user = User::factory()->create();

        $this->assertSame(0, $this->access()->maxSites($user));
        $this->assertFalse($this->access()->allowsCustomDomain($user));
    }

    public function test_sites_beyond_the_free_limit_are_blocked_by_age(): void
    {
        $user = User::factory()->create();
        $first = $this->site($user, 'one');
        $second = $this->site($user, 'two');

        $this->assertTrue($this->access()->siteIsWithinLimit($first));
        $this->assertFalse($this->access()->siteIsWithinLimit($second));
        $this->assertTrue($this->access()->siteCanServe($first, false));
        $this->assertFalse($this->access()->siteCanServe($second, false));
    }
}
