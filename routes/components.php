<?php

use App\Http\Controllers\Admin\LayoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('components')->name('components.')->controller(LayoutController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/{part}', 'edit')->name('edit');
    Route::put('/{part}', 'update')->name('update');
    Route::post('/{part}/publish', 'publish')->name('publish');
    Route::post('/{part}/restore/{version}', 'restore')->whereNumber('version')->name('restore');
    Route::post('/{archived}/recover', 'recover')->whereNumber('archived')->name('recover');
    Route::delete('/{part}', 'destroy')->name('destroy');
});
