@extends('layouts.app')

@section('title', 'Upload details')
@section('private', 'true')

@section('content')
    <a class="link" href="{{ route('admin.media.index') }}">← Media library</a>
    <div class="mt-5 grid gap-6 sm:grid-cols-[15rem_minmax(0,1fr)]">
        <div>
            <div class="overflow-hidden rounded-lg">@include('admin.media.thumbnail')</div>
            <p class="field-hint">{{ ucfirst($upload->kind) }} · Uploaded {{ $upload->created_at->format('M j, Y') }}</p>
        </div>
        <div>
            <h1 class="page-title wrap-anywhere">{{ $upload->name }}</h1>
            @if ($errors->any())
                <p role="alert" class="mt-3 text-destructive">{{ $errors->first() }}</p>
            @endif
            <h2 class="mt-6 font-semibold">Where it appears</h2>
            <ul class="mt-2 divide-y divide-border">
                @forelse ($uses as $use)
                    <li class="flex flex-wrap items-center gap-2 py-2">
                        <span class="rounded-full bg-muted px-2 py-1 text-sm">{{ $use['label'] }}</span>
                        <a class="link wrap-anywhere" href="{{ $use['url'] }}">{{ $use['title'] }}</a>
                    </li>
                @empty
                    <li class="text-muted-foreground">No uses found in published content, drafts or earlier versions.</li>
                @endforelse
            </ul>
            @if ($blocked)
                <p class="notice mt-5">Remove all current uses before deleting this upload. Publish any changes to the live content first.</p>
            @else
                <form method="POST" action="{{ route('admin.media.destroy', $upload) }}" class="mt-6 space-y-4 rounded-lg border border-border p-4">
                    @csrf
                    @method('DELETE')
                    <h2 class="font-semibold">Delete upload</h2>
                    <p class="text-sm">This permanently removes every copy from storage. Copies already cached by readers cannot be recalled.</p>
                    @unless ($configured)
                        <p class="text-sm text-destructive">Cloudflare is not configured. Cached copies may remain public until an administrator configures it and retries cleanup.</p>
                    @endunless
                    @if ($uses)
                        <label class="flex items-start gap-2"><input class="mt-1" type="checkbox" name="history" value="1" required>
                            I understand that the earlier versions above will lose this media and can no longer be restored as written.
                        </label>
                    @endif
                    <label class="flex items-start gap-2"><input class="mt-1" type="checkbox" name="confirm" value="1" required>
                        I understand this cannot be undone.
                    </label>
                    <button class="button-quiet min-h-11 text-destructive">Delete permanently</button>
                </form>
            @endif
        </div>
    </div>
@endsection
