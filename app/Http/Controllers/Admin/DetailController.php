<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\PageLinks;
use App\Collections\TripRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\SavePageRequest;
use App\Http\Requests\SavePostRequest;
use App\Models\Post;
use App\Rules\PagePath;
use App\View\PageMeta;
use App\View\TripCover;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DetailController extends Controller
{
    public function post(SavePostRequest $request, Post $post): RedirectResponse|Response
    {
        abort_if($post->isPage(), 404);

        return DB::transaction(fn () => $this->save($request, $post), 3);
    }

    public function page(SavePageRequest $request, Post $post): RedirectResponse|Response
    {
        abort_unless($post->isPage(), 404);

        return $this->save($request, $post);
    }

    private function save(SavePageRequest|SavePostRequest $request, Post $post): RedirectResponse|Response
    {
        $details = $request->safe()->except(['revision', 'schema_revision', 'complete', 'extra']);
        if ($request instanceof SavePostRequest && $post->collection_values !== null) {
            if ($request->filled('peaks_text')) {
                throw ValidationException::withMessages(['peaks' => 'Choose peaks from the collection.']);
            }
            if ($request->has('schema_revision')) {
                $details['collection_values'] = TripRecords::submitted($request->validated());
            }
        }
        if (array_key_exists('seo', $details)) {
            $details['seo'] = PageMeta::fromInput($details['seo'], PageMeta::trip($post)['site_name'] ?? true);
        }
        if (array_key_exists('cover', $details)) {
            $details['cover'] = TripCover::fromInput($details['cover']);
        }
        if (isset($details['template_id'])) {
            $details['template_id'] = (int) $details['template_id'];
        }
        foreach ($post->draftCopy()->details() as $key => $value) {
            if (in_array($key, $request->array('keep_saved'), true)) {
                $details[$key] = $value;
            }
        }
        if (! $post->saveDetails($details, $request->integer('revision'))) {
            return response()->view('admin.conflict', [
                'post' => $post->refresh(),
                'mine' => $details,
                'saved' => $post->draftCopy()->details(),
            ], 409);
        }

        return to_route($request->input('next') === 'review' ? 'admin.posts.review' : 'admin.posts.edit', $post)
            ->with('status', 'Draft saved. Only editors can see your changes.');
    }

    public function review(Post $post): View
    {
        $draft = $post->draftCopy();
        $problem = null;
        if ($post->isPage()) {
            try {
                PagePath::check($post, $draft->page_path);
            } catch (ValidationException $exception) {
                $problem = $exception->errors()['page_path'][0];
            }
        }

        return view('admin.review', [
            'post' => $post,
            'draft' => $draft,
            'addressProblem' => $problem,
            'broken' => PageLinks::broken($post),
            'incoming' => $post->incoming()->orderBy('title')->get(['posts.id', 'slug', 'title']),
            'liveBlocks' => $post->isPublished() ? ($post->liveVersion()?->blocks ?? []) : [],
        ]);
    }
}
