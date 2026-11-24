@php($tokens = [
    'site_name' => $site->name,
    'site_url' => $site->primaryUrl(),
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('site-ready', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $site->name }}
    </p>

    <p style="margin: 0 0 24px;">
        {!! \App\Support\EmailTemplates::html('site-ready', 'body', $tokens) !!}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ $tokens['site_url'] }}">{{ \App\Support\EmailTemplates::text('site-ready', 'button', $tokens) }}</a>
    </p>
</body>
</html>
