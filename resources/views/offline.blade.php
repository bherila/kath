<!doctype html>
<html lang="en" data-accent="forest">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'; img-src 'self' blob:; style-src 'self' {{ $editor ? "'unsafe-inline'" : '' }}">
    <title>{{ $editor ? 'Offline editor' : 'Offline library' }}</title>
    @unless ($editor)
        <link rel="manifest" href="/reading.webmanifest">
        <link rel="apple-touch-icon" href="/reading.svg">
    @endunless
    @vite(['resources/css/app.css', $editor ? 'resources/js/editor/main.tsx' : 'resources/js/offline/reader.ts'])
</head>
<body>
    <main id="{{ $editor ? 'offline-editor' : 'library' }}" class="mx-auto max-w-3xl px-5 py-10">
        <h1 class="page-title">{{ $editor ? 'Offline editor' : 'Offline library' }}</h1>
        <p class="my-4" role="status">Opening local copies…</p>
        <a class="link" href="{{ $editor ? '/admin/posts' : '/' }}">Back to site</a>
    </main>
</body>
</html>
