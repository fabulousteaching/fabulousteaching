<?php
/**
 * Verwaltung: ein Material direkt in der Bibliothek verschieben (Fächer und Unterkategorien).
 * Anfrage aus dem Fenster «Verschieben» auf der Kachel; Antwort als JSON mit der neuen Kachel.
 */
require __DIR__ . '/inc/start.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$antwort = function (int $code, array $daten) {
    http_response_code($code);
    exit(json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
};

if (!ist_admin()) {
    $antwort(403, ['ok' => false, 'fehler' => 'Bitte melde dich zuerst an.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_pruefen()) {
    $antwort(400, ['ok' => false, 'fehler' => 'Das Fenster ist abgelaufen. Bitte die Seite neu laden.']);
}

$inhalt      = inhalt_laden();
$faecher     = $inhalt['faecher'];
$materialien = $inhalt['materialien'];
$id          = (string) ($_POST['id'] ?? '');
$i           = null;
foreach ($materialien as $k => $m) {
    if ($m['id'] === $id) {
        $i = $k;
        break;
    }
}
if ($i === null) {
    $antwort(404, ['ok' => false, 'fehler' => 'Dieses Material gibt es nicht mehr. Bitte die Seite neu laden.']);
}

// gleich wie im Formular: Fächer in der Reihenfolge der Verwaltung, Unterkategorien nur der gewählten Fächer
$neu = array_values(array_intersect(array_keys($faecher), array_map('strval', (array) ($_POST['faecher'] ?? []))));
if (!$neu) {
    $antwort(400, ['ok' => false, 'fehler' => 'Bitte wähle mindestens ein Fach.']);
}
$erlaubt = [];
foreach ($neu as $fk) {
    foreach (fach_themen($faecher[$fk]) as $t) {
        $erlaubt[] = $fk . '/' . $t['schluessel'];
    }
}
$materialien[$i]['faecher']   = $neu;
$materialien[$i]['themen']    = array_values(array_intersect($erlaubt, array_map('strval', (array) ($_POST['themen'] ?? []))));
$materialien[$i]['geaendert'] = date('c');
if (!inhalt_speichern($faecher, $materialien)) {
    $antwort(500, ['ok' => false, 'fehler' => 'Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?']);
}

// Kachel wie in der Bibliothek (mit «Freebies», falls gratis)
[$mitFreebies, $alle] = freebies_dazu($faecher, $materialien);
$m = material_normalisieren($alle[$i]);
// neuer Platz in der thematischen Reihenfolge der Bibliothek (dort stehen nur veröffentlichte)
[, $rang] = materialien_ordnen(array_values(array_filter($alle, fn($x) => $x['status'] === 'veroeffentlicht')), $mitFreebies);
$ziel = array_map(fn($k) => $faecher[$k]['name'], $m['faecher']);
if ($themen = material_themen_namen($m, $faecher)) {
    $ziel[] = implode(', ', $themen);
}
$antwort(200, [
    'ok'     => true,
    'kachel' => material_kachel($m, $mitFreebies, true, $rang[$m['id']] ?? []),
    'raenge' => array_map('material_rang_text', $rang), // neue Plätze aller Kacheln (die übrigen rücken nach)
    'ziel'   => implode(' · ', $ziel),
]);
