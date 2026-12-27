<?php
/**
 * Verwaltung: Fächer anlegen, umbenennen, sortieren und löschen (nur für Administratoren).
 * Die Fächer erscheinen als Reiter bei den Unterrichtsmaterialien.
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$inhalt      = inhalt_laden();
$faecher     = $inhalt['faecher'];
$materialien = $inhalt['materialien'];

const SYMBOL_NAMEN = [
    'book-open' => 'Buch', 'calculator' => 'Rechner', 'earth' => 'Erde', 'flask-conical' => 'Kolben', 'atom' => 'Atom',
    'microscope' => 'Mikroskop', 'languages' => 'Sprachen', 'palette' => 'Farben', 'scissors' => 'Schere', 'music' => 'Musik',
    'volleyball' => 'Ball', 'laptop' => 'Laptop', 'puzzle' => 'Puzzle', 'pencil' => 'Stift', 'graduation-cap' => 'Hut',
    'heart' => 'Herz', 'sparkles' => 'Funken', 'file-text' => 'Blatt', 'dices' => 'Würfel', 'package' => 'Paket',
];

/** Wie viele Materialien gehören zu einem Fach? */
function fach_anzahl(array $materialien, string $k): int
{
    return count(array_filter($materialien, fn($m) => in_array($k, $m['faecher'], true)));
}

function fach_eingaben(): array
{
    $farbe = (string) ($_POST['farbe'] ?? '');
    $icon  = (string) ($_POST['icon'] ?? '');
    return [
        'name'  => trim(mb_substr((string) ($_POST['name'] ?? ''), 0, 40)),
        'icon'  => in_array($icon, FACH_SYMBOLE, true) ? $icon : 'book-open',
        'farbe' => preg_match('/^#[0-9a-fA-F]{6}$/', $farbe) ? strtolower($farbe) : '#f7a15c',
        'sammlung' => !empty($_POST['sammlung']), // z. B. «Spiele»: innen erscheinen die Fächer als Reiter
    ];
}

