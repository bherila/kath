<div class="flex aspect-[4/3] items-center justify-center bg-muted text-muted-foreground">
    @if ($upload->kind === 'photo')
        <img src="{{ route('media', [$upload->key, $upload->widths[0]]) }}" class="size-full object-cover" alt="" loading="lazy">
    @else
        <svg aria-hidden="true" class="size-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round">
            @if ($upload->kind === 'track')
                <circle cx="5" cy="5" r="2"/><circle cx="19" cy="19" r="2"/>
                <path d="M7 5h9a3.5 3.5 0 0 1 0 7H8a3.5 3.5 0 0 0 0 7h9"/>
            @else
                <path d="M5 2h9l5 5v15H5zM14 2v5h5M9 12h6m-6 4h5"/>
            @endif
        </svg>
    @endif
</div>
