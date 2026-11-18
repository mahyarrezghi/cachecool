<?php

namespace App\Services\Sites;

class DnsResolver
{
    /**
     * @return list<string>
     */
    public function ns(string $domain): array
    {
        return $this->values($domain, DNS_NS, 'target');
    }

    /**
     * @return list<string>
     */
    public function txt(string $name): array
    {
        return $this->values($name, DNS_TXT, 'txt');
    }

    /**
     * @return list<string>
     */
    public function a(string $host): array
    {
        return $this->values($host, DNS_A, 'ip');
    }

    /**
     * @return list<string>
     */
    public function aaaa(string $host): array
    {
        return $this->values($host, DNS_AAAA, 'ipv6');
    }

    /**
     * @return list<string>
     */
    public function cname(string $host): array
    {
        return $this->values($host, DNS_CNAME, 'target');
    }

    /**
     * @return list<string>
     */
    private function values(string $host, int $type, string $key): array
    {
        $records = @dns_get_record($host, $type);

        if (! is_array($records)) {
            return [];
        }

        $values = [];

        foreach ($records as $record) {
            $value = $record[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $values[] = strtolower(rtrim(trim($value), '.'));
            }
        }

        return array_values(array_unique($values));
    }
}
