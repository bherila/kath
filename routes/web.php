<?php

use App\Http\Controllers\Admin\DraftController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PostVersionController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\SignInController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BlogController::class, 'home'])->name('home');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{post}', [BlogController::class, 'show'])->name('blog.show');
Route::view('/contact', 'contact')->name('contact');
Route::get('/sitemap.xml', [BlogController::class, 'sitemap'])->name('sitemap');

// The gallery has its own site. Old links to anything under /wedding still land here.
Route::view('/wedding', 'wedding')->name('wedding');
Route::get('/wedding/{path}', fn () => to_route('wedding'))->where('path', '.*');

// Sign-in happens at the identity provider, so /login is a redirect, not a form.
Route::get('/login', [SignInController::class, 'redirect'])->middleware('throttle:20,1,login')->name('login');
Route::get('/oauth/callback', [SignInController::class, 'callback'])->middleware('throttle:20,1,oauth-callback');
Route::post('/logout', [SignInController::class, 'logout'])->name('logout');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:edit-site'])->group(function (): void {
    Route::redirect('/', '/admin/posts');
    Route::resource('posts', PostController::class)->except('show');
    Route::post('/posts/{post}/publish', [PostController::class, 'publish'])->name('posts.publish');
    Route::post('/posts/{post}/unpublish', [PostController::class, 'unpublish'])->name('posts.unpublish');

    Route::get('/posts/{post}/editor', [DraftController::class, 'edit'])->name('posts.editor');
    Route::put('/posts/{post}/draft', [DraftController::class, 'update'])->name('posts.draft');

    Route::scopeBindings()->group(function (): void {
        Route::get('/posts/{post}/versions/{version}', [PostVersionController::class, 'show'])->name('posts.versions.show');
        Route::post('/posts/{post}/versions/{version}/restore', [PostVersionController::class, 'restore'])->name('posts.versions.restore');
    });
});

// Last, because categories sit at the top level: /14ers, /skiing and so on.
Route::get('/{category}', [BlogController::class, 'category'])
    ->whereIn('category', array_keys(config('site.categories')))
    ->name('category');
