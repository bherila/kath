<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePageRequest;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PageController extends Controller
{
    public function index(): View
    {
        return view('admin.pages', ['pages' => Post::whereNotNull('page_path')
            ->select(['id', 'title', 'slug', 'page_path', 'published_at'])
            ->orderBy('page_path')->withCount('incoming')->get()]);
    }

    public function create(): View
    {
        $post = new Post(['categories' => [], 'peaks' => []]);
        $post->page_path = request()->boolean('home') ? '/' : '';

        return view('admin.edit', compact('post'));
    }

    public function store(SavePageRequest $request): RedirectResponse
    {
        $post = new Post(['categories' => [], 'peaks' => []]);
        // Keep the editor address independent of both the public path and any later reuse of it.
        $post->slug = 'page-'.strtolower((string) Str::ulid());
        $this->save($post, $request);

        return to_route('admin.posts.editor', $post);
    }

    public function update(SavePageRequest $request, Post $post): RedirectResponse
    {
        abort_unless($post->isPage(), 404);
        $this->save($post, $request);

        return to_route('admin.posts.edit', $post)->with('status', 'Changes saved.');
    }

    private function save(Post $post, SavePageRequest $request): void
    {
        try {
            DB::transaction(function () use ($post, $request): void {
                $page = $post->exists ? Post::query()->lockForUpdate()->findOrFail($post->id) : $post;
                $page->forceFill($request->validated())->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['page_path' => 'That address is taken. Choose another.']);
        }
    }
}
