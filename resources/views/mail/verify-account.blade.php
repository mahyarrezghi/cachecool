@php($tokens = ['user_name' => $user->name ?? 'there'])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('verify-account', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {!! \App\Support\EmailTemplates::html('verify-account', 'body', $tokens) !!}
    </p>

    <p style="margin: 24px 0;">
        <a href="{{ $url }}" style="display:inline-block;border-radius:6px;background:#111827;color:#ffffff;padding:10px 16px;text-decoration:none;font-weight:bold;">
            {{ \App\Support\EmailTemplates::text('verify-account', 'button', $tokens) }}
        </a>
    </p>

    <p style="color:#6b7280;font-size:13px;">
        {!! \App\Support\EmailTemplates::html('verify-account', 'footer', $tokens) !!}
    </p>
</body>
</html>
