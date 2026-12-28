<?php
/**
 * Verwaltung: Dateien für übernommene Materialien auf einmal hochladen (nur für Administratoren).
 * Das Import-Paket kennt die Dateinamen (Feld «dateien»); jede PDF wird anhand ihres Namens zugeordnet.
 * Der Browser schickt die Dateien einzeln (auch aus einer ZIP-Datei), damit kein Server-Limit stört.
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$inhalt      = inhalt_laden();
$faecher     = $inhalt['faecher'];
$materialien = $inhalt['materialien'];

/** Materialpakete aus dem Import im Entwurf, deren Teile alle veröffentlicht sind oder es mit $dazu (Indizes) werden. */
function import_pakete_bereit(array $materialien, array $dazu = []): array
{
    $offen = [];
    foreach ($materialien as $i => $m) {
        $offen[$m['id']] = $m['status'] !== 'veroeffentlicht' && !in_array($i, $dazu, true);
    }
    $bereit = [];
    foreach ($materialien as $i => $m) {
        if ($m['status'] === 'entwurf' && $m['paket'] && $m['quelle'] !== ''
            && !array_filter($m['paket'], fn($id) => $offen[$id] ?? true)) {
            $bereit[] = $i;
        }
    }
    return $bereit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'veroeffentlichen') {
    // ---------- Alle vollständigen Entwürfe aus dem Paket veröffentlichen ----------
    if (!csrf_pruefen()) {
        meldung_setzen('Das Formular ist abgelaufen. Bitte noch einmal versuchen.', 'fehler');
    } else {
        $n = 0;
        $jetzt = date('c');
        $neu = [];
        foreach (import_dateien_stand($materialien) as $i => $s) {
            if (!$s['fehlt'] && $materialien[$i]['status'] === 'entwurf') {
                $neu[] = $i;
            }
        }
        // dazu die Materialpakete, deren Teile damit alle veröffentlicht sind
        foreach (array_merge($neu, import_pakete_bereit($materialien, $neu)) as $i) {
            $materialien[$i]['status'] = 'veroeffentlicht';
            $materialien[$i]['geaendert'] = $jetzt;
            if ($materialien[$i]['veroeffentlicht_am'] === '') {
                $materialien[$i]['veroeffentlicht_am'] = $jetzt;
            }
            $n++;
        }
        if ($n && !inhalt_speichern($faecher, $materialien)) {
            meldung_setzen('Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?', 'fehler');
        } else {
            meldung_setzen($n === 1 ? '1 Material wurde veröffentlicht.' : $n . ' Materialien wurden veröffentlicht.');
        }
    }
    header('Location: verwaltung.php');
    exit;
}

