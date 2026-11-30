@php($tokens = [
    'site_name' => $site->name,
    'site_slug' => $site->slug,
    'owner_name' => $site->user?->name ?? 'Unknown',
    'owner_email' => $site->user?->email ?? '—',
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('admin-new-site', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $site->name }} &middot; {{ $site->slug }}
    </p>

    <p style="margin: 0 0 16px;">
        Owner: {{ $site->user?->name ?? 'Unknown' }} ({{ $site->user?->email ?? '—' }})<br>
        Template: {{ $site->template_slug }}<br>
        Created: {{ $site->created_at->translatedFormat('M j, Y H:i') }}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('admin.sites.index') }}">{{ \App\Support\EmailTemplates::text('admin-new-site', 'button', $tokens) }}</a>
    </p>
</body>
</html>
