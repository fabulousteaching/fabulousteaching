<?php
/**
 * Verwaltung: Übersicht über alle Bestellungen (nur für Administratoren).
 */
require __DIR__ . '/inc/start.php';
verwaltung_erforderlich();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nr = (string) ($_POST['nr'] ?? '');
    if (!csrf_pruefen()) {
        meldung_setzen('Das Formular ist abgelaufen. Bitte noch einmal versuchen.', 'fehler');
    } elseif (($_POST['aktion'] ?? '') === 'nachfragen') {
        $b = bestellung_bestaetigen($nr);
        meldung_setzen($b && $b['status'] === 'bezahlt' ? $nr . ' ist bezahlt. Die E-Mail mit dem Download-Link ist verschickt.' : $nr . ': Payrexx meldet (noch) keine Zahlung.', $b && $b['status'] === 'bezahlt' ? 'ok' : 'info');
    } elseif (($_POST['aktion'] ?? '') === 'mail') {
        $b = bestellung_laden($nr);
        if ($b && $b['status'] === 'bezahlt' && kauf_mail_sicher($b, false)) {
            if (empty($b['mail'])) {
                $b['mail'] = true;
                bestellung_speichern($b);
            }
            meldung_setzen('Die E-Mail mit dem Download-Link wurde nochmals an ' . $b['email'] . ' geschickt.');
        } else {
            meldung_setzen('Die E-Mail konnte nicht verschickt werden. Die Ursache steht unter Zahlungen im Zahlungsprotokoll.', 'fehler');
        }
    }
    header('Location: verwaltung-verkaeufe.php');
    exit;
}

$bestellungen = bestellungen_alle();
$bezahlt = array_values(array_filter($bestellungen, fn($b) => $b['status'] === 'bezahlt'));
$umsatz = array_sum(array_map(fn($b) => (int) $b['betrag'], $bezahlt));
$diesesJahr = array_sum(array_map(fn($b) => str_starts_with((string) $b['bezahlt_am'], date('Y')) ? (int) $b['betrag'] : 0, $bezahlt));
$alle = !empty($_GET['alle']);
$liste = $alle ? $bestellungen : $bezahlt;

$statusText = ['bezahlt' => 'Bezahlt', 'offen' => 'Offen', 'fehler' => 'Fehler'];
$seite = 'login';
$titel = 'Verkäufe';
$noindex = true;
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt verwaltung">
  <div class="huelle">
    <a class="pfeil-link v-zurueck" href="verwaltung.php"><?= icon('chevron-left') ?> Zurück zur Übersicht</a>
    <h1>Verkäufe</h1>
    <?= meldung_ausgeben() ?>

    <div class="verkauf-zahlen">
      <div class="box"><span>Verkäufe</span><strong><?= count($bezahlt) ?></strong></div>
      <div class="box"><span>Umsatz <?= date('Y') ?></span><strong><?= e(chf($diesesJahr)) ?></strong></div>
      <div class="box"><span>Umsatz total</span><strong><?= e(chf($umsatz)) ?></strong></div>
    </div>
    <p class="v-erklaerung">Beträge vor Abzug der Payrexx-Gebühren. Die genauen Gutschriften siehst du in deinem Payrexx-Konto.
      <?= $alle ? '<a href="verwaltung-verkaeufe.php">Nur bezahlte zeigen</a>' : '<a href="verwaltung-verkaeufe.php?alle=1">Auch offene und abgebrochene zeigen</a>' ?></p>

    <?php if (!$liste): ?>
      <div class="leer">
        <?= icon('receipt') ?>
        <h3>Noch keine Verkäufe</h3>
        <p>Sobald jemand ein Material kauft, erscheint die Bestellung hier.</p>
        <a class="knopf knopf-klein knopf-hell" href="verwaltung-zahlung.php">Zahlungen einrichten</a>
      </div>
    <?php else: ?>
      <div class="tabelle-huelle">
        <table class="verkauf-tabelle">
          <thead><tr><th>Datum</th><th>Bestellung</th><th>E-Mail</th><th>Materialien</th><th>Betrag</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($liste as $b):
              $downloads = array_sum(array_map('intval', (array) ($b['downloads'] ?? []))); ?>
              <tr class="status-<?= e($b['status']) ?>">
                <td><?= e(date('d.m.Y H:i', strtotime((string) ($b['bezahlt_am'] ?: $b['erstellt'])))) ?></td>
                <td><code><?= e($b['nr']) ?></code></td>
                <td><?= e($b['email']) ?></td>
                <td><?= e(implode(', ', array_map(fn($p) => $p['titel'], $b['positionen']))) ?><?php if ($b['status'] === 'bezahlt'): ?><br><small><?= $downloads ?> Download<?= $downloads === 1 ? '' : 's' ?></small><?php endif; ?></td>
                <td><?= e(chf((int) $b['betrag'])) ?></td>
                <td><span class="badge badge-<?= e($b['status']) ?>"><?= e($statusText[$b['status']] ?? $b['status']) ?></span></td>
                <td>
                  <form method="post" action="verwaltung-verkaeufe.php">
                    <?= csrf_feld() ?><input type="hidden" name="nr" value="<?= e($b['nr']) ?>">
                    <?php if ($b['status'] === 'bezahlt'): ?>
                      <button class="knopf knopf-klein knopf-hell" type="submit" name="aktion" value="mail" title="Download-Link nochmals schicken"><?= icon('mail') ?> E-Mail</button>
                    <?php elseif ($b['status'] === 'offen' && !empty($b['payrexx']['gateway'])): ?>
                      <button class="knopf knopf-klein knopf-hell" type="submit" name="aktion" value="nachfragen"><?= icon('clock') ?> Nachfragen</button>
                    <?php endif; ?>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
