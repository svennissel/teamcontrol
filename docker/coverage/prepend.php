<?php

declare(strict_types=1);

// Testabdeckung der E2E-Tests (./dev.sh coverage, docker-compose.coverage.yml): jeder Request an den Container
// php-e2e zeichnet die ausgeführten Zeilen unter public/ auf und schreibt sie nach var/coverage/php-e2e/.
// Wird nie ausgeliefert; nur über docker/coverage/coverage.ini (auto_prepend_file) in Coverage-Läufen geladen.

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\PHP;

(static function (): void {
    $root = dirname(__DIR__, 2);
    $vendor = $root . '/vendor/composer';
    if (!is_file($vendor . '/ClassLoader.php')) {
        return;
    }
    // Composer-Autoloader ohne die "files" aus composer.json (functions.php, db.php, auth.php):
    // die bindet die Anwendung selbst ein.
    require_once $vendor . '/ClassLoader.php';
    $loader = new Composer\Autoload\ClassLoader($root . '/vendor');
    $loader->addClassMap(require $vendor . '/autoload_classmap.php');
    foreach (require $vendor . '/autoload_psr4.php' as $prefix => $paths) {
        $loader->setPsr4($prefix, $paths);
    }
    foreach (require $vendor . '/autoload_namespaces.php' as $prefix => $paths) {
        $loader->set($prefix, $paths);
    }
    $loader->register();
    if (!class_exists(CodeCoverage::class)) {
        return;
    }

    $filter = new Filter();
    $filter->includeFiles((require __DIR__ . '/files.php')($root));

    $coverage = new CodeCoverage((new Selector())->forLineCoverage($filter), $filter);
    $coverage->excludeUncoveredFiles(); // nicht ausgeführte Dateien kommen aus dem PHPUnit-Lauf
    $coverage->cacheStaticAnalysis($root . '/var/coverage/cache');
    $coverage->start('E2E');

    register_shutdown_function(static function () use ($coverage, $root): void {
        $coverage->stop();
        $directory = $root . '/var/coverage/php-e2e';
        if (!is_dir($directory)) {
            @mkdir($directory, 0777, true);
        }
        (new PHP())->process($coverage, $directory . '/' . bin2hex(random_bytes(8)) . '.cov');
    });
})();
