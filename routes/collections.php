<?php

use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\CollectionLayoutController;
use App\Http\Controllers\Admin\CollectionTransferController;
use Illuminate\Support\Facades\Route;

Route::prefix('collections')->name('collections.')->controller(CollectionController::class)->scopeBindings()->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/{collection}/fields', 'fields')->name('fields');
    Route::put('/{collection}/fields', 'saveFields')->name('fields.update');
    Route::get('/{collection}/items', 'items')->name('items');
    Route::get('/{collection}/drafts', 'drafts')->name('drafts');
    Route::post('/{collection}/drafts', 'publishDrafts')->name('drafts.publish');
    Route::get('/{collection}/items/new', 'create')->name('items.create');
    Route::post('/{collection}/items', 'storeItem')->name('items.store');
    Route::get('/{collection}/items/{item}', 'edit')->name('items.edit');
    Route::put('/{collection}/items/{item}', 'saveItem')->name('items.update');
    Route::get('/{collection}/review/{item?}', 'review')->name('review');
    Route::post('/{collection}/review/{item?}', 'apply')->name('apply');
});

Route::prefix('collections/{collection}')->name('collections.')->controller(CollectionTransferController::class)->group(function (): void {
    Route::get('transfer', 'index')->name('transfer');
    Route::get('export/{format}', 'export')->whereIn('format', ['csv', 'json'])->name('export');
    Route::post('transfer', 'preview')->name('import.preview');
    Route::post('transfer/apply', 'apply')->name('import.apply');
});
Route::get('collections/{collection}/layout', [CollectionLayoutController::class, 'show'])->name('collections.layout');
Route::post('collections/{collection}/layout', [CollectionLayoutController::class, 'write'])->name('collections.layout.write');
