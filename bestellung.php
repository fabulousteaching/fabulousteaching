<?php
/**
 * Bestellseite: nach der Zahlung (Weiterleitung von Payrexx) und über den Link in der E-Mail.
 * Zeigt die Downloads, sobald Payrexx die Zahlung bestätigt hat. Dient auch als Quittung.
 * Aufruf: bestellung.php?nr=FT-…&k=<geheimer Schlüssel>
 */
require __DIR__ . '/inc/start.php';
header('Cache-Control: no-store');

$nr = (string) ($_GET['nr'] ?? '');
$k  = (string) ($_GET['k'] ?? '');
$b  = bestellung_laden($nr);

$seite   = 'warenkorb';
$noindex = true;

if (!bestellung_schluessel_ok($b, $k)) {
    http_response_code(404);
    $titel = 'Bestellung nicht gefunden';
    require __DIR__ . '/inc/kopf.php';
    echo '<section class="abschnitt"><div class="huelle"><div class="leer">' . icon('receipt')
        . '<h3>Bestellung nicht gefunden</h3><p>Bitte öffne den Link aus deiner E-Mail noch einmal vollständig.</p>'
        . '<a class="knopf knopf-klein knopf-hell" href="unterrichtsmaterialien.php">Zu den Unterrichtsmaterialien</a></div></div></section>';
    require __DIR__ . '/inc/fuss.php';
    exit;
}

// Noch offen? Bei Payrexx nachfragen (höchstens alle 3 Sekunden).
if ($b['status'] === 'offen') {
    $b = bestellung_bestaetigen($nr, 3) ?? $b;
} elseif ($b['status'] === 'bezahlt' && empty($b['mail']) && (int) ($b['mail_versuche'] ?? 0) < 3) {
    $b = bestellung_bestaetigen($nr) ?? $b; // E-Mail fehlt (Versand brach ab): nachholen
}
$bezahlt = $b['status'] === 'bezahlt';
$versuch = max(0, (int) ($_GET['w'] ?? 0));
$payrexxStatus = (string) ($b['payrexx']['status'] ?? '');
$abgebrochen = !$bezahlt && in_array($payrexxStatus, ['cancelled', 'declined', 'expired', 'error'], true);
$wartenLink = '';
if (!$bezahlt && !$abgebrochen && $b['status'] === 'offen' && $versuch < 30) {
    $wartenLink = 'bestellung.php?nr=' . rawurlencode($nr) . '&k=' . rawurlencode($k) . '&w=' . ($versuch + 1);
}

// Gekaufte Materialien aus dem Warenkorb nehmen
if ($bezahlt) {
    $gekauft = array_column($b['positionen'], 'id');
    if (array_intersect(korb_ids(), $gekauft)) {
        korb_setzen(array_values(array_diff(korb_ids(), $gekauft)));
    }
}

