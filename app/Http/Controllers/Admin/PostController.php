<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\PageLinks;
use App\Http\Controllers\Controller;
use App\Http\Requests\SavePostRequest;
use App\Models\PageAddresses;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    public function index(): View
    {
        return view('admin.index', ['posts' => Post::query()->whereNull('page_path')->newestFirst()->paginate(50)]);
    }

    public function create(): View
    {
        return view('admin.edit', ['post' => new Post(['categories' => [], 'peaks' => []])]);
    }

    public function store(SavePostRequest $request): RedirectResponse
    {
        $post = Post::query()->create($request->validated());

        return to_route('admin.posts.editor', $post);
    }

    public function edit(Post $post): View
    {
        return view('admin.edit', [
            'post' => $post,
            'aliases' => $post->isPage() ? PageAddresses::aliases($post) : [],
            'incoming' => $post->incoming()->orderBy('title')->get(['posts.id', 'title', 'slug', 'page_path']),
            'broken' => PageLinks::broken($post),
            'versions' => $post->versions()->with('user')->limit(30)->get(['id', 'post_id', 'user_id', 'published', 'created_at']),
        ]);
    }

    public function update(SavePostRequest $request, Post $post): RedirectResponse
    {
        abort_if($post->isPage(), 404);
        $post->update($request->validated());

        return to_route('admin.posts.edit', $post)->with('status', 'Changes saved.');
    }

    public function publish(Request $request, Post $post): RedirectResponse
    {
        try {
            $post->publish($request->user());
        } catch (ValidationException $exception) {
            return to_route('admin.posts.edit', $post)->withErrors($exception->errors());
        }

        return to_route('admin.posts.edit', $post)->with('status', 'Published.');
    }

    public function unpublish(Post $post): RedirectResponse
    {
        $post->withdraw();

        return to_route('admin.posts.edit', $post)->with('status', 'Moved back to drafts.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->withdraw(delete: true);

        return to_route($post->isPage() ? 'admin.pages.index' : 'admin.posts.index')->with('status', "Deleted “{$post->title}”.");
    }
}
