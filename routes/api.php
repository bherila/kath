<?php

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\CmsMcpController;
use Illuminate\Support\Facades\Route;

Route::match(['POST', 'DELETE', 'OPTIONS'], 'v1/mcp', [CmsMcpController::class, 'serve'])->middleware('throttle:60,1,cms-mcp');
