<?php
/**
 * Verwaltung: Übersicht aller Materialien (nur für Administratoren).
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$inhalt      = inhalt_laden();
$faecher     = $inhalt['faecher'];
$zyklen      = $inhalt['zyklen'];
$materialien = $inhalt['materialien'];

// ---------- Aktionen ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ziel = '';
    if (!csrf_pruefen()) {
        meldung_setzen('Das Formular ist abgelaufen. Bitte noch einmal versuchen.', 'fehler');
    } else {
        $aktion = (string) ($_POST['aktion'] ?? '');
        $i = material_finden($materialien, (string) ($_POST['id'] ?? ''));
        $ok = null;

        if ($aktion === 'loeschen' && $i !== null) {
            $m = $materialien[$i];
            material_dateien_loeschen($m);
            vorschaubild_loeschen($m['bild']);
            material_einblick_loeschen($m);
            array_splice($materialien, $i, 1);
            $ok = inhalt_speichern($faecher, $materialien);
            $text = '«' . $m['titel'] . '» wurde gelöscht.';
            $nachbar = $materialien[$i] ?? $materialien[$i - 1] ?? null; // danach beim nächsten Material weitermachen
        } elseif ($aktion === 'status' && $i !== null) {
            $m = &$materialien[$i];
            $m['status'] = $m['status'] === 'entwurf' ? 'veroeffentlicht' : 'entwurf';
            $m['geaendert'] = date('c');
            if ($m['status'] === 'veroeffentlicht' && empty($m['veroeffentlicht_am'])) {
                $m['veroeffentlicht_am'] = date('c'); // ab jetzt läuft der Monat mit «Neu»
            }
            $text = '«' . $m['titel'] . '» ist jetzt ' . ($m['status'] === 'entwurf' ? 'ein Entwurf (nicht sichtbar).' : 'veröffentlicht.');
            unset($m);
            $ok = inhalt_speichern($faecher, $materialien);
        } elseif (($aktion === 'hoch' || $aktion === 'runter') && $i !== null) {
            $j = $aktion === 'hoch' ? $i - 1 : $i + 1;
            if (isset($materialien[$j])) {
                [$materialien[$i], $materialien[$j]] = [$materialien[$j], $materialien[$i]];
                $ok = inhalt_speichern($faecher, $materialien);
                $text = 'Reihenfolge gespeichert.';
            }
        } elseif ($aktion === 'beispiele_loeschen') {
            $vorher = count($materialien);
            $materialien = array_values(array_filter($materialien, fn($m) => !$m['beispiel']));
            $ok = inhalt_speichern($faecher, $materialien);
            $text = ($vorher - count($materialien)) . ' Beispiel-Einträge gelöscht.';
        }

        // nach Status und Reihenfolge wieder zum selben Material springen
        $ziel = in_array($aktion, ['status', 'hoch', 'runter'], true) && $i !== null ? '#m-' . rawurlencode((string) ($_POST['id'] ?? '')) : '';
        if ($aktion === 'loeschen' && !empty($nachbar)) {
            $ziel = '#m-' . rawurlencode($nachbar['id']);
        }
        if ($ok === true) {
            meldung_setzen($text);
        } elseif ($ok === false) {
            meldung_setzen('Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?', 'fehler');
        }
    }
    // Aus der Bibliothek bzw. von der Seite des Materials gekommen: dorthin zurück
    $zurueck = (string) ($_POST['zurueck'] ?? '');
    if (in_array($zurueck, ['bibliothek', 'material'], true) && ($aktion ?? '') === 'status' && isset($i) && $i !== null) {
        header('Location: ' . material_zurueck_url($materialien[$i] ?? [], $zurueck, (string) parse_url(herkunft_url(), PHP_URL_QUERY)));
        exit;
    }
    header('Location: verwaltung.php' . $ziel);
    exit;
}

$anzahlEntwurf  = count(array_filter($materialien, fn($m) => $m['status'] === 'entwurf'));
$anzahlBeispiel = count(array_filter($materialien, fn($m) => $m['beispiel']));
$anzahlImport   = import_offen($materialien);
$anzahlKurz     = import_kurz_offen($materialien);
$dateienStand   = import_dateien_stand($materialien);
$anzahlOhneDatei = count(array_filter($dateienStand, fn($s) => (bool) $s['fehlt']));
$anzahlBereit   = count(array_filter($dateienStand, fn($s, $i) => !$s['fehlt'] && $materialien[$i]['status'] === 'entwurf', ARRAY_FILTER_USE_BOTH));
$anzahlEinblick = count(array_filter($materialien, 'einblick_fehlt'));
$anzahlRegel = count(array_filter($materialien, fn($m) => !einblick_fehlt($m) && einblick_regel_offen($m)));
$vorschlagOffen = unterkategorien_offen($faecher);
$spieleOffen    = spiele_offen($faecher, $materialien);
// Materialpakete, die nicht günstiger sind als ihre Teile einzeln (dann zeigt die Website keine Ersparnis)
$paketeOhneVorteil = array_values(array_filter($materialien, function ($m) use ($materialien) {
    if (!$m['paket'] || $m['preis'] <= 0) {
        return false;
    }
    $summe = array_sum(array_column(paket_teile($m, $materialien), 'preis'));
    return $summe > 0 && $m['preis'] >= $summe;
}));

// Anzahl pro Fach (für die Reiter)
$proFach = array_fill_keys(array_keys($faecher), 0);
$ohneFach = 0;
foreach ($materialien as $m) {
    $hat = false;
    foreach ($m['faecher'] as $k) {
        if (isset($proFach[$k])) {
            $proFach[$k]++;
            $hat = true;
        }
    }
    $ohneFach += $hat ? 0 : 1;
}

$seite = 'login';
$titel = 'Verwaltung';
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <div class="v-kopf">
      <div>
        <span class="vorzeile-klein">Verwaltung</span>
        <h1>Meine Materialien</h1>
        <p class="v-zahlen" role="group" aria-label="Nach Status filtern">
          <button type="button" class="v-zahl" data-status-filter="" aria-pressed="true"><?= count($materialien) ?> alle</button>
          <button type="button" class="v-zahl" data-status-filter="veroeffentlicht" aria-pressed="false"><?= count($materialien) - $anzahlEntwurf ?> veröffentlicht</button>
          <button type="button" class="v-zahl" data-status-filter="entwurf" aria-pressed="false"><?= $anzahlEntwurf ?> Entwürfe</button>
          <a class="v-zahl" href="verwaltung-faecher.php"><?= count($faecher) ?> Fächer</a>
        </p>
      </div>
      <div class="knopf-reihe">
        <a class="knopf" href="verwaltung-material.php"><?= icon('download', 'icon-hoch') ?> Material hochladen</a>
        <a class="knopf knopf-hell" href="verwaltung-material.php?paket=1"><?= icon('package') ?> Materialpaket zusammenstellen</a>
        <a class="knopf knopf-hell" href="verwaltung-faecher.php"><?= icon('book-open') ?> Fächer verwalten</a>
        <a class="knopf knopf-hell" href="verwaltung-verkaeufe.php"><?= icon('receipt') ?> Verkäufe</a>
        <a class="knopf knopf-hell" href="verwaltung-zahlung.php"><?= icon('credit-card') ?> Zahlungen</a>
      </div>
    </div>

    <?= meldung_ausgeben() ?>

    <?php if (!$inhalt['gespeichert']): ?>
      <div class="meldung meldung-info"><?= icon('sparkles') ?><span>Hier siehst du die Einträge aus der Grundeinstellung. Sobald du etwas hochlädst oder änderst, werden deine Materialien auf dem Server gespeichert.</span></div>
    <?php endif; ?>

    <?php if ($anzahlImport): ?>
      <div class="meldung meldung-info v-beispiele">
        <?= icon('sparkles') ?>
        <span><?= $anzahlImport ?> vorbereitete Materialien warten darauf, angelegt zu werden.</span>
        <a class="knopf knopf-klein" href="verwaltung-import.php">Ansehen und anlegen</a>
      </div>
    <?php endif; ?>

    <?php foreach ($vorschlagOffen as $vk => $vThemen): ?>
      <div class="meldung meldung-info v-beispiele">
        <?= icon('layers') ?>
        <span>Vorschlag bereit: <?= count($vThemen) ?> Unterkategorien für «<?= e($faecher[$vk]['name']) ?>» (z. B. <?= e(implode(', ', array_slice(array_column($vThemen, 'name'), 0, 3))) ?> …).</span>
        <a class="knopf knopf-klein" href="verwaltung-faecher.php#fach-<?= e($vk) ?>">Ansehen</a>
      </div>
    <?php endforeach; ?>

    <?php if ($spieleOffen): ?>
      <div class="meldung meldung-info v-beispiele">
        <?= icon('dices') ?>
        <span>Vorschlag bereit: Reiter «Spiele» mit <?= count($spieleOffen) ?> Spielen, innen nach Fach sortiert.</span>
        <a class="knopf knopf-klein" href="verwaltung-faecher.php#vorschlag-spiele">Ansehen</a>
      </div>
    <?php endif; ?>

    <?php if ($paketeOhneVorteil): ?>
      <div class="meldung meldung-info v-beispiele">
        <?= icon('package') ?>
        <div><?= count($paketeOhneVorteil) === 1 ? '1 Materialpaket ist' : count($paketeOhneVorteil) . ' Materialpakete sind' ?> nicht günstiger als die Materialien einzeln. Dort zeigt die Website keine Ersparnis an. Passe am besten den Preis an:
          <ul class="v-paket-hinweis-liste">
            <?php foreach ($paketeOhneVorteil as $p): $sum = array_sum(array_column(paket_teile($p, $materialien), 'preis')); ?>
              <li><a href="verwaltung-material.php?id=<?= e(rawurlencode($p['id'])) ?>"><?= e($p['titel']) ?></a>: <?= e(chf($p['preis'])) ?>, einzeln <?= e(chf($sum)) ?> (Vorschlag <?= e(chf(paket_preis_vorschlag($sum))) ?>)</li>
            <?php endforeach; ?>
          </ul></div>
      </div>
    <?php endif; ?>

    <?php if ($anzahlOhneDatei || $anzahlBereit): ?>
      <div class="meldung meldung-info v-beispiele">
        <?= icon('sparkles') ?>
        <span><?= $anzahlOhneDatei
            ? ($anzahlOhneDatei === 1 ? 'Bei 1 übernommenen Material fehlen' : 'Bei ' . $anzahlOhneDatei . ' übernommenen Materialien fehlen') . ' noch die Dateien. Du kannst sie alle auf einmal hochladen.'
            : ($anzahlBereit === 1 ? '1 übernommener Entwurf hat alle Dateien und lässt sich veröffentlichen.' : $anzahlBereit . ' übernommene Entwürfe haben alle Dateien und lassen sich gemeinsam veröffentlichen.') ?></span>
        <a class="knopf knopf-klein" href="verwaltung-dateien.php"><?= $anzahlOhneDatei ? 'Dateien hochladen' : 'Ansehen' ?></a>
      </div>
    <?php endif; ?>

    <?php if ($anzahlEinblick || $anzahlRegel): ?>
      <div class="meldung meldung-info v-beispiele">
        <?= icon('sparkles') ?>
        <span><?php if ($anzahlEinblick): ?><?= $anzahlEinblick === 1 ? 'Bei 1 Material mit PDF fehlt' : 'Bei ' . $anzahlEinblick . ' Materialien mit PDF fehlt' ?> noch der Einblick (Seite 1 mit Schriftzug, weitere Seiten verschwommen).<?php endif; ?>
          <?php if ($anzahlRegel): ?><?= $anzahlRegel === 1 ? '1 Einblick ist' : $anzahlRegel . ' Einblicke sind' ?> noch nicht nach der Regel geprüft: Ist Seite 1 dasselbe Bild wie das Titelbild, werden auch die Seiten 2 und 3 lesbar gezeigt.<?php endif; ?></span>
        <a class="knopf knopf-klein" href="verwaltung-einblick.php"><?= $anzahlEinblick ? 'Einblick erstellen' : 'Einblicke prüfen' ?></a>
      </div>
    <?php endif; ?>

    <?php if ($anzahlKurz): ?>
      <form class="meldung meldung-info v-beispiele" method="post" action="verwaltung-import.php">
        <?= icon('sparkles') ?>
        <span>Für <?= $anzahlKurz ?> übernommene Materialien liegen kurze Zusammenfassungen für die Übersicht bereit.</span>
        <?= csrf_feld() ?><input type="hidden" name="aktion" value="kurz">
        <button class="knopf knopf-klein" type="submit">Kurzbeschreibungen ergänzen</button>
      </form>
    <?php endif; ?>

    <?php if ($anzahlBeispiel): ?>
      <form class="meldung meldung-info v-beispiele" method="post" onsubmit="return confirm('Alle Beispiel-Einträge löschen?')">
        <?= icon('file-text') ?>
        <span>Es gibt noch <?= $anzahlBeispiel ?> Beispiel-Einträge (Platzhalter).</span>
        <?= csrf_feld() ?><input type="hidden" name="aktion" value="beispiele_loeschen">
        <button class="knopf knopf-klein knopf-hell" type="submit">Alle Beispiele löschen</button>
      </form>
    <?php endif; ?>

    <?php if (!$materialien): ?>
      <div class="leer">
        <?= icon('folder-lock') ?>
        <h3>Noch keine Materialien</h3>
        <p>Lade dein erstes Material hoch – es erscheint dann bei den Unterrichtsmaterialien.</p>
        <a class="knopf knopf-klein" href="verwaltung-material.php">Material hochladen</a>
      </div>
    <?php else: ?>
      <!-- Auswahl: Fach-Reiter und Suche (wirkt zusammen mit dem Status oben) -->
      <div class="v-filter" data-v-filter>
        <div class="v-fach-reiter" role="group" aria-label="Nach Fach filtern">
          <button type="button" class="v-reiter" data-fach-filter="" aria-pressed="true" style="--f:#f7a15c">Alle Fächer <span data-zahl><?= count($materialien) ?></span></button>
          <?php foreach ($faecher as $k => $f): ?>
            <button type="button" class="v-reiter" data-fach-filter="<?= e($k) ?>" aria-pressed="false" style="--f:<?= e($f['farbe']) ?>"><?= icon($f['icon']) ?> <?= e($f['name']) ?> <span data-zahl><?= $proFach[$k] ?></span></button>
          <?php endforeach; ?>
          <?php if ($ohneFach): ?>
            <button type="button" class="v-reiter" data-fach-filter="-" aria-pressed="false" style="--f:#9a948c">Ohne Fach <span data-zahl><?= $ohneFach ?></span></button>
          <?php endif; ?>
        </div>
        <div class="v-filter-zeile">
          <label class="v-suche"><?= icon('search') ?><span class="sr">Titel suchen</span><input type="search" data-v-suche placeholder="Titel suchen …" autocomplete="off"></label>
          <p class="v-treffer" aria-live="polite"><strong data-v-treffer><?= count($materialien) ?></strong> <span data-v-treffer-wort>Materialien</span> <button type="button" class="pfeil-link" data-v-zuruecksetzen hidden>Auswahl aufheben</button></p>
        </div>
      </div>
      <ul class="v-liste">
        <?php foreach ($materialien as $i => $m):
          $erstes = $faecher[$m['faecher'][0] ?? ''] ?? ['icon' => 'file-text', 'farbe' => '#f7a15c'];
          $teile = $m['paket'] ? paket_teile($m, $materialien) : []; ?>
          <li class="v-eintrag<?= $m['status'] === 'entwurf' ? ' ist-entwurf' : '' ?>" id="m-<?= e($m['id']) ?>" style="--f:<?= e($erstes['farbe']) ?>"
              data-status="<?= e($m['status']) ?>" data-faecher="<?= e(implode(' ', array_filter($m['faecher'], fn($k) => isset($faecher[$k]))) ?: '-') ?>"
              data-suche="<?= e(mb_strtolower($m['titel'] . ' ' . fach_namen($m, $faecher) . ' ' . $m['typ'] . ' ' . implode(' ', $m['schlagwoerter']), 'UTF-8')) ?>">
            <label class="v-wahl" title="Für ein Materialpaket auswählen"><input type="checkbox" value="<?= e($m['id']) ?>" data-paket-wahl><span class="sr">«<?= e($m['titel']) ?>» für ein Materialpaket auswählen</span></label>
            <div class="v-daumen">
              <?php if ($m['bild']): ?><?= vorschaubild_html($m['bild']) ?><?php else: ?><?= icon($erstes['icon']) ?><?php endif; ?>
            </div>
            <div class="v-info">
              <div class="v-titelzeile">
                <strong><?= e($m['titel'] ?: '(ohne Titel)') ?></strong>
                <?php if ($m['status'] === 'entwurf'): ?><span class="badge badge-entwurf">Entwurf</span><?php endif; ?>
                <?php if (material_ist_paket($m)): ?><span class="badge badge-paket"><?= icon('package') ?> Paket<?= $teile ? ' · ' . count($teile) : '' ?></span><?php endif; ?>
                <?php if ($m['beispiel']): ?><span class="badge badge-beispiel">Beispiel</span><?php endif; ?>
                <?php if (material_ist_neu($m)): $bis = material_neu_bis($m); ?><span class="badge badge-neu"<?= $bis && $m['status'] === 'veroeffentlicht' ? ' title="Neu bis am ' . e(date('d.m.Y', $bis)) . '"' : '' ?>>Neu</span><?php endif; ?>
                <?php if ($m['nur_angemeldet']): ?><span class="badge"><?= icon('lock') ?> Login</span><?php endif; ?>
                <?php if ($m['preis'] > 0): ?><span class="badge badge-preis"><?= e(chf($m['preis'])) ?></span><?php endif; ?>
              </div>
              <span class="v-meta">
                <?= e(fach_namen($m, $faecher) ?: 'Kein Fach') ?>
                <?= $m['typ'] ? ' · ' . e($m['typ']) : '' ?>
                <?= $m['klassen'] ? ' · ' . e(klassen_text($m['klassen'])) : '' ?>
              </span>
              <span class="v-datei">
                <?php if ($teile && !$m['dateien']): ?><?= icon('package') ?> enthält: <?= e(implode(', ', array_column($teile, 'titel'))) ?>
                <?php elseif ($m['link']): ?><?= icon('external-link') ?> <?= e($m['link']) ?>
                <?php elseif ($m['dateien']): ?><?= icon('file-text') ?> <?= e(implode(', ', array_column($m['dateien'], 'datei_name'))) ?>
                <?php else: ?><?= icon('file-text') ?> noch keine Datei<?php endif; ?>
              </span>
            </div>
            <div class="v-knoepfe">
              <a class="knopf knopf-klein" href="verwaltung-material.php?id=<?= e($m['id']) ?>"><?= icon('pencil') ?> Bearbeiten</a>
              <?php if (material_hat_dateien($m)): ?><a class="knopf knopf-klein knopf-hell" href="verwaltung-ansehen.php?id=<?= e(rawurlencode($m['id'])) ?>" title="Alle Seiten scharf ansehen"><?= icon('eye') ?> Ansehen</a><?php endif; ?>
              <form method="post"><?= csrf_feld() ?><input type="hidden" name="id" value="<?= e($m['id']) ?>"><input type="hidden" name="aktion" value="status">
                <button class="knopf knopf-klein knopf-hell" type="submit"><?= $m['status'] === 'entwurf' ? icon('sparkles') . ' Veröffentlichen' : icon('lock') . ' Zurückziehen' ?></button>
              </form>
              <form method="post" class="v-ordnen"><?= csrf_feld() ?><input type="hidden" name="id" value="<?= e($m['id']) ?>">
                <button class="v-mini" type="submit" name="aktion" value="hoch" title="Nach oben"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-left') ?><span class="sr">Nach oben</span></button>
                <button class="v-mini" type="submit" name="aktion" value="runter" title="Nach unten"<?= $i === count($materialien) - 1 ? ' disabled' : '' ?>><?= icon('chevron-right') ?><span class="sr">Nach unten</span></button>
              </form>
              <form method="post" onsubmit="return confirm('«<?= e(addslashes($m['titel'])) ?>» wirklich löschen? Die Dateien werden ebenfalls gelöscht.')">
                <?= csrf_feld() ?><input type="hidden" name="id" value="<?= e($m['id']) ?>"><input type="hidden" name="aktion" value="loeschen">
                <button class="v-mini v-loeschen" type="submit" title="Löschen"><?= icon('x') ?><span class="sr">Löschen</span></button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="v-paketleiste" data-paketleiste hidden>
        <span><strong data-paket-anzahl>0</strong> ausgewählt</span>
        <span class="knopf-reihe">
          <a class="knopf knopf-klein" href="verwaltung-material.php?paket=1" data-paket-los><?= icon('package') ?> Als Materialpaket zusammenstellen</a>
          <button type="button" class="pfeil-link" data-paket-leeren>Auswahl aufheben</button>
        </span>
      </div>
      <div class="leer" data-v-leer hidden><?= icon('search') ?><h3>Nichts gefunden</h3><p>Zu dieser Auswahl gibt es kein Material.</p></div>
      <p class="v-hinweis">Auf der Website sind die Materialien automatisch thematisch geordnet (Fach → Unterkategorie → Materialpaket mit seinen Materialien → Titel); die Pfeile hier ordnen nur diese Liste. Entwürfe sind nur für dich sichtbar.</p>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
