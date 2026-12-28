<?php
/**
 * Verwaltung: Material hochladen oder bearbeiten (nur für Administratoren).
 * Ablauf wie bei einer Lernplattform: 1 Dateien · 2 Beschreibung · 3 Einordnung · 4 Vorschau & Sichtbarkeit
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
// Aus der Bibliothek («bibliothek») oder von der Seite des Materials («material») gekommen?
$zurueck = (string) ($_GET['zurueck'] ?? $_POST['zurueck'] ?? '');
$zurueck = in_array($zurueck, ['bibliothek', 'material'], true) ? $zurueck : '';
// Woher gekommen (Übersicht, Bibliothek mit Auswahl, Fächer …)? Nach dem Speichern wieder dorthin.
$weiter = eigene_seite_url((string) ($_POST['weiter'] ?? $_GET['weiter'] ?? '')) ?: ($_SERVER['REQUEST_METHOD'] === 'GET' ? herkunft_url() : '');

// Materialpaket: aus vorhandenen Materialien zusammenstellen
$andere  = array_values(array_filter($materialien, fn($x) => $x['id'] !== $m['id']));
$paketAn = (bool) $m['paket'];
if ($alt === null && isset($_GET['paket']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    // aus der Übersicht: …?paket=1 (leer) oder …?paket=id1,id2,… (vorgewählt)
    $paketAn = true;
    $wahl = array_values(array_intersect(explode(',', (string) $_GET['paket']), array_column($andere, 'id')));
    $m = array_merge($m, paket_vorbelegen($m, $wahl, $andere));
    if ($m['preis'] > 0) {
        $zugriff = 'kauf';
        $preisEingabe = number_format($m['preis'] / 100, 2, '.', '');
    }
}

// Gespeicherte Datei für die Seitenvorschau im Formular (nur für die Verwaltung, nur PDF)
if (isset($_GET['pdf']) && $alt !== null) {
    $t = $alt['dateien'][(int) $_GET['pdf']] ?? null;
    $pfad = $t ? material_teil_pfad($alt, $t) : null;
    if (!$pfad || !is_file($pfad) || strtolower(pathinfo($pfad, PATHINFO_EXTENSION)) !== 'pdf') {
        http_response_code(404);
        exit('Nicht gefunden');
    }
    session_write_close();
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($pfad));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($pfad);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // Der Server hat die ganze Anfrage verworfen, weil sie zu gross war
    $fehler[] = 'Die Dateien sind zusammen zu gross. Der Server nimmt pro Speichern höchstens ' . groesse_text($limit) . ' an. Lade sie in mehreren Schritten hoch.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_pruefen()) {
        $fehler[] = 'Das Formular ist abgelaufen. Bitte noch einmal speichern.';
    } else {
        // ---------- Eingaben übernehmen ----------
        $text = fn(string $feld, int $max) => trim(mb_substr((string) ($_POST[$feld] ?? ''), 0, $max));
        $m['titel']        = $text('titel', 140);
        $m['kurz']         = preg_replace('~\s+~u', ' ', $text('kurz', KURZ_MAX));
        $roh = (string) ($_POST['beschreibung'] ?? '');
        if (mb_strlen($roh) > 30000) {
            $fehler[] = 'Die Beschreibung ist zu lang.';
        } else {
            $m['beschreibung'] = text_formatiert_bereinigen($roh);
            if (mb_strlen(text_formatiert_klartext($m['beschreibung'])) > BESCHREIBUNG_MAX) {
                $fehler[] = 'Die Beschreibung ist zu lang (höchstens ' . BESCHREIBUNG_MAX . ' Zeichen). Bitte etwas kürzen.';
            }
        }
        $m['typ']          = $text('typ', 40);
        $m['umfang']       = $text('umfang', 40);
        $m['faecher']      = array_values(array_intersect(array_keys($faecher), array_map('strval', (array) ($_POST['faecher'] ?? []))));
        // Unterkategorien: nur solche der gewählten Fächer
        $erlaubt = [];
        foreach ($m['faecher'] as $fk) {
            foreach (fach_themen($faecher[$fk]) as $t) {
                $erlaubt[] = $fk . '/' . $t['schluessel'];
            }
        }
        $m['themen'] = array_values(array_intersect($erlaubt, array_map('strval', (array) ($_POST['themen'] ?? []))));
        $m['klassen']      = klassen_normalisieren($_POST['klassen'] ?? []);
        $m['zyklen']       = klassen_zu_zyklen($m['klassen']);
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
        // Materialpaket: Inhalt in der gewählten Reihenfolge; leere Felder aus den Teilen ergänzen
        $paketAn    = !empty($_POST['paket_an']);
        $m['paket'] = $paketAn ? paket_normalisieren(array_values(array_unique(array_intersect(array_map('strval', (array) ($_POST['paket'] ?? [])), array_column($andere, 'id'))))) : [];
        if ($paketAn && count($m['paket']) < 2) {
            $fehler[] = 'Ein Materialpaket braucht mindestens zwei Materialien. Wähle sie in Schritt 1 aus.';
        }
        if ($m['paket']) {
            $vor = paket_vorbelegen($m, $m['paket'], $andere);
            $m['faecher'] = $m['faecher'] ?: $vor['faecher'];
            $m['klassen'] = $m['klassen'] ?: $vor['klassen'];
            $m['zyklen']  = klassen_zu_zyklen($m['klassen']);
            $m['typ']     = $m['typ'] !== '' ? $m['typ'] : $vor['typ'];
            $m['umfang']  = $m['umfang'] !== '' ? $m['umfang'] : $vor['umfang'];
        }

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
        // Dateien: neue (dateien[]), ersetzte (ersetzen[Nr] – z. B. nach dem Entfernen von Seiten), entfernte (datei_entfernen[])
        $neueDateien = $quelle === 'datei' ? hochgeladene_dateien('dateien') : [];
        $ersetzen    = $quelle === 'datei' ? hochgeladene_dateien('ersetzen') : [];
        foreach (array_merge(array_values($neueDateien), array_values($ersetzen)) as $u) {
            if (($f = material_datei_pruefen($u)) !== null) {
                $fehler[] = $f;
            }
        }
        if (count($neueDateien) > 30) {
            $fehler[] = 'Bitte höchstens 30 Dateien pro Material.';
        }

        // ---------- Dateien ----------
        $hinweise = [];
        $dateienGeaendert = false;
        if (!$fehler) {
            $geschuetzt = material_geschuetzt($m);
            if ($quelle === 'link') {
                if ($alt) {
                    material_dateien_loeschen($alt);
                }
                $dateienGeaendert = (bool) $m['dateien'];
                $m = material_dateien_setzen($m, []);
                $m['link'] = $neuerLink;
            } else {
                $m['link'] = '';
                $teile = $alt ? $alt['dateien'] : [];
                // bei geändertem Zugriff zwischen öffentlich und geschützt verschieben
                $verschoben = material_teile_verschieben($teile, $alt ? material_geschuetzt($alt) : $geschuetzt, $geschuetzt);
                if ($verschoben === null) {
                    $fehler[] = 'Die Dateien konnten nicht verschoben werden. Bitte noch einmal versuchen.';
                } else {
                    $teile = $verschoben;
                    // Im Einblick lesbare Seiten pro Datei (aus dem Browser): {"alt": {Nr: [Seiten]}, "neu": [[Seiten], …]}
                    $scharf = json_decode((string) ($_POST['seiten_scharf'] ?? ''), true);
                    $scharfAlt = is_array($scharf['alt'] ?? null) ? $scharf['alt'] : [];
                    $scharfNeu = is_array($scharf['neu'] ?? null) ? array_values($scharf['neu']) : [];
                    $geprueftNeu = is_array($scharf['neu_geprueft'] ?? null) ? array_values($scharf['neu_geprueft']) : [];
                    foreach ($teile as $k => $t) {
                        if (isset($scharfAlt[$k]) && is_array($scharfAlt[$k])) {
                            $teile[$k]['scharf'] = seiten_nummern($scharfAlt[$k]);
                        }
                    }
                    foreach ($ersetzen as $k => $u) {
                        if (!isset($teile[$k])) {
                            continue;
                        }
                        $r = material_datei_annehmen($u, $m['id'], $geschuetzt);
                        if ($r['ok']) {
                            eigene_datei_loeschen(teil_ort($teile[$k], $geschuetzt));
                            $teile[$k] = ['datei' => $r['datei'], 'datei_pfad' => $r['datei_pfad'], 'datei_name' => $teile[$k]['datei_name']]
                                + (isset($teile[$k]['scharf']) ? ['scharf' => $teile[$k]['scharf']] : []);
                            $dateienGeaendert = true;
                        } else {
                            $hinweise[] = $r['fehler'];
                        }
                    }
                    foreach (array_unique(array_map('intval', (array) ($_POST['datei_entfernen'] ?? []))) as $k) {
                        if (isset($teile[$k])) {
                            eigene_datei_loeschen(teil_ort($teile[$k], $geschuetzt));
                            unset($teile[$k]);
                            $dateienGeaendert = true;
                        }
                    }
                    foreach (array_values($neueDateien) as $nr => $u) {
                        $r = material_datei_annehmen($u, $m['id'], $geschuetzt);
                        if ($r['ok']) {
                            $teile[] = ['datei' => $r['datei'], 'datei_pfad' => $r['datei_pfad'], 'datei_name' => $r['datei_name']]
                                + (isset($scharfNeu[$nr]) && is_array($scharfNeu[$nr]) ? ['scharf' => seiten_nummern($scharfNeu[$nr])] : [])
                                + (!empty($geprueftNeu[$nr]) ? ['geprueft' => true] : []); // Regel «Seite 1 = Titelbild» schon angewendet
                            $dateienGeaendert = true;
                        } else {
                            $hinweise[] = $r['fehler'];
                        }
                    }
                    $m = material_dateien_setzen($m, $teile);
                }
            }
        }

        if (!$fehler) {
            // Einblick: Seite 1 jeder PDF mit Schriftzug, weitere Seiten verschwommen (Bilder kommen aus dem Browser)
            $m['einblick_aus'] = empty($_POST['einblick_zeigen']);
            if ($quelle === 'link' || $m['einblick_aus']) {
                material_einblick_loeschen($m);
                $m['seiten'] = [];
            } elseif (($neueSeiten = einblick_annehmen($m['id'])) !== null) {
                material_einblick_loeschen($m);
                $m['seiten'] = $neueSeiten;
            } elseif ($dateienGeaendert) {
                material_einblick_loeschen($m); // veraltet – passt nicht mehr zu den Dateien
                $m['seiten'] = [];
            }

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
            } elseif ($m['bild'] === '' && !empty($_POST['auto_vorschau']) && ($erstePdf = material_erste_pdf($m)) !== null) {
                $auto = vorschaubild_aus_pdf($erstePdf, $m['id']);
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
                header('Location: ' . nach_bearbeiten_url($m, $zurueck, $weiter));
                exit;
            }
            $fehler[] = 'Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?';
        }
    }
}

$neu   = $alt === null;
$zurueckUrl  = nach_bearbeiten_url($alt, $zurueck, $weiter);
$zurueckText = match ((string) strtok($zurueckUrl, '?#')) {
    'unterrichtsmaterialien.php' => 'Zurück zu den Unterrichtsmaterialien',
    'material.php'               => 'Zurück zum Material',
    'verwaltung.php'             => 'Zurück zur Übersicht',
    'verwaltung-faecher.php'     => 'Zurück zu den Fächern',
    'verwaltung-dateien.php'     => 'Zurück zu den Dateien',
    default                      => 'Zurück',
};
// Paketauswahl: gewählte zuerst (in ihrer Reihenfolge), dann alle anderen wie in der Übersicht
$paketListe = array_merge(
    array_values(array_filter(array_map(fn($pid) => $andere[array_search($pid, array_column($andere, 'id'), true)] ?? null, $m['paket']))),
    array_values(array_filter($andere, fn($x) => !in_array($x['id'], $m['paket'], true)))
);
$seite = 'login';
$titel = $neu ? 'Material hochladen' : 'Material bearbeiten';
$skripte = ['assets/js/verwaltung.js'];
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="<?= e($zurueckUrl) ?>"><?= icon('chevron-left') ?> <?= e($zurueckText) ?></a>
    <div class="v-titel-reihe">
      <h1><?= e($titel) ?></h1>
      <?php if ($alt !== null && material_hat_dateien($alt)): ?><a class="knopf knopf-klein knopf-hell" href="verwaltung-ansehen.php?id=<?= e(rawurlencode($alt['id'])) ?>"><?= icon('eye') ?> Original ansehen</a><?php endif; ?>
    </div>

    <?php if ($fehler): ?>
      <div class="meldung meldung-fehler" role="alert"><?= icon('x') ?><span><?= implode('<br>', array_map('e', $fehler)) ?></span></div>
    <?php endif; ?>

    <form class="v-formular" method="post" action="verwaltung-material.php<?= $neu ? '' : '?id=' . e($m['id']) ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_feld() ?>
      <?php if ($zurueck !== ''): ?><input type="hidden" name="zurueck" value="<?= e($zurueck) ?>"><?php endif; ?>
      <?php if ($weiter !== ''): ?><input type="hidden" name="weiter" value="<?= e($weiter) ?>"><?php endif; ?>
      <input type="hidden" name="id" value="<?= $neu ? '' : e($m['id']) ?>">

      <div class="v-raster">
        <div class="v-schritte">

          <!-- 1 Datei -->
          <fieldset class="v-schritt">
            <legend><span class="v-nr">1</span> Dateien</legend>

            <!-- Materialpaket aus vorhandenen Materialien -->
            <div class="v-paket<?= $paketAn ? ' ist-an' : '' ?>" data-paket data-preis-min="<?= PREIS_MIN ?>">
              <label class="v-paket-schalter"><input type="checkbox" name="paket_an" value="1" data-paket-an<?= $paketAn ? ' checked' : '' ?>>
                <span><strong><?= icon('package') ?> Materialpaket</strong> aus Materialien zusammenstellen, die schon da sind</span></label>
              <div class="v-paket-inhalt" data-paket-inhalt<?= $paketAn ? '' : ' hidden' ?>>
                <p class="v-paket-text">Wähle mindestens zwei Materialien. Wer das Paket kauft, bekommt die Dateien aller gewählten Materialien zusammen als ZIP. Eigene Dateien brauchst du nicht. Lädst du trotzdem welche hoch, bekommt man nur diese.
                  Fächer und Klassenstufen der gewählten Materialien werden in Schritt 3 angekreuzt.</p>
                <div class="v-paket-werkzeug">
                  <label class="v-suche"><?= icon('search') ?><span class="sr">Materialien suchen</span><input type="search" data-paket-suche placeholder="Titel suchen …" autocomplete="off"></label>
                  <select data-paket-fach aria-label="Nach Fach filtern">
                    <option value="">Alle Fächer</option>
                    <?php foreach ($faecher as $k => $f): ?><option value="<?= e($k) ?>"><?= e($f['name']) ?></option><?php endforeach; ?>
                  </select>
                  <label class="v-check"><input type="checkbox" data-paket-nur> nur gewählte</label>
                </div>
                <ul class="v-paket-liste" data-paket-liste>
                  <?php foreach ($paketListe as $x): $xf = $faecher[$x['faecher'][0] ?? ''] ?? ['icon' => 'file-text', 'farbe' => '#f7a15c']; ?>
                    <li data-suche="<?= e(mb_strtolower($x['titel'] . ' ' . $x['typ'], 'UTF-8')) ?>" data-faecher="<?= e(implode(' ', $x['faecher'])) ?>">
                      <label style="--f:<?= e($xf['farbe']) ?>">
                        <input type="checkbox" name="paket[]" value="<?= e($x['id']) ?>" data-preis="<?= (int) $x['preis'] ?>" data-faecher="<?= e(implode(' ', $x['faecher'])) ?>" data-klassen="<?= e(implode(' ', $x['klassen'])) ?>"<?= in_array($x['id'], $m['paket'], true) ? ' checked' : '' ?>>
                        <span class="v-paket-daumen"><?= $x['bild'] ? vorschaubild_html($x['bild']) : icon($xf['icon']) ?></span>
                        <span class="v-paket-titel"><?= e($x['titel'] ?: '(ohne Titel)') ?>
                          <small><?= e(implode(' · ', array_filter([fach_namen($x, $faecher), klassen_text($x['klassen'])]))) ?><?= material_ist_paket($x) ? ' · Materialpaket' : '' ?></small></span>
                        <?php if ($x['status'] === 'entwurf'): ?><span class="badge badge-entwurf">Entwurf</span><?php endif; ?>
                        <span class="v-paket-preis"><?= $x['preis'] > 0 ? e(chf($x['preis'])) : 'Gratis' ?></span>
                      </label>
                    </li>
                  <?php endforeach; ?>
                </ul>
                <p class="v-paket-leer" data-paket-leer hidden>Kein Material passt zur Suche.</p>
                <div class="v-paket-summe" data-paket-summe aria-live="polite"></div>
              </div>
            </div>
            <div class="v-umschalter" role="radiogroup" aria-label="Art des Materials">
              <label><input type="radio" name="quelle" value="datei"<?= $quelle === 'datei' ? ' checked' : '' ?>> Datei hochladen</label>
              <label><input type="radio" name="quelle" value="link"<?= $quelle === 'link' ? ' checked' : '' ?>> Link (z. B. Online-Übung)</label>
            </div>

            <div class="v-quelle" data-quelle="datei">
              <label class="dropzone" data-limit="<?= $limit ?>">
                <input type="file" name="dateien[]" multiple accept=".<?= implode(',.', ERLAUBTE_ENDUNGEN) ?>">
                <?= icon('download', 'dropzone-icon') ?>
                <strong class="dropzone-text"><?= $m['dateien'] ? 'Weitere Dateien hierher ziehen oder klicken' : 'Dateien hierher ziehen oder klicken' ?></strong>
                <small>Auch mehrere Dateien auf einmal · PDF, Word, PowerPoint, Excel, ZIP, Bilder, Audio · zusammen höchstens <?= e(groesse_text($limit)) ?></small>
                <span class="dropzone-datei" hidden></span>
              </label>

              <!-- Dateien des Materials; bei PDFs: Seiten ansehen und einzelne Seiten entfernen -->
              <div class="v-dateien" data-dateien data-material="<?= $neu ? '' : e($m['id']) ?>" data-vendor="assets/vendor/" data-titelbild="<?= e($m['bild']) ?>"<?= $m['seiten'] ? ' data-einblick' : '' ?>>
                <?php foreach ($m['dateien'] as $nr => $t):
                  $pfad = material_teil_pfad($m, $t);
                  $da = $pfad && is_file($pfad);
                  $istPdf = strtolower(pathinfo($t['datei'], PATHINFO_EXTENSION)) === 'pdf'; ?>
                  <div class="v-dok" data-gespeichert="<?= $nr ?>"<?= $da && $istPdf ? ' data-pdf' : '' ?> data-name="<?= e($t['datei_name']) ?>" data-scharf="<?= e(implode(',', $t['scharf'] ?? [1])) ?>">
                    <div class="v-datei-kopf">
                      <?= icon('file-text') ?>
                      <span class="v-datei-name"><strong><?= e($t['datei_name']) ?></strong>
                        <small><?= $da ? e(groesse_text((int) filesize($pfad))) : '<em>Datei fehlt auf dem Server</em>' ?><span data-seitenzahl></span></small></span>
                      <span class="v-datei-knoepfe">
                        <?php if ($da && $istPdf): ?><button class="knopf knopf-klein knopf-hell" type="button" data-seiten-zeigen aria-expanded="false">Seiten ansehen</button><?php endif; ?>
                        <label class="v-datei-weg"><input type="checkbox" name="datei_entfernen[]" value="<?= $nr ?>"> Entfernen</label>
                      </span>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
              <p class="v-hinweis" data-dateien-leer<?= $m['dateien'] ? ' hidden' : '' ?>>Noch keine Datei. Ohne Datei erscheint das Material mit «Folgt bald».</p>
              <input type="hidden" name="einblick_info" value="">
              <input type="hidden" name="seiten_scharf" value="">
              <input type="file" name="einblick[]" multiple hidden tabindex="-1" aria-hidden="true">
              <label class="v-check"><input type="checkbox" name="einblick_zeigen" value="1"<?= $m['einblick_aus'] ? '' : ' checked' ?>> Einblick zeigen: Seiten auf «Scharf» (sonst Seite 1) lesbar mit «© fabulousteaching» darüber, die übrigen verschwommen – festlegen unter «Seiten ansehen»</label>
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
              <label for="kurz">Kurzbeschreibung <small>(steht in der Übersicht unter dem Titel)</small></label>
              <input id="kurz" name="kurz" type="text" maxlength="<?= KURZ_MAX ?>" value="<?= e($m['kurz']) ?>" placeholder="Leer lassen: Es wird der Anfang der Beschreibung genommen">
            </div>
            <div class="feld">
              <label for="beschreibung" id="beschreibung-titel">Beschreibung <small>(erscheint, wenn man das Material anklickt)</small></label>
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
            <?php foreach ($faecher as $k => $f): if (!($themen = fach_themen($f))) { continue; } ?>
              <div class="feld v-themen-wahl" data-themen-fach="<?= e($k) ?>"<?= in_array($k, $m['faecher'], true) ? '' : ' hidden' ?>>
                <span class="feld-titel"><?= e($f['name']) ?>: Unterkategorie <small>(eine oder mehrere)</small></span>
                <div class="auswahl">
                  <?php $mitEltern = material_themen_erweitert($m, $faecher);
                  foreach ($themen as $t): if ($t['eltern'] !== '') { continue; }
                    $wert = $k . '/' . $t['schluessel'];
                    $chip = '<label class="auswahl-chip"><input type="checkbox" name="themen[]" value="' . e($wert) . '"' . (in_array($wert, $mitEltern, true) ? ' checked' : '') . '><span>' . e($t['name']) . '</span></label>';
                    if (!($kinder = themen_kinder($themen, $t['schluessel']))) { echo $chip; continue; } ?>
                    <span class="v-themen-gruppe" role="group" aria-label="<?= e($t['name']) ?>">
                      <?= $chip ?><span class="v-themen-pfeil" aria-hidden="true">›</span>
                      <?php foreach ($kinder as $c): $cw = $k . '/' . $c['schluessel']; ?>
                        <label class="auswahl-chip v-themen-kind"><input type="checkbox" name="themen[]" value="<?= e($cw) ?>" data-eltern="<?= e($wert) ?>"<?= in_array($cw, $m['themen'], true) ? ' checked' : '' ?>><span><?= e($c['name']) ?></span></label>
                      <?php endforeach; ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
            <div class="feld">
              <span class="feld-titel">Klassenstufe <small>(eine oder mehrere – danach filtern die Besucherinnen und Besucher)</small></span>
              <div class="auswahl auswahl-klassen">
                <?php foreach (KLASSEN as $nr => $name): ?>
                  <label class="auswahl-chip" title="<?= e($name) ?>">
                    <input type="checkbox" name="klassen[]" value="<?= (int) $nr ?>"<?= in_array((int) $nr, $m['klassen'], true) ? ' checked' : '' ?>>
                    <span><?= $nr === 0 ? 'Kindergarten' : e($nr . '.') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <small data-klassen-text><?= $m['klassen'] ? 'Angezeigt als «' . e(klassen_text($m['klassen'])) . '»' : 'Ohne Klassenstufe erscheint das Material nicht, wenn jemand nach Klassen filtert.' ?></small>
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
            <a class="pfeil-link" href="<?= e($zurueckUrl) ?>">Abbrechen</a>
          </div>
        </div>

        <aside class="v-vorschau" aria-label="Vorschau">
          <span class="vorzeile-klein">Vorschau</span>
          <p class="v-vorschau-text">So erscheint das Material in der Übersicht:</p>
          <div class="v-vorschau-karte">
            <?= material_kachel($m, $faecher) ?>
          </div>
          <?php if (!$neu): ?><p class="v-vorschau-text"><a class="pfeil-link" href="material.php?id=<?= e(rawurlencode($m['id'])) ?>" target="_blank" rel="noopener">Gespeicherte Detailansicht öffnen <?= icon('external-link') ?></a></p><?php endif; ?>
        </aside>
      </div>
    </form>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
