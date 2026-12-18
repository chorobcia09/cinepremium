<?php

/* Proces potomny (FR-TCK-09): skanuje ten sam bilet na własnym stanowisku. Argumenty: screeningId ticketCode. */

use App\Services\Ticket\EntryControlService;

[$app, [$screeningId, $code], $wait] = require __DIR__.'/parallel_boot.php';

$service = $app->make(EntryControlService::class);

$wait();

try {
    $outcome = $service->admit((int) $screeningId, $code);
    echo json_encode(['result' => $outcome->result->value, 'scannedAt' => $outcome->scannedAt?->toIso8601String()]);
} catch (Throwable $e) {
    echo json_encode(['result' => 'error', 'error' => get_class($e).': '.$e->getMessage()]);
}
