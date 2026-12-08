<?php

/**
 * Hängt an den Pfad einer statischen Datei (CSS, JS) einen Prüfwert ihres Inhalts an, z. B. css/style.css?v=1a2b3c4d.
 * Ändert sich die Datei (neue Version veröffentlicht), ändert sich die URL und der Browser lädt sie neu, statt die
 * alte Fassung aus dem Cache zu nehmen.
 *
 * @param string $path Pfad relativ zu public/
 * @return string Pfad mit Prüfwert; unverändert, wenn die Datei nicht existiert
 */
function assetUrl(string $path): string {
    $file = __DIR__ . '/../' . ltrim($path, '/');
    $hash = is_file($file) ? md5_file($file) : false;
    return $hash === false ? $path : $path . '?v=' . substr($hash, 0, 8);
}
