<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">New form submission</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $site->name }} &middot; {{ $submission->created_at->format('M j, Y H:i') }} &middot; {{ $submission->page_path }}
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
        Sent from {{ $site->primaryUrl() }}
    </p>
</body>
</html>
