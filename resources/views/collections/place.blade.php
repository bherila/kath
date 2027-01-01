@include('collections.map-script')
<div class="block-track" data-places>
    <div class="track-map is-medium"><p class="track-note">The map needs JavaScript.</p></div>
    <ul hidden><li data-at="{{ $place }}" data-done><strong>{{ $title }}</strong></li></ul>
    <p class="track-hint">{{ $place }}</p>
</div>