$e = zahlung_einstellungen();
$gueltig = $bezahlt && time() <= bestellung_gueltig_bis($b);
$downloads = (array) ($b['downloads'] ?? []);
$titel = $bezahlt ? 'Vielen Dank für deinen Einkauf' : 'Deine Bestellung';
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt bestellung">
  <div class="huelle">

    <?php if ($bezahlt): ?>
      <div class="bestellung-kopf ist-bezahlt">
        <span class="bestellung-symbol"><?= icon('circle-check') ?></span>
        <div>
          <h1>Vielen Dank für deinen Einkauf!</h1>
          <p>Deine Zahlung ist angekommen. Hier kannst du deine Materialien herunterladen.
            <?= $b['mail'] ? 'Den Link haben wir dir auch per E-Mail geschickt.' : '' ?></p>
        </div>
      </div>

      <?php if (!$gueltig): ?>
        <div class="meldung meldung-info" role="status"><?= icon('clock') ?><span>Die Download-Frist ist abgelaufen. <?= $e['kontakt'] ? 'Schreib an ' . e($e['kontakt']) . ', dann helfe ich dir gerne weiter.' : '' ?></span></div>
      <?php endif; ?>

      <ul class="bestellung-downloads">
        <?php foreach ($b['positionen'] as $p):
          $rest = max(0, DOWNLOAD_MAX - (int) ($downloads[$p['id']] ?? 0)); ?>
          <li>
            <span class="bestellung-datei"><?= icon('file-text') ?> <strong><?= e($p['titel']) ?></strong></span>
            <?php if ($gueltig && $rest > 0): ?>
              <a class="knopf knopf-klein" href="kauf-download.php?nr=<?= rawurlencode($nr) ?>&amp;k=<?= rawurlencode($k) ?>&amp;m=<?= rawurlencode($p['id']) ?>"><?= icon('download') ?> Herunterladen</a>
            <?php else: ?>
              <span class="knopf knopf-klein aus" aria-disabled="true">Nicht mehr verfügbar</span>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($gueltig): ?>
        <p class="bestellung-hinweis">Die Downloads sind gültig bis am <?= e(date('d.m.Y', bestellung_gueltig_bis($b))) ?>. Jede Datei kannst du bis zu <?= DOWNLOAD_MAX ?> Mal herunterladen. Die Materialien sind für deinen eigenen Unterricht bestimmt (<a href="agb.php">AGB</a>).</p>
      <?php endif; ?>

      <div class="box quittung">
        <h2><?= icon('receipt') ?> Quittung</h2>
        <dl>
          <dt>Bestellung</dt><dd><?= e($b['nr']) ?></dd>
          <dt>Bezahlt am</dt><dd><?= e(date('d.m.Y, H:i', strtotime((string) $b['bezahlt_am']))) ?> Uhr</dd>
          <dt>E-Mail</dt><dd><?= e($b['email']) ?></dd>
          <?php if ($e['name']): ?><dt>Verkauft von</dt><dd><?= e($e['name']) ?><?= $e['adresse'] ? ', ' . e(str_replace("\n", ', ', trim($e['adresse']))) : '' ?></dd><?php endif; ?>
        </dl>
        <table class="quittung-tabelle">
          <tbody>
            <?php foreach ($b['positionen'] as $p): ?>
              <tr><td><?= e($p['titel']) ?></td><td><?= e(chf((int) $p['preis'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr><th>Total bezahlt</th><th><?= e(chf((int) $b['betrag'])) ?></th></tr></tfoot>
        </table>
        <button class="knopf knopf-klein knopf-hell nicht-drucken" type="button" data-drucken><?= icon('printer') ?> Quittung drucken</button>
      </div>

    <?php elseif ($abgebrochen || $b['status'] === 'fehler'): ?>
      <div class="bestellung-kopf">
        <span class="bestellung-symbol"><?= icon('x') ?></span>
        <div>
          <h1>Die Zahlung wurde nicht abgeschlossen</h1>
          <p>Es wurde nichts abgebucht. Dein Warenkorb ist noch da – du kannst es jederzeit noch einmal versuchen.</p>
        </div>
      </div>
      <a class="knopf" href="warenkorb.php"><?= icon('shopping-cart') ?> Zum Warenkorb</a>

    <?php else: ?>
      <div class="bestellung-kopf" <?= $wartenLink ? 'data-zahlung-warten="' . e($wartenLink) . '"' : '' ?>>
        <span class="bestellung-symbol warten"><?= icon('clock') ?></span>
        <div>
          <h1>Deine Zahlung wird bestätigt …</h1>
          <?php if ($wartenLink): ?>
            <p>Das dauert meistens nur ein paar Sekunden. Diese Seite aktualisiert sich von selbst.</p>
          <?php else: ?>
            <p>Das dauert länger als üblich. Sobald Payrexx die Zahlung bestätigt, bekommst du automatisch eine E-Mail an <strong><?= e($b['email']) ?></strong> mit dem Download-Link.</p>
            <div class="knopf-reihe">
              <a class="knopf knopf-klein" href="bestellung.php?nr=<?= rawurlencode($nr) ?>&amp;k=<?= rawurlencode($k) ?>"><?= icon('clock') ?> Nochmals prüfen</a>
              <?php if (!empty($b['payrexx']['link'])): ?>
                <a class="knopf knopf-klein knopf-hell" href="<?= e($b['payrexx']['link']) ?>"><?= icon('credit-card') ?> Zur Zahlung</a>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <p class="bestellung-hinweis">Bestellung <?= e($b['nr']) ?> · <?= e(chf((int) $b['betrag'])) ?></p>
    <?php endif; ?>

  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
