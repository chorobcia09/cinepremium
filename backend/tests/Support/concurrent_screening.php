<?php

/* Proces potomny (FR-ADM-04, Z13): zapis seansu kolidującego z pozostałymi. Argumenty: movieId hallId początek(ISO 8601). */

use App\Exceptions\ApiException;
use App\Services\Catalog\ScreeningAdminService;

[$app, [$movieId, $hallId, $startsAt], $wait] = require __DIR__.'/parallel_boot.php';

$service = $app->make(ScreeningAdminService::class);

$wait();

try {
    $service->create(['movieId' => (int) $movieId, 'hallId' => (int) $hallId, 'startsAt' => $startsAt]);
    echo json_encode(['ok' => true]);
} catch (ApiException $e) {
    echo json_encode(['ok' => false, 'status' => $e->status, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'status' => 500, 'error' => get_class($e).': '.$e->getMessage()]);
}
