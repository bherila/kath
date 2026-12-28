<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePostRequest;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class PostController extends Controller
{
    public function index(): View
    {
        return view('admin.index', ['posts' => Post::query()->newestFirst()->paginate(50)]);
    }

    public function create(): View
    {
        return view('admin.edit', ['post' => new Post(['categories' => [], 'peaks' => []])]);
    }

    public function store(SavePostRequest $request): RedirectResponse
    {
        $post = Post::query()->create($request->validated());

        return to_route('admin.posts.edit', $post)->with('status', 'Draft saved.');
    }

    public function edit(Post $post): View
    {
        return view('admin.edit', ['post' => $post]);
    }

    public function update(SavePostRequest $request, Post $post): RedirectResponse
    {
        $post->update($request->validated());

        return to_route('admin.posts.edit', $post)->with('status', 'Changes saved.');
    }

    public function publish(Post $post): RedirectResponse
    {
        $post->forceFill(['published_at' => $post->published_at ?? now()])->save();

        return to_route('admin.posts.edit', $post)->with('status', 'Published.');
    }

    public function unpublish(Post $post): RedirectResponse
    {
        $post->forceFill(['published_at' => null])->save();

        return to_route('admin.posts.edit', $post)->with('status', 'Moved back to drafts.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->delete();

        return to_route('admin.posts.index')->with('status', "Deleted “{$post->title}”.");
    }
}
