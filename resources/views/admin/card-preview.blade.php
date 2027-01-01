<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>Card preview</title>
    @vite('resources/css/app.css')
    <script @cspNonce>document.documentElement.classList.toggle('dark', window.parent.document.documentElement.classList.contains('dark'));</script>
</head>
<body class="p-3">
    @php($html = $view->html($settings, words: $settings['words'] ?? ''))
    @if ($html === '')<p class="text-muted-foreground">Nothing to show yet. Hidden from readers.</p>@endif
    <div inert>{!! $html !!}</div>
    @stack('scripts')
</body>
</html>
