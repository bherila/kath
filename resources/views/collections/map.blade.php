@include('collections.map-script')
{{-- The script draws a pin for each line of the list and shows that line when a reader opens the pin. --}}
<div class="block-track" data-places>
    <div class="track-map is-{{ $height }}"><p class="track-note">The map needs JavaScript. The list below has the same places.</p></div>
    @if ($counted)<p class="track-hint">Filled pins have a trip. Open one to read it.</p>@endif
    <details class="map-places">
        <summary>List of places ({{ count($places) }})</summary>
        <ul>
            @foreach ($places as $place)
                <li data-at="{{ $place['at'] }}" @if (! $counted || $place['trips']) data-done @endif>
                    <strong>@if ($place['url'])<a class="link" href="{{ $place['url'] }}">{{ $place['title'] }}</a>@else{{ $place['title'] }}@endif</strong>
                    @foreach ($place['parts'] as $part)
                        <span>@include('collections.cell', ['before' => $part['before']])</span>
                    @endforeach
                    @foreach ($place['trips'] as $trip)
                        <span><a class="link" href="{{ $trip->publicPath() }}">{{ $trip->title }}</a>, {{ $trip->happened_on->format('M j, Y') }}</span>
                    @endforeach
                </li>
            @endforeach
        </ul>
    </details>
</div>
