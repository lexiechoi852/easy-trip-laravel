<?php

use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AttractionController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\ScheduleItemController;
use App\Http\Controllers\TripItemController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Ids that the database cannot hold are "not found" instead of a server error.
$ids = array_fill_keys(['id', 'trip', 'trip_item', 'schedule_item'], '[0-9]{1,18}');

Route::middleware('auth:sanctum')->where($ids)->group(function () {
    Route::post('logout',  [UserController::class, 'logout']);

    Route::get('attractions', [AttractionController::class, 'index']);

    Route::apiResource('trips', TripController::class);
    
    Route::get('trips/user/{id}', [TripController::class, 'getForUser']);

    Route::get('trips/{id}/items', [TripItemController::class, 'getAllForTrip']);
    
    Route::get('schedule-items/trip/{id}', [ScheduleItemController::class, 'getForTrip']);
    
    Route::apiResource('schedule-items', ScheduleItemController::class)->only(['store', 'destroy']);
    
    Route::get('trip-items/trip/{id}', [TripItemController::class, 'getForTrip']);
    
    Route::apiResource('trip-items', TripItemController::class)->only(['store', 'update', 'destroy']);
});

Route::post('signup',  [UserController::class, 'store']);

Route::post('login',  [UserController::class, 'login']);

