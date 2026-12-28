<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class BlogController extends Controller
{
    private const PER_PAGE = 20;

    public function home(): View
    {
        return view('home', ['posts' => Post::query()->published()->newestFirst()->limit(6)->get()]);
    }

    public function index(): View
    {
        return view('blog.index', ['posts' => Post::query()->published()->newestFirst()->paginate(self::PER_PAGE)]);
    }

    public function category(string $category): View
    {
        return view('blog.category', [
            'name' => config('site.categories')[$category],
            'posts' => Post::query()->published()->inCategory($category)->newestFirst()->paginate(self::PER_PAGE),
            'peaks' => $category === '14ers' ? Post::fourteeners() : collect(),
        ]);
    }

    public function show(Post $post): View
    {
        // Editors can preview a draft at its final address. Everyone else gets a 404.
        abort_unless($post->isPublished() || Gate::allows('edit-site'), 404);

        return view('blog.show', ['post' => $post]);
    }

    public function sitemap(): Response
    {
        return response()
            ->view('sitemap', ['posts' => Post::query()->published()->newestFirst()->get()])
            ->header('Content-Type', 'application/xml');
    }
}
