<?php
require __DIR__ . '/inc/start.php';

$seite = 'datenschutz';
$titel = 'Datenschutz';
$beschreibung = 'Datenschutzerklärung von fabulousteaching.ch.';
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt">
  <div class="huelle rechtstext">
    <h1>Datenschutzerklärung</h1>
    <p class="rechtstext-stand">Stand: Dezember 2026</p>

    <h2>1. Verantwortlich</h2>
    <?= anbieter_html() ?>
    <p>Diese Erklärung richtet sich nach dem Schweizer Datenschutzgesetz (DSG).</p>

    <h2>2. Besuch der Website</h2>
    <p>Die Website wird bei Infomaniak in der Schweiz gehostet. Beim Aufruf speichert der Server technisch notwendige Angaben wie IP-Adresse, Zeitpunkt und aufgerufene Seite für kurze Zeit in Protokolldateien, um den Betrieb und die Sicherheit zu gewährleisten. Es gibt keine Werbung, keine Analyse- oder Tracking-Werkzeuge und keine eingebundenen Schriften oder Inhalte von Drittanbietern.</p>

    <h2>3. Cookies</h2>
    <p>Es werden nur technisch notwendige Cookies verwendet:</p>
    <ul>
      <li><strong>Warenkorb</strong> (ft_korb): merkt sich, welche Materialien du in den Warenkorb gelegt hast, höchstens 30 Tage.</li>
      <li><strong>Anmeldung</strong> (ft_sitzung): nur wenn du dich anmeldest; wird beim Schliessen des Browsers gelöscht. Wer sich anmeldet, kann zusätzlich wählen, dass das Gerät den Login-Knopf anzeigt (ft_login_knopf, rund ein Jahr).</li>
    </ul>

    <h2>4. Kauf von Materialien</h2>
    <p>Wenn du Materialien kaufst, bearbeiten wir deine E-Mail-Adresse, die gekauften Materialien, den Betrag, den Zeitpunkt des Kaufs und die Anzahl Downloads. Diese Angaben brauchen wir, um dir die Dateien zu liefern, dir den Download-Link zu schicken, bei Fragen helfen zu können und um gesetzliche Aufbewahrungspflichten zu erfüllen. Wir verwenden deine E-Mail-Adresse nicht für Werbung und geben sie nicht weiter.</p>
    <p>Die E-Mails werden über den Mailserver von Infomaniak (Schweiz) verschickt.</p>

    <h2>5. Zahlung über Payrexx</h2>
    <p>Die Zahlung wickelt die Payrexx AG (Schweiz) ab. Deine Zahlungsangaben, zum Beispiel Kartennummer oder TWINT-Bestätigung, gibst du direkt auf der Zahlungsseite von Payrexx ein. Wir sehen diese Angaben nie, sondern erhalten nur die Bestätigung, dass die Zahlung eingegangen ist. Payrexx bearbeitet die Daten nach der eigenen Datenschutzerklärung, die du auf payrexx.com findest. Für die Zahlung kann Payrexx Partner wie Kartenherausgeber und TWINT beiziehen.</p>

    <h2>6. Aufbewahrung</h2>
    <p>Bestelldaten werden so lange aufbewahrt, wie es für die Abwicklung nötig ist und gesetzliche Aufbewahrungsfristen es verlangen, danach gelöscht.</p>

    <h2>7. Deine Rechte</h2>
    <p>Du kannst jederzeit Auskunft über deine Daten verlangen und sie berichtigen oder löschen lassen, soweit keine gesetzliche Aufbewahrungspflicht besteht. Schreib dafür an die oben genannte E-Mail-Adresse.</p>

    <h2>8. Links zu anderen Seiten</h2>
    <p>Die Website verlinkt auf weitere Angebote wie Instagram oder eigene Lerntools unter eigenen Adressen. Für diese Seiten gelten jeweils deren eigene Datenschutzbestimmungen.</p>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
