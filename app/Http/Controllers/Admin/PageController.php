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
        try {
            DB::transaction(fn () => $post->forceFill($request->safe()->except('revision'))->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['page_path' => 'That address is taken. Choose another.']);
        }

        return to_route('admin.posts.editor', $post);
    }
}
