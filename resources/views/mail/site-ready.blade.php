<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Your website is ready</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $site->name }}
    </p>

    <p style="margin: 0 0 24px;">
        Your website is live at <a href="{{ $site->primaryUrl() }}">{{ $site->primaryUrl() }}</a>.
        You can keep editing its pages from your dashboard at any time.
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ $site->primaryUrl() }}">Visit your website</a>
    </p>
</body>
</html>
