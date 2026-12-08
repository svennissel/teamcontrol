<?php

declare(strict_types=1);

// Dateien, deren Testabdeckung gemessen wird: alle PHP-Dateien unter public/ außer der lokalen Konfiguration
// und ihrer Vorlage. Dieselbe Auswahl wie <source> in phpunit.xml.
return static function (string $root): array {
    $excluded = [$root . '/public/config.php', $root . '/public/config-template.php'];
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/public', FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        /** @var SplFileInfo $file */
        if ($file->getExtension() === 'php' && !in_array($file->getPathname(), $excluded, true)) {
            $files[] = $file->getPathname();
        }
    }
    sort($files);
    return $files;
};
