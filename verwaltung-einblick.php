<?php
/**
 * Verwaltung: Einblick (Seite 1 mit Schriftzug, weitere Seiten verschwommen) für bestehende Materialien erstellen.
 * Die Bilder entstehen im Browser (PDF.js); diese Seite nimmt sie pro Material entgegen.
 * Dabei gilt die Regel: Ist Seite 1 einer PDF dasselbe Bild wie das Titelbild, sind auch die Seiten 2 und 3 lesbar
 * (siehe einblick_regel_offen). Materialien, bei denen das noch nicht geprüft ist, stehen ebenfalls in der Liste.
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
    // Regel «Seite 1 = Titelbild»: lesbare Seiten pro PDF ({Nr: [Seiten]}) und geprüfte PDFs ([Nr, …]) übernehmen
    $regel = json_decode((string) ($_POST['regel'] ?? ''), true);
    if (is_array($regel)) {
        $teile = $materialien[$i]['dateien'];
        foreach ((array) ($regel['scharf'] ?? []) as $nr => $wahl) {
            if (isset($teile[(int) $nr]) && is_array($wahl)) {
                $teile[(int) $nr]['scharf'] = seiten_nummern($wahl);
            }
        }
        foreach ((array) ($regel['geprueft'] ?? []) as $nr) {
            if (isset($teile[(int) $nr])) {
                $teile[(int) $nr]['geprueft'] = true;
            }
        }
        $materialien[$i] = material_dateien_setzen($materialien[$i], $teile);
    }
    if (!empty($_POST['nur_regel'])) { // geprüft, Einblick bleibt wie er ist
        if (!inhalt_speichern($faecher, $materialien, true)) {
            http_response_code(500);
            exit(json_encode(['ok' => false, 'fehler' => 'Speichern hat nicht geklappt.']));
        }
        exit(json_encode(['ok' => true, 'pdfs' => 0]));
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
    : einblick_fehlt($m) || einblick_regel_offen($m)));
$zuPruefen = count(array_filter($liste, fn($m) => !einblick_fehlt($m)));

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
      und die weiteren Seiten nur winzig und verschwommen. Ist Seite 1 dasselbe Bild wie das Titelbild, sind
      auch die Seiten 2 und 3 lesbar (mindestens eine Seite bleibt verschwommen). Neue Materialien bekommen den
      Einblick beim Speichern automatisch; hier erstellst du ihn für bestehende und prüfst bestehende Einblicke
      nach dieser Regel. Die Bilder entstehen in deinem Browser – lass diese Seite offen, bis alles fertig ist.
    </p>

    <?php if (!$liste): ?>
      <div class="meldung meldung-ok"><?= icon('circle-check') ?><span><?= $alle ? 'Es gibt keine Materialien mit PDF.' : 'Alle Materialien mit PDF haben schon einen Einblick, und alle sind nach der Regel geprüft.' ?></span></div>
      <p><a class="knopf knopf-hell" href="verwaltung.php">Zu meinen Materialien</a>
        <?php if (!$alle): ?> <a class="pfeil-link" href="verwaltung-einblick.php?alle=1">Alle Einblicke neu erstellen</a><?php endif; ?></p>
    <?php else: ?>
      <div class="v-einblick" data-einblick-erstellen<?= $alle ? ' data-alle' : '' ?>>
        <?= csrf_feld() ?>
        <div class="v-einblick-kopf">
          <button class="knopf" type="button" data-einblick-start><?= icon('sparkles') ?> Einblick für <?= count($liste) ?> <?= count($liste) === 1 ? 'Material' : 'Materialien' ?> <?= $zuPruefen && !$alle ? 'erstellen oder prüfen' : 'erstellen' ?></button>
          <p class="v-einblick-stand" data-einblick-stand aria-live="polite"></p>
        </div>
        <div class="v-einblick-balken" hidden data-einblick-balken><span></span></div>
        <ul class="v-einblick-liste">
          <?php foreach ($liste as $m): ?>
            <li data-material="<?= e($m['id']) ?>" data-pdfs="<?= e(json_encode(material_pdfs($m), JSON_UNESCAPED_UNICODE)) ?>" data-bild="<?= e($m['bild']) ?>"<?= $m['seiten'] ? ' data-einblick' : '' ?>>
              <span class="v-einblick-zeichen" aria-hidden="true">•</span>
              <span class="v-einblick-titel"><strong><?= e($m['titel']) ?></strong>
                <small><?= e(implode(', ', array_column(material_pdfs($m), 'name'))) ?></small></span>
              <span class="v-einblick-status" data-status><?= !$m['seiten'] ? 'bereit' : ($alle ? 'wird ersetzt' : 'wird geprüft') ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if (!$alle): ?><p class="v-hinweis"><a class="pfeil-link" href="verwaltung-einblick.php?alle=1">Alle Einblicke neu erstellen</a> (auch bei Materialien, die schon einen haben)</p><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
