@extends('layouts.app')

@section('title', 'Media library')
@section('private', 'true')

@section('content')
    <h1 class="page-title">Media library</h1>
    <p class="mt-2 text-muted-foreground">Review where an upload appears. To reuse it, choose “From library” in a block.</p>
    @include('admin.status')
    @if ($pending->isNotEmpty())
        <section class="mt-5 rounded-lg border border-border p-4">
            <h2 class="font-semibold">Cleanup pending</h2>
            <p class="field-hint">These uploads are offline. Retry to remove any remaining files and clear Cloudflare’s cache.
                @unless ($configured) An administrator needs to configure Cloudflare first. @endunless
            </p>
            @foreach ($pending as $item)
                <form method="POST" action="{{ route('admin.media.retry', $item->id) }}" class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    @csrf
                    <span class="wrap-anywhere">{{ $item->name }}</span>
                    <button class="button-quiet">Retry cleanup</button>
                </form>
            @endforeach
        </section>
    @endif
    <form method="GET" action="{{ route('admin.media.index') }}" role="search" aria-label="Search media" class="my-6 flex flex-wrap items-end gap-3">
        <label class="field-label min-w-44 flex-1">Search by name
            <input type="search" name="q" maxlength="200" value="{{ $search }}" class="field min-h-11 font-normal">
        </label>
        <label class="field-label">Type
            <select name="kind" class="field min-h-11 font-normal">
                <option value="">All types</option>
                @foreach ($types as $kind => $label)
                    <option value="{{ $kind }}" @selected(request('kind') === $kind)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex min-h-11 items-center gap-2 text-sm">
            <input type="checkbox" name="unused" value="1" @checked(request()->boolean('unused'))> Unused only
        </label>
        <button class="button min-h-11">Apply</button>
        <a class="link flex min-h-11 items-center" href="{{ route('admin.media.index') }}">Clear</a>
    </form>
    <p class="mb-3 text-sm text-muted-foreground">{{ $uploads->total() }} {{ Str::plural('upload', $uploads->total()) }} · Earlier versions count as uses.</p>
    <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
        @forelse ($uploads as $upload)
            @php($uses = $usage->forUpload($upload))
            <li class="min-w-0">
                <a class="block h-full overflow-hidden rounded-lg border border-border hover:border-primary hover:bg-muted" href="{{ route('admin.media.show', $upload) }}">
                    @include('admin.media.thumbnail')
                    <div class="p-3 text-sm">
                        <h2 class="font-semibold wrap-anywhere">{{ $upload->name }}</h2>
                        <p class="mt-1 text-muted-foreground">{{ ucfirst($upload->kind) }} · {{ $upload->created_at->format('M j, Y') }}</p>
                        <p class="mt-2 text-primary">{{ $uses ? count($uses).' '.Str::plural('use', count($uses)) : 'Unused' }}</p>
                    </div>
                </a>
            </li>
        @empty
            <li class="col-span-full rounded-lg border border-dashed border-border p-8 text-center text-muted-foreground">
                No matching uploads. Add media while editing a post or page.
            </li>
        @endforelse
    </ul>
    <div class="mt-6">{{ $uploads->links('partials.pagination') }}</div>
@endsection
