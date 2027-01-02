<?php

use App\Http\Controllers\AttractionDraftController;
use App\Http\Middleware\LocalOnly;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

// The page for choosing which imported attractions to publish. It has no login.
Route::middleware(LocalOnly::class)->group(function () {
    Route::get('/drafts', [AttractionDraftController::class, 'index']);
    Route::patch('/drafts/{draft}', [AttractionDraftController::class, 'update']);
});
