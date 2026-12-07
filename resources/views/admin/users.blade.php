<x-app-layout>
    <x-slot name="title">Users</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Users</h2>
                <p class="mt-1 text-sm text-gray-500">Admins can manage every website; clients only see their own.</p>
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

            <form method="GET" class="flex flex-wrap items-center gap-2">
                <label for="user-search" class="sr-only">Search users</label>
                <input id="user-search" name="q" type="search" value="{{ $search }}" placeholder="Search name or email"
                       class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                <x-secondary-button type="submit">Search</x-secondary-button>
                @if ($search !== '')
                    <a href="{{ route('admin.users.index') }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Clear</a>
                @endif
            </form>

            @php
                $actionButton = 'inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2';
                $dangerButton = 'inline-flex min-h-[32px] items-center rounded-md border border-red-200 px-2.5 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2';
            @endphp

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">User</th>
                                <th scope="col" class="px-5 py-3 font-medium">Websites</th>
                                <th scope="col" class="px-5 py-3 font-medium">Plan</th>
                                <th scope="col" class="px-5 py-3 font-medium">Joined</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3 font-medium">Role</th>
                                <th scope="col" class="px-5 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($users as $user)
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900">{{ $user->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $user->email }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">{{ $user->sites_count }}</td>
                                    <td class="px-5 py-3">
                                        <p class="text-gray-900">{{ $user->subscription?->plan?->name ?? 'Free' }}</p>
                                        <p class="text-xs text-gray-500">
                                            {{ ucfirst($user->subscription?->status ?? 'active') }}
                                            @if ($user->subscription?->ends_at)
                                                &middot; {{ $user->subscription->ends_at->translatedFormat('M j, Y') }}
                                            @endif
                                        </p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-500">{{ $user->created_at->translatedFormat('M j, Y') }}</td>
                                    <td class="px-5 py-3">
                                        @if ($user->isSuspended())
                                            <span class="inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">Suspended</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">Active</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        <form method="POST" action="{{ route('admin.users.role', $user) }}" class="flex items-center gap-2">
                                            @csrf
                                            @method('PATCH')
                                            <label class="sr-only" for="role-{{ $user->id }}">Role for {{ $user->name }}</label>
                                            <select id="role-{{ $user->id }}" name="role" class="rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                <option value="client" @selected($user->role === 'client')>Client</option>
                                                <option value="admin" @selected($user->role === 'admin')>Admin</option>
                                            </select>
                                            <button type="submit" class="{{ $actionButton }}">
                                                Save
                                            </button>
                                        </form>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            @if ($user->isSuspended())
                                                <form method="POST" action="{{ route('admin.users.reactivate', $user) }}">
                                                    @csrf
                                                    <button type="submit" class="{{ $actionButton }}">Reactivate</button>
                                                </form>
                                            @elseif (! $user->is(auth()->user()))
                                                <form method="POST" action="{{ route('admin.users.suspend', $user) }}"
                                                      data-confirm="Suspend {{ $user->name }}? They will be signed out and their websites will show as unavailable.">
                                                    @csrf
                                                    <button type="submit" class="{{ $actionButton }}">Suspend</button>
                                                </form>
                                            @endif

                                            <form method="POST" action="{{ route('admin.users.password-reset', $user) }}">
                                                @csrf
                                                <button type="submit" class="{{ $actionButton }}">Send reset link</button>
                                            </form>

                                            @unless ($user->hasVerifiedEmail())
                                                <form method="POST" action="{{ route('admin.users.verify-email', $user) }}">
                                                    @csrf
                                                    <button type="submit" class="{{ $actionButton }}">Resend verification</button>
                                                </form>
                                            @endunless

                                            @unless ($user->is(auth()->user()))
                                                <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                                      data-confirm="Delete {{ $user->name }}? Their websites, pages, tickets and domain orders are permanently removed. Invoices are kept.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="{{ $dangerButton }}">Delete</button>
                                                </form>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $users->links() }}
        </div>
    </div>
</x-app-layout>
