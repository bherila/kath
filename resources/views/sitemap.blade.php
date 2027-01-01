<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; ?>

<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@php($hidden = fn ($post) => $post->seo['hidden'] ?? false)
@foreach ([route('home'), route('blog.index'), route('contact')] as $url)
    @continue($loop->first && $posts->contains(fn ($post) => $post->page_path === '/' && $hidden($post)))
    <url><loc>{{ $url }}</loc></url>
@endforeach
@php($pages = $posts->map->publicPath())
@foreach (\App\Models\SiteSettings::categories() as $slug => $name)
    @continue($pages->contains('/'.$slug))
@if ($posts->contains(fn ($post) => in_array($slug, $post->categories, true)))
    <url><loc>{{ route('category', $slug) }}</loc></url>
@endif
@endforeach
@foreach ($posts as $post)
    @continue($post->page_path === '/' || $hidden($post))
    <url><loc>{{ url($post->publicPath()) }}</loc><lastmod>{{ $post->updated_at->toDateString() }}</lastmod></url>
@endforeach
@foreach ($items as $address)
    <url><loc>{{ url($address) }}</loc></url>
@endforeach
</urlset>
