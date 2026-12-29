<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RevisionRequest;
use App\Models\Post;
use App\Models\PostVersion;
use App\Rules\PagePath;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class PostVersionController extends Controller
{
    public function show(Post $post, PostVersion $version): View
    {
        $snapshot = $post->draftCopy()->forceFill($version->details ?? []);
        $conflict = false;
        if ($snapshot->isPage()) {
            try {
                PagePath::check($post, $snapshot->page_path);
            } catch (ValidationException) {
                $conflict = true;
            }
        }

        return view('blog.show', [
            'post' => $snapshot, 'html' => $version->html, 'viewing' => 'version', 'version' => $version,
            'addressConflict' => $conflict, 'currentPath' => $post->page_path,
        ]);
    }

    public function restore(RevisionRequest $request, Post $post, PostVersion $version): RedirectResponse
    {
        $post->restore($version, $request->user(), $request->integer('revision'), $request->validated('page_path'));

        return to_route('admin.posts.edit', $post)
            ->with('status', 'The draft now holds that version. Publish it when you’re ready.');
    }
}
