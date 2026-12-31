<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\CollectionView;
use App\Collections\Reader;
use App\Models\CmsCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CardPreviewController
{
    /** What a block with these settings shows. The editor sends the settings that aren't saved yet. */
    public function __invoke(Request $request, CmsCollection $collection, Reader $reader): Response
    {
        abort_unless($collection->live, 404);
        $settings = $request->validate([
            'type' => ['sometimes', 'in:CollectionList,Track,Progress'],
            'view' => ['sometimes', 'in:cards,table'],
            'height' => ['sometimes', 'in:small,medium,large'],
            'place' => ['nullable', 'string', 'max:64'],
            'group' => ['nullable', 'string', 'max:64'],
            'words' => ['nullable', 'string', 'max:40'],
        ]);
        $settings = array_filter($settings, fn (?string $value) => $value !== null) + ['type' => 'CollectionList'];

        return response()->view('admin.card-preview', ['view' => new CollectionView($collection, $reader), 'settings' => $settings])->header('Cache-Control', 'private, no-store');
    }
}
