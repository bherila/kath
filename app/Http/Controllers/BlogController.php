<?php

namespace App\Http\Controllers;

use App\Collections\Presentation;
use App\Collections\Reader;
use App\Models\CmsItem;
use App\Models\PageAddresses;
use App\Models\Post;
use App\Models\SiteSettings;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class BlogController extends Controller
{
    private const PER_PAGE = 20;

    public function home(Request $request): View
    {
        $home = Post::where('page_path', '/')->first();
        if ($home && ($home->isPublished() || ($request->has('draft') && Gate::allows('edit-site')))) {
            return $this->content($request, $home);
        }

        return view('home', ['posts' => Post::query()->whereNull('page_path')->published()->newestFirst()->limit(6)->get()]);
    }

    public function index(): View
    {
        return view('blog.index', ['posts' => Post::query()->whereNull('page_path')->published()->newestFirst()->paginate(self::PER_PAGE)]);
    }

    public function category(Request $request, string $category): View|RedirectResponse
    {
        // Route compilation cannot depend on the categories of a particular release.
        if (! isset(SiteSettings::categories()[$category])) {
            return $this->page($request, $category);
        }
        if ($page = Post::published()->find(SiteSettings::categoryPages()[$category] ?? null)) {
            return $this->content($request, $page);
        }

        return view('blog.category', [
            'name' => SiteSettings::categories()[$category],
            'posts' => Post::query()->whereNull('page_path')->published()->inCategory($category)->newestFirst()->paginate(self::PER_PAGE),
            'peaks' => $category === '14ers' ? Post::fourteeners() : collect(),
        ]);
    }

    public function show(Request $request, Post $post): View
    {
        abort_if($post->isPage(), 404);

        return $this->content($request, $post);
    }

    public function page(Request $request, string $path): View|RedirectResponse
    {
        $address = '/'.$path;
        $page = Post::where('page_path', $address)->first();
        if ($page) {
            if ($page->publicPath() !== $address && ! $request->has('draft')) {
                // Temporary, because the category can go back to listing its posts.
                return new RedirectResponse($page->publicPath(), 302, ['Cache-Control' => 'no-store']);
            }

            return $this->content($request, $page);
        }

        $itemId = Presentation::addresses()->where('path', $address)->value('item_id');
        if ($itemId) {
            $current = Presentation::addresses()->where('item_id', $itemId)->where('current', true)->value('path');
            abort_if(! $current, 404);
            $item = CmsItem::whereNotNull('live')->findOrFail($itemId);
            if ($current !== $address) {
                return new RedirectResponse($current, 301, ['Cache-Control' => 'no-store']);
            }
            $design = Presentation::current($item->collection_id);
            $row = app(Reader::class)->rows($item->collection, collect([$item]), $design, false)[0];

            return view('collections.detail', [
                'row' => $row, 'meta' => PageMeta::item($item->collection, $item, $row, $design), 'list' => Presentation::listPage($item->collection_id),
            ]);
        }
        $destination = PageAddresses::destination($address);
        abort_if($destination === null, 404);

        // A browser must recheck after a page moves back. Do not forward preview parameters.
        return new RedirectResponse($destination, 301, ['Cache-Control' => 'no-store']);
    }

    private function content(Request $request, Post $post): View
    {
        // Editors can see the draft at the post's own address. Everyone else gets what
        // is published, or a 404.
        $draft = Gate::allows('edit-site') && (! $post->isPublished() || $request->has('draft'));
        abort_unless($post->isPublished() || $draft, 404);

        return view('blog.show', [
            'post' => $draft ? $post->draftCopy() : $post,
            'html' => $draft ? $post->draft_html : $post->html,
            'viewing' => $draft ? 'draft' : 'published',
            'meta' => $draft ? [] : PageMeta::post($post),
        ]);
    }

    public function sitemap(): Response
    {
        return response()
            ->view('sitemap', [
                'posts' => Post::query()->published()->newestFirst()->get(),
                'items' => Presentation::listed()->orderBy('path')->pluck('path'),
            ])
            ->header('Content-Type', 'application/xml');
    }
}
