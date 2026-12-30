@if ($post->exists && $post->isPublished() && $post->details()[$key] !== $live->details()[$key])
    @php($previous = $live->details()[$key])
    <div class="mt-2 flex flex-wrap items-start gap-x-3 gap-y-1 text-sm">
        <span class="rounded-full bg-muted px-2 py-0.5 font-medium">Changed</span>
        <span class="min-w-0 flex-1 whitespace-pre-line text-muted-foreground wrap-anywhere">Live · {{ \App\View\Details::display($key, $previous) ?: 'None' }}</span>
        @if ($undo ?? true)<button type="button" hidden class="link" data-undo="{{ $key }}" data-live="{{ json_encode($key === 'peaks' ? \App\View\Details::display($key, $previous) : $previous) }}">Undo</button>@endif
    </div>
@endif
