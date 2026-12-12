<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $mailSubject }}</title>
</head>
<body style="margin:0;padding:24px;background:#f5f5ef;color:#102b25;font-family:Arial,sans-serif;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e4e7dd;border-radius:14px;padding:28px;">
        <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#047857;">
            {{ config('app.name') }}
        </p>
        <h1 style="margin:0 0 16px;font-size:22px;line-height:1.25;color:#102b25;">{{ $headline }}</h1>
        @foreach ($lines as $line)
            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#45554e;">{{ $line }}</p>
        @endforeach
        @if ($actionLabel && $actionUrl)
            <p style="margin:22px 0 6px;">
                <a href="{{ $actionUrl }}" style="display:inline-block;padding:11px 18px;border-radius:999px;background:#173b32;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;">
                    {{ $actionLabel }}
                </a>
            </p>
        @endif
    </div>
</body>
</html>
