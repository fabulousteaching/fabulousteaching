<?php
/**
 * Verwaltung: «Original ansehen» – die hochgeladenen Dateien eines Materials mit allen Seiten scharf und ohne
 * Schriftzug, so wie sie nach dem Kauf oder Download ankommen. Nur für Administratoren, zum Prüfen.
 * Materialpaket ohne eigene Dateien: die Dateien der enthaltenen Materialien (wie beim Herunterladen).
 * Die Seiten zeichnet der Browser (PDF.js), erst wenn man zu ihnen scrollt.
 *
 *   verwaltung-ansehen.php?id=<ID>            Ansicht
 *   verwaltung-ansehen.php?id=<ID>&datei=<n>  eine Datei herunterladen (z. B. Word oder Audio)
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$inhalt = inhalt_laden();
$alle = $inhalt['materialien'];
$i = material_finden($alle, (string) ($_GET['id'] ?? ''));
if ($i === null) {
    meldung_setzen('Dieses Material gibt es nicht (mehr).', 'fehler');
    header('Location: verwaltung.php');
    exit;
}
$m = $alle[$i];

// Eine einzelne Datei (für Dateien, die keine PDF sind)
if (isset($_GET['datei'])) {
    $t = $m['dateien'][(int) $_GET['datei']] ?? null;
    $pfad = $t ? material_teil_pfad($m, $t) : null;
    if (!$pfad || !is_file($pfad)) {
        http_response_code(404);
        exit('Nicht gefunden');
    }
    datei_senden($pfad, $t['datei_name']);
}

// Zurück: zum Paket (aus «einzeln ansehen»), sonst dorthin, wo man herkam (nicht auf diese Seite selbst)
$zurueck = eigene_seite_url((string) ($_GET['weiter'] ?? ''));
if ($zurueck === '') {
    $her = herkunft_url();
    $zurueck = str_starts_with($her, 'verwaltung-ansehen.php') ? '' : $her;
}
$zurueck = $zurueck ?: 'verwaltung.php#m-' . rawurlencode($m['id']);

/** Materialien, deren Dateien man bekommt: das Material selbst oder (Paket ohne eigene Dateien) die enthaltenen. */
function ansehen_gruppen(array $m, array $alle, int $tiefe = 0, array &$gesehen = []): array
{
    if ($m['dateien'] || !$m['paket'] || $tiefe > 2) {
        if (isset($gesehen[$m['id']])) {
            return [];
        }
        $gesehen[$m['id']] = true;
        return [$m];
    }
    $liste = [];
    foreach (paket_teile($m, $alle) as $t) {
        array_push($liste, ...ansehen_gruppen($t, $alle, $tiefe + 1, $gesehen));
    }
    return $liste;
}

/** Dateien eines Materials für die Ansicht. */
function ansehen_dateien(array $m): array
{
    $liste = [];
    foreach ($m['dateien'] as $nr => $t) {
        $pfad = material_teil_pfad($m, $t);
        $da = $pfad !== null && is_file($pfad);
        $endung = strtolower(pathinfo($da ? $pfad : (string) $t['datei_name'], PATHINFO_EXTENSION));
        $liste[] = [
            'nr'     => $nr,
            'name'   => $t['datei_name'] ?: basename((string) $t['datei']),
            'pdf'    => $endung === 'pdf',
            'da'     => $da,
            'groesse'=> $da ? filesize($pfad) : 0,
            'scharf' => array_values(array_map('intval', (array) ($t['scharf'] ?? [1]))),
        ];
    }
    return $liste;
}

$gruppen = ansehen_gruppen($m, $alle);
$istTeilansicht = count($gruppen) > 1 || ($gruppen && $gruppen[0]['id'] !== $m['id']);
$dateien = array_map(fn($g) => ansehen_dateien($g), $gruppen);
$anzahl = array_sum(array_map('count', $dateien));
$fehlen = array_sum(array_map(fn($ds) => count(array_filter($ds, fn($d) => !$d['da'])), $dateien));
$fach = material_fach($m, $inhalt['faecher']);

