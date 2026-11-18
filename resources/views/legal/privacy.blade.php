<x-legal-layout :draft="$isDraft">
    <header class="space-y-2 border-b border-gray-100 pb-4">
        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Effective {{ $effectiveDate }}</p>
        <h1 class="text-2xl font-semibold tracking-tight text-gray-900">Privacy Policy</h1>
        <p>This policy explains how {{ $company }} handles personal data for {{ $appName }}.</p>
    </header>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">1. Who is responsible</h2>
        <p>{{ $company }} is the controller for account, billing, support, and platform usage data. For personal data submitted through a customer website’s forms, the website owner is normally the controller and we act as a processor.</p>
        <p>Contact: <a href="mailto:{{ $contactEmail }}" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-500">{{ $contactEmail }}</a>.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">2. Data we collect</h2>
        <ul class="list-disc space-y-1 pl-5">
            <li>Account data: name, email address, password hash, roles, verification and terms acceptance timestamps.</li>
            <li>Billing data: plan, subscription status, invoices, payment references, tax amounts, and billing history.</li>
            <li>Website data: site names, page content, uploaded images, custom domains, and contact email settings.</li>
            <li>Form submissions: the fields a visitor submits, page path, IP address, user agent, and timestamps.</li>
            <li>Support data: ticket messages, replies, attachments, and status history.</li>
            <li>Technical data: IP address, user agent, session data, security logs, and audit events.</li>
        </ul>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">3. Why we use it</h2>
        <p>We use personal data to provide and secure the service, manage accounts and domains, process payments, send transactional email, provide support, prevent abuse, comply with legal obligations, and improve the service.</p>
        <p>Depending on your location, we rely on contract performance, legitimate interests, consent, and legal obligation as applicable legal bases.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">4. Cookies and sessions</h2>
        <p>We use essential cookies for login sessions, CSRF protection, and remembering your session. We do not use advertising cookies. See the <a href="{{ route('legal.cookies') }}" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-500">Cookie Policy</a> for details.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">5. Sharing</h2>
        <p>We share data with service providers that help us host the app, send email, process payments, provide DNS and TLS, and store backups. They process data on our instructions and under appropriate safeguards.</p>
        <p>We may disclose data if required by law, to protect rights and safety, or as part of a merger or sale of the business.</p>
        <p>We do not sell personal data.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">6. Retention</h2>
        <p>We keep account and website data while your account is active. Form submissions and support records are kept for the retention periods configured by the platform operator. Invoices and payment records are kept for as long as required for tax and accounting law.</p>
        <p>When you delete your account, we delete or anonymise account-linked data, except records we must keep for legal, tax, security, or dispute purposes.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">7. Your rights</h2>
        <p>Depending on your location, you may request access, correction, deletion, restriction, portability, or objection to processing. You can download your account data from the profile page.</p>
        <p>Send requests to <a href="mailto:{{ $contactEmail }}" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-500">{{ $contactEmail }}</a>. You may also complain to your local data protection authority.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">8. Security</h2>
        <p>We use access controls, password hashing, encrypted secrets, HTTPS, audit logs, and backups. No service can guarantee absolute security.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">9. International transfers</h2>
        <p>Our providers may process data in other countries. Where required, we use appropriate safeguards such as standard contractual clauses.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">10. Children</h2>
        <p>The service is not intended for children under the age required to consent to online services in their jurisdiction.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900">11. Changes</h2>
        <p>We may update this policy. Material changes will be communicated in the app or by email.</p>
    </section>
</x-legal-layout>
