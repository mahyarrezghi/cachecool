<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $site->name }} — temporarily unavailable</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: ui-sans-serif, system-ui, sans-serif; background: #f9fafb; color: #111827; }
        .card { max-width: 28rem; padding: 2.5rem; text-align: center; background: #fff; border: 1px solid #e5e7eb; border-radius: .75rem; box-shadow: 0 1px 2px rgba(0,0,0,.05); }
        h1 { margin: 0 0 .75rem; font-size: 1.25rem; }
        p { margin: 0; color: #6b7280; line-height: 1.6; font-size: .95rem; }
    </style>
</head>
<body>
    <div class="card">
        <h1>{{ $site->name }}</h1>
        <p>This website is temporarily unavailable. Please check back later.</p>
    </div>
</body>
</html>
