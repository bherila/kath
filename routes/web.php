<?php

use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\BlockPresetController;
use App\Http\Controllers\Admin\CardPreviewController;
use App\Http\Controllers\Admin\ContentHealthController;
use App\Http\Controllers\Admin\ContentIndexController;
use App\Http\Controllers\Admin\DetailController;
use App\Http\Controllers\Admin\DraftController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PostVersionController;
use App\Http\Controllers\Admin\RefreshController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UploadController as AdminUploadController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CmsMcpController;
use App\Http\Controllers\SignInController;
use App\Http\Controllers\UploadController;
use App\Http\Middleware\MediaAccess;
use App\Http\Middleware\WithSiteCategories;
use App\Models\Upload;
use Illuminate\Support\Facades\Route;

Route::withoutMiddleware('web')->get('/.well-known/oauth-protected-resource/api/v1/mcp', [CmsMcpController::class, 'metadata']);

// These two application shells are identical for every visitor. No session or draft data.
Route::withoutMiddleware('web')->group(function (): void {
    Route::view('/offline.html', 'offline', ['editor' => false]);
    Route::view('/offline-editor.html', 'offline', ['editor' => true]);
});

Route::get('/', [BlogController::class, 'home'])->name('home');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{post}', [BlogController::class, 'show'])->name('blog.show');
Route::view('/contact', 'contact')->name('contact');
Route::get('/sitemap.xml', [BlogController::class, 'sitemap'])->name('sitemap');

// Without the web middleware there are no cookies, so Cloudflare can keep copies.
Route::withoutMiddleware('web')->middleware(MediaAccess::class)->where(['key' => Upload::KEY_PATTERN, 'width' => '[0-9]{1,4}'])->group(function (): void {
    Route::get('/media/{key}/{width}.webp', [UploadController::class, 'photo'])->name('media');
    Route::get('/tracks/{key}.json', [UploadController::class, 'track'])->name('tracks');
    Route::get('/tracks/{key}.gpx', [UploadController::class, 'gpx'])->name('tracks.gpx');
    Route::get('/files/{key}', [UploadController::class, 'file'])->name('files');
});

// Sign-in happens at the identity provider, so /login is a redirect, not a form.
Route::get('/login', [SignInController::class, 'redirect'])->middleware('throttle:20,1,login')->name('login');
Route::get('/oauth/callback', [SignInController::class, 'callback'])->middleware('throttle:20,1,oauth-callback');
Route::post('/logout', [SignInController::class, 'logout'])->name('logout');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:edit-site'])->group(function (): void {
    Route::redirect('/', '/admin/posts');
    require __DIR__.'/collections.php';
    Route::get('collections/{collection}/cards', CardPreviewController::class)->name('collections.cards');
    require __DIR__.'/components.php';
    Route::prefix('block-presets/{type}')->where(['type' => 'Gallery|Track'])->name('presets.')->group(function (): void {
        Route::get('/', [BlockPresetController::class, 'index'])->name('index');
        Route::post('/', [BlockPresetController::class, 'store'])->middleware('throttle:30,1,preset-store')->name('store');
        Route::delete('/{id}', [BlockPresetController::class, 'destroy'])->whereNumber('id')->middleware('throttle:30,1,preset-delete')->name('destroy');
    });
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/settings/{page}', [SettingsController::class, 'index'])->whereIn('page', array_keys(SettingsController::PAGES))->name('settings.show');
    Route::get('/analytics', AnalyticsController::class)->name('analytics.index');
    Route::get('/analytics/{post}', AnalyticsController::class)->name('analytics.show');
    Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');
    Route::put('/menus', [MenuController::class, 'update'])->name('menus.update');
    Route::get('/health', [ContentHealthController::class, 'index'])->name('health.index');
    Route::post('/health/{key}', [ContentHealthController::class, 'ignore'])->where('key', '[0-9a-f]{64}')->name('health.ignore');
    Route::delete('/health/{key}', [ContentHealthController::class, 'restore'])->where('key', '[0-9a-f]{64}')->name('health.restore');
    Route::get('/pages', ContentIndexController::class)->name('pages.index');
    Route::get('/pages/create', [PageController::class, 'create'])->name('pages.create');
    Route::post('/pages', [PageController::class, 'store'])->name('pages.store')->middleware(WithSiteCategories::class);
    Route::put('/pages/{post}', [DetailController::class, 'page'])->name('pages.update')->middleware(WithSiteCategories::class);
    Route::get('/posts', ContentIndexController::class)->name('posts.index');
    Route::resource('posts', PostController::class)->except(['index', 'show', 'update'])->middlewareFor('store', WithSiteCategories::class);
    Route::match(['put', 'patch'], '/posts/{post}', [DetailController::class, 'post'])->name('posts.update')->middleware(WithSiteCategories::class);
    Route::get('/posts/{post}/review', [DetailController::class, 'review'])->name('posts.review');
    Route::post('/posts/{post}/discard', [PostController::class, 'discard'])->name('posts.discard');
    Route::post('/posts/{post}/publish', [PostController::class, 'publish'])->name('posts.publish');
    Route::post('/posts/{post}/unpublish', [PostController::class, 'unpublish'])->name('posts.unpublish');

    Route::get('/offline', [DraftController::class, 'index'])->name('offline');
    Route::get('/posts/{post}/editor', [DraftController::class, 'edit'])->name('posts.editor');
    Route::put('/posts/{post}/draft', [DraftController::class, 'update'])->name('posts.draft')->middleware(WithSiteCategories::class);

    Route::get('/media', [MediaController::class, 'index'])->name('media.index');
    Route::get('/media/pick', [MediaController::class, 'pick'])->name('media.pick');
    Route::get('/media/{upload}/track', [MediaController::class, 'track'])->name('media.track');
    Route::get('/media/{upload}', [MediaController::class, 'show'])->name('media.show');
    Route::delete('/media/{upload}', [MediaController::class, 'destroy'])->name('media.destroy');
    Route::post('/media/{id}/retry', [MediaController::class, 'retry'])->whereNumber('id')->name('media.retry');

    Route::post('/photos', [AdminUploadController::class, 'photo'])->name('photos.store');
    Route::post('/files', [AdminUploadController::class, 'file'])->name('files.store');
    Route::post('/tracks', [AdminUploadController::class, 'track'])->name('tracks.store');

    Route::get('/refresh', [RefreshController::class, 'index'])->name('refresh');
    Route::get('/posts/{post}/html', [RefreshController::class, 'show'])->name('posts.html');
    Route::put('/posts/{post}/html', [RefreshController::class, 'draft']);

    Route::scopeBindings()->group(function (): void {
        Route::get('/posts/{post}/versions/{version}', [PostVersionController::class, 'show'])->name('posts.versions.show');
        Route::post('/posts/{post}/versions/{version}/restore', [PostVersionController::class, 'restore'])->name('posts.versions.restore')->middleware(WithSiteCategories::class);
        Route::put('/posts/{post}/html/{version}', [RefreshController::class, 'version']);
    });
});

// Fixed routes and categories take priority over editable paths.
Route::get('/{category}', [BlogController::class, 'category'])
    ->where('category', '[a-z0-9-]+')->fallback()
    ->name('category');

Route::get('/{path}', [BlogController::class, 'page'])->where('path', '[a-z0-9/-]+')->fallback()->name('page');
