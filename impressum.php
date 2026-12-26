<?php
require __DIR__ . '/inc/start.php';

$seite = 'impressum';
$titel = 'Impressum';
$beschreibung = 'Impressum von fabulousteaching.ch.';
require __DIR__ . '/inc/kopf.php';
?>

<section class="abschnitt">
  <div class="huelle rechtstext">
    <h1>Impressum</h1>

    <h2>Verantwortlich für diese Website</h2>
    <?= anbieter_html() ?>
    <p>Instagram: <a href="<?= e(INSTAGRAM_URL) ?>" target="_blank" rel="noopener">@fabulous_teaching</a></p>

    <h2>Urheberrecht</h2>
    <p>Texte, Bilder und Unterrichtsmaterialien auf dieser Website sind urheberrechtlich geschützt. Gratis-Materialien darfst du in deinem eigenen Unterricht verwenden. Für gekaufte Materialien gelten die <a href="agb.php">AGB</a>. Eine Weitergabe oder Veröffentlichung ist ohne Erlaubnis nicht gestattet.</p>

    <h2>Haftung für Links</h2>
    <p>Für den Inhalt verlinkter externer Seiten sind ausschliesslich deren Betreiberinnen und Betreiber verantwortlich.</p>

    <p><a href="datenschutz.php">Datenschutzerklärung</a> · <a href="agb.php">AGB</a></p>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
