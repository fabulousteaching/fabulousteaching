<?php
/**
 * Warenkorb und Kasse.
 * - aktion=dazu / entfernen: Material in den Warenkorb (Cookie) legen bzw. herausnehmen
 * - aktion=kasse: Bestellung anlegen und zur Zahlungsseite von Payrexx weiterleiten
 */
require __DIR__ . '/inc/start.php';
header('Cache-Control: no-store');

$aktion = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['aktion'] ?? '') : '';

// ---------- Warenkorb ändern ----------
if ($aktion === 'dazu' || $aktion === 'entfernen') {
    $id = (string) ($_POST['id'] ?? '');
    $ids = korb_ids();
    if ($aktion === 'dazu' && preg_match('/^[a-z0-9]{4,32}$/', $id)) {
        $ids[] = $id;
    } else {
        $ids = array_values(array_diff($ids, [$id]));
    }
    korb_setzen($ids);
    header('Location: warenkorb.php', true, 303);
    exit;
}

$materialien = korb_materialien();
if (count($materialien) !== count(korb_ids())) {
    // nicht mehr erhältliche Materialien still aus dem Warenkorb nehmen
    korb_setzen(array_column($materialien, 'id'));
}
$summe = array_sum(array_column($materialien, 'preis'));
$faecher = inhalt_laden()['faecher'];
$fehler = [];
$email = '';

// ---------- Kasse ----------
if ($aktion === 'kasse') {
    $email = trim(mb_substr((string) ($_POST['email'] ?? ''), 0, 200));
    if (!verkauf_offen()) {
        $fehler[] = 'Kaufen ist im Moment leider nicht möglich.';
    } elseif (trim((string) ($_POST['webseite'] ?? '')) !== '' || !kasse_token_ok((string) ($_POST['token'] ?? ''))) {
        $fehler[] = 'Die Seite war zu lange offen. Bitte klicke noch einmal auf «Weiter zur Bezahlung».';
    } else {
        if (!$materialien) {
            $fehler[] = 'Dein Warenkorb ist leer.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $fehler[] = 'Bitte gib eine gültige E-Mail-Adresse ein. Dorthin schicken wir dir den Download-Link.';
        }
        if (empty($_POST['agb'])) {
            $fehler[] = 'Bitte bestätige, dass du die AGB akzeptierst.';
        }
        if ($materialien && (int) ($_POST['summe'] ?? -1) !== $summe) {
            $fehler[] = 'Dein Warenkorb hat sich in der Zwischenzeit geändert. Bitte prüfe ihn und klicke noch einmal auf «Weiter zur Bezahlung».';
        }
        if (!$fehler && kasse_gedrosselt()) {
            $fehler[] = 'Zu viele Versuche in kurzer Zeit. Bitte warte eine Weile und versuche es dann noch einmal.';
        }
    }

    if (!$fehler) {
        $b = bestellung_anlegen($email, $materialien);
        if (!bestellung_speichern($b)) {
            zahlung_log('Bestellung konnte nicht gespeichert werden (Ordner daten/bestellungen beschreibbar?)');
            $fehler[] = 'Die Bestellung konnte nicht gespeichert werden. Bitte versuche es später noch einmal.';
        } else {
            $r = payrexx_zahlungsseite($b);
            $link = $r['ok'] ? (string) ($r['daten']['link'] ?? '') : '';
            if ($link !== '' && preg_match('#^https?://#i', $link)) {
                $b['payrexx'] = ['gateway' => $r['daten']['id'] ?? null, 'link' => $link, 'status' => (string) ($r['daten']['status'] ?? 'waiting')];
                bestellung_speichern($b);
                header('Location: ' . $link, true, 303);
                exit;
            }
            zahlung_log($b['nr'] . ' Zahlungsseite konnte nicht erstellt werden: ' . ($r['fehler'] ?? 'keine Adresse erhalten'));
            $b['status'] = 'fehler';
            bestellung_speichern($b);
            $fehler[] = 'Die Bezahlung ist gerade nicht möglich. Bitte versuche es in ein paar Minuten noch einmal.';
        }
    }
}

$hinweis = match ((string) ($_GET['zahlung'] ?? '')) {
    'abgebrochen'    => 'Du hast die Zahlung abgebrochen. Dein Warenkorb ist noch da – du kannst es jederzeit noch einmal versuchen.',
    'fehlgeschlagen' => 'Die Zahlung hat leider nicht geklappt. Es wurde nichts abgebucht. Versuche es gerne noch einmal, zum Beispiel mit einer anderen Zahlungsart.',
    default          => '',
};

$seite   = 'warenkorb';
$titel   = 'Warenkorb';
$noindex = true;
require __DIR__ . '/inc/kopf.php';
?>

