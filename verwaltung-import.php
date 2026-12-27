<?php
/**
 * Verwaltung: vorbereitete Materialien übernehmen (nur für Administratoren).
 * Das Paket liegt in daten/import/ (materialien.json und Titelbilder in bilder/).
 * Jedes Material wird nur einmal angelegt; die Kennung steht im Feld «quelle».
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$paket = import_paket();

// ---------- Titelbilder für die Vorschau (daten/ ist sonst gesperrt) ----------
if (isset($_GET['bild'])) {
    $datei = null;
    foreach ($paket['materialien'] ?? [] as $p) {
        if (($p['quelle'] ?? '') === $_GET['bild']) {
            $datei = import_bild_pfad((string) ($p['bild'] ?? ''));
        }
    }
    if (!$datei) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/webp');
    header('Cache-Control: private, max-age=86400');
    header('Content-Length: ' . filesize($datei));
    readfile($datei);
    exit;
}

/** Pfad eines Titelbilds im Paket (nur «bilder/name.webp»), sonst null. */
function import_bild_pfad(string $bild): ?string
{
    if (!preg_match('~^bilder/[A-Za-z0-9_-]+\.webp$~', $bild)) {
        return null;
    }
    $pfad = IMPORT_ORDNER . '/' . $bild;
    return is_file($pfad) ? $pfad : null;
}

/** Kopiert ein Titelbild aus dem Paket zu den Vorschaubildern. */
function import_bild_kopieren(string $bild, string $id): string
{
    $quelle = import_bild_pfad($bild);
    if (!$quelle || !ordner_sicherstellen(UPLOAD_ORDNER . '/vorschau')) {
        return '';
    }
    $ziel = 'uploads/vorschau/' . $id . '-' . time() . '.webp';
    return @copy($quelle, __DIR__ . '/' . $ziel) ? $ziel : '';
}

/** Symbol und Farbe für ein neues Fach, passend zum Namen. */
function import_fach_aussehen(string $name, int $nr): array
{
    $vorschlaege = [
        'deutsch' => ['book-open', '#e5484d'], 'mathematik' => ['calculator', '#3d8fd6'], 'physik' => ['atom', '#1f9e8f'],
        'biologie' => ['microscope', '#3aa856'], 'kunst' => ['palette', '#e0a516'], 'fachübergreifend' => ['puzzle', '#f07a2e'],
        'musik' => ['music', '#d6457a'], 'sachunterricht' => ['earth', '#5f9e35'], 'nmg' => ['earth', '#3aa856'],
        'medien' => ['laptop', '#5b6b7f'], 'digital' => ['laptop', '#4f6fa8'], 'informatik' => ['laptop', '#5b6b7f'],
        'ethik' => ['heart', '#c2557a'], 'religion' => ['heart', '#c2557a'], 'pädagogik' => ['graduation-cap', '#8a63d2'], 'englisch' => ['languages', '#8a63d2'],
        'französisch' => ['languages', '#8a63d2'], 'sport' => ['volleyball', '#e07a2e'], 'gestalten' => ['scissors', '#e0a516'],
    ];
    $klein = mb_strtolower($name, 'UTF-8');
    foreach ($vorschlaege as $wort => $v) {
        if (str_starts_with($klein, $wort)) {
            return ['icon' => $v[0], 'farbe' => $v[1]];
        }
    }
    $farben = ['#e5484d', '#3d8fd6', '#3aa856', '#1f9e8f', '#8a63d2', '#e0a516', '#5b6b7f', '#f07a2e'];
    return ['icon' => 'book-open', 'farbe' => $farben[$nr % count($farben)]];
}

$inhalt      = inhalt_laden();
$faecher     = $inhalt['faecher'];
$materialien = $inhalt['materialien'];
$eintraege   = $paket['materialien'] ?? [];
$da          = array_flip(array_filter(array_column($materialien, 'quelle')));

// Fächer im Paket, die häufigsten zuerst
$zaehler = [];
foreach ($eintraege as $p) {
    foreach ((array) ($p['faecher'] ?? []) as $name) {
        $zaehler[(string) $name] = ($zaehler[(string) $name] ?? 0) + 1;
    }
}
arsort($zaehler);
$quellFaecher = array_keys($zaehler);

/** Bestehendes Fach mit gleichem Namen (gross/klein egal) oder «+neu». */
$vorschlag = function (string $name) use (&$faecher): string {
    $klein = mb_strtolower(trim($name), 'UTF-8');
    foreach ($faecher as $k => $f) {
        if (mb_strtolower(trim((string) $f['name']), 'UTF-8') === $klein) {
            return (string) $k;
        }
    }
    return '+neu';
};

