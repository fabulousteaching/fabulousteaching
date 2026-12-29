<?php
require __DIR__ . '/inc/start.php';

$seite        = 'materialien';
$titel        = 'Unterrichtsmaterialien';
$beschreibung = 'Unterrichtsmaterialien zum Herunterladen – nach Fach, Klassenstufe und Thema, dazu Spiele, Materialpakete und Freebies (gratis).';

$daten       = materialien_laden();
$faecher     = $daten['faecher'];
$zyklen      = $daten['zyklen'];
$materialien = $daten['materialien'];
$admin       = ist_admin();
[$faecher, $materialien] = freebies_dazu($faecher, $materialien); // Reiter «Freebies»: alles Gratis

// Thematisch geordnet: Fach → Unterkategorie → Materialpaket mit seinen Materialien → Titel
// («Alle Fächer» in dieser Reihenfolge; pro Fach steht der Platz in data-rang auf der Kachel)
[$materialien, $rang] = materialien_ordnen($materialien, $faecher);

// Sammlungen (z. B. «Freebies», «Spiele») stehen oben, darunter die Fächer
$sammlungen = array_filter($faecher, 'fach_ist_sammlung');
$normaleFaecher = array_diff_key($faecher, $sammlungen);

// Unterkategorien nur zeigen, wenn darin etwas zu sehen ist (z. B. nicht, solange dort nur Entwürfe liegen)
$themenBenutzt = [];
foreach ($materialien as $m) {
    foreach (material_themen_erweitert($m, $faecher) as $t) {
        $themenBenutzt[$t] = true;
    }
}
$themenSichtbar = fn(string $fach, array $f) => array_values(array_filter(fach_themen($f), fn($t) => isset($themenBenutzt[$fach . '/' . $t['schluessel']])));

// Klassenstufen, die vorkommen (Kindergarten nur, wenn es Material dafür gibt)
$klassenDa = array_fill_keys(array_merge(...array_map(fn($m) => $m['klassen'], $materialien ?: [['klassen' => []]])), true);
$klassenWahl = array_filter(KLASSEN, fn($n) => $n > 0 || isset($klassenDa[0]), ARRAY_FILTER_USE_KEY);

// Wie viele Materialien pro Fach?
$anzahl = array_fill_keys(array_keys($faecher), 0);
foreach ($materialien as $m) {
    foreach ($m['faecher'] as $k) {
        if (isset($anzahl[$k])) {
            $anzahl[$k]++;
        }
    }
}

require __DIR__ . '/inc/kopf.php';
?>

