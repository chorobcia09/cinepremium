<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MovieController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\ShowSeatController;
use App\Http\Controllers\ReservationController;
use App\Models\Movie;
use App\Http\Controllers\TicketController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/movies/hero', [MovieController::class, 'getHero']);
Route::get('/movies/now-playing', [MovieController::class, 'getNowPlaying']);
Route::get('/movies/upcoming', [MovieController::class, 'getUpcoming']);
Route::get('/movies/{id}', [MovieController::class, 'show']);
Route::get('/movies/{moveId}/shows', [MovieController::class, 'getShows']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/reservations', [ReservationController::class, 'store']);
    Route::get('/user/tickets/active', [TicketController::class, 'getActiveTickets']);
});

Route::get('/shows/{showId}/seats', [ShowSeatController::class, 'getSeatsForShow']);