// ---------- Aktionen ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = (string) ($_POST['aktion'] ?? '');
    $k = (string) ($_POST['schluessel'] ?? '');
    $ok = null;
    $ziel = '';
    if (!csrf_pruefen()) {
        meldung_setzen('Das Formular ist abgelaufen. Bitte noch einmal versuchen.', 'fehler');
    } elseif ($aktion === 'hinzufuegen') {
        $f = fach_eingaben();
        if ($f['name'] === '') {
            meldung_setzen('Bitte gib einen Namen für das Fach ein.', 'fehler');
        } else {
            $basis = datei_slug($f['name']);
            $neu = $basis;
            for ($n = 2; isset($faecher[$neu]); $n++) {
                $neu = $basis . '-' . $n;
            }
            $faecher[$neu] = $f;
            $ok = inhalt_speichern($faecher, $materialien);
            $text = 'Fach «' . $f['name'] . '» hinzugefügt.';
        }
    } elseif ($aktion === 'aendern' && isset($faecher[$k])) {
        $f = fach_eingaben();
        if ($f['name'] === '') {
            meldung_setzen('Der Name darf nicht leer sein.', 'fehler');
        } else {
            $faecher[$k] = array_merge($faecher[$k], $f); // Unterkategorien bleiben
            $ok = inhalt_speichern($faecher, $materialien);
            $text = 'Fach «' . $f['name'] . '» gespeichert.';
        }
    } elseif ($aktion === 'loeschen' && isset($faecher[$k])) {
        $anzahl = fach_anzahl($materialien, $k);
        if ($anzahl > 0) {
            meldung_setzen('«' . $faecher[$k]['name'] . '» hat noch ' . $anzahl . ' Material(ien). Ordne sie zuerst einem anderen Fach zu.', 'fehler');
        } else {
            $name = $faecher[$k]['name'];
            unset($faecher[$k]);
            $ok = inhalt_speichern($faecher, $materialien);
            $text = 'Fach «' . $name . '» gelöscht.';
        }
    } elseif ($aktion === 'spiele' && spiele_offen($faecher, $materialien)) {
        $n = spiele_anlegen($faecher, $materialien);
        $ok = inhalt_speichern($faecher, $materialien);
        $text = 'Reiter «Spiele» angelegt, ' . $n . ' Spiele zugeordnet. Bei den Unterrichtsmaterialien steht er gleich unter «Alle Fächer».';
        $ziel = '#fach-' . spiele_fach($faecher);
    } elseif ($aktion === 'themen' && isset($faecher[$k])) {
        // Unterkategorien: umbenennen, löschen, neu, verschieben
        $themen = fach_themen($faecher[$k]);
        $namen = (array) ($_POST['thema_name'] ?? []);
        $elternWahl = (array) ($_POST['thema_eltern'] ?? []); // «gehört zu» (zweite Ebene)
        $weg = array_map('strval', (array) ($_POST['thema_weg'] ?? []));
        $liste = [];
        foreach ($themen as $t) {
            if (in_array($t['schluessel'], $weg, true)) {
                continue;
            }
            $n = trim(mb_substr((string) ($namen[$t['schluessel']] ?? $t['name']), 0, 40));
            $e = array_key_exists($t['schluessel'], $elternWahl) ? (string) $elternWahl[$t['schluessel']] : $t['eltern'];
            $liste[] = ['schluessel' => $t['schluessel'], 'name' => $n !== '' ? $n : $t['name'], 'eltern' => $e];
        }
        $liste = themen_ordnen($liste);
        // verschieben: nur unter Unterkategorien derselben Ebene (mit ihren untergeordneten)
        [$richtung, $wen] = array_pad(explode(':', (string) ($_POST['thema_ordnen'] ?? ''), 2), 2, '');
        $i = array_search($wen, array_column($liste, 'schluessel'), true);
        if ($i !== false && ($richtung === 'hoch' || $richtung === 'runter')) {
            $ebene = array_keys(array_filter($liste, fn($t) => $t['eltern'] === $liste[$i]['eltern']));
            $pos = array_search($i, $ebene, true);
            $j = $ebene[$richtung === 'hoch' ? $pos - 1 : $pos + 1] ?? null;
            if ($j !== null) {
                [$liste[$i], $liste[$j]] = [$liste[$j], $liste[$i]];
            }
        }
        $neuEltern = (string) ($_POST['thema_neu_eltern'] ?? '');
        foreach (preg_split('~[\r\n]+~', (string) ($_POST['thema_neu'] ?? '')) as $neuName) {
            $neuName = trim(mb_substr($neuName, 0, 40));
            if ($neuName !== '' && !in_array(mb_strtolower($neuName), array_map(fn($t) => mb_strtolower($t['name']), $liste), true)) {
                $liste[] = ['schluessel' => thema_schluessel(['themen' => $liste], $neuName), 'name' => $neuName, 'eltern' => $neuEltern];
            }
        }
        $faecher[$k]['themen'] = array_map('thema_speicherform', themen_ordnen($liste));
        if ($weg) { // Zuordnungen der gelöschten Unterkategorien entfernen
            $raus = array_map(fn($w) => $k . '/' . $w, $weg);
            foreach ($materialien as &$m) {
                $m['themen'] = array_values(array_diff($m['themen'], $raus));
            }
            unset($m);
        }
        $ok = inhalt_speichern($faecher, $materialien);
        $text = 'Unterkategorien von «' . $faecher[$k]['name'] . '» gespeichert.';
        $ziel = '#fach-' . $k;
    } elseif ($aktion === 'vorschlag' && isset($faecher[$k]) && isset(unterkategorien_offen($faecher)[$k])) {
        // Vorschlag übernehmen: Unterkategorien anlegen und übernommene Materialien zuordnen
        $zugeordnet = [];
        foreach (unterkategorien_offen($faecher)[$k] as $v) {
            $name = trim(mb_substr((string) ($v['name'] ?? ''), 0, 40));
            if ($name === '') {
                continue;
            }
            $schluessel = thema_schluessel($faecher[$k], $name);
            $faecher[$k]['themen'][] = ['schluessel' => $schluessel, 'name' => $name] + (!empty($v['eltern']) ? ['eltern' => substr(datei_slug((string) $v['eltern']), 0, 50)] : []);
            $quellen = array_flip(array_map('strval', (array) ($v['quellen'] ?? [])));
            foreach ($materialien as $i => $m) {
                if (isset($quellen[$m['quelle']]) && in_array($k, $m['faecher'], true)) {
                    $materialien[$i]['themen'][] = $k . '/' . $schluessel;
                    $zugeordnet[$m['id']] = true;
                }
            }
        }
        $ok = inhalt_speichern($faecher, $materialien);
        $text = count(fach_themen($faecher[$k])) . ' Unterkategorien für «' . $faecher[$k]['name'] . '» angelegt, ' . count($zugeordnet) . ' Materialien zugeordnet. Du kannst sie hier umbenennen, sortieren oder löschen.';
        $ziel = '#fach-' . $k;
    } elseif (($aktion === 'hoch' || $aktion === 'runter') && isset($faecher[$k])) {
        $keys = array_keys($faecher);
        $i = array_search($k, $keys, true);
        $j = $aktion === 'hoch' ? $i - 1 : $i + 1;
        if (isset($keys[$j])) {
            [$keys[$i], $keys[$j]] = [$keys[$j], $keys[$i]];
            $faecher = array_combine($keys, array_map(fn($x) => $faecher[$x], $keys));
            $ok = inhalt_speichern($faecher, $materialien);
            $text = 'Reihenfolge gespeichert.';
        }
    }
    if ($ok === true) {
        meldung_setzen($text);
    } elseif ($ok === false) {
        meldung_setzen('Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?', 'fehler');
    }
    header('Location: verwaltung-faecher.php' . $ziel);
    exit;
}

