<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\Sites\DomainVerifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

class SyncDnsZones extends Command
{
    protected $signature = 'domains:sync-dns
                            {--force : Reload BIND even when the zone files are unchanged}';

    protected $description = 'Create, remove and reload BIND zones for custom domains';

    public function handle(DomainVerifier $verifier): int
    {
        $zonesPath = config('sites.dns.zones_path');
        $configPath = config('sites.dns.config_path');

        if (! is_string($zonesPath) || trim($zonesPath) === '' || ! is_string($configPath) || trim($configPath) === '') {
            $this->components->info('DNS zone sync is not configured.');

            return self::SUCCESS;
        }

        $serverIp = (string) Site::serverIp();

        if ($serverIp === '') {
            $this->components->warn('Server IP is empty; DNS zones were not generated. Set it in Admin → Settings → Domains.');

            return self::SUCCESS;
        }

        $this->ensureDirectory($zonesPath);
        $this->ensureDirectory(dirname($configPath));

        $baseDomain = strtolower(trim(Site::baseDomain(), '.'));

        if ($baseDomain === '') {
            $this->components->warn('The sites domain is not configured; DNS zones were not generated.');

            return self::SUCCESS;
        }

        $nameservers = Site::nameservers();

        if ($nameservers === []) {
            $nameservers = ['ns1.'.$baseDomain, 'ns2.'.$baseDomain];
        }

        $soaEmail = trim((string) config('sites.dns.soa_email', 'admin.'.$baseDomain));
        $filePrefix = rtrim((string) config('sites.dns.zone_file_prefix', '/var/lib/bind/zones/clients'), '/');
        $ttl = (int) config('sites.dns.ttl', 300);

        $managed = [];
        $changed = false;
        $markerPath = dirname($configPath).'/.reload-pending';
        $force = (bool) $this->option('force');
        $pendingReload = $force || is_file($markerPath);

        foreach (Site::query()->whereNotNull('custom_domain')->orderBy('id')->get() as $site) {
            $domain = Site::normalizeDomain($site->custom_domain);

            if (! $domain || $domain === $baseDomain || str_ends_with($domain, '.'.$baseDomain)) {
                continue;
            }

            if ($verifier->invalidDomain($domain) !== null || isset($managed[$domain])) {
                continue;
            }

            $path = rtrim($zonesPath, '/').'/'.$domain.'.zone';
            $template = $this->zoneContents($domain, $serverIp, $nameservers, $soaEmail, $ttl, '__SERIAL__');
            $existing = is_file($path) ? (string) file_get_contents($path) : null;

            if ($existing !== null && $this->normalizeSerial($existing) === $template) {
                $managed[$domain] = true;

                continue;
            }

            $serial = time();

            if ($existing !== null && preg_match('/^\s*(\d+)\s*;\s*serial/mi', $existing, $match)) {
                $serial = max($serial, (int) $match[1] + 1);
            }

            $contents = str_replace('__SERIAL__', (string) $serial, $template);

            if (! $this->writeZone($domain, $path, $contents)) {
                return self::FAILURE;
            }

            $managed[$domain] = true;
            $changed = true;
            $this->components->info("Wrote DNS zone for {$domain}.");
        }

        $orphans = glob(rtrim($zonesPath, '/').'/*.zone') ?: [];

        foreach ($orphans as $file) {
            $domain = basename($file, '.zone');

            if (isset($managed[$domain])) {
                continue;
            }

            @unlink($file);
            @unlink($file.'.jnl');
            $changed = true;
            $this->components->info("Removed DNS zone for {$domain}.");
        }

        $config = $this->configContents(array_keys($managed), $filePrefix);

        $configWritten = $this->writeIfChanged($configPath, $config);

        if ($configWritten === null) {
            return self::FAILURE;
        }

        if ($configWritten) {
            $changed = true;
        }

        if (! $changed && ! $pendingReload) {
            $this->components->info('DNS zones are up to date.');

            return self::SUCCESS;
        }

        if (! $changed) {
            $this->components->info($force
                ? 'Forcing a DNS reload.'
                : 'Retrying a DNS reload that did not complete previously.');
        }

        if (! $this->writeReloadMarker($markerPath)) {
            return self::FAILURE;
        }

        if (! $this->validateConfiguration($configPath) || ! $this->reloadBind()) {
            return self::FAILURE;
        }

        @unlink($markerPath);

        $this->components->info('DNS zones reloaded.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $nameservers
     */
    private function zoneContents(string $domain, string $serverIp, array $nameservers, string $soaEmail, int $ttl, string $serial): string
    {
        $records = array_map(
            fn (string $nameserver) => '    IN  NS  '.$nameserver.'.',
            $nameservers
        );

        return implode("\n", [
            '$TTL '.$ttl,
            '@   IN  SOA '.$nameservers[0].'. '.rtrim($soaEmail, '.').'. (',
            '        '.$serial.' ; serial',
            '        3600       ; refresh',
            '        1800       ; retry',
            '        1209600    ; expire',
            '        '.$ttl.'        ; minimum',
            '        )',
            ...$records,
            '@   IN  A   '.$serverIp,
            'www IN  A   '.$serverIp,
            '',
        ]);
    }

    /**
     * @param  list<string>  $domains
     */
    private function configContents(array $domains, string $filePrefix): string
    {
        sort($domains);

        $output = "// Generated by domains:sync-dns. Do not edit.\n";

        foreach ($domains as $domain) {
            $output .= "\nzone \"{$domain}\" {\n";
            $output .= "    type master;\n";
            $output .= "    file \"{$filePrefix}/{$domain}.zone\";\n";
            $output .= "};\n";
        }

        return $output;
    }

    private function normalizeSerial(string $contents): string
    {
        return (string) preg_replace('/^\s*\d+\s*;\s*serial/mi', '        __SERIAL__ ; serial', $contents);
    }

    private function writeZone(string $domain, string $path, string $contents): bool
    {
        $temp = $path.'.tmp';

        if (file_put_contents($temp, $contents) === false) {
            $this->components->error("Could not write {$path}.");

            return false;
        }

        $checkZone = (new ExecutableFinder)->find('named-checkzone');

        if ($checkZone && ! $this->executeCommand([$checkZone, $domain, $temp])) {
            @unlink($temp);
            $this->components->error("named-checkzone rejected {$domain}; zone not applied.");

            return false;
        }

        return rename($temp, $path);
    }

    private function writeIfChanged(string $path, string $contents): ?bool
    {
        if (is_file($path) && (string) file_get_contents($path) === $contents) {
            return false;
        }

        $temp = $path.'.tmp';

        if (file_put_contents($temp, $contents) === false || ! rename($temp, $path)) {
            @unlink($temp);
            $this->components->error("Could not write {$path}.");

            return null;
        }

        return true;
    }

    private function validateConfiguration(string $configPath): bool
    {
        $checkConf = (new ExecutableFinder)->find('named-checkconf');

        if (! $checkConf || ! is_file($configPath)) {
            return true;
        }

        // Only the generated include is checked. The full named.conf lives in
        // the bind container and references paths that do not exist here.
        return $this->executeCommand([$checkConf, $configPath]);
    }

    private function writeReloadMarker(string $path): bool
    {
        if (file_put_contents($path, (string) time()) !== false) {
            return true;
        }

        $this->components->error("Could not write {$path}.");
        Log::error('Could not write the DNS reload marker', ['path' => $path]);

        return false;
    }

    private function reloadBind(): bool
    {
        $command = trim((string) config('sites.dns.reload_command'));

        if ($command === '') {
            return true;
        }

        return $this->executeCommand($command);
    }

    /**
     * @param  string|list<string>  $command
     */
    private function executeCommand(string|array $command): bool
    {
        $result = Process::run($command);

        if ($result->successful()) {
            return true;
        }

        Log::error('BIND command failed', [
            'command' => $command,
            'output' => trim($result->errorOutput() ?: $result->output()),
        ]);

        $this->components->error(trim($result->errorOutput() ?: $result->output()));

        return false;
    }

    private function ensureDirectory(string $path): void
    {
        if (! is_dir($path)) {
            @mkdir($path, 0775, true);
        }
    }
}
