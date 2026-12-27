<?php
/**
 * Verwaltung: Einblick (Seite 1 mit Schriftzug, weitere Seiten verschwommen) für bestehende Materialien erstellen.
 * Die Bilder entstehen im Browser (PDF.js); diese Seite nimmt sie pro Material entgegen.
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$inhalt      = inhalt_laden();
$faecher     = $inhalt['faecher'];
$materialien = $inhalt['materialien'];

// ---------- Bilder eines Materials speichern (Anfrage aus dem Browser) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!csrf_pruefen()) {
        http_response_code(403);
        exit(json_encode(['ok' => false, 'fehler' => 'Das Formular ist abgelaufen. Bitte die Seite neu laden.']));
    }
    $i = material_finden($materialien, (string) ($_POST['id'] ?? ''));
    if ($i === null) {
        http_response_code(404);
        exit(json_encode(['ok' => false, 'fehler' => 'Dieses Material gibt es nicht (mehr).']));
    }
    $seiten = einblick_annehmen($materialien[$i]['id']);
    if ($seiten === null) {
        http_response_code(400);
        exit(json_encode(['ok' => false, 'fehler' => 'Die Bilder kamen nicht an.']));
    }
    material_einblick_loeschen($materialien[$i]);
    $materialien[$i]['seiten'] = $seiten;
    if (!inhalt_speichern($faecher, $materialien, true)) {
        material_einblick_loeschen(['seiten' => $seiten]);
        http_response_code(500);
        exit(json_encode(['ok' => false, 'fehler' => 'Speichern hat nicht geklappt.']));
    }
    exit(json_encode(['ok' => true, 'pdfs' => count($seiten)]));
}

$alle = !empty($_GET['alle']); // auch Materialien, die schon einen Einblick haben
$liste = array_values(array_filter($materialien, fn($m) => $alle
    ? (!$m['einblick_aus'] && $m['link'] === '' && material_pdfs($m))
    : einblick_fehlt($m)));

$seite = 'login';
$titel = 'Einblick erstellen';
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="verwaltung.php"><?= icon('chevron-left') ?> Zurück zur Übersicht</a>
    <h1><?= e($titel) ?></h1>
    <p class="v-einleitung">
      Der Einblick zeigt in der Detailansicht Seite 1 jeder PDF mit grossem «© fabulousteaching» darüber
      und die weiteren Seiten nur winzig und verschwommen. Neue Materialien bekommen ihn beim Speichern
      automatisch; hier erstellst du ihn für bestehende. Die Bilder entstehen in deinem Browser – lass diese
      Seite offen, bis alles fertig ist.
    </p>

    <?php if (!$liste): ?>
      <div class="meldung meldung-ok"><?= icon('circle-check') ?><span><?= $alle ? 'Es gibt keine Materialien mit PDF.' : 'Alle Materialien mit PDF haben schon einen Einblick.' ?></span></div>
      <p><a class="knopf knopf-hell" href="verwaltung.php">Zu meinen Materialien</a>
        <?php if (!$alle): ?> <a class="pfeil-link" href="verwaltung-einblick.php?alle=1">Alle Einblicke neu erstellen</a><?php endif; ?></p>
    <?php else: ?>
      <div class="v-einblick" data-einblick-erstellen>
        <?= csrf_feld() ?>
        <div class="v-einblick-kopf">
          <button class="knopf" type="button" data-einblick-start><?= icon('sparkles') ?> Einblick für <?= count($liste) ?> <?= count($liste) === 1 ? 'Material' : 'Materialien' ?> erstellen</button>
          <p class="v-einblick-stand" data-einblick-stand aria-live="polite"></p>
        </div>
        <div class="v-einblick-balken" hidden data-einblick-balken><span></span></div>
        <ul class="v-einblick-liste">
          <?php foreach ($liste as $m): ?>
            <li data-material="<?= e($m['id']) ?>" data-pdfs="<?= e(json_encode(material_pdfs($m), JSON_UNESCAPED_UNICODE)) ?>">
              <span class="v-einblick-zeichen" aria-hidden="true">•</span>
              <span class="v-einblick-titel"><strong><?= e($m['titel']) ?></strong>
                <small><?= e(implode(', ', array_column(material_pdfs($m), 'name'))) ?></small></span>
              <span class="v-einblick-status" data-status><?= $m['seiten'] ? 'wird ersetzt' : 'bereit' ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if (!$alle): ?><p class="v-hinweis"><a class="pfeil-link" href="verwaltung-einblick.php?alle=1">Alle Einblicke neu erstellen</a> (auch bei Materialien, die schon einen haben)</p><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
