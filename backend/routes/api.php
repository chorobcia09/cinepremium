<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\Admin\AdminAnalyticsController;
use App\Http\Controllers\Api\Admin\AdminHallController;
use App\Http\Controllers\Api\Admin\AdminMovieController;
use App\Http\Controllers\Api\Admin\AdminOrderController;
use App\Http\Controllers\Api\Admin\AdminPricingController;
use App\Http\Controllers\Api\Admin\AdminScreeningController;
use App\Http\Controllers\Api\Admin\AdminStaffController;
use App\Http\Controllers\Api\Admin\AdminTicketDeliveryController;
use App\Http\Controllers\Api\AdvisorController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\EntryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentNotificationController;
use App\Http\Controllers\Api\ScreeningController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Dev\FakeGatewayController;
use Illuminate\Routing\Middleware\ThrottleRequests;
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

// 3.0 Doradca filmowy AI – publiczny (goście i klienci); limit 20 wiadomości na minutę na rozmowę (NFR-BEZ-10)
Route::prefix('advisor/sessions')->group(function () {
    $id = '[a-f0-9]{40}';
    Route::post('/', [AdvisorController::class, 'open'])->middleware('throttle:advisor-session');
    Route::get('/{sessionId}', [AdvisorController::class, 'show'])->where('sessionId', $id);
    Route::delete('/{sessionId}', [AdvisorController::class, 'reset'])->where('sessionId', $id);
    Route::post('/{sessionId}/messages', [AdvisorController::class, 'message'])->where('sessionId', $id)->middleware('throttle:advisor');
    Route::post('/{sessionId}/clicks', [AdvisorController::class, 'click'])->where('sessionId', $id);
});

// 7.0 Analityka – zdarzenie wizyty z frontu (F41), anonimowe
Route::post('/analytics/events', [AnalyticsController::class, 'store']);

// 4.0 Rezerwacja i zamówienia – tylko Klient (5.3)
Route::middleware(['auth:sanctum', 'role:client'])->group(function () {
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order');
    Route::post('/orders/{order}/payments', [OrderController::class, 'retryPayment'])->whereNumber('order');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order');
});

// 6.0 Bilety PDF i kontrola QR
Route::middleware(['auth:sanctum', 'role:client'])->get('/tickets', [TicketController::class, 'index']);   // FR-TCK-01…05
Route::middleware(['auth:sanctum', 'role:client,admin'])->group(function () {                              // ŻĄDANIE BILETÓW: Klient własne, Administrator dowolne
    Route::get('/orders/{order}/tickets/pdf', [TicketController::class, 'pdf'])->whereNumber('order');
    Route::post('/orders/{order}/tickets/resend', [TicketController::class, 'resend'])->whereNumber('order');
});
Route::prefix('entry')->middleware(['auth:sanctum', 'role:entry_staff'])->group(function () {              // skaner: tylko Obsługa wejścia (NFR-BEZ-07)
    Route::get('/screenings', [EntryController::class, 'screenings']);
    Route::post('/verify', [EntryController::class, 'verify']);
    Route::post('/admit', [EntryController::class, 'admit']);
});

// 5.0 Webhooki Przelewy24 – podpis i adres IP zamiast tokenu (NFR-BEZ-06); bez limitu 60/min (ruch operatora)
Route::withoutMiddleware(ThrottleRequests::class.':api')->group(function () {
    Route::post('/payments/p24/notification', [PaymentNotificationController::class, 'payment']);
    Route::post('/refunds/p24/notification', [PaymentNotificationController::class, 'refund']);
});

// 5.4 Rejestr zamówień, ręczny zwrot i rozliczenie – tylko Administrator (5.3)
Route::prefix('admin')->middleware(['auth:sanctum', 'role:admin'])->group(function () {
    // 2.0 Sale i pula (FR-ADM-01), cennik (FR-ADM-02), filmy (FR-ADM-03), seanse (FR-ADM-04)
    Route::get('/halls', [AdminHallController::class, 'index']);
    Route::post('/halls', [AdminHallController::class, 'store']);
    Route::get('/halls/{hall}', [AdminHallController::class, 'show'])->whereNumber('hall');
    Route::put('/halls/{hall}', [AdminHallController::class, 'update'])->whereNumber('hall');
    Route::put('/halls/{hall}/seats', [AdminHallController::class, 'syncSeats'])->whereNumber('hall');
    Route::patch('/halls/{hall}/seats/{seat}', [AdminHallController::class, 'updateSeat'])->whereNumber(['hall', 'seat']);
    Route::get('/pricing-zones', [AdminPricingController::class, 'index']);
    Route::put('/pricing-zones/{code}', [AdminPricingController::class, 'update']);
    Route::get('/movies', [AdminMovieController::class, 'index']);
    Route::post('/movies', [AdminMovieController::class, 'store']);
    Route::get('/movies/{movie}', [AdminMovieController::class, 'show'])->whereNumber('movie');
    Route::put('/movies/{movie}', [AdminMovieController::class, 'update'])->whereNumber('movie');
    Route::delete('/movies/{movie}', [AdminMovieController::class, 'destroy'])->whereNumber('movie');
    Route::get('/screenings', [AdminScreeningController::class, 'index']);
    Route::post('/screenings', [AdminScreeningController::class, 'store']);
    Route::get('/screenings/{screening}', [AdminScreeningController::class, 'show'])->whereNumber('screening');
    Route::put('/screenings/{screening}', [AdminScreeningController::class, 'update'])->whereNumber('screening');
    Route::post('/screenings/{screening}/cancel', [AdminScreeningController::class, 'cancel'])->whereNumber('screening');
    // 1.0 Konta personelu (FR-ADM-06)
    Route::get('/staff', [AdminStaffController::class, 'index']);
    Route::post('/staff', [AdminStaffController::class, 'store']);
    Route::post('/staff/{user}/deactivate', [AdminStaffController::class, 'deactivate'])->whereNumber('user');
    // 7.0 Raport kasowy (FR-ADM-08) i pulpit KPI (FR-ADM-07)
    Route::get('/box-office-reports', [AdminAnalyticsController::class, 'index']);
    Route::get('/box-office-reports/{date}', [AdminAnalyticsController::class, 'show']);
    Route::put('/box-office-reports/{date}', [AdminAnalyticsController::class, 'upsert']);
    Route::get('/kpi', [AdminAnalyticsController::class, 'kpi']);
    Route::get('/ticket-deliveries', [AdminTicketDeliveryController::class, 'index']);   // 6.0 STATUS WYSYŁEK (FR-ADM-05)
    Route::get('/orders', [AdminOrderController::class, 'index']);
    Route::post('/orders/{order}/refund', [AdminOrderController::class, 'refund'])->whereNumber('order');
    Route::post('/refunds/{refund}/settle', [AdminOrderController::class, 'settle'])->whereNumber('refund');
});

// Symulator strony płatności – wyłącznie sterownik fake poza produkcją
if (config('services.przelewy24.driver') === 'fake' && ! app()->isProduction()) {
    Route::get('/dev/p24/pay/{sessionId}', [FakeGatewayController::class, 'show']);
    Route::post('/dev/p24/pay/{sessionId}', [FakeGatewayController::class, 'pay']);
}
