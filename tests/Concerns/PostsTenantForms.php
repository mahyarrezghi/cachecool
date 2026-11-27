<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

trait PostsTenantForms
{
    /**
     * Post a tenant contact form the way a same-origin browser does.
     *
     * @param  array<string, mixed>  $data
     */
    protected function postTenantForm(string $url, array $data = [], ?string $origin = null): TestResponse
    {
        $origin ??= $this->originFor($url);

        return $this->withHeader('Origin', $origin)->post($url, $data);
    }

    private function originFor(string $url): string
    {
        $parts = parse_url($url);

        if (! isset($parts['host'])) {
            return rtrim((string) config('app.url'), '/');
        }

        return ($parts['scheme'] ?? 'http').'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
