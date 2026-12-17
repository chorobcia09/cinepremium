<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ScreeningController;
use Illuminate\Support\Facades\Route;

/*
| API CinePremium – kontrakt: docs/api/frontend-contract.md.
*/

// 2.0 Repertuar, sale i pula – publiczne (FR-MOV-06, FR-SHW-05, FR-SEAT-06)
Route::get('/home', [CatalogController::class, 'home']);
Route::get('/movies', [CatalogController::class, 'index']);
Route::get('/movies/{movie}', [CatalogController::class, 'show'])->whereNumber('movie');
Route::get('/movies/{movie}/screenings', [CatalogController::class, 'screenings'])->whereNumber('movie');
Route::get('/screenings/{screening}', [ScreeningController::class, 'show'])->whereNumber('screening');
Route::get('/screenings/{screening}/seats', [ScreeningController::class, 'seats'])->whereNumber('screening');

// 1.0 Konta i prawa RODO (PSPEC 1.0)
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login'); // NFR-BEZ-09
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AccountController::class, 'show']);

    Route::middleware('role:client')->group(function () {
        Route::patch('/me', [AccountController::class, 'update']);          // FR-AUTH-11
        Route::get('/me/export', [AccountController::class, 'export']);     // FR-AUTH-13
        Route::delete('/me', [AccountController::class, 'destroy']);        // FR-AUTH-14
    });
});
