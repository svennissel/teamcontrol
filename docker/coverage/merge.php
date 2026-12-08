<?php

declare(strict_types=1);

// Führt die Testabdeckung aller Tests zusammen (./dev.sh coverage): PHPUnit (var/coverage/php-unit.cov) und jeden
// Request der E2E-Tests (var/coverage/php-e2e/*.cov, siehe prepend.php).
// Ergebnis: HTML-Bericht var/coverage/html/, Übersicht je Datei auf der Konsole.
// Exit 1, wenn eine Datei unter der Mindestabdeckung liegt (Umgebungsvariable COVERAGE_MIN, Standard 80).
// COVERAGE_UNCOVERED=1 listet für diese Dateien zusätzlich die nicht ausgeführten Zeilen auf.
//
//   php docker/coverage/merge.php

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Node\File;
use SebastianBergmann\CodeCoverage\Report\Html\Facade as HtmlReport;

ini_set('memory_limit', '-1');

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

$min = (float) (getenv('COVERAGE_MIN') ?: 80);
$unit = $root . '/var/coverage/php-unit.cov';
$e2e = glob($root . '/var/coverage/php-e2e/*.cov') ?: [];
if (!is_file($unit)) {
    fwrite(STDERR, "PHPUnit-Abdeckung fehlt: var/coverage/php-unit.cov\n");
    exit(1);
}

/** @var CodeCoverage $merged */
$merged = require $unit;
foreach ($e2e as $file) {
    $merged->merge(require $file);
}
// Alle gemessenen Dateien (auch ohne Ausführung) gehören in den Bericht
$merged->filter()->includeFiles((require __DIR__ . '/files.php')($root));
$merged->includeUncoveredFiles();

(new HtmlReport())->process($merged, $root . '/var/coverage/html');

$rows = [];
$executable = 0;
$executed = 0;
foreach ($merged->getReport() as $node) {
    if (!$node instanceof File) {
        continue;
    }
    $lines = $node->numberOfExecutableLines();
    $hit = $node->numberOfExecutedLines();
    $executable += $lines;
    $executed += $hit;
    $percent = $lines > 0 ? 100 * $hit / $lines : 100.0;
    $rows[] = [substr($node->pathAsString(), strlen($root) + 1), $hit, $lines, $percent];
}
usort($rows, static fn (array $a, array $b): int => $a[3] <=> $b[3] ?: strcmp($a[0], $b[0]));

$below = 0;
printf("%-40s %13s %8s\n", 'Datei', 'Zeilen', 'Abdeckung');
foreach ($rows as [$path, $hit, $lines, $percent]) {
    $mark = $percent + 1e-9 < $min ? '✘' : '✔';
    $below += $mark === '✘' ? 1 : 0;
    printf("%-40s %6d/%-6d %7.1f %% %s\n", $path, $hit, $lines, $percent, $mark);
}
if (getenv('COVERAGE_UNCOVERED')) {
    $lineCoverage = $merged->getData()->lineCoverage();
    foreach ($rows as [$path, , , $percent]) {
        if ($percent + 1e-9 >= $min) {
            continue;
        }
        $missing = array_keys(array_filter($lineCoverage[$root . '/' . $path] ?? [], static fn ($tests) => $tests === []));
        $ranges = [];
        foreach ($missing as $line) {
            $last = count($ranges) - 1;
            if ($last >= 0 && $ranges[$last][1] === $line - 1) {
                $ranges[$last][1] = $line;
            } else {
                $ranges[] = [$line, $line];
            }
        }
        printf("    %s: %s\n", $path, implode(', ', array_map(
            static fn (array $r): string => $r[0] === $r[1] ? (string) $r[0] : $r[0] . '-' . $r[1],
            $ranges
        )));
    }
}
printf("%-40s %6d/%-6d %7.1f %%\n", 'Gesamt', $executed, $executable, $executable ? 100 * $executed / $executable : 100);
printf("\n%d E2E-Messdateien + PHPUnit zusammengeführt, Bericht: var/coverage/html/index.html\n", count($e2e));
if ($below > 0) {
    printf("%d Datei(en) unter %.0f %%\n", $below, $min);
    exit(1);
}
