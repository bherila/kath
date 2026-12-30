@php
    // Standalone pages share post detail and version routes. The post is still a plain address when it was not found.
    $post = request()->route('post');
    $editingPages = request()->routeIs('admin.pages.*') || ($post instanceof \App\Models\Post && $post->isPage());
    $sections = ['posts' => 'Posts', 'pages' => 'Pages', 'collections' => 'Collections', 'components' => 'Design', 'menus' => 'Menus', 'media' => 'Media', 'health' => 'Health', 'analytics' => 'Analytics', 'settings' => 'Settings'];
    $area = request()->segment(2);
    $section = $editingPages ? 'pages' : (isset($sections[$area]) ? $area : 'posts');
@endphp
<div class="border-b border-ui-bar-line bg-ui-bar">
    <nav aria-label="Editing" class="mx-auto flex max-w-5xl flex-wrap items-center px-1 text-sm sm:px-3">
        @foreach ($sections as $key => $label)
            <a href="{{ route('admin.'.$key.'.index') }}"
               class="inline-flex min-h-11 items-center border-b-[3px] border-transparent px-3 pt-[3px] font-medium text-muted-foreground hover:text-foreground aria-[current=page]:border-primary aria-[current=page]:font-semibold aria-[current=page]:text-foreground"
               @if ($key === $section) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <div class="ml-auto flex items-center gap-4 px-3">
            <a href="{{ route('home') }}" class="link inline-flex min-h-11 items-center">View site</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="link min-h-11">Sign out</button></form>
        </div>
    </nav>
</div>
