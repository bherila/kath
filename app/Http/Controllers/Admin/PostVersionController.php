<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostVersion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostVersionController extends Controller
{
    public function show(Post $post, PostVersion $version): View
    {
        return view('blog.show', ['post' => $post, 'html' => $version->html, 'viewing' => 'version', 'version' => $version]);
    }

    public function restore(Request $request, Post $post, PostVersion $version): RedirectResponse
    {
        $post->restore($version, $request->user());

        return to_route('admin.posts.edit', $post)
            ->with('status', 'The draft now holds that version. Publish it when you’re ready.');
    }
}
