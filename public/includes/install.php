<?php
/**
 * Hilfsfunktionen für den Installer (public/installer.php).
 */

/**
 * Setzt die Werte in config-template.php ein. Die Platzhalter stehen dort in einfachen Anführungszeichen
 * ('{DATABASE}'); sie werden durch var_export() ersetzt, damit Zeichen wie ' oder \ im Passwort keinen
 * PHP-Code erzeugen können.
 *
 * @param array<string, string> $values Platzhaltername ohne Klammern => Wert, z. B. ['DATABASE' => 'tc']
 */
function buildConfigFile(string $template, array $values): string {
    foreach ($values as $name => $value) {
        $template = str_replace("'{" . $name . "}'", var_export((string)$value, true), $template);
    }
    return $template;
}

/**
 * Schreibt die Konfiguration. Gibt eine Fehlermeldung zurück oder null bei Erfolg.
 */
function writeConfigFile(string $path, string $content): ?string {
    $dir = dirname($path);
    if (!is_writable($dir)) {
        return 'Das Verzeichnis ' . $dir . ' ist nicht beschreibbar. Bitte Schreibrechte setzen und erneut speichern.';
    }
    if (@file_put_contents($path, $content) === false) {
        return 'config.php konnte nicht geschrieben werden.';
    }
    return null;
}
