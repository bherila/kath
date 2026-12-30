@php
    $settings = [
        'title' => $post->title,
        'blocks' => $post->draft ?? [],
        'revision' => $post->draft_revision,
        'saveUrl' => route('admin.posts.draft', $post, false),
        'previewUrl' => $previewPath.'?draft=1',
        'layout'=>\App\Layouts\Layout::editor($post)+['collections'=>\App\Blocks\CollectionLists::choices()],
        'tripLists' => \App\Blocks\TripLists::editor($post),
        'tags' => \App\View\Tags::post($post),
        'targets' => \App\Blocks\PageLinks::choices(),
        'reviewUrl' => route('admin.posts.review', $post, false),
        'detailsUrl' => route('admin.posts.edit', $post, false),
        'uploads' => [
            'libraryUrl' => route('admin.media.pick', absolute: false),
            'photosUrl' => route('admin.photos.store', absolute: false),
            'filesUrl' => route('admin.files.store', absolute: false),
            'tracksUrl' => route('admin.tracks.store', absolute: false),
            'maxBytes' => \App\Http\Requests\StoreFileRequest::maxBytes(),
            'maxPhotoSide' => \App\Uploads\PhotoCopies::MAX_SIDE,
            'fileTypes' => '.'.implode(',.', \App\Http\Requests\StoreFileRequest::EXTENSIONS),
        ],
    ];
@endphp
<!DOCTYPE html>
<html data-accent="{{ \App\Models\SiteSettings::read()['palette'] === 'custom' ? 'forest' : \App\Models\SiteSettings::read()['palette'] }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Editing {{ $post->title }} · {{ \App\Models\SiteSettings::read()['name'] }}</title>
    @include('partials.theme')
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/editor/main.tsx'])
    @include('partials.accents')
</head>
<body>
    {{-- The editor also takes the nonce from this tag, for the styles Puck adds. --}}
    <script type="application/json" id="editor-settings" @cspNonce>{!! json_encode($settings, JSON_HEX_TAG | JSON_THROW_ON_ERROR) !!}</script>
    <main id="editor">
        <p class="p-6">Opening the editor…</p>
    </main>
    <noscript><p class="p-6">The editor needs JavaScript.</p></noscript>
</body>
</html>
