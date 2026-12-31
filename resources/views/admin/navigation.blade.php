@php
    // Standalone pages share post detail and version routes. The post is still a plain address when it was not found.
    $post = request()->route('post');
    $editingPages = request()->routeIs('admin.pages.*') || ($post instanceof \App\Models\Post && $post->isPage());
    $area = request()->segment(2);
    $settings = array_map(fn ($page) => [$page[0], $page[1]], \App\Http\Controllers\Admin\SettingsController::PAGES);
    $colors = $settings['colors'];
    unset($settings['colors']);
    $groups = [
        'Write' => ['posts' => ['Posts', 'file-text'], 'pages' => ['Pages', 'book-open']],
        'Library' => ['collections' => ['Collections', 'layout-grid'], 'media' => ['Media', 'images']],
        'Look' => ['components' => ['Design', 'app-window'], 'menus' => ['Menus', 'menu'], 'colors' => $colors],
        'Check' => ['health' => ['Health', 'heart'], 'analytics' => ['Analytics', 'chart-column']],
        'Settings' => $settings,
    ];
    $areas = array_merge(...array_values($groups));
    $current = match (true) {
        $editingPages => 'pages',
        $area === 'settings' => request()->route('page', 'general'),
        default => isset($areas[$area]) ? $area : 'posts',
    };
    $sections = [];
    foreach ($groups as $label => $items) {
        $links = [];
        foreach ($items as $key => [$name, $icon]) {
            $links[] = [
                'label' => $name, 'icon' => $icon, 'active' => $key === $current,
                'href' => match (true) {
                    $key === 'general' => route('admin.settings.index'),
                    isset(\App\Http\Controllers\Admin\SettingsController::PAGES[$key]) => route('admin.settings.show', $key),
                    default => route('admin.'.$key.'.index'),
                },
                'count' => $key === 'health' ? \App\Health\ContentHealth::openCount() : null,
            ];
        }
        $sections[] = ['label' => $label, 'items' => $links];
    }
@endphp
<div class="ui-shell admin-shell flex-1">
    <x-ui::nav-menu label="Editing" :sections="$sections" count-label="to look at" />
    <x-ui::sidebar label="Editing" :sections="$sections" count-label="to look at" />
    <main id="content" tabindex="-1" class="mx-auto w-full max-w-5xl min-w-0 px-4 py-8 outline-none sm:px-6">
        @yield('content')
    </main>
</div>
