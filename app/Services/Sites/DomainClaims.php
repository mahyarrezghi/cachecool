<?php

namespace App\Services\Sites;

use App\Models\DomainClaim;
use App\Models\DomainOrder;
use App\Models\Site;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The reservation ledger for custom domains. The unique `domain` column is
 * what makes "one name, one owner" true under concurrent requests; the
 * checks here exist to give a clear message instead of a database error.
 */
class DomainClaims
{
    public function __construct(private DomainProvisioner $provisioner) {}

    public function claim(
        Site $site,
        ?string $domain,
        string $status = DomainClaim::STATUS_PENDING,
        ?CarbonInterface $expiresAt = null,
        string $errorKey = 'domain',
    ): ?DomainClaim {
        $domain = Site::normalizeDomain($domain);

        if ($domain === null) {
            return null;
        }

        try {
            return DB::transaction(function () use ($site, $domain, $status, $expiresAt, $errorKey) {
                $existing = DomainClaim::query()->where('domain', $domain)->lockForUpdate()->first();

                if ($existing && $existing->site_id !== $site->id && $existing->isLive()) {
                    throw $this->taken($errorKey);
                }

                if ($this->parentHeldByAnother($domain, $site)) {
                    throw $this->taken($errorKey);
                }

                if ($existing && $existing->site_id !== $site->id) {
                    $this->releaseStale($existing);
                }

                $status = $existing && $existing->site_id === $site->id
                    ? $existing->mergeStatus($status)
                    : $status;

                return DomainClaim::query()->updateOrCreate(
                    ['domain' => $domain],
                    [
                        'site_id' => $site->id,
                        'user_id' => $site->user_id,
                        'status' => $status,
                        'expires_at' => $status === DomainClaim::STATUS_PENDING ? $expiresAt : null,
                    ],
                );
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw $this->taken($errorKey, 'That domain was just reserved by another website. Try again.');
            }

            throw $e;
        }
    }

    /**
     * Mark the site's claim as verified. Returns false when another site owns
     * the name now, which happens when this site's pending claim expired and
     * somebody else took it over.
     */
    public function markVerified(Site $site, ?string $domain = null): bool
    {
        $domain = Site::normalizeDomain($domain ?? $site->custom_domain);

        if ($domain === null) {
            return false;
        }

        try {
            return DB::transaction(function () use ($site, $domain) {
                $existing = DomainClaim::query()->where('domain', $domain)->lockForUpdate()->first();

                if ($existing && $existing->site_id !== $site->id && $existing->isLive()) {
                    return false;
                }

                DomainClaim::query()->updateOrCreate(
                    ['domain' => $domain],
                    [
                        'site_id' => $site->id,
                        'user_id' => $site->user_id,
                        'status' => DomainClaim::STATUS_VERIFIED,
                        'expires_at' => null,
                    ],
                );

                return true;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return false;
            }

            throw $e;
        }
    }

    /**
     * A site with no claim at all (legacy rows, direct writes) owns the name
     * as far as the ledger can tell.
     */
    public function isHeldBy(Site $site, ?string $domain = null): bool
    {
        $domain = Site::normalizeDomain($domain ?? $site->custom_domain);

        if ($domain === null) {
            return false;
        }

        $claim = DomainClaim::query()->where('domain', $domain)->first();

        return $claim === null || $claim->site_id === $site->id;
    }

    public function release(Site $site, ?string $domain = null, bool $keepPurchased = false): void
    {
        $domain = Site::normalizeDomain($domain ?? $site->custom_domain);

        if ($domain === null) {
            return;
        }

        DomainClaim::query()
            ->where('site_id', $site->id)
            ->where('domain', $domain)
            ->when($keepPurchased, fn ($query) => $query->where('status', '!=', DomainClaim::STATUS_PURCHASED))
            ->delete();
    }

    public function releaseForOrder(DomainOrder $order): void
    {
        DomainClaim::query()
            ->where('domain', $order->domain)
            ->where('status', DomainClaim::STATUS_PURCHASED)
            ->when($order->site_id, fn ($query) => $query->where('site_id', $order->site_id))
            ->delete();
    }

    /**
     * Only an expired or released claim may be replaced. The previous owner
     * loses the domain fields so the old site can no longer serve the name.
     */
    private function releaseStale(DomainClaim $claim): void
    {
        $claim->loadMissing('site');

        if (! $claim->site) {
            return;
        }

        Log::info('Domain claim taken over after expiry', [
            'domain' => $claim->domain,
            'previous_site' => $claim->site_id,
        ]);

        $this->provisioner->forget($claim->site);
    }

    private function parentHeldByAnother(string $domain, Site $site): bool
    {
        $parts = explode('.', $domain);
        $parents = [];

        while (count($parts) > 2) {
            array_shift($parts);
            $parents[] = implode('.', $parts);
        }

        if ($parents === []) {
            return false;
        }

        return DomainClaim::query()
            ->whereIn('domain', $parents)
            ->where(function ($query) use ($site) {
                $query->whereNull('site_id')->orWhere('site_id', '!=', $site->id);
            })
            ->get()
            ->contains(fn (DomainClaim $claim) => $claim->isLive());
    }

    private function taken(string $errorKey, string $message = 'That domain is already reserved by another website.'): ValidationException
    {
        return ValidationException::withMessages([$errorKey => $message]);
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23000', '23505'], true);
    }
}
