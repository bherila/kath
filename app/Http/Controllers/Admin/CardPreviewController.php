<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\CollectionView;
use App\Collections\Reader;
use App\Http\Requests\PreviewBlockRequest;
use App\Models\CmsCollection;
use Illuminate\Http\Response;

final class CardPreviewController
{
    /** What a block with these settings shows. The editor sends the settings that aren't saved yet. */
    public function __invoke(PreviewBlockRequest $request, CmsCollection $collection, Reader $reader): Response
    {
        abort_unless($collection->live, 404);

        return response()->view('admin.card-preview', ['view' => new CollectionView($collection, $reader), 'settings' => $request->settings()])->header('Cache-Control', 'private, no-store');
    }
}