if (isset($_GET['hochgeladen'])) {
    // Rückmeldung nach dem Sammel-Upload (der Browser lädt die Seite danach neu)
    $n = max(0, (int) $_GET['hochgeladen']);
    if ($n) {
        meldung_setzen(($n === 1 ? '1 Datei wurde' : $n . ' Dateien wurden') . ' hochgeladen und den Materialien zugeordnet.');
    }
    header('Location: verwaltung-dateien.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ---------- Eine Datei annehmen (Anfrage aus dem Browser) ----------
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $abbruch = function (int $code, string $text) {
        http_response_code($code);
        exit(json_encode(['ok' => false, 'fehler' => $text], JSON_UNESCAPED_UNICODE));
    };
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $abbruch(413, 'Die Datei ist zu gross für den Server.');
    }
    if (!csrf_pruefen()) {
        $abbruch(403, 'Das Formular ist abgelaufen. Bitte die Seite neu laden.');
    }
    $upload = hochgeladene_dateien('datei')[0] ?? null;
    if (!$upload) {
        $abbruch(400, 'Die Datei kam nicht an.');
    }
    if (strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        $abbruch(400, 'Hier werden nur PDF-Dateien angenommen.');
    }
    $schluessel = import_dateiname((string) $upload['name']);
    $betroffen = [];
    foreach (import_dateien_stand($materialien) as $i => $s) {
        foreach ($s['fehlt'] as $name) {
            if (import_dateiname($name) === $schluessel) {
                $betroffen[$i] = [$name, $s['soll']];
            }
        }
    }
    if (!$betroffen) {
        $abbruch(404, 'Kein Material wartet auf diese Datei.');
    }
    if (($f = material_datei_pruefen($upload)) !== null) {
        $abbruch(400, $f);
    }
    if (@file_get_contents((string) $upload['tmp_name'], false, null, 0, 5) !== '%PDF-') {
        $abbruch(400, 'Das ist keine gültige PDF-Datei.');
    }
    $neu = [];      // abgelegte Dateien (falls das Speichern scheitert, wieder löschen)
    $alt = [];      // ersetzte Dateien (nach dem Speichern löschen)
    $quelle = null; // die hochgeladene Datei; für weitere Materialien wird sie kopiert
    foreach ($betroffen as $i => [$name, $soll]) {
        $m = $materialien[$i];
        $geschuetzt = material_geschuetzt($m);
        if ($quelle === null) {
            $r = material_datei_annehmen(['name' => $name] + $upload, $m['id'], $geschuetzt);
            if (!$r['ok']) {
                $abbruch(500, $r['fehler']);
            }
            $teil = ['datei' => $r['datei'], 'datei_pfad' => $r['datei_pfad'], 'datei_name' => $name] + datei_einblick_vorgabe($name);
            $quelle = teil_ort($teil, $geschuetzt);
        } else {
            $server = $m['id'] . '-' . substr(datei_slug(pathinfo($name, PATHINFO_FILENAME)), 0, 50) . '-' . bin2hex(random_bytes(3)) . '.pdf';
            $teil = ['datei' => $server, 'datei_pfad' => $geschuetzt ? '' : 'uploads/materialien/' . $server, 'datei_name' => $name] + datei_einblick_vorgabe($name);
            $ziel = teil_ort($teil, $geschuetzt);
            if (!ordner_sicherstellen(dirname($ziel)) || !@copy($quelle, $ziel)) {
                foreach ($neu as $pfad) {
                    eigene_datei_loeschen($pfad);
                }
                $abbruch(500, 'Die Datei konnte auf dem Server nicht gespeichert werden.');
            }
            @chmod($ziel, 0644);
        }
        $neu[] = teil_ort($teil, $geschuetzt);
        // Einträge, deren Datei auf dem Server fehlt, ersetzen; danach in der Reihenfolge des Pakets
        $teile = array_values(array_filter($m['dateien'], fn($t) => import_dateiname($t['datei_name']) !== $schluessel));
        // neue Fassung einer Datei unter neuem Namen («dateien_alt»): die alte Datei fällt weg
        $ersetzt = array_map('import_dateiname', array_map('strval', (array) (import_eintrag($m['quelle'])['dateien_alt'] ?? [])));
        foreach ($teile as $k => $t) {
            if ($ersetzt && in_array(import_dateiname($t['datei_name']), $ersetzt, true)) {
                $alt[] = teil_ort($t, $geschuetzt);
                unset($teile[$k]);
            }
        }
        $teile = array_values($teile);
        $teile[] = $teil;
        $rang = array_flip(array_map('import_dateiname', $soll));
        usort($teile, fn($a, $b) => ($rang[import_dateiname($a['datei_name'])] ?? 999) <=> ($rang[import_dateiname($b['datei_name'])] ?? 999));
        $m = material_dateien_setzen($m, $teile);
        material_einblick_loeschen($m); // passt nicht mehr zu den Dateien
        $m['seiten'] = [];
        $m['geaendert'] = date('c');
        $materialien[$i] = $m;
    }
    if (!inhalt_speichern($faecher, $materialien, true)) {
        foreach ($neu as $pfad) {
            eigene_datei_loeschen($pfad);
        }
        $abbruch(500, 'Speichern hat nicht geklappt.');
    }
    foreach (array_unique($alt) as $pfad) {
        eigene_datei_loeschen($pfad);
    }
    exit(json_encode(['ok' => true, 'materialien' => count($betroffen)]));
}

// ---------- Übersicht: welche Datei gehört zu welchen Materialien? ----------
$stand = import_dateien_stand($materialien);
$dateien = []; // Schlüssel → [Name, Titel der Materialien, fehlt noch?]
$bereit = 0;
$entwuerfe = 0;
foreach ($stand as $i => $s) {
    $entwuerfe += $materialien[$i]['status'] === 'entwurf' ? 1 : 0;
    $bereit += !$s['fehlt'] && $materialien[$i]['status'] === 'entwurf' ? 1 : 0;
    foreach ($s['soll'] as $name) {
        $k = import_dateiname($name);
        $dateien[$k] ??= ['name' => $name, 'titel' => [], 'fehlt' => false];
        $dateien[$k]['titel'][] = $materialien[$i]['titel'];
        $dateien[$k]['fehlt'] = $dateien[$k]['fehlt'] || in_array($name, $s['fehlt'], true);
    }
}
$fehlen = count(array_filter($dateien, fn($d) => $d['fehlt']));
$bereitIdx = array_keys(array_filter($stand, fn($s, $i) => !$s['fehlt'] && $materialien[$i]['status'] === 'entwurf', ARRAY_FILTER_USE_BOTH));
$paketeBereit = count(import_pakete_bereit($materialien, $bereitIdx));
$knopfZahl = $bereit + $paketeBereit;
$ohneEinblick = count(array_filter(array_intersect_key($materialien, $stand), 'einblick_fehlt'));
$limit = upload_limit();

