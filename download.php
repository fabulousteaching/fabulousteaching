<?php
/**
 * Dateien eines Materials herunterladen – unter dem Originalnamen; mehrere Dateien als ZIP.
 *
 *   download.php?material=<ID>  Gratis-Materialien für alle; «nur nach dem Login» nach dem Login.
 *                               Gekaufte Materialien gibt es über kauf-download.php;
 *                               die Administratorin darf alles herunterladen (zum Prüfen).
 *   download.php?datei=<Name>   ältere Links auf eine einzelne geschützte Datei (nur nach dem Login)
 */
require __DIR__ . '/inc/start.php';

function download_nicht_gefunden(): void
{
    http_response_code(404);
    $seite = 'materialien';
    $titel = 'Datei nicht gefunden';
    $noindex = true;
    require __DIR__ . '/inc/kopf.php';
    echo '<section class="abschnitt"><div class="huelle"><div class="leer">' . icon('file-text')
        . '<h3>Datei nicht gefunden</h3><p>Diese Datei gibt es (noch) nicht.</p>'
        . '<a class="knopf knopf-klein knopf-hell" href="unterrichtsmaterialien.php">Zu den Unterrichtsmaterialien</a></div></div></section>';
    require __DIR__ . '/inc/fuss.php';
    exit;
}

// ---------- Ganzes Material ----------
if (isset($_GET['material'])) {
    $alle = inhalt_laden()['materialien'];
    $i = material_finden($alle, (string) $_GET['material']);
    $m = $i !== null ? $alle[$i] : null;
    $admin = ist_admin();
    if ($m === null || (!$admin && ($m['status'] !== 'veroeffentlicht' || $m['preis'] > 0))) {
        download_nicht_gefunden();
    }
    if ($m['nur_angemeldet'] && !$admin) {
        login_erforderlich();
    }
    $vorhanden = material_lieferdateien($m, $alle); // Paket ohne eigene Dateien: die der enthaltenen Materialien
    if (!$vorhanden) {
        download_nicht_gefunden();
    }
    material_dateien_senden($m, $vorhanden);
}

// ---------- Einzelne geschützte Datei (ältere Links) ----------
login_erforderlich();
$name = basename((string) ($_GET['datei'] ?? ''));
$pfad = realpath(GESCHUETZT_ORDNER . '/' . $name);
$ordner = realpath(GESCHUETZT_ORDNER);
$material = $name !== '' ? material_zur_datei($name) : null;
$erlaubt = ist_admin() || ($material !== null && $material['nur_angemeldet'] && $material['preis'] === 0);

if (!$erlaubt || $name === '' || $name[0] === '.' || !$pfad || !$ordner || !str_starts_with($pfad, $ordner . DIRECTORY_SEPARATOR) || !is_file($pfad)) {
    download_nicht_gefunden();
}
$anzeige = $name;
foreach ($material['dateien'] ?? [] as $t) {
    if (basename($t['datei']) === $name) {
        $anzeige = $t['datei_name'];
    }
}
datei_senden($pfad, $anzeige);
