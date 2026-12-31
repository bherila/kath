<?php

namespace App\Http\Controllers\Admin;

use App\Collections\Choices;
use App\Collections\Exchange;
use App\Collections\ImportPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\CollectionImportRequest;
use App\Models\CmsCollection;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CollectionTransferController extends Controller
{
    public function index(CmsCollection $collection): View
    {
        abort_unless($collection->live, 404);

        return view('admin.collections.import', compact('collection'));
    }

    public function export(CmsCollection $collection, string $format): StreamedResponse
    {
        abort_unless($collection->live, 404);

        return response()->streamDownload(static function () use ($collection, $format): void {
            $stream = fopen('php://output', 'wb');
            Exchange::write($collection, $format, $stream);
            fclose($stream);
        }, 'collection-'.$collection->id.'.'.$format, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(CollectionImportRequest $request, CmsCollection $collection, ImportPlan $import): View
    {
        abort_unless($collection->live && $collection->system_key !== 'trips', 404);
        $rows = Exchange::read($collection, $request->file('file'));
        $result = $import->preview($collection, $rows, $request->user());
        $fields = $collection->live['fields'];

        return view('admin.collections.import', [
            'collection' => $collection, 'fields' => $fields, 'choices' => Choices::forFields($fields), ...$result,
        ]);
    }

    public function apply(CollectionImportRequest $request, CmsCollection $collection, ImportPlan $import): RedirectResponse
    {
        $saved = $import->apply($collection, $request->user(), $request->validated('token'));

        return to_route('admin.collections.drafts', $collection)->with('imported-'.$collection->id, $saved)
            ->with('status', count($saved).' saved as '.Str::plural('draft', count($saved)).'. Check them, then publish.');
    }
}
