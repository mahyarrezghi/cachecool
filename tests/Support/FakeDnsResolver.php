<?php

namespace Tests\Support;

use App\Services\Sites\DnsResolver;

class FakeDnsResolver extends DnsResolver
{
    /** @var array<string, list<string>> */
    public array $a = [];

    /** @var array<string, list<string>> */
    public array $aaaa = [];

    /** @var array<string, list<string>> */
    public array $cname = [];

    /** @var array<string, list<string>> */
    public array $ns = [];

    /** @var array<string, list<string>> */
    public array $txt = [];

    public function a(string $host): array
    {
        return $this->a[strtolower($host)] ?? [];
    }

    public function aaaa(string $host): array
    {
        return $this->aaaa[strtolower($host)] ?? [];
    }

    public function cname(string $host): array
    {
        return $this->cname[strtolower($host)] ?? [];
    }

    public function ns(string $domain): array
    {
        return $this->ns[strtolower($domain)] ?? [];
    }

    public function txt(string $name): array
    {
        return $this->txt[strtolower($name)] ?? [];
    }
}
