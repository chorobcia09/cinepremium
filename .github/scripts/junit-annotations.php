<?php

/*
 * Zamienia nieudane testy z raportu JUnit na adnotacje GitHub Actions (widoczne na stronie przebiegu i w pull requeście)
 * oraz na podsumowanie przebiegu. Użycie: php junit-annotations.php junit.xml
 */

[, $file] = $argv + [null, 'junit.xml'];
if (! is_file($file)) {
    echo "::warning title=Testy::Brak pliku {$file} (testy mogły nie wystartować)\n";
    exit(0);
}

$xml = simplexml_load_file($file);
$escape = fn (string $s) => str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $s);
// właściwości polecenia (np. title) wymagają dodatkowo znakowania ':' i ',' (inaczej '::' w nazwie testu kończy nagłówek)
$escapeProperty = fn (string $s) => str_replace([':', ','], ['%3A', '%2C'], $escape($s));

$failed = [];
foreach ($xml->xpath('//testcase[failure or error]') ?: [] as $case) {
    $problem = $case->failure[0] ?? $case->error[0];
    $message = trim(preg_replace('/\s+/', ' ', mb_substr((string) $problem, 0, 600)));
    $name = ((string) $case['class'] ?: (string) $case['classname']).'::'.(string) $case['name'];
    $failed[] = [$name, $message];
    printf("::error title=%s::%s\n", $escapeProperty($name), $escape($message));
}

if ($summary = getenv('GITHUB_STEP_SUMMARY')) {
    $out = "### Wyniki testów\n\nNieudane testy: **".count($failed)."**\n\n";
    foreach ($failed as [$name, $message]) {
        $out .= "- `{$name}`\n  - {$message}\n";
    }
    file_put_contents($summary, $out, FILE_APPEND);
}