/** Eingabefelder für Name, Farbe und Symbol. */
function fach_felder(array $f, string $praefix): string
{
    ob_start(); ?>
    <div class="feld-reihe">
      <div class="feld">
        <label for="<?= $praefix ?>-name">Name</label>
        <input id="<?= $praefix ?>-name" name="name" type="text" maxlength="40" required value="<?= e($f['name']) ?>" placeholder="z. B. Deutsch">
      </div>
      <div class="feld feld-farbe">
        <label for="<?= $praefix ?>-farbe">Farbe</label>
        <input id="<?= $praefix ?>-farbe" name="farbe" type="color" value="<?= e($f['farbe']) ?>">
      </div>
    </div>
    <div class="feld">
      <span class="feld-titel">Symbol</span>
      <div class="symbol-auswahl" style="--f:<?= e($f['farbe']) ?>">
        <?php foreach (SYMBOL_NAMEN as $icon => $name): ?>
          <label title="<?= e($name) ?>"><input type="radio" name="icon" value="<?= e($icon) ?>"<?= $f['icon'] === $icon ? ' checked' : '' ?>><?= icon($icon) ?><span class="sr"><?= e($name) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <label class="v-check"><input type="checkbox" name="sammlung" value="1"<?= !empty($f['sammlung']) ? ' checked' : '' ?>>
      <span><strong>Sammlung über alle Fächer</strong> (wie «Spiele»): Steht bei den Unterrichtsmaterialien oben, innen erscheinen die Fächer als Reiter.</span></label>
    <?php
    return (string) ob_get_clean();
}

$seite = 'login';
$titel = 'Fächer verwalten';
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
$keys = array_keys($faecher);
$offen = unterkategorien_offen($faecher);
// Materialien nach Herkunft (für die Vorschau des Vorschlags)
$nachQuelle = [];
foreach ($materialien as $m) {
    if ($m['quelle'] !== '') {
        $nachQuelle[$m['quelle']] = $m;
    }
}
?>

