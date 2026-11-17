<div class="flex flex-wrap items-center gap-1 text-sm">
    <a href="{{ route('admin.dashboard') }}"
       class="rounded-md px-3 py-1.5 {{ request()->routeIs('admin.dashboard') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">Overview</a>
    <a href="{{ route('admin.sites.index') }}"
       class="rounded-md px-3 py-1.5 {{ request()->routeIs('admin.sites.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">All sites</a>
    <a href="{{ route('admin.users.index') }}"
       class="rounded-md px-3 py-1.5 {{ request()->routeIs('admin.users.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">Users</a>
    <a href="{{ route('admin.plans.index') }}"
       class="rounded-md px-3 py-1.5 {{ request()->routeIs('admin.plans.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">Plans</a>
    <a href="{{ route('admin.billing.index') }}"
       class="rounded-md px-3 py-1.5 {{ request()->routeIs('admin.billing.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">Billing</a>
    <a href="{{ route('admin.templates.index') }}"
       class="rounded-md px-3 py-1.5 {{ request()->routeIs('admin.templates.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">Templates</a>
    <a href="{{ route('admin.settings.edit') }}"
       class="rounded-md px-3 py-1.5 {{ request()->routeIs('admin.settings.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">Settings</a>
    <a href="{{ route('sites.index') }}"
       class="rounded-md px-3 py-1.5 text-gray-600 hover:bg-gray-100">My websites</a>
</div>
