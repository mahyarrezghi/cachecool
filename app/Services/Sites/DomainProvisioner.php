<?php

namespace App\Services\Sites;

use App\Models\Site;

class DomainProvisioner
{
    public function markVerified(Site $site, string $mode): void
    {
        $site->forceFill([
            'domain_status' => 'awaiting_tls',
            'domain_verification_mode' => $mode,
            'domain_error' => null,
            'domain_checked_at' => now(),
            'domain_verified_at' => now(),
            'domain_provisioned_at' => null,
            'tls_provisioned_at' => null,
        ])->save();
    }

    public function markPending(Site $site, string $error): void
    {
        $site->forceFill([
            'domain_status' => 'pending_dns',
            'domain_error' => $error,
            'domain_checked_at' => now(),
        ])->save();
    }
}
