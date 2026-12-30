<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\PageLinks;
use App\Http\Requests\PublishMenusRequest;
use App\Models\SiteMenu;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

final class MenuController
{
    public function index(): View
    {
        return view('admin.menus', $this->editorData());
    }

    public function editorData(): array
    {
        $record = SiteMenu::query()->firstOrFail();
        $choices = array_values(array_filter(PageLinks::choices(), fn ($entry) => $entry['published']));
        if (! in_array('home', array_column($choices, 'id'), true)) {
            array_unshift($choices, ['id' => 'home', 'title' => 'Site home', 'path' => '/']);
        }

        return ['menus' => $record->lists(), 'revision' => $record->revision, 'choices' => $choices];
    }

    public function update(PublishMenusRequest $request): JsonResponse
    {
        SiteMenu::publish($request->safe()->only(['header', 'footer']), $request->integer('revision'));

        session()->flash('status', 'Menus published.');

        return response()->json(['published' => true]);
    }
}
