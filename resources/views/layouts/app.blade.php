@php
    $site = \App\Models\SiteSettings::read();
    $siteName = $site['name'];
    $plain = fn ($section) => html_entity_decode(trim($__env->yieldContent($section)), ENT_QUOTES);
    $meta ??= [];
    $pageTitle = $meta['title'] ?? $plain('title');
    $description = ($meta['description'] ?? $plain('description')) ?: \App\View\Tags::inSite($site['description'] ?: $site['tagline'], $pageTitle);
    $isEditorShell = request()->routeIs('admin.*');
    $navigation = $isEditorShell ? [] : \App\Models\SiteMenu::visible();
    $shell = $isEditorShell
        ? ['before' => [], 'after' => []]
        : \App\Layouts\Layout::shell($templateId ?? (isset($viewing) ? $post->template_id : null));
@endphp
<!DOCTYPE html>
<html data-accent="{{ $site['palette'] === 'custom' ? 'forest' : $site['palette'] }}" lang="{{ str_replace('_', '-', $isEditorShell ? app()->getLocale() : \App\Models\Site::current()->language) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <title>{{ \App\View\PageMeta::fullTitle($pageTitle, $meta['site_name'] ?? true) }}</title>
    @hasSection('private')
        <meta name="robots" content="noindex">
    @else
        @if ($meta['hidden'] ?? false)
            <meta name="robots" content="noindex">
        @endif
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ url()->current() }}">
        <meta property="og:site_name" content="{{ $siteName }}">
        <meta property="og:type" content="@yield('og_type', 'website')">
        <meta property="og:title" content="{{ $pageTitle === '' ? $siteName : $pageTitle }}">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:url" content="{{ url()->current() }}">
        @php($share = $meta['image'] ?? null)
        @if ($share)
            @php($width = \App\View\TripCover::width($share))
            <meta property="og:image" content="{{ route('media', [$share['key'], $width]) }}">
            <meta property="og:image:width" content="{{ $width }}">
            <meta property="og:image:height" content="{{ max(1, round($share['height'] * $width / $share['width'])) }}">
            <meta property="og:image:alt" content="{{ $share['alt'] }}">
        @elseif ($site['preview_key'])
            <meta property="og:image" content="{{ route('media', [$site['preview_key'], $site['preview_width']]) }}">
        @endif
        <meta name="twitter:card" content="{{ $share || $site['preview_key'] ? 'summary_large_image' : 'summary' }}">
        @foreach (\App\View\PageMeta::tags($meta['tags'] ?? []) as $tag)
            <meta {{ \App\Rules\MetaTags::attribute($tag['name']) }}="{{ $tag['name'] }}" content="{{ $tag['content'] }}">
        @endforeach
    @endif
    @include('partials.theme')
    @vite(['resources/css/app.css'])
    @include('partials.accents')
    @if (request()->routeIs('admin.*'))
        @can('edit-site')
            <meta name="draft-owner" content="{{ auth()->user()->draftOwner() }}">
            @vite('resources/js/offline/admin.ts')
        @endcan
    @endif
    @stack('scripts')
</head>
<body class="flex min-h-screen flex-col">
    <a href="#content" class="skip-link">Skip to content</a>

    @if ($isEditorShell)
        <header class="border-b border-ui-bar-line bg-ui-bar">
            <div class="flex flex-wrap items-center gap-x-3 px-4 py-1 sm:gap-x-4 text-sm">
                @include('layouts.parts.nodes', ['nodes' => [['kind' => 'brand']]])
                <span class="mr-auto text-muted-foreground wrap-anywhere max-sm:hidden">{{ \App\Models\Site::current()->primary_host }}</span>
                @can('edit-site')
                    <a href="{{ route('home') }}" class="link ml-auto inline-flex min-h-11 items-center">View site</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="link min-h-11">Sign out</button></form>
                @endcan
                @include('layouts.parts.nodes', ['nodes' => [['kind' => 'theme']]])
            </div>
        </header>
    @elseif ($shell['before'])
        <header class="border-b border-border">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-1 px-4 py-3 sm:px-6">
                @include('layouts.parts.nodes', ['nodes'=>$shell['before']])
            </div>
        </header>
    @endif

    @if ($isEditorShell && auth()->user()?->can('edit-site'))
        @include('admin.navigation')
    @else
        <main id="content" tabindex="-1" class="mx-auto w-full max-w-5xl flex-1 px-4 py-10 outline-none sm:px-6">
            @yield('content')
        </main>
    @endif

    @unless ($isEditorShell)
        <footer class="border-t border-border">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-6 text-sm text-muted-foreground sm:px-6">
                @include('layouts.parts.nodes', ['nodes'=>$shell['after']])
                <a href="/offline.html">Offline library</a>
                @can('edit-site')
                    <a href="{{ route('admin.posts.index') }}">Edit posts</a>
                @endcan
            </div>
        </footer>
    @endunless
    @include('layouts.parts.reader-choice')

    <script @cspNonce>
        document.addEventListener('click', function (event) {
            if (!event.target.closest('[data-theme-toggle]')) return;
            var dark = !document.documentElement.classList.contains('dark');
            try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) { /* Lasts for this page only. */ }
            document.documentElement.classList.toggle('dark', dark);
        });
    </script>
</body>
</html>
