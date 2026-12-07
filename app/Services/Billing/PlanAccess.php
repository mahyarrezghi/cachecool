<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Settings;

class PlanAccess
{
    /** @var array<int, list<int>|null> */
    private array $siteIds = [];

    /** @var array<int, Subscription|null> */
    private array $subscriptions = [];

    private bool $defaultResolved = false;

    private ?Plan $default = null;

    private ?Plan $fallback = null;

    public function graceDays(): int
    {
        $value = Settings::get('billing_grace_days');

        return max(0, (int) ($value ?? config('billing.grace_days', 7)));
    }

    public function reminderDays(): int
    {
        $value = Settings::get('billing_reminder_days');

        return max(0, (int) ($value ?? config('billing.reminder_days', 3)));
    }

    public function renewalLeadDays(): int
    {
        $value = Settings::get('billing_renewal_lead_days');

        return max(0, (int) ($value ?? config('billing.renewal_lead_days', 14)));
    }

    public function defaultPlan(): ?Plan
    {
        if (! $this->defaultResolved) {
            $this->default = Plan::defaultPlan();
            $this->defaultResolved = true;
        }

        return $this->default;
    }

    public function subscription(User $user): ?Subscription
    {
        if ($user->relationLoaded('subscription')) {
            return $user->subscription;
        }

        return $this->subscriptions[$user->id] ??= $user->subscription()->with('plan')->first();
    }

    /**
     * The plan currently granting features. Null means billing is not
     * configured (no default plan), so access stays open.
     */
    public function effectivePlan(User $user): ?Plan
    {
        if ($user->isAdmin()) {
            return null;
        }

        $subscription = $this->subscription($user);

        if (! $subscription || $subscription->status === 'expired') {
            return $this->defaultPlan() ?? $this->fallbackPlan();
        }

        if (! $subscription->ends_at || $subscription->endsWithinGrace($this->graceDays())) {
            return $subscription->plan;
        }

        return $this->defaultPlan() ?? $this->fallbackPlan();
    }

    private function fallbackPlan(): Plan
    {
        return $this->fallback ??= new Plan([
            'slug' => 'unavailable',
            'name' => 'Unavailable',
            'price_cents' => 0,
            'max_sites' => 0,
            'storage_mb' => 0,
            'ticket_storage_mb' => 0,
            'max_open_tickets' => 0,
            'custom_domain' => false,
            'is_active' => false,
            'is_default' => false,
        ]);
    }

    public function maxSites(User $user): ?int
    {
        if ($user->isAdmin()) {
            return null;
        }

        return $this->effectivePlan($user)?->max_sites;
    }

    public function allowsCustomDomain(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $plan = $this->effectivePlan($user);

        return $plan === null || $plan->custom_domain;
    }

    public function storageQuotaMb(User $user): ?int
    {
        if ($user->isAdmin()) {
            return null;
        }

        return $this->effectivePlan($user)?->storage_mb
            ?? (int) (Settings::get('default_storage_mb') ?? config('sites.default_storage_mb', 250));
    }

    public function ticketStorageQuotaMb(User $user): ?int
    {
        if ($user->isAdmin()) {
            return null;
        }

        return $this->effectivePlan($user)?->ticket_storage_mb
            ?? (int) (Settings::get('default_ticket_storage_mb') ?? config('sites.default_ticket_storage_mb', 50));
    }

    public function maxOpenTickets(User $user): ?int
    {
        if ($user->isAdmin()) {
            return null;
        }

        return $this->effectivePlan($user)?->max_open_tickets
            ?? (int) (Settings::get('default_max_open_tickets') ?? config('sites.default_max_open_tickets', 5));
    }

    public function canCreateSite(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $max = $this->maxSites($user);

        if ($max === null) {
            return true;
        }

        return $user->sites()->count() < $max;
    }

    public function siteIsWithinLimit(Site $site): bool
    {
        $owner = $site->user;

        if (! $owner || $owner->isAdmin()) {
            return true;
        }

        $max = $this->maxSites($owner);

        if ($max === null) {
            return true;
        }

        return in_array($site->id, $this->allowedSiteIds($owner, $max), true);
    }

    public function siteCanServe(Site $site, bool $customDomainRequest): bool
    {
        $owner = $site->user;

        if (! $owner) {
            return true;
        }

        if ($owner->isSuspended()) {
            return false;
        }

        if ($owner->isAdmin()) {
            return true;
        }

        if (! $this->siteIsWithinLimit($site)) {
            return false;
        }

        return ! $customDomainRequest || $this->allowsCustomDomain($owner);
    }

    /**
     * @return array{used: int, max: ?int, percent: ?int}
     */
    public function usage(User $user): array
    {
        $used = $user->sites()->count();
        $max = $this->maxSites($user);

        return [
            'used' => $used,
            'max' => $max,
            'percent' => $max ? min(100, (int) round($used / $max * 100)) : null,
        ];
    }

    /**
     * @return list<int>
     */
    private function allowedSiteIds(User $user, int $max): array
    {
        if (! array_key_exists($user->id, $this->siteIds)) {
            $this->siteIds[$user->id] = $user->sites()
                ->orderBy('id')
                ->limit($max)
                ->pluck('id')
                ->all();
        }

        return $this->siteIds[$user->id] ?? [];
    }
}
