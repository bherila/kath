<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\CollectionLists;
use App\Blocks\PageLinks;
use App\Blocks\TripLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveDraftRequest;
use App\Http\Requests\StoreFileRequest;
use App\Layouts\Layout;
use App\Models\Post;
use App\Uploads\PhotoCopies;
use App\View\Tags;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The visual editor and its autosave. */
class DraftController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $entries = Post::orderBy('id')->get(['id', 'slug', 'draft_revision'])->map(fn (Post $post) => [
            'id' => $post->id,
            'revision' => $post->draft_revision,
            'url' => route('admin.posts.editor', $post, false).'?offline=1',
        ]);

        // The site-wide lists are downloaded once, not once per document.
        return response()->json([
            'owner' => $request->user()->draftOwner(),
            'entries' => $entries,
            'catalog' => ['targets' => PageLinks::choices(), 'tripLists' => TripLists::editor(null)],
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request, Post $post): View|JsonResponse
    {
        $compact = $request->expectsJson() && $request->boolean('offline');
        $previewPath = $post->publicPath();
        $list = $post->isPage() ? 'admin.pages.index' : 'admin.posts.index';
        $live = ['liveUrl' => $post->isPublished() ? $previewPath : null, 'changed' => $post->hasUnpublishedChanges()];
        $post = $post->draftCopy();
        $settings = $live + [
            'id' => $post->id,
            'owner' => $request->user()->draftOwner(),
            'editorUrl' => route('admin.posts.editor', $post, false),
            'title' => $post->title,
            'blocks' => $post->draft ?? [],
            'revision' => $post->draft_revision,
            'saveUrl' => route('admin.posts.draft', $post, false),
            'previewUrl' => $previewPath.'?draft=1',
            'layout' => Layout::editor($post) + ['collections' => CollectionLists::choices()],
            'tripLists' => $compact ? ['related' => $post->categories ?? [], 'categories' => [], 'trips' => []] : TripLists::editor($post),
            'tags' => Tags::post($post),
            'targets' => $compact ? [] : PageLinks::choices(),
            'indexUrl' => route($list, absolute: false),
            'reviewUrl' => route('admin.posts.review', $post, false),
            'detailsUrl' => route('admin.posts.edit', $post, false),
            'uploads' => [
                'libraryUrl' => route('admin.media.pick', absolute: false),
                'photosUrl' => route('admin.photos.store', absolute: false),
                'filesUrl' => route('admin.files.store', absolute: false),
                'tracksUrl' => route('admin.tracks.store', absolute: false),
                'maxBytes' => StoreFileRequest::maxBytes(),
                'maxPhotoSide' => PhotoCopies::MAX_SIDE,
                'fileTypes' => '.'.implode(',.', StoreFileRequest::EXTENSIONS),
            ],
        ];

        return $request->expectsJson()
            ? response()->json($settings)->header('Cache-Control', 'private, no-store')
            : view('admin.editor', compact('post', 'settings'));
    }

    public function update(SaveDraftRequest $request, Post $post): JsonResponse
    {
        // Older tabs save without a local queue. Queued writes must match both identities.
        if ($request->hasAny(['owner', 'id'])) {
            abort_unless($request->input('owner') === $request->user()->draftOwner() && $request->input('id') === $post->id, 403);
        }
        $revision = $post->saveDraft($request->blocks(), $request->html(), $request->integer('revision'));

        return $revision === null
            ? response()->json(['message' => 'This post was changed in another tab or by someone else.'], 409)
            : response()->json(['revision' => $revision]);
    }
}
