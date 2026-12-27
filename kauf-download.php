<?php
/**
 * Download eines gekauften Materials.
 * Aufruf: kauf-download.php?nr=FT-…&k=<Schlüssel>&m=<Material-ID>
 * Nur für bezahlte Bestellungen, innerhalb der Frist und bis zur Höchstzahl an Downloads.
 */
require __DIR__ . '/inc/start.php';

$nr = (string) ($_GET['nr'] ?? '');
$k  = (string) ($_GET['k'] ?? '');
$id = (string) ($_GET['m'] ?? '');

function kauf_download_fehler(string $text, string $zurueck): void
{
    http_response_code(404);
    $seite = 'warenkorb';
    $titel = 'Download nicht möglich';
    $noindex = true;
    require __DIR__ . '/inc/kopf.php';
    echo '<section class="abschnitt"><div class="huelle"><div class="leer">' . icon('file-text')
        . '<h3>Download nicht möglich</h3><p>' . e($text) . '</p>'
        . ($zurueck !== '' ? '<a class="knopf knopf-klein knopf-hell" href="' . e($zurueck) . '">Zurück zur Bestellung</a>' : '')
        . '</div></div></section>';
    require __DIR__ . '/inc/fuss.php';
    exit;
}

$b = bestellung_laden($nr);
if (!bestellung_schluessel_ok($b, $k)) {
    kauf_download_fehler('Diese Bestellung gibt es nicht. Bitte öffne den Link aus deiner E-Mail noch einmal.', '');
}
$zurueck = 'bestellung.php?nr=' . rawurlencode($nr) . '&k=' . rawurlencode($k);
if ($b['status'] !== 'bezahlt') {
    kauf_download_fehler('Die Zahlung für diese Bestellung ist noch nicht bestätigt.', $zurueck);
}
if (time() > bestellung_gueltig_bis($b)) {
    kauf_download_fehler('Die Download-Frist für diese Bestellung ist abgelaufen.', $zurueck);
}
$position = null;
foreach ($b['positionen'] as $p) {
    if ($p['id'] === $id) {
        $position = $p;
    }
}
if ($position === null) {
    kauf_download_fehler('Dieses Material gehört nicht zu deiner Bestellung.', $zurueck);
}

// Aktuelle Dateien des Materials (so gibt es auch verbesserte Fassungen); sonst die Datei vom Kaufzeitpunkt
$alle = inhalt_laden()['materialien'];
$i = material_finden($alle, $id);
$material = $i !== null ? $alle[$i] : null;
$vorhanden = $material !== null ? material_lieferdateien($material, $alle) : []; // Paket: auch die enthaltenen Materialien
if (!$vorhanden && (string) ($position['datei'] ?? '') !== '') {
    $alt = GESCHUETZT_ORDNER . '/' . basename((string) $position['datei']);
    $echt = realpath($alt);
    $o = realpath(GESCHUETZT_ORDNER);
    if ($echt && $o && str_starts_with($echt, $o . DIRECTORY_SEPARATOR) && is_file($echt)) {
        $vorhanden = [[$echt, datei_slug((string) $position['titel']) . '.' . pathinfo($echt, PATHINFO_EXTENSION)]];
    }
}
if (!$vorhanden) {
    zahlung_log($nr . ' Datei für ' . $id . ' fehlt auf dem Server');
    kauf_download_fehler('Die Datei ist gerade nicht verfügbar. Bitte melde dich, dann schicke ich sie dir.', $zurueck);
}

// Zählen (gesperrt, damit gleichzeitige Downloads richtig gezählt werden)
$lock = @fopen((string) bestellung_pfad($nr) . '.lock', 'c');
if ($lock) {
    flock($lock, LOCK_EX);
}
$b = bestellung_laden($nr);
$zaehler = (array) ($b['downloads'] ?? []);
$bisher = (int) ($zaehler[$id] ?? 0);
if ($bisher >= DOWNLOAD_MAX) {
    if ($lock) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    kauf_download_fehler('Du hast diese Datei schon ' . DOWNLOAD_MAX . ' Mal heruntergeladen.', $zurueck);
}
$zaehler[$id] = $bisher + 1;
$b['downloads'] = $zaehler;
bestellung_speichern($b);
if ($lock) {
    flock($lock, LOCK_UN);
    fclose($lock);
}

material_dateien_senden($material ?? ['titel' => (string) $position['titel']], $vorhanden);
