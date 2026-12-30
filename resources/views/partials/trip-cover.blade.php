@php
    $position = request()->attributes->get('tripCardIndex', 0);
    request()->attributes->set('tripCardIndex', $position + 1);
@endphp
@if ($cover)
    <div class="trip-cover">
        <img class="cover-{{ $cover['focus'] }}" alt="{{ $cover['alt'] }}"
            width="{{ $cover['width'] }}" height="{{ $cover['height'] }}"
            src="{{ route('media', [$cover['key'], \App\View\TripCover::width($cover)], false) }}"
            srcset="{{ collect($cover['widths'])->map(fn ($w) => route('media', [$cover['key'], $w], false).' '.$w.'w')->implode(', ') }}"
            sizes="(min-width: 640px) 480px, 100vw" decoding="async" @if ($position >= 2) loading="lazy" @endif>
    </div>
@endif