<section class="seitenkopf">
  <div class="huelle">
    <div class="seitenkopf-karte kritzel">
      <div class="deko" aria-hidden="true"><?= icon('shopping-cart') ?></div>
      <div class="seitenkopf-inhalt">
        <h1>Warenkorb</h1>
        <p>Bezahlen kannst du mit TWINT, Kredit- oder Debitkarte. Gleich danach kannst du deine Materialien herunterladen.</p>
      </div>
    </div>
  </div>
</section>

<section class="abschnitt" style="padding-top:28px">
  <div class="huelle">
    <?php if ($hinweis): ?>
      <div class="meldung meldung-info" role="status"><?= icon('credit-card') ?><span><?= e($hinweis) ?></span></div>
    <?php endif; ?>
    <?php if ($fehler): ?>
      <div class="meldung meldung-fehler" role="alert"><?= icon('x') ?><span><?= implode('<br>', array_map('e', $fehler)) ?></span></div>
    <?php endif; ?>

    <?php if (!$materialien): ?>
      <div class="leer">
        <?= icon('shopping-cart') ?>
        <h3>Dein Warenkorb ist leer</h3>
        <p>Bei den Unterrichtsmaterialien findest du Materialien zum Kaufen und viele zum Gratis-Herunterladen.</p>
        <a class="knopf knopf-klein" href="unterrichtsmaterialien.php"><?= icon('book-open') ?> Zu den Unterrichtsmaterialien</a>
      </div>
    <?php else: ?>
      <div class="korb">
        <ul class="korb-liste">
          <?php foreach ($materialien as $m):
            $fach = $faecher[$m['faecher'][0] ?? ''] ?? ['icon' => 'file-text', 'farbe' => '#f7a15c']; ?>
            <li class="korb-eintrag" style="--f:<?= e($fach['farbe']) ?>">
              <div class="korb-bild"><?php if ($m['bild']): ?><img src="<?= e($m['bild']) ?>" alt="" loading="lazy"><?php else: ?><?= icon($fach['icon']) ?><?php endif; ?></div>
              <div class="korb-info">
                <strong><?= e($m['titel']) ?></strong>
                <span><?= e(implode(' · ', array_filter([fach_namen($m, $faecher), $m['typ'], $m['umfang']]))) ?></span>
              </div>
              <span class="korb-preis"><?= e(chf($m['preis'])) ?></span>
              <form method="post" action="warenkorb.php">
                <input type="hidden" name="aktion" value="entfernen"><input type="hidden" name="id" value="<?= e($m['id']) ?>">
                <button class="korb-entfernen" type="submit" aria-label="«<?= e($m['titel']) ?>» entfernen" title="Entfernen"><?= icon('trash-2') ?></button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>

        <form class="box korb-kasse" method="post" action="warenkorb.php" novalidate>
          <input type="hidden" name="aktion" value="kasse">
          <input type="hidden" name="token" value="<?= e(kasse_token()) ?>">
          <input type="hidden" name="summe" value="<?= (int) $summe ?>">
          <div class="korb-falle" aria-hidden="true"><label>Webseite <input type="text" name="webseite" tabindex="-1" autocomplete="off"></label></div>

          <div class="korb-total"><span>Total</span><strong><?= e(chf($summe)) ?></strong></div>
          <div class="feld">
            <label for="email">Deine E-Mail-Adresse</label>
            <input id="email" name="email" type="email" required autocomplete="email" inputmode="email" maxlength="200" value="<?= e($email) ?>" placeholder="name@beispiel.ch">
            <small>Dorthin schicken wir dir den Download-Link und die Bestätigung.</small>
          </div>
          <label class="v-check korb-agb"><input type="checkbox" name="agb" value="1"<?= !empty($_POST['agb']) ? ' checked' : '' ?>>
            <span>Ich akzeptiere die <a href="agb.php" target="_blank" rel="noopener">AGB</a> und habe die <a href="datenschutz.php" target="_blank" rel="noopener">Datenschutzerklärung</a> gelesen. Ich weiss, dass ich die Dateien sofort erhalte und digitale Inhalte darum nicht zurückgegeben werden können.</span></label>
          <?php if (verkauf_offen()): ?>
            <button class="knopf knopf-breit" type="submit"><?= icon('lock') ?> Weiter zur Bezahlung<span class="korb-knopf-preis"> · <?= e(chf($summe)) ?></span></button>
          <?php else: ?>
            <span class="knopf knopf-breit aus" aria-disabled="true">Kaufen ist im Moment nicht möglich</span>
          <?php endif; ?>
          <p class="korb-sicher"><?= icon('shield-check') ?> Die Zahlung läuft sicher über Payrexx (Schweiz). Deine Karten- und TWINT-Daten sehen wir nie.</p>
        </form>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
