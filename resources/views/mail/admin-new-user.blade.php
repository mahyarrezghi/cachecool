@php($tokens = [
    'user_name' => $user->name,
    'user_email' => $user->email,
    'role' => ucfirst($user->role),
    'registered' => $user->created_at->translatedFormat('M j, Y H:i'),
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('admin-new-user', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {!! \App\Support\EmailTemplates::html('admin-new-user', 'body', $tokens) !!}
    </p>

    <p style="margin: 0 0 16px;">
        Role: {{ $tokens['role'] }}<br>
        Registered: {{ $tokens['registered'] }}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('admin.users.index') }}">{{ \App\Support\EmailTemplates::text('admin-new-user', 'button', $tokens) }}</a>
    </p>
</body>
</html>
