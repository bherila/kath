@if ($cover)
    <span class="mt-2 block max-w-56">
        <img class="aspect-[3/2] w-full rounded-lg object-cover cover-{{ $cover['focus'] }}"
             src="{{ route('media', [$cover['key'], min($cover['widths'])]) }}" alt="">
        @if ($crop ?? true)<span class="field-hint block">{{ \App\View\TripCover::focus($cover) }}</span>@endif
        {{ $cover['alt'] !== '' ? $cover['alt'] : 'No description' }}
    </span>
@else
    {{ ($crop ?? true) ? 'No cover' : 'No image' }}
@endif
