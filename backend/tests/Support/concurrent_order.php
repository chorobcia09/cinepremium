<?php

/* Proces potomny (NFR-NIE-01): składa zamówienie na wskazany fotel. Argumenty: userId screeningId seatId. */

use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\Reservation\ReservationService;

[$app, [$userId, $screeningId, $seatId], $wait] = require __DIR__.'/parallel_boot.php';

$user = User::findOrFail((int) $userId);
$service = $app->make(ReservationService::class);

$wait();

try {
    $service->placeOrder($user, (int) $screeningId, [(int) $seatId]);
    echo json_encode(['ok' => true]);
} catch (ApiException $e) {
    echo json_encode(['ok' => false, 'status' => $e->status, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'status' => 500, 'error' => get_class($e).': '.$e->getMessage()]);
}
