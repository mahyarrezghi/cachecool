@php($tokens = [
    'site_name' => $site->name,
    'site_url' => $site->primaryUrl(),
    'date' => $submission->created_at->translatedFormat('M j, Y H:i'),
    'page_path' => $submission->page_path,
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('contact-form', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $site->name }} &middot; {{ $tokens['date'] }} &middot; {{ $tokens['page_path'] }}
    </p>

    <table cellpadding="8" cellspacing="0" style="border-collapse: collapse; min-width: 320px;">
        @foreach ($submission->data as $field => $value)
            <tr>
                <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold; vertical-align: top;">{{ \Illuminate\Support\Str::headline($field) }}</td>
                <td style="border-bottom: 1px solid #e5e7eb;">{{ $value }}</td>
            </tr>
        @endforeach
    </table>

    <p style="margin-top: 24px; color: #6b7280; font-size: 13px;">
        {{ \App\Support\EmailTemplates::text('contact-form', 'footer', $tokens) }}
    </p>
</body>
</html>
