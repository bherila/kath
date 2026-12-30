<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RemoveUploadRequest;
use App\Models\Upload;
use App\Uploads\MediaUsage;
use App\Uploads\RemoveUpload;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    private const TYPES = ['photo' => 'Photos', 'file' => 'Files', 'track' => 'Tracks'];

    private function search(Request $request): string
    {
        $value = $request->query('q');

        return is_string($value) ? mb_substr(trim($value), 0, 200) : '';
    }

    private function matching(Request $request): Builder
    {
        $kind = $request->query('kind');
        $search = $this->search($request);
        $query = Upload::query()->latest('id');
        if (in_array($kind, array_keys(self::TYPES), true)) {
            $query->where('kind', $kind);
        }
        if ($search !== '') {
            $query->whereRaw('instr(lower(name), lower(?)) > 0', [$search]);
        }

        return $query;
    }

    public function index(Request $request): View
    {
        $usage = MediaUsage::scan();
        $query = $this->matching($request);
        if ($request->boolean('unused')) {
            $query->whereNotIn('key', $usage->usedKeys());
        }

        return view('admin.media.index', [
            'uploads' => $query->paginate(24)->withQueryString(),
            'pending' => Upload::onlyTrashed()->whereNull('purged_at')->latest('deleted_at')->get(['id', 'name']),
            'search' => $this->search($request), 'types' => self::TYPES, 'usage' => $usage, 'configured' => RemoveUpload::configured(),
        ]);
    }

    /** Return the same block shape as a new upload, without fetching files or exposing disk paths. */
    public function pick(Request $request): JsonResponse
    {
        abort_unless(in_array($request->query('kind'), array_keys(self::TYPES), true), 422);
        $uploads = $this->matching($request)->simplePaginate(12);

        return response()->json([
            'items' => $uploads->map(fn (Upload $upload) => $upload->kind === 'track'
                ? ['name' => $upload->name, 'block' => ['key' => $upload->key], 'reuseUrl' => route('admin.media.track', $upload, false)]
                : ['name' => $upload->name, 'block' => $upload->forBlock()]),
            'more' => $uploads->hasMorePages(),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function track(Upload $upload): JsonResponse
    {
        abort_unless($upload->kind === 'track', 404);

        return response()->json($upload->forBlock(), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function show(Upload $upload): View
    {
        $uses = MediaUsage::scan($upload)->forUpload($upload);

        return view('admin.media.show', [
            'upload' => $upload, 'uses' => $uses, 'blocked' => array_filter($uses, fn (array $use) => ! $use['history']),
            'configured' => RemoveUpload::configured(),
        ]);
    }

    public function destroy(RemoveUploadRequest $request, Upload $upload, RemoveUpload $remove): RedirectResponse
    {
        $retired = $remove->retire($upload, $request->boolean('history'));

        return to_route('admin.media.index')->with('status', $remove->cleanup($retired));
    }

    public function retry(int $id, RemoveUpload $remove): RedirectResponse
    {
        $retired = Upload::onlyTrashed()->whereNull('purged_at')->findOrFail($id);

        return to_route('admin.media.index')->with('status', $remove->cleanup($retired));
    }
}
