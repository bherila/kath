<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\PageLinks;
use App\Collections\TripRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\RevisionRequest;
use App\Http\Requests\SavePostRequest;
use App\Models\PageAddresses;
use App\Models\Post;
use App\Models\Upload;
use App\View\PageMeta;
use App\View\TripCover;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    public function create(): View
    {
        return view('admin.edit', ['post' => new Post(['categories' => [], 'peaks' => []])]);
    }

    public function store(SavePostRequest $request): RedirectResponse
    {
        $post = DB::transaction(function () use ($request): Post {
            $post = new Post($request->safe()->except(['schema_revision', 'complete', 'extra']));
            if (! $request->filled('peaks_text')) {
                $post->collection_values = $request->has('schema_revision') ? TripRecords::submitted($request->validated()) : [];
            }
            $post->save();
            TripRecords::sync($post, $request->user());

            return $post;
        });

        return to_route('admin.posts.editor', $post);
    }

    public function edit(Post $post): View
    {
        $draft = $post->draftCopy();
        $cover = $draft->cover;
        $old = old('cover');
        $key = is_string($old['key'] ?? null) ? $old['key'] : null;
        $choices = TripCover::choices($post->draft ?? []);
        $images = Upload::where('kind', 'photo')->whereIn('key', array_filter([$key, $cover['key'] ?? null, $post->cover['key'] ?? null, ...array_keys($choices)]))->get()->keyBy('key');
        if ($key && isset($images[$key])) {
            $cover = $images[$key]->forBlock() + [
                'alt' => is_string($old['alt'] ?? null) ? $old['alt'] : '',
                'focus' => in_array($old['focus'] ?? null, ['start', 'center', 'end'], true) ? $old['focus'] : 'center',
            ];
        } elseif (session()->hasOldInput('cover') && $old === null) {
            $cover = null;
        }

        return view('admin.edit', [
            'post' => $draft,
            'cover' => $cover,
            'choices' => array_intersect_key($choices, $images->all()),
            'shared' => PageMeta::trip($draft, draft: true),
            'imageNames' => $images->pluck('name', 'key'),
            'live' => $post,
            'aliases' => $post->isPage() ? PageAddresses::aliases($post) : [],
            'incoming' => $post->incoming()->orderBy('title')->get(['posts.id', 'title', 'slug', 'page_path']),
            'broken' => PageLinks::broken($post),
            'versions' => $post->versions()->with('user')->limit(30)->get(['id', 'post_id', 'user_id', 'published', 'created_at']),
        ]);
    }

    public function discard(RevisionRequest $request, Post $post): RedirectResponse
    {
        $post->discard($request->user(), $request->integer('revision'));

        return to_route('admin.posts.edit', $post)->with('status', 'Changes discarded. The replaced draft is in Earlier versions.');
    }

    public function publish(RevisionRequest $request, Post $post): RedirectResponse
    {
        try {
            $post->publish($request->user(), $request->integer('revision'));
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
