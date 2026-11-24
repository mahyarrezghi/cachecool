<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">New account</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $user->name }} ({{ $user->email }}) just registered.
    </p>

    <p style="margin: 0 0 16px;">
        Role: {{ ucfirst($user->role) }}<br>
        Registered: {{ $user->created_at->format('M j, Y H:i') }}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('admin.users.index') }}">Open users in the admin area</a>
    </p>
</body>
</html>
