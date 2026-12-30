@php
    $site = \App\Models\SiteSettings::read();
    $siteName = $site['name'];
    $pageTitle = trim($__env->yieldContent('title'));
    $description = trim($__env->yieldContent('description')) ?: ($site['description'] ?: $site['tagline']);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <title>{{ $pageTitle === '' ? $siteName : html_entity_decode($pageTitle, ENT_QUOTES).' · '.$siteName }}</title>
    @hasSection('private')
        <meta name="robots" content="noindex">
    @else
        <meta name="description" content="{{ html_entity_decode($description, ENT_QUOTES) }}">
        <link rel="canonical" href="{{ url()->current() }}">
        <meta property="og:site_name" content="{{ $siteName }}">
        <meta property="og:type" content="@yield('og_type', 'website')">
        <meta property="og:title" content="{{ $pageTitle === '' ? $siteName : html_entity_decode($pageTitle, ENT_QUOTES) }}">
        <meta property="og:description" content="{{ html_entity_decode($description, ENT_QUOTES) }}">
        <meta property="og:url" content="{{ url()->current() }}">
        @php($share = ($viewing ?? null) === 'published' ? $post->cover : null)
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
    @endif
    {{-- Runs before the page is drawn, so a dark-mode visitor never sees a white flash. --}}
    <script @cspNonce>
        (function () {
            var media = window.matchMedia('(prefers-color-scheme: dark)');
            window.siteTheme = {
                read: function () { try { return localStorage.getItem('theme') || 'system'; } catch (e) { return 'system'; } },
                apply: function () {
                    var theme = window.siteTheme.read();
                    document.documentElement.classList.toggle('dark', theme === 'dark' || (theme === 'system' && media.matches));
                },
            };
            window.siteTheme.apply();
            media.addEventListener('change', window.siteTheme.apply);
        })();
    </script>
    @vite(['resources/css/app.css'])
    @include('partials.accents')
    @stack('scripts')
</head>
<body class="flex min-h-screen flex-col">
    <a href="#content" class="skip-link">Skip to content</a>

    @php($navigation = \App\Models\SiteMenu::visible())
    <header class="border-b border-border">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-1 px-4 py-3 sm:px-6">
            <a href="{{ route('home') }}" class="py-1 text-lg font-semibold tracking-tight text-foreground">{{ $siteName }}</a>
            <button type="button" id="theme-toggle" class="icon-button sm:order-last" aria-label="Switch between light and dark" title="Switch between light and dark">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/></svg>
            </button>
            <nav aria-label="Main" class="-mx-2 flex w-full flex-wrap text-sm sm:w-auto">
                @foreach ($navigation['header'] as $entry)
                    <a href="{{ $entry['url'] }}" class="nav-link" @if ($entry['url'] === request()->getPathInfo()) aria-current="page" @endif>{{ $entry['label'] }}</a>
                @endforeach
            </nav>
        </div>
    </header>

    @if (request()->routeIs('admin.*'))
        @can('edit-site')
            @include('admin.navigation')
        @endcan
    @endif

    <main id="content" tabindex="-1" class="mx-auto w-full max-w-5xl flex-1 px-4 py-10 outline-none sm:px-6">
        @yield('content')
    </main>

    <footer class="border-t border-border">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-6 text-sm text-muted-foreground sm:px-6">
            <span>© {{ date('Y') }} {{ $siteName }}</span>
            <nav aria-label="Footer" class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach ($navigation['footer'] as $entry)
                    <a href="{{ url($entry['url']) }}">{{ $entry['label'] }}</a>
                @endforeach
                @can('edit-site')
                    <a href="{{ route('admin.posts.index') }}">Edit posts</a>
                @endcan
            </nav>
            @unless (request()->routeIs('admin.*'))
                @if ($site['social'])
                    <nav aria-label="Social links" class="flex flex-wrap gap-x-5 gap-y-2">
                        @foreach ($site['social'] as $profile)
                            <a href="{{ $profile['url'] }}" rel="me noreferrer">{{ $profile['label'] }}</a>
                        @endforeach
                    </nav>
                @endif
                @include('partials.reader-privacy')
            @endunless
        </div>
    </footer>

    <script @cspNonce>
        document.getElementById('theme-toggle').addEventListener('click', function () {
            var dark = !document.documentElement.classList.contains('dark');
            try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) { /* Lasts for this page only. */ }
            document.documentElement.classList.toggle('dark', dark);
        });
    </script>
</body>
</html>
