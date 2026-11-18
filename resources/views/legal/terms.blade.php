<x-legal-layout :draft="$isDraft">
    <header class="space-y-2 border-b border-gray-100 pb-4">
        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Effective {{ $effectiveDate }}</p>
        <h1 class="text-2xl font-semibold tracking-tight text-gray-900">Terms of Service</h1>
        <p>These terms govern your use of {{ $appName }}, operated by {{ $company }}.</p>
    </header>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">1. Agreement</h2>
        <p>By creating an account, starting a plan, or using the service, you agree to these terms. If you use the service for an organisation, you confirm that you may bind that organisation to these terms.</p>
        <p>If you do not agree, do not use the service.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">2. Accounts</h2>
        <p>You must provide accurate account information, keep your password secure, and tell us promptly about unauthorised access. You are responsible for activity under your account.</p>
        <p>We may suspend accounts that are compromised, abandoned, or used in breach of these terms.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">3. Plans, quotas, and payments</h2>
        <p>Paid plans are billed monthly or yearly in advance. Plan limits, storage quotas, website limits, and ticket limits are shown in the app and may be changed with notice.</p>
        <p>Taxes are added on top of advertised prices where applicable. Invoices are due as shown. Failure to pay may lead to suspension or downgrade after any stated grace period.</p>
        <p>Unless required by law, payments are non-refundable. You may cancel at any time; access continues until the end of the paid period.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">4. Your content</h2>
        <p>You keep ownership of the content you upload or create. You grant us permission to host, process, transmit, and display that content only to operate and support the service.</p>
        <p>You are responsible for ensuring your content and forms comply with applicable law, including privacy and marketing rules. Do not upload content you do not have the right to use.</p>
        <p>We may remove content that violates these terms or applicable law.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">5. Acceptable use</h2>
        <p>Do not use the service to send spam, distribute malware, infringe rights, impersonate others, publish unlawful content, probe or disrupt the service, or evade quotas and security controls.</p>
        <p>We may investigate suspected abuse and cooperate with authorities where required.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">6. Domains and certificates</h2>
        <p>You must control any custom domain you connect. Domain verification, DNS changes, aliases, and TLS certificates may be provided by third parties and may take time to become active.</p>
        <p>We do not guarantee that a domain will be accepted by every registrar, DNS provider, or network.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">7. Availability and changes</h2>
        <p>The service is provided on an “as available” basis. We may perform maintenance, change features, or impose reasonable limits to protect the service.</p>
        <p>We may suspend or terminate access for material breach, non-payment, legal requirements, or risk to the service or other customers.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">8. Disclaimers and liability</h2>
        <p>To the maximum extent permitted by law, the service is provided without implied warranties, and we are not liable for indirect, incidental, special, or consequential loss.</p>
        <p>Nothing in these terms excludes liability that cannot lawfully be excluded under the laws of {{ $jurisdiction }}.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">9. Changes to these terms</h2>
        <p>We may update these terms. If a change is material, we will ask you to accept the updated version before continuing to use the service.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">10. Contact</h2>
        <p>Questions about these terms: <a href="mailto:{{ $contactEmail }}" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-500">{{ $contactEmail }}</a>.</p>
        <p>These terms are governed by the laws of {{ $jurisdiction }}.</p>
    </section>
</x-legal-layout>
