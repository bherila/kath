<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveHtmlRequest;
use App\Models\Post;
use App\Models\PostVersion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/**
 * Makes the HTML of existing posts again after a block's component has changed. The
 * editor's browser does the work, because that is where blocks become HTML.
 */
class RefreshController extends Controller
{
    public function index(): View
    {
        return view('admin.refresh', ['posts' => Post::query()->newestFirst()->get(['slug', 'title'])]);
    }

    public function show(Post $post): JsonResponse
    {
        return response()->json([
            'draft' => $post->draft ?? [],
            'revision' => $post->draft_revision,
            'versions' => $post->versions()->get(['id', 'blocks']),
        ]);
    }

    public function draft(SaveHtmlRequest $request, Post $post): JsonResponse
    {
        return $post->refreshDraftHtml($request->html(), $request->integer('revision'))
            ? response()->json(['message' => 'Refreshed.'])
            : response()->json(['message' => 'Someone is editing this post.'], 409);
    }

    public function version(SaveHtmlRequest $request, Post $post, PostVersion $version): JsonResponse
    {
        $post->refreshVersionHtml($version, $request->html());

        return response()->json(['message' => 'Refreshed.']);
    }
}
