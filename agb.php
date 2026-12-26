<?php
require __DIR__ . '/inc/start.php';

$seite = 'agb';
$titel = 'AGB';
$beschreibung = 'Allgemeine Geschäftsbedingungen für den Kauf digitaler Unterrichtsmaterialien auf fabulousteaching.ch.';
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt">
  <div class="huelle rechtstext">
    <h1>Allgemeine Geschäftsbedingungen (AGB)</h1>
    <p class="rechtstext-stand">für den Kauf digitaler Unterrichtsmaterialien auf fabulousteaching.ch · Stand: Dezember 2026</p>

    <h2>1. Anbieterin</h2>
    <?= anbieter_html() ?>

    <h2>2. Geltungsbereich</h2>
    <p>Diese AGB gelten für alle Käufe von digitalen Unterrichtsmaterialien (zum Beispiel Arbeitsblätter, Werkstätten oder Spiele als PDF- oder andere Dateien) auf fabulousteaching.ch. Gratis-Materialien können ohne Kauf heruntergeladen werden.</p>

    <h2>3. Preise und Vertragsabschluss</h2>
    <p>Alle Preise sind in Schweizer Franken (CHF) angegeben. Der Kaufvertrag kommt zustande, wenn du im Warenkorb auf «Weiter zur Bezahlung» klickst und die Zahlung erfolgreich abgeschlossen ist. Mit dem Kauf akzeptierst du diese AGB.</p>

    <h2>4. Zahlung</h2>
    <p>Bezahlt wird direkt beim Kauf über den Schweizer Zahlungsdienst Payrexx, zum Beispiel mit TWINT, Kredit- oder Debitkarte. Ein Kauf auf Rechnung ist nicht möglich.</p>

    <h2>5. Lieferung</h2>
    <p>Gleich nach der bestätigten Zahlung kannst du die Dateien auf der Bestellseite herunterladen. Zusätzlich erhältst du den Download-Link per E-Mail. Der Link ist <?= DOWNLOAD_TAGE ?> Tage gültig, und jede Datei kann bis zu <?= DOWNLOAD_MAX ?> Mal heruntergeladen werden. Bitte speichere die Dateien bei dir ab.</p>

    <h2>6. Nutzungsrecht</h2>
    <p>Mit dem Kauf erhältst du ein persönliches, nicht übertragbares Recht, die Materialien in deinem eigenen Unterricht zu verwenden und dafür so oft wie nötig für deine Schülerinnen und Schüler zu kopieren oder auszudrucken. Du darfst die Materialien auch digital mit deinen eigenen Klassen teilen (zum Beispiel auf einer geschützten Lernplattform).</p>
    <p>Nicht erlaubt ist, die Dateien an andere Lehrpersonen oder weitere Personen weiterzugeben, sie öffentlich ins Internet zu stellen (auch nicht in Tauschbörsen oder offenen Cloud-Ordnern), sie zu verkaufen oder als eigenes Werk auszugeben. Möchten mehrere Lehrpersonen ein Material nutzen, braucht jede einen eigenen Kauf. Alle Rechte an Texten und Bildern bleiben bei der Anbieterin bzw. den jeweiligen Urheberinnen und Urhebern.</p>

    <h2>7. Kein Rückgaberecht</h2>
    <p>Weil du digitale Inhalte sofort nach der Zahlung erhältst, können gekaufte Materialien nicht zurückgegeben oder umgetauscht werden. Funktioniert eine Datei nicht oder fehlt etwas, melde dich bitte. Ich schicke dir die Datei dann erneut oder erstatte dir den Betrag zurück.</p>

    <h2>8. Gewährleistung und Haftung</h2>
    <p>Die Materialien werden mit grosser Sorgfalt erstellt. Für die Richtigkeit, Vollständigkeit und Eignung für einen bestimmten Zweck wird dennoch keine Gewähr übernommen. Die Haftung ist im gesetzlich zulässigen Umfang ausgeschlossen. Ausgenommen sind Schäden, die absichtlich oder grobfahrlässig verursacht wurden.</p>

    <h2>9. Datenschutz</h2>
    <p>Welche Daten beim Kauf bearbeitet werden, steht in der <a href="datenschutz.php">Datenschutzerklärung</a>.</p>

    <h2>10. Anwendbares Recht und Gerichtsstand</h2>
    <p>Es gilt Schweizer Recht. Gerichtsstand ist, soweit gesetzlich zulässig, der Wohnsitz der Anbieterin. Für Konsumentinnen und Konsumenten gelten die zwingenden gesetzlichen Gerichtsstände.</p>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
