<?php
/**
 * Ein Material mit allen Angaben: Beschreibung, Dateien, Einblick in die Seiten, Kauf- oder Download-Knopf.
 *   material.php?id=<ID>            ganze Seite (zum Teilen und für Suchmaschinen)
 *   material.php?id=<ID>&fenster=1  nur der Inhalt – für das Fenster in der Übersicht
 */
require __DIR__ . '/inc/start.php';

$inhalt = inhalt_laden();
$i = material_finden($inhalt['materialien'], (string) ($_GET['id'] ?? ''));
$m = $i !== null ? $inhalt['materialien'][$i] : null;
$admin = ist_admin();
$sichtbar = $m !== null && ($admin || ($m['status'] === 'veroeffentlicht' && (angemeldet() !== null || !$m['nur_angemeldet'])));
$fenster = isset($_GET['fenster']);

if (!$sichtbar) {
    http_response_code(404);
    if ($fenster) {
        exit('<p class="detail-fehler">Dieses Material gibt es nicht (mehr).</p>');
    }
    $seite = 'materialien';
    $titel = 'Material nicht gefunden';
    $noindex = true;
    require __DIR__ . '/inc/kopf.php';
    echo '<section class="abschnitt"><div class="huelle"><div class="leer">' . icon('search')
        . '<h3>Material nicht gefunden</h3><p>Dieses Material gibt es nicht (mehr).</p>'
        . '<a class="knopf knopf-klein knopf-hell" href="unterrichtsmaterialien.php">Zu den Unterrichtsmaterialien</a></div></div></section>';
    require __DIR__ . '/inc/fuss.php';
    exit;
}

if ($fenster) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-cache');
    header('X-Robots-Tag: noindex');
    echo material_detail_html($m, $inhalt['faecher'], 'h2');
    exit;
}

$seite        = 'materialien';
$titel        = $m['titel'];
$beschreibung = material_kurz($m);
$noindex      = $m['status'] !== 'veroeffentlicht' || $m['nur_angemeldet'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt detail-seite-abschnitt">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="unterrichtsmaterialien.php"><?= icon('chevron-left') ?> Alle Unterrichtsmaterialien</a>
    <?= meldung_ausgeben() ?>
    <?= material_detail_html($m, $inhalt['faecher'], 'h1') ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
