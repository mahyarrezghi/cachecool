<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Support\PublicSuffixList;
use Illuminate\Support\Str;

class DomainVerifier
{
    public function __construct(private DnsResolver $dns) {}

    /**
     * @return array{ok: bool, mode: ?string, error: ?string}
     */
    public function verify(Site $site): array
    {
        $domain = Site::normalizeDomain($site->custom_domain);

        if (! $domain) {
            return $this->fail('Add a custom domain first.');
        }

        if ($error = $this->invalidDomain($domain)) {
            return $this->fail($error);
        }

        if (! $this->hostPointsToServer($domain)) {
            $nameservers = Site::nameservers();
            $hint = $nameservers === []
                ? ''
                : ' If you delegated the domain to '.implode(' / ', $nameservers).', wait a few minutes for its zone to publish and try again.';

            return $this->fail('The domain does not point to this server yet. Check its A/AAAA records and try again.'.$hint);
        }

        if ($error = $this->wwwError($domain)) {
            return $this->fail($error);
        }

        if (in_array($site->verificationToken(), $this->dns->txt('_cachecool.'.$domain), true)) {
            return ['ok' => true, 'mode' => 'txt', 'error' => null];
        }

        if ($this->nameserversMatch($domain)) {
            return ['ok' => true, 'mode' => 'ns', 'error' => null];
        }

        return $this->fail('Add the TXT record shown below, or point the domain at the configured nameservers.');
    }

    public function invalidDomain(string $domain): ?string
    {
        if (filter_var($domain, FILTER_VALIDATE_IP)) {
            return 'Enter a domain name, not an IP address.';
        }

        if (! str_contains($domain, '.') || Str::startsWith($domain, '.')) {
            return 'Enter a registrable domain, for example example.com.';
        }

        if (mb_strlen($domain) > 253 || ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $domain)) {
            return 'Enter a valid domain name.';
        }

        if ($domain === Site::baseDomain() || str_ends_with($domain, '.'.Site::baseDomain())) {
            return 'That domain belongs to this platform.';
        }

        if (PublicSuffixList::isSuffix($domain)) {
            return 'Enter a registrable domain, for example example.com.';
        }

        return null;
    }

    private function hostPointsToServer(string $host): bool
    {
        $ips = $this->serverIps();

        if ($ips === []) {
            return false;
        }

        return $this->addressesMatch($host, $ips);
    }

    private function wwwError(string $domain): ?string
    {
        $www = 'www.'.$domain;
        $ips = $this->serverIps();

        if ($ips === []) {
            return null;
        }

        $addresses = $this->dns->a($www);
        $addresses = array_merge($addresses, $this->dns->aaaa($www));
        $cnames = $this->dns->cname($www);

        if ($addresses === [] && $cnames === []) {
            return null;
        }

        if (array_intersect($addresses, $ips) !== []) {
            return null;
        }

        $appHost = strtolower(Site::appHost());

        if (in_array($appHost, $cnames, true) || in_array($domain, $cnames, true)) {
            return null;
        }

        return 'The www record does not point to this server. Update www.'.$domain.' or remove it.';
    }

    private function addressesMatch(string $host, array $ips): bool
    {
        $addresses = array_merge($this->dns->a($host), $this->dns->aaaa($host));

        return array_intersect($addresses, $ips) !== [];
    }

    /**
     * @return list<string>
     */
    private function serverIps(): array
    {
        $configured = Site::serverIps();

        if ($configured !== []) {
            return $configured;
        }

        $appHost = strtolower(Site::appHost());
        $ips = array_merge($this->dns->a($appHost), $this->dns->aaaa($appHost));

        return array_values(array_unique($ips));
    }

    private function nameserversMatch(string $domain): bool
    {
        $expected = Site::nameservers();

        if ($expected === []) {
            return false;
        }

        $actual = $this->dns->ns($domain);

        return array_diff($expected, $actual) === [];
    }

    /**
     * @return array{ok: false, mode: null, error: string}
     */
    private function fail(string $error): array
    {
        return ['ok' => false, 'mode' => null, 'error' => $error];
    }
}
