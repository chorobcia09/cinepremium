<?php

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
