<?php
/**
 * Meldung von Payrexx (Webhook), sobald sich eine Zahlung ändert.
 * In Payrexx als Webhook eintragen: https://fabulousteaching.ch/zahlung-meldung.php (Format JSON oder PHP-Post).
 *
 * Dem Inhalt der Meldung wird nicht vertraut: Sie liefert nur die Bestellnummer (referenceId).
 * Ob bezahlt wurde, fragt die Website danach selbst bei Payrexx nach (bestellung_bestaetigen).
 */
require __DIR__ . '/inc/start.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Nur POST';
    exit;
}

$daten = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($daten)) {
    $daten = $_POST;
}
// Die Bestellnummer überall in der Meldung suchen (der Aufbau unterscheidet sich je nach Webhook-Version).
// Gefundene Nummern sind nur ein Hinweis: bezahlt ist erst, was Payrexx auf Nachfrage bestätigt.
$nummern = [];
$suchen = function ($wert, int $tiefe = 0) use (&$suchen, &$nummern): void {
    if ($tiefe > 8 || count($nummern) > 5) {
        return;
    }
    if (is_array($wert)) {
        foreach ($wert as $teil) {
            $suchen($teil, $tiefe + 1);
        }
    } elseif (is_string($wert) && preg_match('/^FT-\d{6}-[A-Z0-9]{5}$/', $wert)) {
        $nummern[$wert] = true;
    }
};
$suchen(is_array($daten) ? $daten : []);

foreach (array_keys($nummern) as $nr) {
    if (bestellung_laden($nr) !== null) {
        $b = bestellung_bestaetigen($nr);
        zahlung_log($nr . ' Meldung von Payrexx, Bestellung jetzt: ' . ($b['status'] ?? '?'));
    }
}

echo 'OK';
