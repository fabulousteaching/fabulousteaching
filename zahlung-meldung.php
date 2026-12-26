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
$t = is_array($daten['transaction'] ?? null) ? $daten['transaction'] : $daten;
$nr = (string) ($t['referenceId'] ?? ($t['invoice']['referenceId'] ?? ''));

if (bestellung_pfad($nr) !== null && bestellung_laden($nr) !== null) {
    $b = bestellung_bestaetigen($nr);
    zahlung_log($nr . ' Meldung von Payrexx (' . preg_replace('/[^a-z_-]/', '', (string) ($t['status'] ?? '?')) . '), Bestellung jetzt: ' . ($b['status'] ?? '?'));
}

echo 'OK';
