<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Verify your contact email</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        Confirm that this address should receive contact form messages from the
        <strong>{{ $site->name }}</strong> website.
    </p>

    <p style="margin: 24px 0;">
        <a href="{{ $verificationUrl }}" style="display:inline-block;border-radius:6px;background:#111827;color:#ffffff;padding:10px 16px;text-decoration:none;font-weight:bold;">
            Verify email address
        </a>
    </p>

    <p style="color:#6b7280;font-size:13px;">
        This link expires in 7 days. If you did not request this, you can ignore this message.
    </p>
</body>
</html>
