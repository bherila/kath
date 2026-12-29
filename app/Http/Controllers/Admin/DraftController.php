<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveDraftRequest;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** The visual editor and its autosave. */
class DraftController extends Controller
{
    public function edit(Post $post): View
    {
        return view('admin.editor', ['post' => $post->draftCopy(), 'previewPath' => $post->publicPath()]);
    }

    public function update(SaveDraftRequest $request, Post $post): JsonResponse
    {
        $revision = $post->saveDraft($request->blocks(), $request->html(), $request->integer('revision'));

        return $revision === null
            ? response()->json(['message' => 'This post was changed in another tab or by someone else.'], 409)
            : response()->json(['revision' => $revision]);
    }
}
