<?php

/*
 * Bramka pokrycia kodu (NFR-UTR-03: całość ≥ 60%, rdzeń ≥ 80%). Czyta raport Clover z PHPUnit i kończy się błędem,
 * gdy pokrycie instrukcji w katalogu app/ spadnie poniżej progu.
 * Użycie: php coverage-gate.php coverage.xml 80
 */

[, $file, $threshold] = $argv + [null, 'coverage.xml', '80'];

if (! is_file($file)) {
    fwrite(STDERR, "Brak pliku {$file}\n");
    exit(2);
}

$xml = simplexml_load_file($file);
$metrics = $xml->project->metrics ?? null;
if ($metrics === null || (int) $metrics['statements'] === 0) {
    fwrite(STDERR, "Raport nie zawiera metryk pokrycia\n");
    exit(2);
}

$total = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percent = round(100 * $covered / $total, 2);

$line = sprintf('Pokrycie instrukcji: %.2f%% (%d/%d), próg %s%%', $percent, $covered, $total, $threshold);
echo $line.PHP_EOL;
if ($summary = getenv('GITHUB_STEP_SUMMARY')) {
    file_put_contents($summary, "### Pokrycie testami\n\n{$line}\n", FILE_APPEND);
}

exit($percent + 0.0001 >= (float) $threshold ? 0 : 1);
