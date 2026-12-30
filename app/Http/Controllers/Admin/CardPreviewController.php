<?php

namespace App\Http\Controllers\Admin;

use App\Collections\Presentation;
use App\Collections\Reader;
use App\Models\CmsCollection;
use Illuminate\Http\Response;

final class CardPreviewController
{
    public function __invoke(CmsCollection $collection, Reader $reader): Response
    {
        abort_unless($collection->live, 404);
        $design = Presentation::current($collection->id);
        $rows = $reader->rows($collection, $reader->items($collection, $design), $design, true);

        return response()->view('admin.card-preview', compact('rows'))->header('Cache-Control', 'private, no-store');
    }
}
