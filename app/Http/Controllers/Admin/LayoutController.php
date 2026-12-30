<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\LayoutRequest;
use App\Layouts\LayoutLibrary;
use App\Models\LayoutPart;
use App\Models\SiteMenu;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class LayoutController
{
    public function index(): View
    {
        return view('admin.components.index', ['parts' => LayoutLibrary::all(), 'archive' => LayoutPart::onlyTrashed()->latest('deleted_at')->get()]);
    }

    public function store(LayoutRequest $request): RedirectResponse
    {
        $part = LayoutLibrary::create($request->validated('kind'), $request->validated('name'));

        return to_route('admin.components.edit', $part)->with('status', 'Created a private draft.');
    }

    public function edit(LayoutPart $part): View
    {
        $parts = LayoutLibrary::all();
        $problem = null;
        try {
            $preview = LayoutLibrary::expand($part->draft, $parts, [$part->id]);
        } catch (ValidationException $e) {
            $preview = [];
            $problem = $e->getMessage();
        }
        $menuData = (new MenuController)->editorData();

        return view('admin.components.edit', [
            'part' => $part, 'parts' => $parts, 'review' => LayoutLibrary::review($part, $parts),
            'preview' => $preview, 'problem' => $problem, 'navigation' => SiteMenu::visible(),
            'history' => $part->history()->latest('id')->get(),
            'live' => $part->published !== null ? LayoutLibrary::expand($part->published, $parts) : [],
            'menuData' => $menuData,
        ]);
    }

    public function update(LayoutRequest $request, LayoutPart $part): RedirectResponse
    {
        LayoutLibrary::save($part, $request->integer('revision'), $request->user(), $request->validated('name'), $request->validated('nodes'));

        return to_route('admin.components.edit', $part)->with('status', 'Draft saved. Review the changes below.');
    }

    public function publish(LayoutRequest $request, LayoutPart $part): RedirectResponse
    {
        LayoutLibrary::publish($part, $request->integer('revision'), $request->validated('impact'));

        return to_route('admin.components.edit', $part)->with('status', 'Published everywhere this design is used.');
    }

    public function restore(LayoutRequest $request, LayoutPart $part, int $version): RedirectResponse
    {
        LayoutLibrary::restore($part, $request->integer('revision'), $request->user(), $version);

        return to_route('admin.components.edit', $part)->with('status', 'Version restored to the draft.');
    }

    public function recover(LayoutRequest $request, int $archived): RedirectResponse
    {
        LayoutLibrary::recover($archived, $request->integer('revision'), $request->user());

        return to_route('admin.components.edit', $archived)->with('status', 'Recovered as a private draft. Review the design before publishing.');
    }

    public function destroy(LayoutRequest $request, LayoutPart $part): RedirectResponse
    {
        LayoutLibrary::archive($part, $request->integer('revision'));

        return to_route('admin.components.index')->with('status', 'Archived. Saved versions are retained.');
    }
}