<section class="abschnitt verwaltung">
  <div class="huelle v-schmal">
    <a class="pfeil-link v-zurueck" href="verwaltung.php"><?= icon('chevron-left') ?> Zurück zur Übersicht</a>
    <h1>Fächer verwalten</h1>
    <p>Jedes Fach erscheint als Reiter bei den Unterrichtsmaterialien – in dieser Reihenfolge.</p>

    <?= meldung_ausgeben() ?>

    <?php if ($spieleOffen = spiele_offen($faecher, $materialien)):
      $proFach = [];
      foreach ($spieleOffen as $m) {
          $fk = array_values(array_filter($m['faecher'], fn($x) => isset($faecher[$x])))[0] ?? '';
          $proFach[$fk][] = $m;
      } ?>
      <div class="v-vorschlag v-vorschlag-spiele" id="vorschlag-spiele">
        <p><strong><?= icon('dices') ?> Vorschlag: Reiter «Spiele»</strong>
          Ich habe alle Materialien durchgesehen (auch die Entwürfe): <?= count($spieleOffen) ?> davon sind Spiele (Domino, «Ich habe, wer hat?», Bingo, Leiterspiel, Strategiespiele und Spiele-Pakete). Rätsel gehören nicht dazu.
          Die Spiele bleiben in ihrem Fach und erscheinen zusätzlich unter «Spiele», dort mit einem Reiter pro Fach:</p>
        <ul class="v-vorschlag-liste">
          <?php foreach ($proFach as $fk => $liste): ?>
            <li><strong><?= e($faecher[$fk]['name'] ?? 'Ohne Fach') ?></strong> <span class="v-vorschlag-zahl"><?= count($liste) ?></span>
              <details class="v-vorschlag-mehr"><summary>Spiele anzeigen</summary><span class="v-vorschlag-titel"><?= e(implode(' · ', array_map(fn($m) => $m['titel'] . ($m['status'] === 'entwurf' ? ' (Entwurf)' : ''), $liste))) ?></span></details></li>
          <?php endforeach; ?>
        </ul>
        <form method="post"><?= csrf_feld() ?><input type="hidden" name="aktion" value="spiele">
          <button class="knopf knopf-klein" type="submit"><?= icon('dices') ?> Reiter «Spiele» anlegen</button>
          <small>Später übernommene Spiele kommen automatisch dazu. Ob ein Material ein Spiel ist, änderst du beim Material in Schritt 3.</small>
        </form>
      </div>
    <?php endif; ?>

    <ul class="v-faecher">
      <?php foreach ($faecher as $k => $f):
        $anzahl = fach_anzahl($materialien, $k);
        $pos = array_search($k, $keys, true); ?>
        <li class="v-fach" id="fach-<?= e($k) ?>" style="--f:<?= e($f['farbe']) ?>">
          <div class="v-fach-zeile">
            <span class="v-fach-symbol"><?= icon($f['icon']) ?></span>
            <strong><?= e($f['name']) ?></strong>
            <span class="v-fach-anzahl"><?= $anzahl ?> <?= $anzahl === 1 ? 'Material' : 'Materialien' ?></span>
            <form method="post" class="v-ordnen"><?= csrf_feld() ?><input type="hidden" name="schluessel" value="<?= e($k) ?>">
              <button class="v-mini" type="submit" name="aktion" value="hoch" title="Nach vorne"<?= $pos === 0 ? ' disabled' : '' ?>><?= icon('chevron-left') ?><span class="sr">Nach vorne</span></button>
              <button class="v-mini" type="submit" name="aktion" value="runter" title="Nach hinten"<?= $pos === count($keys) - 1 ? ' disabled' : '' ?>><?= icon('chevron-right') ?><span class="sr">Nach hinten</span></button>
            </form>
            <form method="post" onsubmit="return confirm('Fach «<?= e(addslashes($f['name'])) ?>» löschen?')"><?= csrf_feld() ?>
              <input type="hidden" name="schluessel" value="<?= e($k) ?>"><input type="hidden" name="aktion" value="loeschen">
              <button class="v-mini v-loeschen" type="submit" title="Löschen"<?= $anzahl > 0 ? ' disabled' : '' ?>><?= icon('x') ?><span class="sr">Löschen</span></button>
            </form>
          </div>
          <details>
            <summary><?= icon('pencil') ?> Bearbeiten</summary>
            <form method="post" class="v-fach-form"><?= csrf_feld() ?>
              <input type="hidden" name="schluessel" value="<?= e($k) ?>"><input type="hidden" name="aktion" value="aendern">
              <?= fach_felder($f, 'f-' . $k) ?>
              <button class="knopf knopf-klein" type="submit">Speichern</button>
            </form>
          </details>
          <?php $themen = fach_themen($f); ?>
          <?php if (fach_ist_sammlung($f)): ?>
            <p class="v-hinweis"><?= icon('layers') ?> Sammlung über alle Fächer: Bei den Unterrichtsmaterialien erscheinen die Fächer als Reiter.</p>
          <?php else: ?>
          <?php if (isset($offen[$k])): ?>
            <div class="v-vorschlag">
              <p><strong><?= icon('sparkles') ?> Vorschlag für Unterkategorien</strong>
                Ich habe die Materialien in «<?= e($f['name']) ?>» durchgesehen (auch die Entwürfe). So könnten sie geordnet werden – ein Material kann in mehreren Unterkategorien stehen:</p>
              <ol class="v-vorschlag-liste">
                <?php foreach ($offen[$k] as $v):
                  $treffer = array_values(array_filter(array_map(fn($q) => $nachQuelle[$q] ?? null, (array) ($v['quellen'] ?? [])), fn($m) => $m && in_array($k, $m['faecher'], true))); ?>
                  <li><strong><?= e((string) $v['name']) ?></strong> <span class="v-vorschlag-zahl"><?= count($treffer) ?></span>
                    <?php if (!empty($v['warum'])): ?><small><?= e((string) $v['warum']) ?></small><?php endif; ?>
                    <?php $fehlen = count(array_filter((array) ($v['quellen'] ?? []), fn($q) => !isset($nachQuelle[$q]))); ?>
                    <?php if ($fehlen): ?><small class="v-vorschlag-spaeter">+ <?= $fehlen ?> noch nicht übernommene Materialien (<a href="verwaltung-import.php">Materialien übernehmen</a>) – sie werden dann automatisch hier eingeordnet.</small><?php endif; ?>
                    <?php if ($treffer):
                      $titelListe = e(implode(' · ', array_map(fn($m) => $m['titel'] . ($m['status'] === 'entwurf' ? ' (Entwurf)' : ''), $treffer))); ?>
                      <?php if (count($treffer) > 6): ?>
                        <details class="v-vorschlag-mehr"><summary><?= count($treffer) ?> Materialien anzeigen</summary><span class="v-vorschlag-titel"><?= $titelListe ?></span></details>
                      <?php else: ?>
                        <span class="v-vorschlag-titel"><?= $titelListe ?></span>
                      <?php endif; ?>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ol>
              <form method="post"><?= csrf_feld() ?><input type="hidden" name="schluessel" value="<?= e($k) ?>"><input type="hidden" name="aktion" value="vorschlag">
                <button class="knopf knopf-klein" type="submit"><?= icon('shield-check') ?> Vorschlag übernehmen</button>
                <small>Danach kannst du alles umbenennen, sortieren, löschen oder bei einzelnen Materialien ändern.</small>
              </form>
            </div>
          <?php endif; ?>
          <details class="v-themen"<?= $themen ? ' open' : '' ?>>
            <summary><?= icon('layers') ?> Unterkategorien<?= $themen ? ' (' . count($themen) . ')' : '' ?></summary>
            <form method="post" class="v-themen-form"><?= csrf_feld() ?>
              <input type="hidden" name="schluessel" value="<?= e($k) ?>"><input type="hidden" name="aktion" value="themen">
              <button class="sr" type="submit" tabindex="-1" aria-hidden="true">Speichern</button><!-- Enter = speichern -->
              <?php if ($themen): ?>
                <?php $oben = array_values(array_filter($themen, fn($t) => $t['eltern'] === '')); ?>
                <ul class="v-themen-liste">
                  <?php foreach ($themen as $t):
                    $nT = count(array_filter($materialien, fn($m) => in_array($k, $m['faecher'], true) && in_array($k . '/' . $t['schluessel'], material_themen_erweitert($m, $faecher), true)));
                    $ebene = array_column(array_filter($themen, fn($x) => $x['eltern'] === $t['eltern']), 'schluessel');
                    $pos = array_search($t['schluessel'], $ebene, true);
                    $hatKinder = (bool) themen_kinder($themen, $t['schluessel']);
                    $wahl = array_filter($oben, fn($o) => $o['schluessel'] !== $t['schluessel']); ?>
                    <li<?= $t['eltern'] !== '' ? ' class="v-themen-kind"' : '' ?>>
                      <?php if ($t['eltern'] !== ''): ?><span class="v-themen-pfeil" aria-hidden="true">↳</span><?php endif; ?>
                      <input type="text" name="thema_name[<?= e($t['schluessel']) ?>]" value="<?= e($t['name']) ?>" maxlength="40" aria-label="Name der Unterkategorie">
                      <span class="v-themen-zahl" title="Materialien"><?= $nT ?></span>
                      <?php if (!$hatKinder && $wahl): ?>
                        <select name="thema_eltern[<?= e($t['schluessel']) ?>]" aria-label="«<?= e($t['name']) ?>» gehört zu" title="Gehört zu (zweite Ebene)">
                          <option value="">oberste Ebene</option>
                          <?php foreach ($wahl as $o): ?><option value="<?= e($o['schluessel']) ?>"<?= $t['eltern'] === $o['schluessel'] ? ' selected' : '' ?>>unter «<?= e($o['name']) ?>»</option><?php endforeach; ?>
                        </select>
                      <?php endif; ?>
                      <button class="v-mini" type="submit" name="thema_ordnen" value="hoch:<?= e($t['schluessel']) ?>" title="Nach oben"<?= $pos === 0 ? ' disabled' : '' ?>><?= icon('chevron-left') ?><span class="sr">Nach oben</span></button>
                      <button class="v-mini" type="submit" name="thema_ordnen" value="runter:<?= e($t['schluessel']) ?>" title="Nach unten"<?= $pos === count($ebene) - 1 ? ' disabled' : '' ?>><?= icon('chevron-right') ?><span class="sr">Nach unten</span></button>
                      <label class="v-themen-weg" title="Löschen"><input type="checkbox" name="thema_weg[]" value="<?= e($t['schluessel']) ?>"> löschen</label>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php else: ?>
                <p class="v-hinweis">Noch keine Unterkategorien. Mit Unterkategorien erscheint das Fach bei den Unterrichtsmaterialien geordnet, mit Filter.</p>
              <?php endif; ?>
              <div class="feld">
                <label for="neu-thema-<?= e($k) ?>">Neue Unterkategorie</label>
                <input id="neu-thema-<?= e($k) ?>" name="thema_neu" type="text" maxlength="40" placeholder="z. B. Geometrie">
                <?php if ($oben = array_values(array_filter($themen, fn($t) => $t['eltern'] === ''))): ?>
                  <select name="thema_neu_eltern" aria-label="Neue Unterkategorie gehört zu">
                    <option value="">auf der obersten Ebene</option>
                    <?php foreach ($oben as $o): ?><option value="<?= e($o['schluessel']) ?>">unter «<?= e($o['name']) ?>» (zweite Ebene)</option><?php endforeach; ?>
                  </select>
                <?php endif; ?>
              </div>
              <button class="knopf knopf-klein" type="submit">Unterkategorien speichern</button>
              <small>Welche Materialien wohin gehören, wählst du beim Bearbeiten eines Materials (Schritt 3, Einordnung).</small>
            </form>
          </details>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>

    <form method="post" class="v-schritt v-fach-neu"><?= csrf_feld() ?>
      <input type="hidden" name="aktion" value="hinzufuegen">
      <h2><?= icon('sparkles') ?> Neues Fach</h2>
      <?= fach_felder(['name' => '', 'icon' => 'book-open', 'farbe' => '#3d8fd6'], 'neu') ?>
      <button class="knopf" type="submit">Fach hinzufügen</button>
    </form>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
