<x-app-layout>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Custom domains</h2>
                <p class="mt-1 text-sm text-gray-500">Verify DNS, add aliases in cPanel and activate TLS.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Domain</th>
                                <th scope="col" class="px-5 py-3 font-medium">Owner</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3 font-medium">Last check</th>
                                <th scope="col" class="px-5 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($sites as $site)
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900">{{ $site->custom_domain }}</p>
                                        <p class="mt-0.5 text-xs text-gray-500">{{ $site->name }} &middot; {{ $site->domain_verification_mode ? strtoupper($site->domain_verification_mode) : 'No mode' }}</p>
                                        @if ($site->domain_error)
                                            <p class="mt-1 max-w-md text-xs text-red-600">{{ $site->domain_error }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        <p class="text-gray-900">{{ $site->user?->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $site->user?->email }}</p>
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium
                                            {{ $site->domain_status === 'active' ? 'bg-green-50 text-green-700' : ($site->domain_status === 'pending_dns' ? 'bg-amber-50 text-amber-700' : 'bg-brand-50 text-brand-700') }}">
                                            {{ str_replace('_', ' ', ucfirst($site->domain_status)) }}
                                        </span>
                                        <p class="mt-1 text-xs text-gray-500">
                                            {{ $site->domain_verified_at ? 'DNS verified' : 'DNS pending' }}
                                            @if ($site->tls_provisioned_at)
                                                &middot; TLS {{ $site->tls_provisioned_at->diffForHumans() }}
                                            @endif
                                        </p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-500">{{ $site->domain_checked_at?->diffForHumans() ?? '—' }}</td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <form method="POST" action="{{ route('admin.domains.retry', $site) }}">
                                                @csrf
                                                <x-secondary-button type="submit">Retry DNS</x-secondary-button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.domains.alias', $site) }}">
                                                @csrf
                                                <x-secondary-button type="submit">Alias created</x-secondary-button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.domains.activate', $site) }}">
                                                @csrf
                                                <x-secondary-button type="submit">Activate</x-secondary-button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.domains.remove', $site) }}" onsubmit="return confirm('Remove this custom domain?');">
                                                @csrf
                                                <x-danger-button type="submit">Remove</x-danger-button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-10 text-center text-gray-500">No custom domains configured.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $sites->links() }}
        </div>
    </div>
</x-app-layout>