// Kurzbeschreibungen aus dem Paket (Quelle → Text)
$kurzPaket = [];
foreach ($eintraege as $p) {
    $k = trim(mb_substr((string) ($p['kurz'] ?? ''), 0, KURZ_MAX));
    if ($k !== '') {
        $kurzPaket[(string) ($p['quelle'] ?? '')] = $k;
    }
}

// ---------- Anlegen ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_pruefen()) {
        meldung_setzen('Das Formular ist abgelaufen. Bitte noch einmal versuchen.', 'fehler');
        header('Location: verwaltung-import.php');
        exit;
    }
    // Kurzbeschreibungen bei schon angelegten Materialien ergänzen (nur wo noch keine steht)
    if (($_POST['aktion'] ?? '') === 'kurz') {
        $n = 0;
        foreach ($materialien as &$mat) {
            $k = $kurzPaket[$mat['quelle']] ?? '';
            if ($mat['quelle'] !== '' && $k !== '' && trim($mat['kurz']) === '') {
                $mat['kurz'] = $k;
                $n++;
            }
        }
        unset($mat);
        if ($n && !inhalt_speichern($faecher, $materialien)) {
            meldung_setzen('Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?', 'fehler');
        } else {
            meldung_setzen($n === 1 ? '1 Kurzbeschreibung ergänzt.' : $n . ' Kurzbeschreibungen ergänzt.');
        }
        header('Location: verwaltung.php');
        exit;
    }
    $auswahl   = array_flip(array_map('strval', (array) ($_POST['auswahl'] ?? [])));
    $status    = ($_POST['status'] ?? '') === 'veroeffentlicht' ? 'veroeffentlicht' : 'entwurf';
    $mitNeu    = !empty($_POST['neu']);
    $zuordnung = (array) ($_POST['zuordnung'] ?? []);
    $fachKey   = [];
    foreach ($quellFaecher as $i => $name) {
        $wahl = (string) ($zuordnung[$i] ?? $vorschlag($name));
        $fachKey[$name] = $wahl === '+neu' || isset($faecher[$wahl]) ? $wahl : $vorschlag($name);
    }

    $angelegt = 0;
    $neueFaecher = [];
    $jetzt = date('c');
    foreach ($eintraege as $p) {
        $q = (string) ($p['quelle'] ?? '');
        if ($q === '' || !isset($auswahl[$q]) || isset($da[$q])) {
            continue;
        }
        $keys = [];
        foreach ((array) ($p['faecher'] ?? []) as $name) {
            $name = (string) $name;
            if (($fachKey[$name] ?? '+neu') === '+neu') {
                $vorhanden = $vorschlag($name); // evtl. eben erst angelegt
                if ($vorhanden === '+neu') {
                    $basis = datei_slug($name) ?: 'fach';
                    $vorhanden = $basis;
                    for ($n = 2; isset($faecher[$vorhanden]); $n++) {
                        $vorhanden = $basis . '-' . $n;
                    }
                    $faecher[$vorhanden] = ['name' => mb_substr(trim($name), 0, 40)] + import_fach_aussehen($name, count($faecher));
                    $neueFaecher[] = $name;
                }
                $fachKey[$name] = $vorhanden;
            }
            $keys[] = $fachKey[$name];
        }

        $id = bin2hex(random_bytes(6));
        $preis = max(0, (int) ($p['preis'] ?? 0));
        $materialien[] = material_normalisieren([
            'id'                 => $id,
            'titel'              => mb_substr(trim((string) ($p['titel'] ?? '')), 0, 120),
            'kurz'               => $kurzPaket[$q] ?? '',
            'beschreibung'       => text_formatiert_bereinigen((string) ($p['beschreibung'] ?? '')),
            'faecher'            => vorschlag_faecher_ergaenzen($faecher, array_values(array_unique($keys)), $q), // evtl. auch «Spiele»
            'zyklen'             => (array) ($p['zyklen'] ?? []),
            'typ'                => mb_substr((string) ($p['typ'] ?? ''), 0, 40),
            'umfang'             => mb_substr((string) ($p['umfang'] ?? ''), 0, 40),
            'schlagwoerter'      => array_slice((array) ($p['schlagwoerter'] ?? []), 0, 20),
            'bild'               => import_bild_kopieren((string) ($p['bild'] ?? ''), $id),
            'preis'              => $preis > 0 ? min(PREIS_MAX, max(PREIS_MIN, $preis)) : 0,
            'neu'                => $mitNeu,
            'status'             => $status,
            'erstellt'           => $jetzt,
            'veroeffentlicht_am' => $status === 'veroeffentlicht' ? $jetzt : '',
            'geaendert'          => $jetzt,
            'quelle'             => $q,
            'themen'             => vorschlag_themen($faecher, $keys, $q),
        ]);
        $da[$q] = true;
        $angelegt++;
    }

    if ($angelegt === 0) {
        meldung_setzen('Es wurde nichts angelegt. Bitte wähle mindestens ein Material aus.', 'fehler');
        header('Location: verwaltung-import.php');
        exit;
    }
    if (!inhalt_speichern($faecher, $materialien)) {
        meldung_setzen('Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?', 'fehler');
        header('Location: verwaltung-import.php');
        exit;
    }
    $text = $angelegt . ($angelegt === 1 ? ' Material wurde ' : ' Materialien wurden ')
        . ($status === 'entwurf' ? 'als Entwurf angelegt.' : 'angelegt und veröffentlicht.');
    if ($neueFaecher) {
        $text .= ' Neue Fächer: ' . implode(', ', $neueFaecher) . '.';
    }
    // Kennt das Paket die Dateinamen, geht es gleich zum Hochladen aller Dateien
    $sammeln = (bool) array_filter(import_dateien_stand(inhalt_laden()['materialien']), fn($s) => (bool) $s['fehlt']);
    meldung_setzen($text . ($sammeln ? ' Jetzt fehlen nur noch die Dateien.' : ' Die Dateien lädst du jeweils mit «Bearbeiten» hoch.'));
    header('Location: ' . ($sammeln ? 'verwaltung-dateien.php' : 'verwaltung.php'));
    exit;
}

