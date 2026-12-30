@foreach ($nodes as $node)
    @switch($node['kind'])
        @case('brand')
            <a href="{{ route('home') }}" class="py-1 text-lg font-semibold tracking-tight text-foreground">{{ $site['name'] }}</a>
            @break
        @case('theme')
            <button type="button" data-theme-toggle class="icon-button min-h-11 min-w-11" aria-label="Switch between light and dark" title="Switch between light and dark">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/></svg>
            </button>
            @break
        @case('header')
            <nav aria-label="Main" class="-mx-2 flex w-full flex-wrap text-sm sm:w-auto">
                @foreach ($navigation['header'] as $entry)
                    <a href="{{ $entry['url'] }}" class="nav-link" @if ($entry['url'] === request()->getPathInfo()) aria-current="page" @endif>{{ $entry['label'] }}</a>
                @endforeach
            </nav>
            @break
        @case('footer')
            <nav aria-label="Footer" class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach ($navigation['footer'] as $entry)
                    <a href="{{ url($entry['url']) }}">{{ $entry['label'] }}</a>
                @endforeach
            </nav>
            @break
        @case('copyright')
            <span>© {{ date('Y') }} {{ $site['name'] }}</span>
            @break
        @case('social')
            @if ($site['social'])
                <nav aria-label="Social links" class="flex flex-wrap gap-x-5 gap-y-2">
                    @foreach ($site['social'] as $profile)
                        <a href="{{ $profile['url'] }}" rel="me noreferrer">{{ $profile['label'] }}</a>
                    @endforeach
                </nav>
            @endif
            @break
        @case('heading')
            <h2 class="basis-full text-xl font-semibold text-ui-heading">{{ \App\View\Tags::inSite($node['text'], $pageTitle ?? 'Page title') }}</h2>
            @break
        @case('text')
            <p class="basis-full whitespace-pre-line wrap-anywhere">{{ \App\View\Tags::inSite($node['text'], $pageTitle ?? 'Page title') }}</p>
            @break
        @case('privacy')
            @include('layouts.parts.privacy')
            @break
        @case('rule')
            <hr class="basis-full border-border">
            @break
        @case('content')
            <div class="basis-full rounded border border-dashed border-field bg-muted py-6 text-center text-muted-foreground">Page content</div>
            @break
    @endswitch
@endforeach
