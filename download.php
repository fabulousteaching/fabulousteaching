<?php
/**
 * Liefert geschützte Dateien aus daten/dateien/ – nur nach dem Login.
 * Aufruf: download.php?datei=arbeitsblatt.pdf
 *
 * Mitglieder bekommen nur Materialien «nur nach dem Login». Gekaufte Materialien gibt es
 * über kauf-download.php; die Administratorin darf alles herunterladen (zum Prüfen).
 */
require __DIR__ . '/inc/start.php';
login_erforderlich();

$name = basename((string) ($_GET['datei'] ?? ''));
$pfad = realpath(GESCHUETZT_ORDNER . '/' . $name);
$ordner = realpath(GESCHUETZT_ORDNER);
$material = $name !== '' ? material_zur_datei($name) : null;
$erlaubt = ist_admin() || ($material !== null && $material['nur_angemeldet'] && $material['preis'] === 0);

if (!$erlaubt || $name === '' || $name[0] === '.' || !$pfad || !$ordner || !str_starts_with($pfad, $ordner . DIRECTORY_SEPARATOR) || !is_file($pfad)) {
    http_response_code(404);
    $seite = 'materialien';
    $titel = 'Datei nicht gefunden';
    require __DIR__ . '/inc/kopf.php';
    echo '<section class="abschnitt"><div class="huelle"><div class="leer">' . icon('file-text')
        . '<h3>Datei nicht gefunden</h3><p>Diese Datei gibt es (noch) nicht.</p>'
        . '<a class="knopf knopf-klein knopf-hell" href="bereich.php">Zurück zu meinem Bereich</a></div></div></section>';
    require __DIR__ . '/inc/fuss.php';
    exit;
}

datei_senden($pfad, $material !== null && $material['datei_name'] !== '' ? $material['datei_name'] : $name);