$offen = array_values(array_filter($eintraege, fn($p) => !isset($da[(string) ($p['quelle'] ?? '')])));

// Gruppen im Paket (Feld «gruppe»): jede lässt sich für sich ansehen und anlegen
$gruppeVon = fn($p) => (string) ($p['gruppe'] ?? '');
$gruppen = array_count_values(array_map($gruppeVon, $offen));
$gruppe = isset($_GET['gruppe']) ? (string) $_GET['gruppe'] : (string) ($offen ? $gruppeVon($offen[0]) : '');
if (count($gruppen) < 2 || !isset($gruppen[$gruppe])) {
    $gruppe = null; // alles zeigen
}
$zeigen = $gruppe === null ? $eintraege : array_values(array_filter($eintraege, fn($p) => $gruppeVon($p) === $gruppe));
$offenZeigen = array_values(array_filter($zeigen, fn($p) => !isset($da[(string) ($p['quelle'] ?? '')])));
$fachZahl = array_count_values(array_merge([], ...array_map(fn($p) => array_map('strval', (array) ($p['faecher'] ?? [])), $zeigen)));
$mitDateinamen = $zeigen && count(array_filter($zeigen, fn($p) => !empty($p['dateien']))) === count($zeigen);

$seite = 'login';
$titel = 'Materialien übernehmen';
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="verwaltung.php"><?= icon('chevron-left') ?> Zurück zur Übersicht</a>
    <h1><?= e($titel) ?></h1>

    <?= meldung_ausgeben() ?>

    <?php if (!$paket): ?>
      <div class="leer">
        <?= icon('folder-lock') ?>
        <h3>Kein Paket vorhanden</h3>
        <p>Es liegen keine vorbereiteten Materialien bereit.</p>
      </div>
    <?php elseif (!$offen): ?>
      <div class="meldung meldung-ok"><?= icon('circle-check') ?><span>Alle <?= count($eintraege) ?> vorbereiteten Materialien sind bereits angelegt.</span></div>
      <a class="knopf" href="verwaltung.php">Zu meinen Materialien</a>
    <?php else: ?>
      <p class="v-einleitung">
        Hier liegen <?= count($zeigen) ?> vorbereitete Materialien mit Titel, Beschreibung, Fach, Preis und Titelbild.
        <?= count($zeigen) - count($offenZeigen) ? (count($zeigen) - count($offenZeigen)) . ' davon sind schon angelegt. ' : '' ?>
        Die Dateien fehlen noch: <?= $mitDateinamen ? 'Die lädst du im nächsten Schritt alle auf einmal hoch.' : 'Die lädst du danach bei jedem Material mit «Bearbeiten» hoch.' ?>
      </p>
      <?php if (count($gruppen) > 1): ?>
        <div class="v-fach-reiter v-gruppen" role="group" aria-label="Gruppe wählen">
          <?php foreach ($gruppen as $g => $n): $g = (string) $g; ?>
            <a class="v-reiter" style="--f:#f7a15c" href="verwaltung-import.php?gruppe=<?= e(rawurlencode($g)) ?>"<?= $g === $gruppe ? ' aria-current="page"' : '' ?>><?= e($g !== '' ? $g : 'Frühere Materialien') ?> <span><?= $n ?></span></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form class="v-import" method="post" action="verwaltung-import.php" data-import>
        <?= csrf_feld() ?>

        <fieldset class="v-schritt">
          <legend><span class="v-nr">1</span> Fächer zuordnen</legend>
          <p class="v-aktuell">Links steht das Fach aus dem Paket, rechts das Fach auf deiner Website. Fehlt ein Fach, wird es neu angelegt.</p>
          <div class="v-zuordnung">
            <?php foreach ($quellFaecher as $i => $name): if (!isset($fachZahl[$name])) { continue; } $v = $vorschlag((string) $name); ?>
              <label class="v-zuordnung-zeile">
                <span class="v-zuordnung-name"><?= e($name) ?> <small><?= $fachZahl[$name] ?></small></span>
                <?= icon('chevron-right') ?>
                <select name="zuordnung[<?= $i ?>]">
                  <option value="+neu"<?= $v === '+neu' ? ' selected' : '' ?>>Neues Fach «<?= e($name) ?>»</option>
                  <?php foreach ($faecher as $k => $f): ?>
                    <option value="<?= e($k) ?>"<?= $v === $k ? ' selected' : '' ?>><?= e($f['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <fieldset class="v-schritt">
          <legend><span class="v-nr">2</span> Sichtbarkeit</legend>
          <div class="v-umschalter">
            <label><input type="radio" name="status" value="entwurf" checked> Als Entwurf (nur für mich sichtbar)</label>
            <label><input type="radio" name="status" value="veroeffentlicht"> Sofort veröffentlichen</label>
          </div>
          <label class="v-check"><input type="checkbox" name="neu" value="1"> Abzeichen «Neu» anzeigen</label>
          <p class="v-aktuell">Ohne Datei zeigen veröffentlichte Materialien den Knopf «Folgt bald».</p>
        </fieldset>

        <fieldset class="v-schritt">
          <legend><span class="v-nr">3</span> Materialien auswählen</legend>
          <label class="v-check v-alle"><input type="checkbox" data-alle checked> Alle auswählen</label>
          <ul class="v-liste v-import-liste">
            <?php foreach ($zeigen as $p):
              $q = (string) ($p['quelle'] ?? '');
              $schon = isset($da[$q]); ?>
              <li class="v-eintrag v-import-eintrag<?= $schon ? ' ist-da' : '' ?>">
                <label class="v-import-wahl">
                  <input type="checkbox" name="auswahl[]" value="<?= e($q) ?>" data-auswahl<?= $schon ? ' disabled' : ' checked' ?>>
                  <span class="sr"><?= e($p['titel'] ?? '') ?> auswählen</span>
                </label>
                <div class="v-daumen">
                  <?php if (!empty($p['bild'])): ?><?= vorschaubild_html('verwaltung-import.php?bild=' . rawurlencode($q)) ?><?php else: ?><?= icon('file-text') ?><?php endif; ?>
                </div>
                <div class="v-info">
                  <div class="v-titelzeile">
                    <strong><?= e($p['titel'] ?? '') ?></strong>
                    <?php if ($schon): ?><span class="badge">Bereits angelegt</span><?php endif; ?>
                    <span class="badge<?= ($p['preis'] ?? 0) > 0 ? ' badge-preis' : '' ?>"><?= ($p['preis'] ?? 0) > 0 ? e(chf((int) $p['preis'])) : 'Gratis' ?></span>
                  </div>
                  <span class="v-meta">
                    <?= e(implode(' · ', (array) ($p['faecher'] ?? []))) ?>
                    <?= !empty($p['typ']) ? ' · ' . e($p['typ']) : '' ?>
                    <?= !empty($p['umfang']) ? ' · ' . e($p['umfang']) : '' ?>
                  </span>
                  <span class="v-datei"><?= e(text_formatiert_klartext((string) ($p['beschreibung'] ?? ''))) ?></span>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        </fieldset>

        <div class="v-import-fuss">
          <button class="knopf" type="submit"><?= icon('download', 'icon-hoch') ?> <span data-anzahl><?= count($offenZeigen) ?></span>&nbsp;Materialien anlegen</button>
          <span class="v-aktuell">Bereits angelegte Materialien werden nicht doppelt erstellt.</span>
        </div>
      </form>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
