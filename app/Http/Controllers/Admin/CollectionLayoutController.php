<?php

namespace App\Http\Controllers\Admin;

use App\Collections\Fields;
use App\Collections\Presentation;
use App\Collections\Reader;
use App\Http\Controllers\Controller;
use App\Http\Requests\CollectionLayoutRequest;
use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\Site;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CollectionLayoutController extends Controller
{
    public function show(CmsCollection $collection, Request $request, Reader $reader): View
    {
        abort_unless($collection->live && ! $collection->archived_at, 404);

        $latest = Presentation::designs($collection->id)->first();
        $design = $latest ? json_decode($latest->design, true, flags: JSON_THROW_ON_ERROR) : Presentation::current($collection->id);
        $published = $collection->items()->whereNotNull('live')->whereNull('archived_at');
        $samples = (clone $published)->orderBy('id')->paginate(40, ['id', 'live->values->title as sample_title'], 'samples')->appends($request->only('page'));
        $sampleId = $request->integer('sample') ?: $samples->first()?->id;
        $sample = $sampleId ? $published->findOrFail($sampleId) : null;
        $matches = $reader->items($collection, $design);
        $fields = array_column($collection->live['fields'], null, 'id');
        $uses = DB::table('cms_list_uses')->where('site_id', Site::currentId())->where('collection_id', $collection->id)->select('post_id');

        $detail = $sample ? $reader->rows($collection, collect([$sample]), $design, false)[0] : null;
        $trip = $sample?->post_id ? Post::find($sample->post_id) : null;

        return view('admin.collections.layout', [
            'collection' => $collection, 'fields' => $fields,
            'scalars' => array_filter($fields, fn ($f) => in_array($f['type'], Fields::SCALARS, true)),
            'design' => $design, 'live' => Presentation::current($collection->id),
            'revision' => $latest->revision ?? 0, 'pending' => $latest && ! $latest->published,
            'history' => Presentation::designs($collection->id)->paginate(10, ['revision', 'created_at', 'published'])->appends($request->only('sample', 'samples')),
            'samples' => $samples, 'sample' => $sample,
            'detail' => $detail,
            'meta' => match (true) {
                $trip !== null => PageMeta::post($trip, $design),
                $detail !== null => PageMeta::item($collection, $sample, $detail, $design),
                default => null,
            },
            'count' => $matches->count(), 'cards' => $reader->rows($collection, $matches->take(4), $design, true),
            'pages' => Post::published()->whereIn('id', $uses)->orderBy('title')->get(['id', 'title', 'slug', 'page_path']),
        ]);
    }

    public function write(CmsCollection $collection, CollectionLayoutRequest $request, Presentation $layouts): RedirectResponse
    {
        abort_unless($collection->live && ! $collection->archived_at, 404);

        $revision = $request->integer('revision');
        $action = $request->validated('action');
        if ($action === 'publish') {
            $layouts->publish($collection, $revision, $request->user());
            $message = 'Layout published across this site.';
        } else {
            if ($action === 'restore') {
                $version = Presentation::designs($collection->id)->where('revision', $request->integer('version'))->firstOrFail();
                $design = json_decode($version->design, true, flags: JSON_THROW_ON_ERROR);
            } else {
                $design = $request->design($collection->live['fields']);
            }
            $layouts->save($collection, $design, $revision, $request->user());
            $message = 'Draft saved. Review the preview before publishing.';
        }

        $sample = $request->integer('sample');
        $params = ['collection' => $collection];
        if ($sample && $collection->items()->whereNotNull('live')->whereNull('archived_at')->whereKey($sample)->exists()) {
            $params['sample'] = $sample;
        }

        return to_route('admin.collections.layout', $params)->with('status', $message);
    }
}