$seite = 'login';
$titel = 'Original ansehen';
$noindex = true;
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="<?= e($zurueck) ?>"><?= icon('chevron-left') ?> Zurück</a>
    <h1><?= e($titel) ?></h1>
    <p class="v-einleitung">
      Alle Seiten scharf und ohne Schriftzug, so wie die Dateien nach dem Kauf oder Download ankommen.
      Diese Ansicht siehst nur du. Klicke auf eine Seite, um sie gross anzusehen.
    </p>

    <div class="v-original-kopf" style="--f:<?= e($fach['farbe']) ?>">
      <div class="v-daumen"><?php if ($m['bild']): ?><?= vorschaubild_html($m['bild']) ?><?php else: ?><?= icon($fach['icon']) ?><?php endif; ?></div>
      <div class="v-original-titel">
        <strong><?= e($m['titel'] ?: '(ohne Titel)') ?></strong>
        <span class="v-original-badges">
          <?= $m['status'] === 'entwurf' ? '<span class="badge badge-entwurf">Entwurf</span>' : '<span class="badge">Veröffentlicht</span>' ?>
          <?php if (material_ist_paket($m)): ?><span class="badge badge-paket"><?= icon('package') ?> Paket<?= $m['paket'] ? ' · ' . count($m['paket']) : '' ?></span><?php endif; ?>
          <?= $m['preis'] > 0 ? '<span class="badge badge-preis">' . e(chf($m['preis'])) . '</span>' : '<span class="badge">Gratis</span>' ?>
        </span>
        <span class="v-meta"><?= $anzahl === 1 ? '1 Datei' : $anzahl . ' Dateien' ?><?= $istTeilansicht ? ' aus ' . count($gruppen) . ' Materialien' : '' ?><?= $fehlen ? ' · <strong class="v-fehlt">' . $fehlen . ' noch nicht hochgeladen</strong>' : '' ?></span>
      </div>
      <div class="knopf-reihe">
        <a class="knopf knopf-klein" href="<?= e(material_bearbeiten_url($m['id'])) ?>"><?= icon('pencil') ?> Bearbeiten</a>
        <a class="knopf knopf-klein knopf-hell" href="material.php?id=<?= e(rawurlencode($m['id'])) ?>"><?= icon('external-link') ?> Seite des Materials</a>
        <?php if ($anzahl > $fehlen): ?><a class="knopf knopf-klein knopf-hell" href="download.php?material=<?= e(rawurlencode($m['id'])) ?>"><?= icon('download') ?> Alles herunterladen</a><?php endif; ?>
      </div>
    </div>

    <?php if ($m['link'] !== ''): ?>
      <div class="meldung meldung-info"><?= icon('external-link') ?><span>Dieses Material ist ein Link: <a href="<?= e($m['link']) ?>" target="_blank" rel="noopener"><?= e($m['link']) ?></a></span></div>
    <?php elseif (!$anzahl): ?>
      <div class="meldung meldung-info"><?= icon('file-text') ?><span><?= $m['paket'] ? 'Die Materialien in diesem Paket haben noch keine Dateien.' : 'Zu diesem Material gibt es noch keine Dateien.' ?></span></div>
    <?php endif; ?>

    <?php if ($anzahl > $fehlen): ?>
      <div class="v-original-leiste" data-original-leiste>
        <span>Seitengrösse</span>
        <span class="v-original-groessen" role="group" aria-label="Seitengrösse">
          <button type="button" class="v-mini" data-groesse="klein">Klein</button>
          <button type="button" class="v-mini" data-groesse="mittel">Mittel</button>
          <button type="button" class="v-mini" data-groesse="gross">Gross</button>
        </span>
        <?php if ($istTeilansicht): ?>
          <label class="v-original-sprung"><span class="sr">Zu einem Material springen</span>
            <select data-original-sprung>
              <option value="">Zu einem Material springen …</option>
              <?php foreach ($gruppen as $k => $g): ?><option value="teil-<?= $k ?>"><?= e($g['titel']) ?> (<?= count($dateien[$k]) ?>)</option><?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="v-original" data-original>
      <?php foreach ($gruppen as $k => $g): ?>
        <section class="v-original-gruppe" id="teil-<?= $k ?>">
          <?php if ($istTeilansicht): ?>
            <h2><?= e($g['titel'] ?: '(ohne Titel)') ?>
              <?php if ($g['status'] === 'entwurf'): ?><span class="badge badge-entwurf">Entwurf</span><?php endif; ?>
              <a class="pfeil-link" href="verwaltung-ansehen.php?id=<?= e(rawurlencode($g['id'])) ?>&amp;weiter=<?= e(rawurlencode('verwaltung-ansehen.php?id=' . $m['id'])) ?>">einzeln ansehen</a>
            </h2>
          <?php endif; ?>
          <?php if (!$dateien[$k]): ?><p class="v-hinweis">Noch keine Dateien.</p><?php endif; ?>
          <?php foreach ($dateien[$k] as $d):
              $pdfUrl = 'verwaltung-material.php?id=' . rawurlencode($g['id']) . '&pdf=' . $d['nr'];
              $lesbar = $d['scharf'] ? (count($d['scharf']) === 1 ? 'Seite ' : 'Seiten ') . implode(', ', $d['scharf']) : 'keine Seite'; ?>
            <details class="v-original-datei" open<?php if ($d['pdf'] && $d['da']): ?> data-original-pdf="<?= e($pdfUrl) ?>" data-name="<?= e($d['name']) ?>" data-scharf="<?= e(json_encode($d['scharf'])) ?>"<?php endif; ?>>
              <summary>
                <span class="v-original-name"><?= icon('file-text') ?> <strong><?= e($d['name']) ?></strong></span>
                <span class="v-original-info">
                  <?php if (!$d['da']): ?><strong class="v-fehlt">noch nicht hochgeladen</strong>
                  <?php elseif ($d['pdf']): ?><span data-seitenzahl><?= e(groesse_text($d['groesse'])) ?></span> · im Einblick lesbar: <?= e($lesbar) ?>
                  <?php else: ?><?= e(groesse_text($d['groesse'])) ?> · keine PDF<?php endif; ?>
                </span>
                <?php if ($d['da'] && $d['pdf']): ?><a class="pfeil-link" href="<?= e($pdfUrl) ?>" target="_blank" rel="noopener">In neuem Tab öffnen</a>
                <?php elseif ($d['da']): ?><a class="pfeil-link" href="verwaltung-ansehen.php?id=<?= e(rawurlencode($g['id'])) ?>&amp;datei=<?= $d['nr'] ?>">Herunterladen</a><?php endif; ?>
              </summary>
              <?php if ($d['da'] && $d['pdf']): ?><div class="v-original-seiten" data-seiten><p class="v-hinweis">Die Seiten erscheinen, sobald du hierher scrollst.</p></div><?php endif; ?>
            </details>
          <?php endforeach; ?>
        </section>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