$seite = 'login';
$titel = 'Dateien hochladen';
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="verwaltung.php"><?= icon('chevron-left') ?> Zurück zur Übersicht</a>
    <h1><?= e($titel) ?></h1>

    <?= meldung_ausgeben() ?>

    <?php if (!$dateien): ?>
      <div class="leer">
        <?= icon('folder-lock') ?>
        <h3>Keine Materialien, die auf Dateien warten</h3>
        <p>Lege zuerst die vorbereiteten Materialien an.</p>
        <a class="knopf knopf-klein" href="verwaltung-import.php">Materialien übernehmen</a>
      </div>
    <?php else: ?>
      <?php if ($fehlen): ?>
        <p class="v-einleitung">
          Zieh alle PDFs auf einmal hierher, am einfachsten die ganze ZIP-Datei. Jede PDF wird anhand ihres Namens
          dem richtigen Material zugeordnet. Lass die Seite offen, bis alles oben ist.
        </p>
      <?php else: ?>
        <div class="meldung meldung-ok"><?= icon('circle-check') ?><span>Alle <?= count($dateien) ?> Dateien sind auf dem Server.</span></div>
        <?php if ($ohneEinblick): ?>
          <div class="meldung meldung-info v-beispiele"><?= icon('sparkles') ?>
            <span>Nächster Schritt: Bei <?= $ohneEinblick === 1 ? '1 Material' : $ohneEinblick . ' Materialien' ?> fehlt noch der Einblick (die Vorschau der Seiten).</span>
            <a class="knopf knopf-klein" href="verwaltung-einblick.php">Einblick erstellen</a></div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($knopfZahl): ?>
        <form class="meldung meldung-info v-beispiele" method="post" onsubmit="return confirm('<?= $knopfZahl === 1 ? '1 Material' : $knopfZahl . ' Materialien' ?> jetzt für alle sichtbar machen?')">
          <?= icon('sparkles') ?>
          <span><?php if ($bereit): ?><?= $bereit ?> von <?= $entwuerfe ?> Entwürfen <?= $bereit === 1 ? 'hat' : 'haben' ?> alle Dateien<?= $paketeBereit ? ', dazu ' . ($paketeBereit === 1 ? '1 Materialpaket' : $paketeBereit . ' Materialpakete') . ' mit allen Teilen' : '' ?>.<?php else: ?><?= $paketeBereit === 1 ? '1 Materialpaket hat' : $paketeBereit . ' Materialpakete haben' ?> alle Teile veröffentlicht.<?php endif; ?></span>
          <?= csrf_feld() ?><input type="hidden" name="aktion" value="veroeffentlichen">
          <button class="knopf knopf-klein" type="submit"><?= $knopfZahl === 1 ? 'Veröffentlichen' : 'Alle ' . $knopfZahl . ' veröffentlichen' ?></button>
        </form>
      <?php endif; ?>

      <div class="v-sammel" data-sammel>
        <?= csrf_feld() ?>
        <?php if ($fehlen): ?>
          <label class="dropzone" data-sammel-zone data-limit="<?= $limit ?>">
            <input type="file" multiple accept=".pdf,.zip">
            <?= icon('download', 'dropzone-icon') ?>
            <strong class="dropzone-text">PDFs oder ZIP hierher ziehen oder klicken</strong>
            <small>Pro PDF höchstens <?= e(groesse_text($limit)) ?>; die ZIP-Datei darf grösser sein</small>
          </label>
          <div class="v-einblick-kopf"><p class="v-einblick-stand" data-sammel-stand aria-live="polite">Es <?= $fehlen === 1 ? 'fehlt' : 'fehlen' ?> noch <?= $fehlen ?> von <?= count($dateien) ?> Dateien.</p></div>
          <p class="v-sammel-unbekannt" data-sammel-unbekannt role="alert" hidden></p>
          <div class="v-einblick-balken" hidden data-sammel-balken><span></span></div>
        <?php endif; ?>
        <?php if ($fehlen && ($oben = count($dateien) - $fehlen)): ?>
          <p class="v-sammel-oben"><?= icon('circle-check') ?> <?= $oben === 1 ? '1 Datei ist' : $oben . ' Dateien sind' ?> schon auf dem Server und hier ausgeblendet.</p>
        <?php endif; ?>
        <ul class="v-einblick-liste">
          <?php foreach ($dateien as $k => $d): // schon hochgeladene: ausgeblendet, aber da (eine nochmals abgelegte Datei wird so erkannt) ?>
            <li class="<?= $d['fehlt'] ? 'fehlt' : 'fertig' ?>" data-schluessel="<?= e((string) $k) ?>" data-name="<?= e($d['name']) ?>"<?= $d['fehlt'] ? '' : ' hidden' ?>>
              <span class="v-einblick-zeichen" aria-hidden="true"><?= $d['fehlt'] ? '•' : '✓' ?></span>
              <span class="v-einblick-titel"><strong><?= e($d['name']) ?></strong><small><?= e(implode(' + ', $d['titel'])) ?></small></span>
              <span class="v-einblick-status" data-status><?= $d['fehlt'] ? 'fehlt noch' : 'auf dem Server' ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
