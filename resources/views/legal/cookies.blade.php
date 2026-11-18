<x-legal-layout :draft="$isDraft">
    <header class="space-y-2 border-b border-gray-100 pb-4">
        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Effective {{ $effectiveDate }}</p>
        <h1 class="text-2xl font-semibold tracking-tight text-gray-900">Cookie Policy</h1>
        <p>This policy explains the cookies and similar storage used by {{ $appName }}.</p>
    </header>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">Essential cookies</h2>
        <p>These are required for the service to work. They cannot be switched off through the app.</p>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-xs">
                <thead>
                    <tr class="border-b border-gray-200 text-gray-500">
                        <th class="py-2 pr-4 font-medium">Name</th>
                        <th class="py-2 pr-4 font-medium">Purpose</th>
                        <th class="py-2 font-medium">Lifetime</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr>
                        <td class="py-2 pr-4 font-mono">laravel_session</td>
                        <td class="py-2 pr-4">Stores your signed-in session and security state.</td>
                        <td class="py-2">Until the session expires or you sign out.</td>
                    </tr>
                    <tr>
                        <td class="py-2 pr-4 font-mono">XSRF-TOKEN</td>
                        <td class="py-2 pr-4">Protects forms against cross-site request forgery.</td>
                        <td class="py-2">Until the session expires.</td>
                    </tr>
                    <tr>
                        <td class="py-2 pr-4 font-mono">remember_web_*</td>
                        <td class="py-2 pr-4">Keeps you signed in when you choose “Remember me”.</td>
                        <td class="py-2">Up to five years, or until you sign out.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">No advertising cookies</h2>
        <p>We do not use advertising or cross-site tracking cookies. If this changes, we will update this policy and request consent where required.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">Managing cookies</h2>
        <p>You can clear or block cookies in your browser. Blocking essential cookies may prevent you from signing in or using forms.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">Contact</h2>
        <p>Questions: <a href="mailto:{{ $contactEmail }}" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-500">{{ $contactEmail }}</a>.</p>
    </section>
</x-legal-layout>
