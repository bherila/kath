@extends('layouts.app')

@section('title', 'Content health')
@section('private', 'true')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="page-title">Content health</h1>
        <a href="{{ route('admin.health.index') }}" class="button-quiet inline-flex min-h-11 items-center">Check again</a>
    </div>
    <p class="mt-3 max-w-2xl">Check the links and photos on your site, and revisit drafts left for two weeks or more.</p>
    <p class="field-hint mt-2">
        Local checks run when you open this page.
        @if ($lastCheck)
            Last external check <time datetime="{{ str_replace(' ', 'T', $lastCheck) }}Z">{{ $lastCheck }} UTC</time>.
        @else
            No scheduled check yet.
        @endif
        External links appear after three consecutive failed days.
    </p>
    @include('admin.status')

    @if (!$open)
        <div class="card mt-6 border-primary">
            <h2 class="text-lg font-semibold text-primary">All clear</h2>
            <p class="mt-1">{{ $ignored ? 'Only ignored items remain.' : 'No issues to review right now.' }}</p>
        </div>
    @endif

    @foreach (['Needs attention' => $open, 'Ignored' => $ignored] as $heading => $rows)
        @if ($rows)
            <section class="mt-8" aria-labelledby="section-{{ $loop->index }}">
                <h2 class="text-lg font-semibold" id="section-{{ $loop->index }}">
                    {{ $heading }} <span class="ml-1 text-base font-normal text-muted-foreground">{{ count($rows) }}</span>
                </h2>
                <ul class="mt-3 divide-y divide-border border-y border-border">
                    @foreach ($rows as $key => $row)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-4">
                            <div class="min-w-0 basis-full wrap-anywhere sm:flex-1">
                                <p class="text-sm font-semibold text-primary">{{ $row['kind'] }}</p>
                                <h3 class="mt-1 font-medium">{{ $row['title'] }}</h3>
                                <p class="field-hint">{{ $row['detail'] }}</p>
                            </div>
                            <a class="button-quiet inline-flex min-h-11 items-center" href="{{ $row['href'] }}">{{ $row['action'] }}<span class="sr-only"> for {{ $row['title'] }}</span></a>
                            <form method="POST" action="{{ route(isset($ignored[$key]) ? 'admin.health.restore' : 'admin.health.ignore', $key) }}">
                                @csrf
                                @if (isset($ignored[$key]))
                                    @method('DELETE')
                                @endif
                                <button class="link min-h-11 px-2">{{ isset($ignored[$key]) ? 'Undo ignore' : 'Ignore' }}<span class="sr-only"> for {{ $row['title'] }}</span></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
@endsection
