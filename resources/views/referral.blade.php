<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Download RealBingo</title>
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; background: #0f172a; color: #f8fafc; }
        main { max-width: 360px; margin: 0 auto; padding: 48px 24px; text-align: center; }
        .code { font-size: 28px; font-weight: 700; letter-spacing: 3px; border: 2px dashed #94a3b8; border-radius: 12px; padding: 14px; }
        a { display: block; margin-top: 24px; padding: 16px; border-radius: 12px; background: #22c55e; color: #052e16; font-weight: 700; text-decoration: none; }
        p { color: #cbd5e1; line-height: 1.5; }
    </style>
</head>
<body>
<main>
    <h1>Download RealBingo</h1>
    <p>Your referral code</p>
    <div class="code" id="code">{{ $code }}</div>
    <a id="download" href="{{ route('download.apk', ['ref' => $code]) }}">Download app</a>
    <p id="status">Tapping Download also copies your code. Keep it copied until you sign up.</p>
    <p>If the signup screen does not fill it in, type the code shown above.</p>
</main>
<script>
    // Copy inside the tap: browsers only allow clipboard writes from a user action.
    document.getElementById('download').addEventListener('click', function () {
        var code = document.getElementById('code').textContent.trim();

        // Older method first, because it also works where navigator.clipboard is missing.
        var box = document.createElement('textarea');
        box.value = code;
        document.body.appendChild(box);
        box.select();
        var copied = document.execCommand('copy');
        box.remove();

        if (!copied && navigator.clipboard) {
            navigator.clipboard.writeText(code);
        }
    });
</script>
</body>
</html>
