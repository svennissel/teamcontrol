<?php
/**
 * Einstellungen, die der Vereinsadmin unter Admin → Konfiguration ändern kann.
 *
 * Gespeichert in der Schlüssel/Wert-Tabelle meta_info (Schlüssel mit Präfix „setting_“), die es in jeder Installation
 * gibt. Fehlt ein Eintrag, gilt der Standardwert. Technische Werte (Datenbank, CSRF-Schlüssel, Zeitzone,
 * Cookie-Lebensdauer) bleiben in config.php.
 */
require_once __DIR__ . '/db.php';

const SETTING_PREFIX = 'setting_';

/**
 * Alle einstellbaren Werte mit Beschriftung, Einheit, Standardwert und erlaubtem Bereich (ganze Zahlen).
 *
 * @return array<string, array{label: string, help: string, unit: string, default: int, min: int, max: int}>
 */
function settingDefinitions(): array {
    return [
        'match_visible_hours' => [
            'label' => 'Spiele nach Spielbeginn noch anzeigen',
            'help' => 'So lange bleibt ein Spiel nach dem Anpfiff in der Liste, z. B. um noch abzustimmen oder nachzusehen, wer da war.',
            'unit' => 'Stunden',
            'default' => 6,
            'min' => 0,
            'max' => 72,
        ],
        'training_visible_hours' => [
            'label' => 'Trainings nach Beginn noch anzeigen',
            'help' => 'So lange bleibt ein Training nach seinem Beginn in der Liste.',
            'unit' => 'Stunden',
            'default' => 6,
            'min' => 0,
            'max' => 72,
        ],
        'training_display_count' => [
            'label' => 'Angezeigte Termine je wöchentlichem Training',
            'help' => 'So viele kommende Termine einer Trainingsserie stehen in der Liste.',
            'unit' => 'Termine',
            'default' => defined('TRAINING_DISPLAY_COUNT') ? (int)TRAINING_DISPLAY_COUNT : 10,
            'min' => 1,
            'max' => 52,
        ],
    ];
}

/**
 * Aktuelle Werte aller Einstellungen (gespeicherter Wert oder Standardwert).
 *
 * @return array<string, int>
 */
function getSettings(): array {
    global $pdo;
    $stored = [];
    $stmt = $pdo->prepare("SELECT `key`, `value` FROM meta_info WHERE `key` LIKE ?");
    $stmt->execute([SETTING_PREFIX . '%']);
    foreach ($stmt->fetchAll() as $row) {
        $stored[substr($row['key'], strlen(SETTING_PREFIX))] = $row['value'];
    }

    $values = [];
    foreach (settingDefinitions() as $key => $def) {
        $value = $stored[$key] ?? null;
        $values[$key] = isValidSettingValue($value, $def) ? (int)$value : $def['default'];
    }
    return $values;
}

/** Wert einer einzelnen Einstellung. */
function getSetting(string $key): int {
    $settings = getSettings();
    if (!array_key_exists($key, $settings)) {
        throw new InvalidArgumentException("Unbekannte Einstellung: $key");
    }
    return $settings[$key];
}

/** Ganze Zahl im erlaubten Bereich? */
function isValidSettingValue(mixed $value, array $def): bool {
    if (is_int($value)) {
        $value = (string)$value;
    }
    if (!is_string($value) || !preg_match('/^-?\d+$/', trim($value))) {
        return false;
    }
    $number = (int)$value;
    return $number >= $def['min'] && $number <= $def['max'];
}

/**
 * Speichert die übergebenen Einstellungen. Ist ein Wert ungültig, wird nichts gespeichert.
 *
 * @param array $input Schlüssel => Wert (z. B. aus $_POST['settings'])
 * @return array<string, string> Fehlermeldungen je Schlüssel; leer bei Erfolg
 */
function saveSettings(array $input): array {
    global $pdo;
    $errors = [];
    $values = [];
    foreach (settingDefinitions() as $key => $def) {
        if (!array_key_exists($key, $input)) {
            continue;
        }
        if (!isValidSettingValue($input[$key], $def)) {
            $errors[$key] = sprintf('%s: bitte eine ganze Zahl von %d bis %d eingeben.', $def['label'], $def['min'], $def['max']);
            continue;
        }
        $values[$key] = (int)trim((string)$input[$key]);
    }
    if ($errors) {
        return $errors;
    }

    runInTransaction(function () use ($pdo, $values) {
        $delete = $pdo->prepare("DELETE FROM meta_info WHERE `key` = ?");
        $insert = $pdo->prepare("INSERT INTO meta_info (`key`, `value`) VALUES (?, ?)");
        foreach ($values as $key => $value) {
            $delete->execute([SETTING_PREFIX . $key]);
            $insert->execute([SETTING_PREFIX . $key, (string)$value]);
        }
    });
    return [];
}
