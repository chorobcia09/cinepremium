<?php

/*
 * Wspólny start procesów potomnych testów współbieżności.
 * Wywołanie: [$app, $args, $wait] = require __DIR__.'/parallel_boot.php';
 * argv: skrypt katalogSynchronizacji indeks ...argumenty
 *   $wait() – oznacza gotowość (ready-{indeks}) i czeka na plik „go”, żeby wszystkie procesy ruszyły naraz.
 */

use Illuminate\Contracts\Console\Kernel;

[, $syncDir, $index] = $argv;
$args = array_slice($argv, 3);

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$wait = function () use ($syncDir, $index): void {
    touch("{$syncDir}/ready-{$index}");
    while (! file_exists("{$syncDir}/go")) {
        usleep(100);
    }
};

return [$app, $args, $wait];
