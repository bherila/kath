@php($colors = \App\Models\SiteSettings::read())
<style @cspNonce>
    @if ($colors['palette'] === 'custom')
        :root { --primary: {{ $colors['accent_light'] }}; }
        :root.dark { --primary: {{ $colors['accent_dark'] }}; }
    @else
        :root, :root.dark { --primary: var(--ui-heading); }
    @endif
</style>
