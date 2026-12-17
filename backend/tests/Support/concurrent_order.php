<?php

/*
 * Proces potomny testu współbieżności (NFR-NIE-01): składa zamówienie na wskazany fotel w prawdziwej bazie.
 * Argumenty: userId screeningId seatId katalogSynchronizacji indeks.
 * Synchronizacja: plik ready-{indeks} = proces uruchomiony, plik go = start wszystkich naraz.
 */

use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\Reservation\ReservationService;
use Illuminate\Contracts\Console\Kernel;

[, $userId, $screeningId, $seatId, $dir, $index] = $argv;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$user = User::findOrFail((int) $userId);
$service = $app->make(ReservationService::class);

touch("{$dir}/ready-{$index}");
while (! file_exists("{$dir}/go")) {
    usleep(100);
}

try {
    $service->placeOrder($user, (int) $screeningId, [(int) $seatId]);
    echo json_encode(['ok' => true]);
} catch (ApiException $e) {
    echo json_encode(['ok' => false, 'status' => $e->status, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'status' => 500, 'error' => get_class($e).': '.$e->getMessage()]);
}