<section class="seitenkopf">
  <div class="huelle">
    <div class="seitenkopf-karte kritzel">
      <div class="deko" aria-hidden="true"><?= icon('book-open') ?></div>
      <div class="seitenkopf-inhalt">
        <h1>Unterrichtsmaterialien</h1>
        <p>Arbeitsblätter, Werkstätten, Spiele und Ideen zum Herunterladen. Wähle ein Fach oder suche direkt nach einem Thema.</p>
        <form class="suche" role="search" onsubmit="return false">
          <?= icon('search') ?>
          <label class="sr" for="suchfeld">Materialien durchsuchen</label>
          <input id="suchfeld" type="search" placeholder="Thema, Fach oder Stichwort …" autocomplete="off">
        </form>
        <div class="klassen-filter" role="group" aria-labelledby="klassen-titel" data-klassen-filter>
          <span class="klassen-titel" id="klassen-titel"><?= icon('graduation-cap') ?> Klassenstufe</span>
          <div class="klassen-knoepfe">
            <?php foreach ($klassenWahl as $n => $name): ?>
              <button class="klasse-chip" type="button" data-klasse="<?= $n ?>" aria-pressed="false" title="<?= e($name) ?>"><?= $n === 0 ? 'KG' : $n . '.' ?></button>
            <?php endforeach; ?>
            <button class="klassen-alle" type="button" data-klassen-alle hidden>Alle Klassen</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="abschnitt" style="padding-top:8px" aria-label="Materialien">
  <div class="huelle" id="materialien">

    <!-- Fächer als Reiter an der Seite (werden in der Verwaltung gepflegt) -->
    <div class="materialien-layout">
    <nav class="fach-leiste" aria-label="Fächer">
      <button class="fach-leiste-knopf" type="button" aria-expanded="false" aria-controls="fach-liste">
        <span>Fach:</span> <strong id="fach-aktuell">Alle Fächer</strong> <?= icon('chevron-right') ?>
      </button>
      <div class="reiter" id="fach-liste" role="group" aria-label="Fächer">
        <button class="reiter-tab" type="button" data-fach="" aria-pressed="true" style="--f:#f7a15c">
          <?= icon('sparkles') ?><span class="reiter-name">Alle Fächer</span><span class="reiter-zahl"><?= count($materialien) ?></span>
        </button>
        <?php foreach ($sammlungen as $schluessel => $f): ?>
          <button class="reiter-tab reiter-sammlung" type="button" data-fach="<?= e($schluessel) ?>" aria-pressed="false" style="--f:<?= e($f['farbe']) ?>">
            <?= icon($f['icon']) ?><span class="reiter-name"><?= e($f['name']) ?></span><span class="reiter-zahl"><?= $anzahl[$schluessel] ?></span>
          </button>
        <?php endforeach; ?>
        <?php if ($sammlungen): ?><span class="reiter-trenner" aria-hidden="true"></span><?php endif; ?>
        <?php foreach ($normaleFaecher as $schluessel => $f): ?>
          <button class="reiter-tab" type="button" data-fach="<?= e($schluessel) ?>" aria-pressed="false" style="--f:<?= e($f['farbe']) ?>">
            <?= icon($f['icon']) ?><span class="reiter-name"><?= e($f['name']) ?></span><span class="reiter-zahl"><?= $anzahl[$schluessel] ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    </nav>

    <div class="reiter-inhalt">
      <?= meldung_ausgeben() ?>
      <?php if ($admin): ?>
        <div class="admin-leiste">
          <span><?= icon('pencil') ?> Du bist angemeldet: Mit dem Stift auf einer Kachel oder «Bearbeiten» im Detailfenster passt du ein Material an, mit dem Ordner daneben verschiebst du es in ein anderes Fach oder eine Unterkategorie.</span>
          <a class="knopf knopf-klein" href="verwaltung-material.php?zurueck=bibliothek"><?= icon('plus') ?> Material hochladen</a>
          <a class="pfeil-link" href="verwaltung.php">Zur Verwaltung</a>
        </div>
      <?php endif; ?>
      <div class="filterleiste">
        <h2 class="inhalt-titel" id="inhalt-titel">Alle Fächer</h2>
        <p class="treffer" aria-live="polite"><span id="treffer-zahl"><?= count($materialien) ?></span> <?= count($materialien) === 1 ? 'Material' : 'Materialien' ?></p>
      </div>

      <?php foreach ($sammlungen as $schluessel => $f):
        // innerhalb einer Sammlung: ein Reiter pro Fach, das darin vorkommt
        $drin = array_filter($normaleFaecher, fn($nf, $nk) => (bool) array_filter($materialien, fn($m) => in_array($schluessel, $m['faecher'], true) && in_array($nk, $m['faecher'], true)), ARRAY_FILTER_USE_BOTH);
        if (!$drin) { continue; } ?>
        <div class="themen-leiste" data-themen-leiste="<?= e($schluessel) ?>" data-art="faecher" role="group" aria-label="<?= e($f['name']) ?> nach Fach" style="--f:<?= e($f['farbe']) ?>" hidden>
          <button class="thema-chip" type="button" data-thema="" aria-pressed="true">Alle <span class="thema-zahl"></span></button>
          <?php foreach ($drin as $nk => $nf): ?>
            <button class="thema-chip" type="button" data-thema="<?= e($nk) ?>" aria-pressed="false" style="--c:<?= e($nf['farbe']) ?>"><?= icon($nf['icon']) ?><span class="thema-name"><?= e($nf['name']) ?></span> <span class="thema-zahl"></span></button>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>

      <?php foreach ($normaleFaecher as $schluessel => $f): if (!($themen = $themenSichtbar($schluessel, $f))) { continue; } ?>
        <div class="themen-leiste" data-themen-leiste="<?= e($schluessel) ?>" role="group" aria-label="Unterkategorien <?= e($f['name']) ?>" style="--f:<?= e($f['farbe']) ?>" hidden>
          <button class="thema-chip" type="button" data-thema="" aria-pressed="true">Alle <span class="thema-zahl"></span></button>
          <?php foreach ($themen as $t): if ($t['eltern'] !== '') { continue; } ?>
            <button class="thema-chip" type="button" data-thema="<?= e($t['schluessel']) ?>" aria-pressed="false"<?= themen_kinder($themen, $t['schluessel']) ? ' data-hat-unter' : '' ?>><span class="thema-name"><?= e($t['name']) ?></span> <span class="thema-zahl"></span></button>
          <?php endforeach; ?>
        </div>
        <?php foreach ($themen as $t): if (!($kinder = themen_kinder($themen, $t['schluessel']))) { continue; } ?>
          <!-- zweite Ebene: erscheint, wenn «<?= e($t['name']) ?>» gewählt ist -->
          <div class="themen-leiste themen-unter" data-unter-leiste="<?= e($schluessel . '/' . $t['schluessel']) ?>" role="group" aria-label="<?= e($t['name']) ?> genauer" style="--f:<?= e($f['farbe']) ?>" hidden>
            <button class="thema-chip" type="button" data-thema="<?= e($t['schluessel']) ?>" data-eltern-alle aria-pressed="false">Alle:<span class="thema-name"><?= e($t['name']) ?></span> <span class="thema-zahl"></span></button>
            <?php foreach ($kinder as $c): ?>
              <button class="thema-chip" type="button" data-thema="<?= e($c['schluessel']) ?>" data-eltern="<?= e($t['schluessel']) ?>" aria-pressed="false"><span class="thema-name"><?= e($c['name']) ?></span> <span class="thema-zahl"></span></button>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <div class="mat-raster" id="raster">
        <?php foreach ($materialien as $m) { echo material_kachel($m, $faecher, $admin, $rang[$m['id']] ?? []); } ?>
      </div>

      <div class="leer" id="leer" hidden>
        <?= icon('search') ?>
        <h3>Nichts gefunden</h3>
        <p>Zu dieser Auswahl gibt es (noch) kein Material.</p>
        <button class="knopf knopf-klein knopf-hell" type="button" id="filter-zurueck">Filter zurücksetzen</button>
      </div>
    </div>
    </div>

  </div>
</section>

<!-- Detailansicht eines Materials (Inhalt kommt von material.php) -->
<dialog class="detail-fenster" id="detail-fenster" aria-label="Material">
  <button class="detail-zu" type="button" data-detail-zu aria-label="Schliessen"><?= icon('x') ?></button>
  <div class="detail-inhalt" data-detail-inhalt></div>
</dialog>

<?php if ($admin) { echo verschieben_fenster_html($daten['faecher']); } ?>

<?php require __DIR__ . '/inc/fuss.php'; ?>
