<?php

namespace App\Console\Commands;

use App\Mail\SiteLive;
use App\Models\Site;
use App\Services\Sites\CertificateProbe;
use App\Services\Support\MailNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckDomainTls extends Command
{
    protected $signature = 'domains:check-tls';

    protected $description = 'Activate verified custom domains once a valid TLS certificate is served';

    public function handle(CertificateProbe $probe, MailNotifier $notifier): int
    {
        $sites = Site::query()
            ->whereNotNull('custom_domain')
            ->whereIn('domain_status', ['awaiting_alias', 'awaiting_tls'])
            ->get();

        $activated = 0;

        foreach ($sites as $site) {
            if (! $probe->hasValidCertificate($site->custom_domain)) {
                continue;
            }

            $site->forceFill([
                'domain_status' => 'active',
                'domain_provisioned_at' => $site->domain_provisioned_at ?? now(),
                'tls_provisioned_at' => now(),
                'domain_verified_at' => $site->domain_verified_at ?? now(),
                'domain_error' => null,
                'domain_checked_at' => now(),
            ])->save();

            Log::info('Custom domain TLS activated', [
                'site' => $site->id,
                'domain' => $site->custom_domain,
            ]);

            if ($site->user) {
                $notifier->to($site->user->email, new SiteLive($site));
            }

            $activated++;
        }

        $this->components->info("Activated {$activated} domain(s).");

        return self::SUCCESS;
    }
}
