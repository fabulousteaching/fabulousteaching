<?php
/**
 * Verwaltung: Zahlungen einrichten (Payrexx) – nur für Administratoren.
 * Die Angaben werden nur auf dem Server gespeichert (daten/zahlung.php), nie im Repository.
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

$e = zahlung_einstellungen();
$fehler = [];
$pruefung = null;
$mailTest = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_pruefen()) {
        $fehler[] = 'Das Formular ist abgelaufen. Bitte noch einmal speichern.';
    } elseif (($_POST['aktion'] ?? '') === 'pruefen') {
        $pruefung = payrexx_verbindung_pruefen();
    } elseif (($_POST['aktion'] ?? '') === 'mailtest') {
        $an = $e['kontakt'] !== '' ? $e['kontakt'] : $e['smtp_benutzer'];
        if ($an === '') {
            $mailTest = ['ok' => false, 'an' => '', 'fehler' => 'Es ist noch keine E-Mail-Adresse eingetragen.'];
        } else {
            $ok = mail_senden($an, 'Test-E-Mail von fabulousteaching',
                "Grüezi\n\nDiese Test-E-Mail kommt von deiner Website (Verwaltung → Zahlungen).\n"
                . "Wenn du sie liest, kommen auch die Kauf-E-Mails mit dem Download-Link an.\n\nfabulousteaching\n");
            $mailTest = ['ok' => $ok, 'an' => $an, 'fehler' => mail_letzter_fehler()];
            zahlung_log($ok ? 'Test-E-Mail verschickt' . (smtp_eingerichtet() ? ' (über das Postfach)' : ' (über mail())')
                : 'Test-E-Mail: Fehler – ' . mail_letzter_fehler());
        }
    } else {
        $text = fn(string $feld, int $max) => trim(mb_substr((string) ($_POST[$feld] ?? ''), 0, $max));
        $neu = $e;
        $instanz = strtolower($text('instanz', 80));
        // Auch die ganze Adresse wird verstanden: https://meinname.payrexx.com → meinname
        $instanz = (string) preg_replace('#^(https?://)?([a-z0-9-]+)(\.payrexx\.com)?/?.*$#', '$2', $instanz);
        $neu['instanz'] = $instanz;
        $schluessel = $text('schluessel', 200);
        if ($schluessel !== '') {
            $neu['schluessel'] = $schluessel;
        }
        if (!empty($_POST['schluessel_loeschen'])) {
            $neu['schluessel'] = '';
        }
        $neu['name']       = $text('name', 120);
        $neu['adresse']    = trim(str_replace("\r", '', mb_substr((string) ($_POST['adresse'] ?? ''), 0, 300)));
        $neu['kontakt']    = $text('kontakt', 200);
        $neu['meldung_an'] = $text('meldung_an', 200);
        $neu['smtp_benutzer'] = strtolower($text('smtp_benutzer', 200));
        $passwort = mb_substr((string) ($_POST['smtp_passwort'] ?? ''), 0, 200); // Leerzeichen gehören zum Passwort
        if ($passwort !== '') {
            $neu['smtp_passwort'] = $passwort;
        }
        if (!empty($_POST['smtp_passwort_loeschen']) || $neu['smtp_benutzer'] === '') {
            $neu['smtp_passwort'] = '';
        }
        $neu['smtp_server'] = strtolower($text('smtp_server', 120)) ?: SMTP_SERVER;
        $neu['smtp_port'] = (int) ($_POST['smtp_port'] ?? 465) === 587 ? 587 : 465;
        $modus = (string) ($_POST['modus'] ?? 'aus');
        $neu['modus'] = in_array($modus, ['aus', 'test', 'an'], true) ? $modus : 'aus';

        if ($neu['instanz'] !== '' && !preg_match('/^[a-z0-9-]{2,60}$/', $neu['instanz'])) {
            $fehler[] = 'Der Instanz-Name besteht nur aus Kleinbuchstaben, Ziffern und Bindestrichen (z. B. «meinname» aus meinname.payrexx.com).';
        }
        if ($schluessel !== '' && !preg_match('/^[A-Za-z0-9._-]{10,200}$/', $schluessel)) {
            $fehler[] = 'Der API-Schlüssel sieht nicht richtig aus. Bitte kopiere ihn noch einmal vollständig aus Payrexx.';
        }
        if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $neu['smtp_server'])) {
            $fehler[] = 'Der Postausgangsserver sieht nicht richtig aus (bei Infomaniak: mail.infomaniak.com).';
        }
        if ($neu['smtp_benutzer'] !== '' && $neu['smtp_passwort'] === '' && empty($_POST['smtp_passwort_loeschen'])) {
            $fehler[] = 'Für das Postfach braucht es auch das Passwort.';
        }
        foreach (['kontakt' => 'Kontakt-E-Mail', 'meldung_an' => 'E-Mail für Verkaufsmeldungen', 'smtp_benutzer' => 'Postfach für den Versand'] as $feld => $name) {
            if ($neu[$feld] !== '' && !filter_var($neu[$feld], FILTER_VALIDATE_EMAIL)) {
                $fehler[] = $name . ': Bitte eine gültige E-Mail-Adresse eingeben.';
            }
        }
        if ($neu['modus'] !== 'aus' && ($neu['instanz'] === '' || $neu['schluessel'] === '')) {
            $fehler[] = 'Zum Einschalten braucht es den Instanz-Namen und den API-Schlüssel.';
        }
        if ($neu['modus'] === 'an' && ($neu['name'] === '' || $neu['adresse'] === '' || $neu['kontakt'] === '')) {
            $fehler[] = 'Bevor alle kaufen können, braucht es Name, Adresse und Kontakt-E-Mail (für Impressum, AGB und Quittung).';
        }
        if (!$fehler) {
            if (zahlung_speichern($neu)) {
                meldung_setzen('Die Einstellungen für die Zahlungen sind gespeichert.');
                header('Location: verwaltung-zahlung.php');
                exit;
            }
            $fehler[] = 'Speichern hat nicht geklappt. Ist der Ordner «daten» auf dem Server beschreibbar?';
        }
        $e = $neu;
    }
}

$webhook = seiten_url() . '/zahlung-meldung.php';
$seite = 'login';
$titel = 'Zahlungen einrichten';
$noindex = true;
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="verwaltung.php"><?= icon('chevron-left') ?> Zurück zur Übersicht</a>
    <h1>Zahlungen einrichten</h1>
    <?= meldung_ausgeben() ?>
    <?php if ($fehler): ?>
      <div class="meldung meldung-fehler" role="alert"><?= icon('x') ?><span><?= implode('<br>', array_map('e', $fehler)) ?></span></div>
    <?php endif; ?>
    <?php if ($mailTest !== null): ?>
      <?php if ($mailTest['ok']): ?>
        <div class="meldung meldung-ok" role="status"><?= icon('mail') ?><span>Die Test-E-Mail ist an <?= e($mailTest['an']) ?> verschickt. Schau in deinem Posteingang nach (auch im Spam-Ordner).</span></div>
      <?php else: ?>
        <div class="meldung meldung-fehler" role="alert"><?= icon('x') ?><span>Die Test-E-Mail konnte nicht verschickt werden: <?= e($mailTest['fehler']) ?></span></div>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($pruefung !== null): ?>
      <?php if ($pruefung['ok']): ?>
        <div class="meldung meldung-ok" role="status"><?= icon('shield-check') ?><span>Die Verbindung zu Payrexx funktioniert. Instanz und API-Schlüssel stimmen.</span></div>
      <?php else: ?>
        <div class="meldung meldung-fehler" role="alert"><?= icon('x') ?><span>Keine Verbindung zu Payrexx: <?= e($pruefung['fehler']) ?> Bitte prüfe Instanz-Name und API-Schlüssel.</span></div>
      <?php endif; ?>
    <?php endif; ?>

    <div class="zahlung-raster">
      <form class="v-formular box" method="post" action="verwaltung-zahlung.php" novalidate>
        <?= csrf_feld() ?>
        <h2><?= icon('credit-card') ?> Payrexx</h2>
        <div class="feld">
          <label for="instanz">Instanz-Name</label>
          <input id="instanz" name="instanz" type="text" maxlength="80" autocomplete="off" value="<?= e($e['instanz']) ?>" placeholder="z. B. meinname">
          <small>Der Teil vor «.payrexx.com» in der Adresse deines Payrexx-Kontos.</small>
        </div>
        <div class="feld">
          <label for="schluessel">API-Schlüssel</label>
          <input id="schluessel" name="schluessel" type="password" maxlength="200" autocomplete="new-password"
                 placeholder="<?= $e['schluessel'] !== '' ? 'gespeichert (endet auf …' . e(substr($e['schluessel'], -4)) . ') – leer lassen zum Behalten' : 'aus Payrexx einfügen' ?>">
          <small>In Payrexx unter Einstellungen → API einen Schlüssel erstellen und hier einfügen. Er wird nur auf dem Server gespeichert.</small>
          <?php if ($e['schluessel'] !== ''): ?>
            <label class="v-check"><input type="checkbox" name="schluessel_loeschen" value="1"> Gespeicherten Schlüssel löschen</label>
          <?php endif; ?>
        </div>

        <h2><?= icon('user') ?> Angaben zu dir</h2>
        <p class="v-erklaerung">Erscheinen im Impressum, in den AGB und auf der Quittung. Für einen Online-Verkauf sind Name, Adresse und E-Mail vorgeschrieben.</p>
        <div class="feld">
          <label for="name">Name</label>
          <input id="name" name="name" type="text" maxlength="120" autocomplete="name" value="<?= e($e['name']) ?>">
        </div>
        <div class="feld">
          <label for="adresse">Adresse</label>
          <textarea id="adresse" name="adresse" rows="3" maxlength="300" placeholder="Strasse Nr.&#10;PLZ Ort"><?= e($e['adresse']) ?></textarea>
        </div>
        <div class="feld">
          <label for="kontakt">Kontakt-E-Mail für Käuferinnen und Käufer</label>
          <input id="kontakt" name="kontakt" type="email" maxlength="200" value="<?= e($e['kontakt']) ?>">
          <small>Antworten auf die Kauf-E-Mail kommen an diese Adresse.</small>
        </div>
        <div class="feld">
          <label for="meldung_an">E-Mail bei jedem Verkauf an (freiwillig)</label>
          <input id="meldung_an" name="meldung_an" type="email" maxlength="200" value="<?= e($e['meldung_an']) ?>">
        </div>

        <h2><?= icon('mail') ?> E-Mail-Versand</h2>
        <p class="v-erklaerung">Über dieses Postfach verschickt die Website die Kauf-E-Mails mit dem Download-Link. Käuferinnen und Käufer sehen diese Adresse als Absender.</p>
        <div class="feld">
          <label for="smtp_benutzer">E-Mail-Adresse des Postfachs</label>
          <input id="smtp_benutzer" name="smtp_benutzer" type="email" maxlength="200" autocomplete="off" value="<?= e($e['smtp_benutzer']) ?>" placeholder="z. B. info@fabulousteaching.ch">
          <small>Ein Postfach bei Infomaniak. Ohne Postfach versucht die Website die PHP-Funktion mail(), die bei Infomaniak abgeschaltet ist.</small>
        </div>
        <div class="feld">
          <label for="smtp_passwort">Passwort des Postfachs</label>
          <input id="smtp_passwort" name="smtp_passwort" type="password" maxlength="200" autocomplete="new-password"
                 placeholder="<?= $e['smtp_passwort'] !== '' ? 'gespeichert – leer lassen zum Behalten' : 'Passwort des Postfachs' ?>">
          <small>Das Passwort der E-Mail-Adresse, wie du es in einem Mailprogramm (z. B. auf dem Handy) eingibst – nicht das Passwort deines Infomaniak-Kontos. Es wird nur auf dem Server gespeichert.</small>
          <?php if ($e['smtp_passwort'] !== ''): ?>
            <label class="v-check"><input type="checkbox" name="smtp_passwort_loeschen" value="1"> Gespeichertes Passwort löschen</label>
          <?php endif; ?>
        </div>
        <div class="feld-reihe">
          <div class="feld">
            <label for="smtp_server">Postausgangsserver</label>
            <input id="smtp_server" name="smtp_server" type="text" maxlength="120" autocomplete="off" value="<?= e($e['smtp_server']) ?>">
          </div>
          <div class="feld">
            <label for="smtp_port">Port</label>
            <select id="smtp_port" name="smtp_port">
              <option value="465"<?= $e['smtp_port'] === 465 ? ' selected' : '' ?>>465 (SSL)</option>
              <option value="587"<?= $e['smtp_port'] === 587 ? ' selected' : '' ?>>587 (STARTTLS)</option>
            </select>
          </div>
        </div>

        <h2><?= icon('shopping-cart') ?> Verkauf</h2>
        <div class="v-umschalter v-umschalter-senkrecht">
          <label><input type="radio" name="modus" value="aus"<?= $e['modus'] === 'aus' ? ' checked' : '' ?>> Aus – Materialien mit Preis zeigen «Bald erhältlich»</label>
          <label><input type="radio" name="modus" value="test"<?= $e['modus'] === 'test' ? ' checked' : '' ?>> Test – nur ich sehe Warenkorb und Kaufen-Knöpfe (wenn ich angemeldet bin)</label>
          <label><input type="radio" name="modus" value="an"<?= $e['modus'] === 'an' ? ' checked' : '' ?>> An – alle können kaufen</label>
        </div>

        <div class="v-speichern">
          <button class="knopf" type="submit"><?= icon('shield-check') ?> Speichern</button>
        </div>
      </form>

      <aside class="zahlung-hilfe">
        <div class="box">
          <h2><?= icon('shield-check') ?> Verbindung prüfen</h2>
          <p>Prüft mit den gespeicherten Angaben, ob Payrexx antwortet.</p>
          <form method="post" action="verwaltung-zahlung.php">
            <?= csrf_feld() ?><input type="hidden" name="aktion" value="pruefen">
            <button class="knopf knopf-klein knopf-hell" type="submit"<?= zahlung_eingerichtet() ? '' : ' disabled' ?>>Verbindung prüfen</button>
          </form>
        </div>
        <div class="box">
          <h2><?= icon('mail') ?> E-Mail-Versand prüfen</h2>
          <p>Schickt eine Test-E-Mail an <?= $e['kontakt'] !== '' ? 'deine Kontakt-Adresse' : 'das Postfach' ?>, <?= smtp_eingerichtet() ? 'über das eingetragene Postfach' : '<strong>noch ohne Postfach</strong> (über mail())' ?>.</p>
          <form method="post" action="verwaltung-zahlung.php">
            <?= csrf_feld() ?><input type="hidden" name="aktion" value="mailtest">
            <button class="knopf knopf-klein knopf-hell" type="submit"<?= ($e['kontakt'] !== '' || $e['smtp_benutzer'] !== '') ? '' : ' disabled' ?>>Test-E-Mail schicken</button>
          </form>
        </div>
        <div class="box">
          <h2><?= icon('radio') ?> Webhook bei Payrexx</h2>
          <p>Damit deine Website auch dann von einer Zahlung erfährt, wenn jemand das Fenster nach dem Bezahlen schliesst: In Payrexx unter «Webhooks» einen neuen Webhook mit dieser Adresse anlegen (Format: JSON).</p>
          <p class="zahlung-adresse"><code><?= e($webhook) ?></code></p>
        </div>
        <div class="box">
          <h2><?= icon('list') ?> Zahlungsprotokoll</h2>
          <?php $protokoll = zahlung_log_letzte(15); ?>
          <?php if (!$protokoll): ?>
            <p>Noch keine Einträge. Hier erscheint jede Meldung von Payrexx und jede Zahlung, bei einem Fehler mit der Ursache.</p>
          <?php else: ?>
            <p>Die letzten Meldungen von Payrexx und Zahlungen, neueste zuerst:</p>
            <ol class="zahlung-protokoll">
              <?php foreach ($protokoll as [$zeit, $text]): $ts = strtotime($zeit); ?>
                <li class="<?= preg_match('/Fehler|Abbruch|fehlgeschlagen|nicht verschickt/u', $text) ? 'ist-fehler' : '' ?>"><time datetime="<?= e($zeit) ?>"><?= $ts ? e(date('d.m. H:i', $ts)) : '' ?></time> <?= e($text) ?></li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>
        </div>
        <div class="box">
          <h2><?= icon('sparkles') ?> So probierst du es aus</h2>
          <ol class="zahlung-schritte">
            <li>Oben Instanz und API-Schlüssel eintragen, speichern, «Verbindung prüfen».</li>
            <li>Unter «E-Mail-Versand» dein Postfach eintragen, speichern, «Test-E-Mail schicken».</li>
            <li>In Payrexx beim Zahlungsanbieter den <strong>Testmodus</strong> einschalten.</li>
            <li>Hier «Test – nur ich» wählen und bei einem Material einen Preis setzen.</li>
            <li>Material in den Warenkorb legen, bezahlen, herunterladen.</li>
            <li>Klappt alles: Testmodus in Payrexx ausschalten und hier «An» wählen.</li>
          </ol>
        </div>
        <div class="box">
          <h2><?= icon('file-text') ?> Rechtliches prüfen</h2>
          <p>Bitte lies diese Seiten durch, bevor du den Verkauf für alle einschaltest:</p>
          <ul class="zahlung-links">
            <li><a href="agb.php" target="_blank">AGB</a></li>
            <li><a href="datenschutz.php" target="_blank">Datenschutzerklärung</a></li>
            <li><a href="impressum.php" target="_blank">Impressum</a></li>
          </ul>
        </div>
      </aside>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
