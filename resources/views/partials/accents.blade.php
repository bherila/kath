<style @cspNonce>
    :root { --primary: {{ \App\Models\SiteSettings::read()['accent_light'] }}; }
    :root.dark { --primary: {{ \App\Models\SiteSettings::read()['accent_dark'] }}; }
</style>
