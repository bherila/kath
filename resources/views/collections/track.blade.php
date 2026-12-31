@include('collections.map-script')
<div class="block-track" data-track="{{ $track['key'] }}">
    <div class="track-visuals is-stacked">
        <div class="track-map is-medium"><p class="track-note">The map needs JavaScript.</p></div>
        @if ($track['gain'] !== null)<div class="track-profile distance-mi elevation-ft"></div>@endif
    </div>
    <dl class="track-facts">
        @foreach ($track['facts'] as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
    </dl>
    @if ($track['ends'] !== 'shown')<p class="track-hint">The start and end are left out, and not counted here.</p>@endif
</div>
