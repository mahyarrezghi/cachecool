<div class="rounded-lg border border-gray-200 bg-white shadow-xs">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Domains</h3>
        <p class="mt-1 text-sm text-gray-500">Domain availability search, the DNS details shown to customers, and the TLS probe used to activate custom domains.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.domains.update') }}" class="space-y-6 px-5 py-5">
        @csrf
        @method('PATCH')

        <fieldset class="space-y-4">
            <legend class="text-sm font-medium text-gray-900">Domain search</legend>

            <div>
                <x-input-label for="domains_list_url" value="Availability list URL" />
                <x-text-input id="domains_list_url" name="domains_list_url" type="url" maxlength="500"
                              class="mt-1 block w-full" :value="old('domains_list_url', $domainsListUrl)" placeholder="https://njal.la/list/" required />
                <p class="mt-1 text-xs text-gray-500">The reseller or registrar endpoint queried for available domains.</p>
                <x-input-error :messages="$errors->get('domains_list_url')" class="mt-2" />
            </div>

            <div class="grid gap-5 sm:grid-cols-3">
                <div>
                    <x-input-label for="domains_markup" value="Price markup (×)" />
                    <x-text-input id="domains_markup" name="domains_markup" type="number" step="0.01" min="1" max="100"
                                  class="mt-1 block w-full" :value="old('domains_markup', $domainsMarkup)" required />
                    <p class="mt-1 text-xs text-gray-500">Multiplier applied to the reseller cost.</p>
                    <x-input-error :messages="$errors->get('domains_markup')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="domains_timeout" value="Request timeout (seconds)" />
                    <x-text-input id="domains_timeout" name="domains_timeout" type="number" min="1" max="120"
                                  class="mt-1 block w-full" :value="old('domains_timeout', $domainsTimeout)" required />
                    <x-input-error :messages="$errors->get('domains_timeout')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="domains_search_ttl" value="Search cache (seconds)" />
                    <x-text-input id="domains_search_ttl" name="domains_search_ttl" type="number" min="0" max="86400"
                                  class="mt-1 block w-full" :value="old('domains_search_ttl', $domainsSearchTtl)" required />
                    <x-input-error :messages="$errors->get('domains_search_ttl')" class="mt-2" />
                </div>
            </div>

            <div>
                <x-input-label for="domains_user_agent" value="Request user agent" />
                <x-text-input id="domains_user_agent" name="domains_user_agent" type="text" maxlength="255"
                              class="mt-1 block w-full" :value="old('domains_user_agent', $domainsUserAgent)" placeholder="Cachecool/1.0 (+https://cache.cool)" />
                <x-input-error :messages="$errors->get('domains_user_agent')" class="mt-2" />
            </div>
        </fieldset>

        <fieldset class="space-y-4 border-t border-gray-100 pt-5">
            <legend class="text-sm font-medium text-gray-900">DNS details shown to customers</legend>

            <div>
                <x-input-label for="site_server_ip" value="Server IP addresses" />
                <x-text-input id="site_server_ip" name="site_server_ip" type="text" maxlength="2000"
                              class="mt-1 block w-full" :value="old('site_server_ip', $siteServerIp)" placeholder="203.0.113.10, 2001:db8::10" />
                <p class="mt-1 text-xs text-gray-500">Comma-separated IPv4 or IPv6 addresses. Used for A/AAAA instructions and DNS verification. Leave blank to resolve the app host.</p>
                <x-input-error :messages="$errors->get('site_server_ip')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="domain_nameservers" value="Nameservers" />
                <textarea id="domain_nameservers" name="domain_nameservers" rows="4"
                          class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500"
                          placeholder="ns1.example.com&#10;ns2.example.com">{{ old('domain_nameservers', implode("\n", $domainNameservers)) }}</textarea>
                <p class="mt-1 text-xs text-gray-500">One hostname per line, or comma-separated. Shown to customers and used to verify domain delegation. Leave blank to use the configured default.</p>
                <x-input-error :messages="$errors->get('domain_nameservers')" class="mt-2" />
            </div>
        </fieldset>

        <fieldset class="space-y-4 border-t border-gray-100 pt-5">
            <legend class="text-sm font-medium text-gray-900">TLS probe</legend>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="tls_probe_host" value="Probe host" />
                    <x-text-input id="tls_probe_host" name="tls_probe_host" type="text" maxlength="255"
                                  class="mt-1 block w-full" :value="old('tls_probe_host', $tlsProbeHost)" placeholder="traefik" />
                    <p class="mt-1 text-xs text-gray-500">Host used to check the certificate. Leave blank to connect directly to the domain.</p>
                    <x-input-error :messages="$errors->get('tls_probe_host')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="tls_probe_port" value="Probe port" />
                    <x-text-input id="tls_probe_port" name="tls_probe_port" type="number" min="1" max="65535"
                                  class="mt-1 block w-full" :value="old('tls_probe_port', $tlsProbePort)" required />
                    <x-input-error :messages="$errors->get('tls_probe_port')" class="mt-2" />
                </div>
            </div>
        </fieldset>

        <div class="pt-1">
            <x-primary-button>Save domain settings</x-primary-button>
        </div>
    </form>
</div>
