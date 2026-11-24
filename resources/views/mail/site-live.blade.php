@php($tokens = [
    'site_name' => $site->name,
    'domain' => $site->custom_domain,
    'site_url' => 'https://'.$site->custom_domain,
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('site-live', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $site->name }}
    </p>

    <p style="margin: 0 0 24px;">
        {!! \App\Support\EmailTemplates::html('site-live', 'body', $tokens) !!}
    </p>

    <p style="margin-top: 24px;">
        <a href="https://{{ $site->custom_domain }}">{{ \App\Support\EmailTemplates::text('site-live', 'button', $tokens) }}</a>
    </p>
</body>
</html>
