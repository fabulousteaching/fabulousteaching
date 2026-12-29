<?php
/**
 * Meldung von Payrexx (Webhook), sobald sich eine Zahlung ändert.
 * In Payrexx als Webhook eintragen: https://fabulousteaching.ch/zahlung-meldung.php (Format JSON oder PHP-Post).
 *
 * Dem Inhalt der Meldung wird nicht vertraut: Sie liefert nur die Bestellnummer (referenceId).
 * Ob bezahlt wurde, fragt die Website danach selbst bei Payrexx nach (bestellung_bestaetigen).
 * Fehler landen mit Ursache im Zahlungsprotokoll (Verwaltung → Zahlungen); Payrexx bekommt dann 500
 * und versucht es später nochmals.
 */
require __DIR__ . '/inc/start.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Nur POST';
    exit;
}

// Abbrüche (z. B. fehlende Funktion auf dem Server) mit Ursache protokollieren
register_shutdown_function(function (): void {
    $f = error_get_last();
    if ($f && ($f['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR))) {
        zahlung_log('Meldung von Payrexx: Abbruch – ' . $f['message'] . ' (' . basename((string) $f['file']) . ':' . $f['line'] . ')');
    }
});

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

if (!$nummern) {
    zahlung_log('Meldung von Payrexx ohne Bestellnummer der Website (z. B. «Test Transaktion senden»)');
}
try {
    foreach (array_keys($nummern) as $nr) {
        if (bestellung_laden($nr) === null) {
            zahlung_log($nr . ' Meldung von Payrexx: Bestellung gibt es hier nicht');
            continue;
        }
        $b = bestellung_bestaetigen($nr);
        zahlung_log($nr . ' Meldung von Payrexx, Bestellung jetzt: ' . ($b['status'] ?? '?')
            . (($b['status'] ?? '') === 'bezahlt' ? (!empty($b['mail']) ? ', E-Mail verschickt' : ', E-Mail noch nicht verschickt') : ''));
    }
} catch (Throwable $t) {
    zahlung_log('Meldung von Payrexx: Fehler – ' . get_class($t) . ': ' . $t->getMessage() . ' (' . basename($t->getFile()) . ':' . $t->getLine() . ')');
    http_response_code(500);
    echo 'Fehler';
    exit;
}

echo 'OK';
