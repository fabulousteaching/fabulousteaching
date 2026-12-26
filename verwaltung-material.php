<?php
/**
 * Verwaltung: Material hochladen oder bearbeiten (nur für Administratoren).
 * Ablauf wie bei einer Lernplattform: 1 Datei · 2 Beschreibung · 3 Einordnung · 4 Vorschau & Sichtbarkeit
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$inhalt      = inhalt_laden();
$faecher     = $inhalt['faecher'];
$zyklen      = $inhalt['zyklen'];
$materialien = $inhalt['materialien'];

$id    = (string) ($_GET['id'] ?? $_POST['id'] ?? '');
$index = $id !== '' ? material_finden($materialien, $id) : null;
if ($id !== '' && $index === null && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    meldung_setzen('Dieses Material gibt es nicht (mehr).', 'fehler');
    header('Location: verwaltung.php');
    exit;
}
$alt = $index !== null ? $materialien[$index] : null;
$m   = $alt ?? material_normalisieren(['id' => bin2hex(random_bytes(6)), 'status' => 'veroeffentlicht', 'neu' => true]);
$quelle = $m['link'] !== '' ? 'link' : 'datei';
$zugriff = $m['preis'] > 0 ? 'kauf' : ($m['nur_angemeldet'] ? 'angemeldet' : 'alle');
$preisEingabe = $m['preis'] > 0 ? number_format($m['preis'] / 100, 2, '.', '') : '';
$fehler = [];
$limit  = upload_limit();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // Der Server hat die ganze Anfrage verworfen, weil sie zu gross war
    $fehler[] = 'Die Datei ist zu gross. Der Server nimmt höchstens ' . groesse_text($limit) . ' an.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_pruefen()) {
        $fehler[] = 'Das Formular ist abgelaufen. Bitte noch einmal speichern.';
    } else {
        // ---------- Eingaben übernehmen ----------
        $text = fn(string $feld, int $max) => trim(mb_substr((string) ($_POST[$feld] ?? ''), 0, $max));
        $m['titel']        = $text('titel', 140);
        $roh = (string) ($_POST['beschreibung'] ?? '');
        if (mb_strlen($roh) > 30000) {
            $fehler[] = 'Die Kurzbeschreibung ist zu lang.';
        } else {
            $m['beschreibung'] = text_formatiert_bereinigen($roh);
            if (mb_strlen(text_formatiert_klartext($m['beschreibung'])) > BESCHREIBUNG_MAX) {
                $fehler[] = 'Die Kurzbeschreibung ist zu lang (höchstens ' . BESCHREIBUNG_MAX . ' Zeichen). Bitte etwas kürzen.';
            }
        }
        $m['typ']          = $text('typ', 40);
        $m['umfang']       = $text('umfang', 40);
        $m['faecher']      = array_values(array_intersect(array_keys($faecher), array_map('strval', (array) ($_POST['faecher'] ?? []))));
        $m['zyklen']       = array_values(array_intersect(array_map('intval', array_keys($zyklen)), array_map('intval', (array) ($_POST['zyklen'] ?? []))));
        $tags = array_map(fn($t) => trim(mb_substr($t, 0, 40)), explode(',', $text('schlagwoerter', 800)));
        $m['schlagwoerter'] = array_slice(array_values(array_unique(array_filter($tags, 'strlen'))), 0, 20);
        $quelle            = ($_POST['quelle'] ?? '') === 'link' ? 'link' : 'datei';
        $neuerLink         = $text('link', 500);
        $zugriff           = (string) ($_POST['zugriff'] ?? 'alle');
        $m['nur_angemeldet'] = $zugriff === 'angemeldet';
        $preisEingabe      = $text('preis', 20);
        $m['preis']        = 0;
        if ($zugriff === 'kauf') {
            $preis = preis_lesen($preisEingabe);
            if ($preis === null || $preis < PREIS_MIN || $preis > PREIS_MAX) {
                $fehler[] = 'Bitte gib einen Preis zwischen ' . chf(PREIS_MIN) . ' und ' . chf(PREIS_MAX) . ' ein (z. B. 4.50).';
            } else {
                $m['preis'] = $preis;
            }
        }
        $m['neu']          = !empty($_POST['neu']);
        $m['status']       = ($_POST['status'] ?? '') === 'entwurf' ? 'entwurf' : 'veroeffentlicht';

        // ---------- Prüfen ----------
        if ($m['titel'] === '') {
            $fehler[] = 'Bitte gib einen Titel ein.';
        }
        if (!$m['faecher']) {
            $fehler[] = 'Bitte wähle mindestens ein Fach.';
        }
        if ($quelle === 'link' && !preg_match('#^https?://[^\s]+$#i', $neuerLink)) {
            $fehler[] = 'Bitte gib eine vollständige Webadresse ein (beginnt mit https://).';
        }
        if ($quelle === 'link' && $zugriff === 'kauf') {
            $fehler[] = 'Verkaufen kannst du nur Materialien mit einer Datei, nicht mit einem Link.';
        }
        $upload = $_FILES['datei'] ?? null;
        $hatUpload = $quelle === 'datei' && $upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        // ---------- Dateien ----------
        if (!$fehler) {
            if ($hatUpload) {
                $r = material_datei_annehmen($upload, $m['id'], material_geschuetzt($m));
                if ($r['ok']) {
                    if ($alt) {
                        eigene_datei_loeschen(material_datei_pfad($alt));
                    }
                    $m['datei'] = $r['datei'];
                    $m['datei_pfad'] = $r['datei_pfad'];
                    $m['datei_name'] = $r['datei_name'];
                    $m['link'] = '';
                } else {
                    $fehler[] = $r['fehler'];
                }
            } elseif ($quelle === 'link') {
                if ($alt && $alt['datei'] !== '') {
                    eigene_datei_loeschen(material_datei_pfad($alt));
                }
                $m['datei'] = $m['datei_pfad'] = $m['datei_name'] = '';
                $m['link'] = $neuerLink;
            } elseif ($alt) {
                // Keine neue Datei: bestehende Datei bei Bedarf zwischen öffentlich/geschützt verschieben
                $m = material_zugriff_wechseln($alt, $m);
            }
        }

        if (!$fehler) {
            $hinweise = [];
            // Vorschaubild (Probleme damit verhindern das Speichern nicht)
            if (!empty($_POST['bild_entfernen'])) {
                vorschaubild_loeschen($m['bild']);
                $m['bild'] = '';
            }
            $bildUpload = $_FILES['bild'] ?? null;
            if ($bildUpload && ($bildUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $neuesBild = vorschaubild_annehmen($bildUpload, $m['id'], $bildFehler);
                if ($neuesBild) {
                    vorschaubild_loeschen($m['bild']);
                    $m['bild'] = $neuesBild;
                } else {
                    $hinweise[] = 'Vorschaubild: ' . $bildFehler;
                }
            } elseif ($m['bild'] === '' && !empty($_POST['auto_vorschau']) && $m['datei'] !== '' && str_ends_with(strtolower($m['datei']), '.pdf')) {
                $auto = vorschaubild_aus_pdf((string) material_datei_pfad($m), $m['id']);
                if ($auto) {
                    $m['bild'] = $auto;
                }
            }

            $m['beispiel']  = false;
            $m['geaendert'] = date('c');
            if ($m['status'] === 'veroeffentlicht' && $m['veroeffentlicht_am'] === '') {
                $m['veroeffentlicht_am'] = date('c'); // ab jetzt läuft der Monat mit «Neu»
            }
            if ($m['erstellt'] === '') {
                $m['erstellt'] = date('c');
            }
            if ($index === null) {
                array_unshift($materialien, $m);
            } else {
                $materialien[$index] = $m;
            }
            if (inhalt_speichern($faecher, $materialien)) {
                $was = $m['status'] === 'entwurf' ? 'als Entwurf gespeichert' : ($alt ? 'gespeichert' : 'veröffentlicht');
                meldung_setzen('«' . $m['titel'] . '» wurde ' . $was . '.' . ($hinweise ? ' ' . implode(' ', $hinweise) : ''), $hinweise ? 'info' : 'ok');
                header('Location: verwaltung.php');
                exit;
            }
            $fehler[] = 'Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?';
        }
    }
}

$neu   = $alt === null;
$seite = 'login';
$titel = $neu ? 'Material hochladen' : 'Material bearbeiten';
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="verwaltung.php"><?= icon('chevron-left') ?> Zurück zur Übersicht</a>
    <h1><?= e($titel) ?></h1>

    <?php if ($fehler): ?>
      <div class="meldung meldung-fehler" role="alert"><?= icon('x') ?><span><?= implode('<br>', array_map('e', $fehler)) ?></span></div>
    <?php endif; ?>

    <form class="v-formular" method="post" action="verwaltung-material.php<?= $neu ? '' : '?id=' . e($m['id']) ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_feld() ?>
      <input type="hidden" name="id" value="<?= $neu ? '' : e($m['id']) ?>">

      <div class="v-raster">
        <div class="v-schritte">

          <!-- 1 Datei -->
          <fieldset class="v-schritt">
            <legend><span class="v-nr">1</span> Datei</legend>
            <div class="v-umschalter" role="radiogroup" aria-label="Art des Materials">
              <label><input type="radio" name="quelle" value="datei"<?= $quelle === 'datei' ? ' checked' : '' ?>> Datei hochladen</label>
              <label><input type="radio" name="quelle" value="link"<?= $quelle === 'link' ? ' checked' : '' ?>> Link (z. B. Online-Übung)</label>
            </div>

            <div class="v-quelle" data-quelle="datei">
              <label class="dropzone" data-limit="<?= $limit ?>">
                <input type="file" name="datei" accept=".<?= implode(',.', ERLAUBTE_ENDUNGEN) ?>">
                <?= icon('download', 'dropzone-icon') ?>
                <strong class="dropzone-text"><?= $m['datei'] ? 'Neue Datei wählen, um sie zu ersetzen' : 'Datei hierher ziehen oder klicken' ?></strong>
                <small>PDF, Word, PowerPoint, Excel, ZIP, Bilder, Audio · höchstens <?= e(groesse_text($limit)) ?></small>
                <span class="dropzone-datei" hidden></span>
              </label>
              <?php if ($m['datei']):
                $pfad = material_datei_pfad($m); ?>
                <p class="v-aktuell"><?= icon('file-text') ?> Aktuelle Datei: <strong><?= e($m['datei_name'] ?: $m['datei']) ?></strong>
                  <?= $pfad && is_file($pfad) ? '(' . e(groesse_text((int) filesize($pfad))) . ')' : '<em>(Datei fehlt auf dem Server)</em>' ?></p>
              <?php endif; ?>
            </div>

            <div class="v-quelle" data-quelle="link">
              <div class="feld">
                <label for="link">Webadresse</label>
                <input id="link" name="link" type="url" placeholder="https://…" value="<?= e($m['link']) ?>">
              </div>
            </div>
          </fieldset>

          <!-- 2 Beschreibung -->
          <fieldset class="v-schritt">
            <legend><span class="v-nr">2</span> Beschreibung</legend>
            <div class="feld">
              <label for="titel">Titel <span class="pflicht">*</span></label>
              <input id="titel" name="titel" type="text" maxlength="140" required value="<?= e($m['titel']) ?>" placeholder="z. B. Wortarten-Detektive">
            </div>
            <div class="feld">
              <label for="beschreibung" id="beschreibung-titel">Kurzbeschreibung</label>
              <div class="tf" data-textformat data-max="<?= BESCHREIBUNG_MAX ?>" data-formate="<?= e(json_encode(TEXT_FORMATE, JSON_UNESCAPED_UNICODE)) ?>">
                <div class="tf-leiste" role="toolbar" aria-label="Text formatieren" aria-controls="beschreibung-editor" hidden>
                  <select data-tf-gruppe="schrift" aria-label="Schriftart" title="Schriftart">
                    <option value="tx-standard">Standardschrift</option>
                    <option value="tx-rund">Runde Schrift</option>
                    <option value="tx-verspielt">Verspielte Schrift</option>
                    <option value="tx-hand">Handschrift</option>
                  </select>
                  <select data-tf-gruppe="groesse" aria-label="Schriftgrösse" title="Schriftgrösse">
                    <option value="tx-klein">Klein</option>
                    <option value="tx-normal">Normale Grösse</option>
                    <option value="tx-gross">Gross</option>
                    <option value="tx-riesig">Sehr gross</option>
                  </select>
                  <span class="tf-trenner" aria-hidden="true"></span>
                  <button class="tf-knopf" type="button" data-tf-befehl="bold" aria-pressed="false" title="Fett (Ctrl + B)" aria-label="Fett"><?= icon('bold') ?></button>
                  <button class="tf-knopf" type="button" data-tf-befehl="italic" aria-pressed="false" title="Kursiv (Ctrl + I)" aria-label="Kursiv"><?= icon('italic') ?></button>
                  <button class="tf-knopf" type="button" data-tf-befehl="underline" aria-pressed="false" title="Unterstrichen (Ctrl + U)" aria-label="Unterstrichen"><?= icon('underline') ?></button>
                  <span class="tf-gruppe">
                    <button class="tf-knopf tf-farbknopf" type="button" data-tf-palette="farbe" aria-expanded="false" title="Schriftfarbe" aria-label="Schriftfarbe"><?= icon('baseline') ?><span class="tf-balken"></span></button>
                    <span class="tf-palette" data-tf-palette-fuer="farbe" role="group" aria-label="Schriftfarbe wählen" hidden>
                      <?php foreach (['tx-tinte' => 'Standard', 'tx-schwarz' => 'Schwarz', 'tx-orange' => 'Orange', 'tx-rot' => 'Rot', 'tx-gruen' => 'Grün', 'tx-blau' => 'Blau', 'tx-lila' => 'Lila'] as $k => $n): ?>
                        <button class="tf-farbe" type="button" data-tf-wert="<?= $k ?>" style="--c:<?= e(TEXT_FORMATE[$k][1]) ?>" title="<?= $n ?>" aria-label="<?= $n ?>"></button>
                      <?php endforeach; ?>
                    </span>
                  </span>
                  <span class="tf-gruppe">
                    <button class="tf-knopf tf-farbknopf" type="button" data-tf-palette="marker" aria-expanded="false" title="Textmarker" aria-label="Textmarker"><?= icon('highlighter') ?><span class="tf-balken"></span></button>
                    <span class="tf-palette" data-tf-palette-fuer="marker" role="group" aria-label="Textmarker wählen" hidden>
                      <?php foreach (['tx-mark-gelb' => 'Gelb', 'tx-mark-gruen' => 'Grün', 'tx-mark-rosa' => 'Rosa', 'tx-mark-blau' => 'Blau'] as $k => $n): ?>
                        <button class="tf-farbe" type="button" data-tf-wert="<?= $k ?>" style="--c:<?= e(TEXT_FORMATE[$k][1]) ?>" title="<?= $n ?>" aria-label="<?= $n ?>"></button>
                      <?php endforeach; ?>
                      <button class="tf-farbe tf-farbe-keine" type="button" data-tf-wert="" title="Kein Textmarker" aria-label="Kein Textmarker"></button>
                    </span>
                  </span>
                  <span class="tf-trenner" aria-hidden="true"></span>
                  <button class="tf-knopf" type="button" data-tf-befehl="insertUnorderedList" aria-pressed="false" title="Aufzählung" aria-label="Aufzählung"><?= icon('list') ?></button>
                  <button class="tf-knopf" type="button" data-tf-befehl="insertOrderedList" aria-pressed="false" title="Nummerierte Liste" aria-label="Nummerierte Liste"><?= icon('list-ordered') ?></button>
                  <span class="tf-trenner" aria-hidden="true"></span>
                  <button class="tf-knopf" type="button" data-tf-befehl="removeFormat" title="Formatierung entfernen" aria-label="Formatierung entfernen"><?= icon('remove-formatting') ?></button>
                </div>
                <div class="tf-editor formatiert" id="beschreibung-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="beschreibung-titel" spellcheck="true" data-platzhalter="Worum geht es? Was machen die Kinder damit?" hidden></div>
                <textarea id="beschreibung" name="beschreibung" rows="5" placeholder="Worum geht es? Was machen die Kinder damit?"><?= e(text_formatiert_html($m['beschreibung'])) ?></textarea>
              </div>
              <small class="tf-zaehler"><span data-tf-zaehler><?= mb_strlen(text_formatiert_klartext($m['beschreibung'])) ?></span> / <?= BESCHREIBUNG_MAX ?> Zeichen</small>
            </div>
          </fieldset>

          <!-- 3 Einordnung -->
          <fieldset class="v-schritt">
            <legend><span class="v-nr">3</span> Einordnung</legend>
            <div class="feld">
              <span class="feld-titel">Fach <span class="pflicht">*</span> <small>(eines oder mehrere)</small></span>
              <div class="auswahl">
                <?php foreach ($faecher as $k => $f): ?>
                  <label class="auswahl-chip" style="--f:<?= e($f['farbe']) ?>">
                    <input type="checkbox" name="faecher[]" value="<?= e($k) ?>" data-name="<?= e($f['name']) ?>" data-farbe="<?= e($f['farbe']) ?>"<?= in_array($k, $m['faecher'], true) ? ' checked' : '' ?>>
                    <?= icon($f['icon']) ?><span><?= e($f['name']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <small>Fehlt ein Fach? <a href="verwaltung-faecher.php">Fächer verwalten</a></small>
            </div>
            <div class="feld">
              <span class="feld-titel">Stufe</span>
              <div class="auswahl">
                <?php foreach ($zyklen as $nr => $name): ?>
                  <label class="auswahl-chip">
                    <input type="checkbox" name="zyklen[]" value="<?= (int) $nr ?>" data-name="<?= e($name) ?>"<?= in_array((int) $nr, $m['zyklen'], true) ? ' checked' : '' ?>>
                    <span><?= e($name) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="feld-reihe">
              <div class="feld">
                <label for="typ">Materialart</label>
                <input id="typ" name="typ" type="text" list="materialarten" maxlength="40" value="<?= e($m['typ']) ?>" placeholder="z. B. Arbeitsblatt">
                <datalist id="materialarten"><?php foreach (MATERIALARTEN as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist>
              </div>
              <div class="feld">
                <label for="umfang">Umfang</label>
                <input id="umfang" name="umfang" type="text" maxlength="40" value="<?= e($m['umfang']) ?>" placeholder="z. B. 12 Seiten">
              </div>
            </div>
            <div class="feld">
              <label for="schlagwoerter">Schlagwörter</label>
              <input id="schlagwoerter" name="schlagwoerter" type="text" maxlength="800" value="<?= e(implode(', ', $m['schlagwoerter'])) ?>" placeholder="mit Komma trennen, z. B. Nomen, Verben, Grammatik">
              <small>Helfen beim Suchen auf der Materialseite.</small>
            </div>
          </fieldset>

          <!-- 4 Vorschau & Sichtbarkeit -->
          <fieldset class="v-schritt">
            <legend><span class="v-nr">4</span> Vorschau &amp; Sichtbarkeit</legend>
            <div class="feld">
              <label for="bild">Vorschaubild</label>
              <div class="v-einfuegen" data-bild-einfuegen hidden>
                <div class="v-einfuegen-zone" contenteditable="true" spellcheck="false" autocorrect="off" autocapitalize="off" aria-label="Titelbild einfügen: Bild kopieren, hier klicken und mit Ctrl + V einfügen" data-zone><span class="v-einfuegen-cursor" data-zone-cursor aria-hidden="true">&#8203;</span>
                  <span class="v-einfuegen-symbol" contenteditable="false"><?= icon('image') ?></span>
                  <span class="v-einfuegen-text" contenteditable="false">
                    <strong data-zone-titel>Titelbild einfügen</strong>
                    <span data-zone-text>Bild kopieren, hier klicken und <kbd data-taste>Ctrl</kbd> + <kbd>V</kbd> drücken. Du kannst ein Bild auch hierher ziehen.</span>
                  </span>
                </div>
                <p class="v-einfuegen-status" data-zone-status aria-live="polite" hidden></p>
                <small class="v-einfuegen-oder">Oder eine Bilddatei auswählen:</small>
              </div>
              <input id="bild" name="bild" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
              <small>JPG, PNG oder WebP – z. B. ein Foto, ein Bildschirmfoto oder die erste Seite des Materials.</small>
              <label class="v-check"><input type="checkbox" name="auto_vorschau" value="1" checked> Ohne eigenes Bild: Vorschau aus der ersten PDF-Seite erstellen (falls der Server das kann)</label>
              <?php if ($m['bild']): ?>
                <label class="v-check"><input type="checkbox" name="bild_entfernen" value="1" id="bild_entfernen"> Aktuelles Vorschaubild entfernen</label>
              <?php endif; ?>
            </div>
            <div class="feld">
              <span class="feld-titel">Wer darf herunterladen?</span>
              <div class="v-umschalter">
                <label><input type="radio" name="zugriff" value="alle"<?= $zugriff === 'alle' ? ' checked' : '' ?>> Alle (gratis)</label>
                <label><input type="radio" name="zugriff" value="angemeldet"<?= $zugriff === 'angemeldet' ? ' checked' : '' ?>> <?= icon('lock') ?> Nur für mich (nach dem Login)</label>
                <label><input type="radio" name="zugriff" value="kauf"<?= $zugriff === 'kauf' ? ' checked' : '' ?>> <?= icon('shopping-cart') ?> Kostenpflichtig</label>
              </div>
            </div>
            <div class="feld v-preis" data-zugriff="kauf">
              <label for="preis">Preis in Franken</label>
              <div class="v-preis-eingabe"><span>CHF</span><input id="preis" name="preis" type="text" inputmode="decimal" maxlength="10" placeholder="z. B. 4.50" value="<?= e($preisEingabe) ?>"></div>
              <small>Die Datei ist dann nur nach dem Kauf erhältlich (TWINT, Karte oder PostFinance). Pro Zahlung zieht Payrexx eine kleine Gebühr ab.</small>
              <?php if (!zahlung_eingerichtet()): ?>
                <small class="v-hinweis-zahlung"><?= icon('lock') ?> Kaufen ist erst möglich, wenn du unter <a href="verwaltung-zahlung.php">Zahlungen</a> Payrexx eingerichtet hast.</small>
              <?php endif; ?>
            </div>
            <div class="feld">
              <span class="feld-titel">Status</span>
              <div class="v-umschalter">
                <label><input type="radio" name="status" value="veroeffentlicht"<?= $m['status'] === 'veroeffentlicht' ? ' checked' : '' ?>> Veröffentlicht</label>
                <label><input type="radio" name="status" value="entwurf"<?= $m['status'] === 'entwurf' ? ' checked' : '' ?>> Entwurf (nur für mich sichtbar)</label>
              </div>
            </div>
            <?php $neuBis = $m['status'] === 'veroeffentlicht' || $m['veroeffentlicht_am'] !== '' ? material_neu_bis($m) : null;
              $neuAbgelaufen = $neuBis !== null && time() >= $neuBis; ?>
            <label class="v-check"><input type="checkbox" name="neu" value="1"<?= $m['neu'] ? ' checked' : '' ?><?= $neuAbgelaufen ? ' data-abgelaufen="1"' : '' ?>>
              <span>«Neu» im ersten Monat nach dem Veröffentlichen anzeigen
                <small class="v-neu-hinweis"><?php if ($neuBis === null): ?>(der Monat beginnt, sobald das Material veröffentlicht ist)<?php elseif ($neuAbgelaufen): ?>(der Monat ist am <?= e(date('d.m.Y', $neuBis)) ?> abgelaufen)<?php else: ?>(bis am <?= e(date('d.m.Y', $neuBis)) ?>)<?php endif; ?></small></span></label>
          </fieldset>

          <div class="v-speichern">
            <button class="knopf" type="submit"><?= icon('shield-check') ?> <?= $neu ? 'Speichern' : 'Änderungen speichern' ?></button>
            <a class="pfeil-link" href="verwaltung.php">Abbrechen</a>
          </div>
        </div>

        <aside class="v-vorschau" aria-label="Vorschau">
          <span class="vorzeile-klein">Vorschau</span>
          <p class="v-vorschau-text">So erscheint die Karte bei den Unterrichtsmaterialien:</p>
          <div class="v-vorschau-karte" data-zyklen='<?= e(json_encode(array_map('strval', $zyklen), JSON_UNESCAPED_UNICODE)) ?>'>
            <?= material_karte($m, $faecher, $zyklen) ?>
          </div>
        </aside>
      </div>
    </form>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
