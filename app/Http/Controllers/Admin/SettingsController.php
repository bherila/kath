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
    public function index(): View
    {
        $site = SiteSettings::read();
        $preview = old('preview_key', $site['preview_key']);
        $photo = is_string($preview) ? Upload::where('kind', 'photo')->where('key', $preview)->first() : null;

        return view('admin.settings', compact('site', 'photo'));
    }

    public function update(SaveSettingsRequest $request): RedirectResponse
    {
        SiteSettings::save($request->validated());

        return to_route('admin.settings.index')->with('status', 'Saved. Your changes are live.');
    }
}
