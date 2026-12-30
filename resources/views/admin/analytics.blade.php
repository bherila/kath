@extends('layouts.app')

@section('title', $post ? 'Analytics · '.$post->title : 'Analytics')
@section('private', 'true')

@section('content')
    @if ($post)
        <div class="mb-4 flex flex-wrap gap-5 text-sm">
            <a class="link" href="{{ route('admin.analytics.index', ['days' => $days]) }}">All analytics</a>
            <a class="link" href="{{ route('admin.posts.edit', $post) }}">Edit {{ $post->isPage() ? 'page' : 'post' }}</a>
        </div>
        <p class="text-sm font-medium text-primary">{{ $post->isPage() ? 'Page' : 'Post' }} analytics</p>
    @endif
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0 flex-1 basis-72">
            <h1 class="page-title wrap-anywhere">{{ $post?->title ?? 'Analytics' }}</h1>
            @if ($post)
                <p class="field-hint mt-1 wrap-anywhere">{{ $post->publicPath() }} @unless($post->isPublished()) · Unpublished @endunless</p>
            @endif
            <p class="field-hint mt-2">{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC · Today is in progress</p>
        </div>
        <nav aria-label="Reporting period" class="inline-flex rounded-lg border border-border bg-card p-1 text-sm font-medium">
            @foreach ($windows as $window)
                <a class="inline-flex min-h-10 items-center rounded px-3 hover:underline aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground"
                   href="{{ request()->url() }}?days={{ $window }}" @if($days === $window) aria-current="page" @endif>{{ $window }} days</a>
            @endforeach
        </nav>
    </div>

    <dl class="mt-6 grid gap-3 sm:grid-cols-3">
        <div class="card">
            <dt class="text-sm font-medium">Page views</dt>
            <dd class="my-1 text-3xl font-semibold tabular-nums">{{ number_format($views) }}</dd>
            <dd class="field-hint">{{ number_format($previous) }} in the previous {{ $days }} days</dd>
        </div>
        <div class="card">
            <dt class="text-sm font-medium">Busiest day</dt>
            <dd class="my-1 text-3xl font-semibold tabular-nums">{{ $views ? $peak['date']->format('M j') : '—' }}</dd>
            <dd class="field-hint">{{ number_format($peak['views']) }} {{ Str::plural('view', $peak['views']) }}</dd>
        </div>
        <div class="card">
            <dt class="text-sm font-medium">Opted-in browsers today</dt>
            <dd class="my-1 text-3xl font-semibold tabular-nums">{{ $series->last()['consented'] ? '≈ '.number_format($series->last()['browsers']) : '—' }}</dd>
            <dd class="field-hint">{{ number_format($series->last()['consented']) }} of {{ number_format($series->last()['views']) }} views from opted-in browsers</dd>
        </div>
    </dl>

    <section aria-labelledby="trend" class="card mt-5">
        <h2 id="trend" class="text-lg font-semibold">Daily views</h2>
        @if ($views)
            <div aria-hidden="true" class="mt-5">
                <div class="field-hint">{{ number_format($peak['views']) }}</div>
                <svg viewBox="0 0 {{ $days * 10 }} 100" preserveAspectRatio="none" class="h-40 w-full border-y border-border text-primary">
                    <path d="M0 50 H{{ $days * 10 }}" stroke="currentColor" stroke-opacity=".18" stroke-dasharray="3 4" vector-effect="non-scaling-stroke"/>
                    @foreach ($series as $point)
                        @if ($point['views'])
                            @php($height = max(1, 100 * $point['views'] / $peak['views']))
                            <rect x="{{ $loop->index * 10 + 1 }}" y="{{ 100 - $height }}" width="8" height="{{ $height }}" fill="currentColor">
                                <title>{{ $point['date']->format('M j') }} · {{ number_format($point['views']) }} views</title>
                            </rect>
                        @endif
                    @endforeach
                </svg>
                <div class="field-hint mt-1 flex justify-between">
                    <span>{{ $start->format('M j') }}</span><span>{{ $start->addDays(intdiv($days, 2))->format('M j') }}</span><span>Today</span>
                </div>
            </div>
        @else
            <p class="my-6 text-muted-foreground">No views recorded in these {{ $days }} days.</p>
        @endif
        <details class="mt-4">
            <summary class="link cursor-pointer py-2">Daily breakdown</summary>
            <table class="w-full text-right text-sm tabular-nums">
                <caption class="sr-only">Daily views and estimated opted-in browsers, newest first</caption>
                <thead><tr>
                    <th scope="col" class="py-3 text-left">Date</th><th scope="col">Views</th>
                    <th scope="col">Opted-in<br>views</th><th scope="col">Estimated<br>browsers</th>
                </tr></thead>
                <tbody>
                    @foreach ($series->reverse() as $point)
                        <tr class="border-t border-border">
                            <th scope="row" class="py-2 text-left font-normal"><time datetime="{{ $point['date']->toDateString() }}">{{ $point['date']->format('M j') }}</time></th>
                            <td>{{ number_format($point['views']) }}</td><td>{{ number_format($point['consented']) }}</td>
                            <td>{{ $point['consented'] ? number_format($point['browsers']) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    </section>
    <div class="mt-5 grid items-start gap-4 md:grid-cols-2">
        @foreach ($locations as $label => $report)
            <section class="card min-w-0">
                <h2 class="text-lg font-semibold">{{ $label }}</h2>
                <p class="field-hint">{{ number_format($report['covered']) }} of {{ number_format($views) }} views with a {{ $label === 'Cities' ? 'city' : 'country' }} estimate</p>
                @if ($report['rows']->isNotEmpty() && $views)
                    <table class="mt-3 w-full text-right text-sm tabular-nums">
                        <caption class="sr-only">Top {{ strtolower($label) }} by views</caption>
                        <thead><tr>
                            <th scope="col" class="py-2 text-left">{{ $label === 'Cities' ? 'City' : 'Country' }}</th>
                            <th scope="col">Views</th><th scope="col">Share</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($report['rows'] as $place => $count)
                                <tr class="border-t border-border">
                                    <th scope="row" class="wrap-anywhere py-2 pr-2 text-left font-normal">{{ $place }}</th>
                                    <td>{{ number_format($count) }}</td>
                                    <td class="whitespace-nowrap pl-3">
                                        <svg aria-hidden="true" class="mr-2 hidden h-1.5 w-14 rounded-full bg-border align-middle text-primary sm:inline" viewBox="0 0 100 6" preserveAspectRatio="none">
                                            <rect width="{{ 100 * $count / $views }}" height="6" rx="3" fill="currentColor"/>
                                        </svg>
                                        {{ number_format(100 * $count / $views, 1) }}%
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        @endforeach
    </div>
    <p class="field-hint mt-3">Top 10 by share of all views. Locations are approximate and can reflect a VPN. Earlier views may have no location.</p>
    @if (!$post)
        <div class="mt-5 grid items-start gap-4 lg:grid-cols-3">
            @foreach ($rankings as $title => $rows)
                <section class="card min-w-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-lg font-semibold">{{ $title }}</h2><span class="field-hint">Views</span>
                    </div>
                    <ol class="mt-2 divide-y divide-border">
                        @forelse ($rows as $row)
                            <li class="flex items-baseline justify-between gap-3 py-3">
                                @if ($row['entry'])
                                    <a class="link wrap-anywhere" href="{{ route('admin.analytics.show', ['post' => $row['entry'], 'days' => $days]) }}">{{ $row['title'] }}</a>
                                @else
                                    <span class="wrap-anywhere">{{ $row['title'] }}</span>
                                @endif
                                <span class="font-medium tabular-nums">{{ number_format($row['views']) }}</span>
                            </li>
                        @empty
                            <li class="field-hint py-3">No views recorded.</li>
                        @endforelse
                    </ol>
                </section>
            @endforeach
        </div>
    @endif
    <p class="field-hint mt-5 max-w-3xl">Views count public page loads, including reloads. Editor visits, previews and recognized bots are excluded. Browser estimates cover only readers who opted in and reset each day. A dash means no opted-in views. Counts start when collection is enabled.</p>
@endsection
