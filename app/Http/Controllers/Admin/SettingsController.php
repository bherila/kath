<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveSettingsRequest;
use App\Models\SiteSettings;
use App\Models\Upload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class SettingsController extends Controller
{
    /** Each page saves only its own fields. Address to title, menu icon and introduction. */
    public const PAGES = [
        'general' => ['General', 'toggle-right', 'Shown in the header, the footer and link previews.'],
        'colors' => ['Colors', 'palette', 'One palette for the site and its editor, in light and dark.'],
        'categories' => ['Categories', 'flag', 'Every post has at least one.'],
        'social' => ['Social links', 'share-2', 'Shown in the public footer.'],
        'sharing' => ['Search and sharing', 'search', 'Used where a post or page has nothing of its own.'],
    ];

    public function index(string $page = 'general'): View
    {
        $site = SiteSettings::read();
        $preview = old('preview_key', $site['preview_key']);
        $photo = is_string($preview) ? Upload::where('kind', 'photo')->where('key', $preview)->first() : null;
        [$title, , $intro] = self::PAGES[$page];

        return view('admin.settings', compact('site', 'photo', 'page', 'title', 'intro'));
    }

    public function update(SaveSettingsRequest $request): RedirectResponse
    {
        SiteSettings::save($request->validated());

        return back(fallback: route('admin.settings.index'))->with('status', 'Saved. Your changes are live.');
    }
}
