<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\Sites\DomainClaims;
use App\Services\Sites\DomainProvisioner;
use App\Services\Sites\DomainVerifier;
use App\Services\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoVerifyDomains extends Command
{
    protected $signature = 'domains:auto-verify';

    protected $description = 'Re-check pending custom domains and queue certificate provisioning';

    public function handle(DomainVerifier $verifier, DomainProvisioner $provisioner, DomainClaims $claims): int
    {
        $sites = Site::query()
            ->whereNotNull('custom_domain')
            ->whereNull('domain_verified_at')
            ->where('domain_status', 'pending_dns')
            ->orderBy('domain_checked_at')
            ->orderBy('id')
            ->limit(50)
            ->get();

        $verified = 0;

        foreach ($sites as $site) {
            if (! $claims->isHeldBy($site, $site->custom_domain)) {
                $domain = $site->custom_domain;

                $provisioner->forget($site);

                Log::warning('Detached a site from a domain another site now holds', [
                    'site' => $site->id,
                    'domain' => $domain,
                ]);

                continue;
            }

            $result = $verifier->verify($site);

            if (! $result['ok']) {
                $provisioner->markPending($site, (string) $result['error']);

                continue;
            }

            if (! $claims->markVerified($site, (string) $site->custom_domain)) {
                $provisioner->forget($site);

                continue;
            }

            $provisioner->markVerified($site, (string) $result['mode']);

            Audit::record('domain.auto_verified', $site, [
                'domain' => $site->custom_domain,
                'mode' => $result['mode'],
            ]);

            Log::info('Custom domain auto-verified', [
                'site' => $site->id,
                'domain' => $site->custom_domain,
                'mode' => $result['mode'],
            ]);

            $verified++;
        }

        $this->components->info("Verified {$verified} domain(s).");

        return self::SUCCESS;
    }
}
