<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Your custom domain is live</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $site->name }}
    </p>

    <p style="margin: 0 0 24px;">
        {{ $site->custom_domain }} is now serving your website with a valid TLS certificate.
        Visitors can reach you at <a href="https://{{ $site->custom_domain }}">https://{{ $site->custom_domain }}</a>.
    </p>

    <p style="margin-top: 24px;">
        <a href="https://{{ $site->custom_domain }}">Visit your website</a>
    </p>
</body>
</html>
