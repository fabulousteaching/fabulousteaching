<?php
require __DIR__ . '/inc/start.php';

$seite        = 'home';
$beschreibung = 'fabulous teaching – Unterrichtsmaterialien, Rätsel und Ideen aus dem Schulalltag.';

// Foto für "Über mich" (quadratisch, z. B. 1000 × 1000 px): assets/bilder/ueber-mich.webp (oder .jpg)
// ?v=… sorgt dafür, dass Browser ein neues Foto sofort laden (nicht das alte aus dem Zwischenspeicher)
$foto = null;
foreach (['ueber-mich.webp', 'ueber-mich.jpg'] as $datei) {
    $pfad = __DIR__ . '/assets/bilder/' . $datei;
    if (is_file($pfad)) { $foto = 'assets/bilder/' . $datei . '?v=' . filemtime($pfad); break; }
}

require __DIR__ . '/inc/kopf.php';
?>

<!-- ============ Begrüssung: Foto, Einleitung und schwebendes Logo ============ -->
<section class="held held-ueber" id="ueber-mich" aria-labelledby="ueber-titel">
  <div class="huelle held-ueber-innen">
    <div class="foto-buehne">
      <figure class="foto-rahmen">
        <?php if ($foto): ?>
          <div class="foto-fenster">
            <img class="foto-bild" src="<?= e($foto) ?>" width="1000" height="1000"
                 alt="Porträtfoto: Ich sitze lächelnd in einer weissen Kiste.">
          </div>
        <?php else: ?>
          <div class="foto-platzhalter"><?= icon('user') ?><span>Hier kommt<br>dein Foto hin</span></div>
        <?php endif; ?>
        <figcaption>Das bin ich!</figcaption>
      </figure>
    </div>

    <div class="ueber-text">
      <span class="vorzeile-klein">Über mich</span>
      <h1 id="ueber-titel">Herzlich <span>willkommen</span> auf meiner Seite!</h1>
      <div class="ueber-absaetze">
        <p>2025 habe ich fabulous teaching ins Leben gerufen. Angefangen hat alles auf Instagram: Dort zeige ich, was ich mit den Kindern meiner Klasse im Schulzimmer erlebe und ausprobiere. Seither ist das Ganze immer weiter gewachsen – und daraus ist diese Website entstanden.</p>
        <p>Hier findest du Unterrichtsmaterialien zum Kaufen und tolle Lerntools, die deinen Unterricht ergänzen und abwechslungsreicher machen.</p>
        <p>Ich unterrichte im achten Jahr als Primarlehrperson im Kanton Zürich, auf der 5. und 6. Klasse. In meiner Laufbahn durfte ich schon viele Erfahrungen sammeln: Als Praxislehrperson unterrichte und begleite ich Studentinnen und Studenten, und ich habe die Fachbegleitung von neu einsteigenden Lehrpersonen übernommen.</p>
        <p class="ueber-gruss">Ich freue mich sehr, dass du den Weg hierher gefunden hast, und hoffe, du entdeckst das eine oder andere für dich und deinen Unterricht.</p>
      </div>
      <ul class="fakten">
        <li><?= icon('graduation-cap') ?> Primarlehrperson 5./6. Klasse</li>
        <li><?= icon('users') ?> Praxislehrperson</li>
        <li><?= icon('sparkles') ?> Fachbegleitung für Berufseinsteigende</li>
      </ul>
    </div>

    <div class="held-bild" aria-hidden="true">
      <?= klecks('held') ?>
      <img src="assets/bilder/logo-640.webp" width="640" height="640" alt="">
      <span class="blase b1"></span><span class="blase b2"></span><span class="blase b3"></span>
    </div>
  </div>
</section>

<!-- ============ Was du hier findest: alle Bereiche ============ -->
<section class="abschnitt" aria-labelledby="angebot-titel">
  <div class="huelle">
    <div class="abschnitt-kopf">
      <h2 id="angebot-titel">Was du hier findest</h2>
    </div>
    <div class="kacheln">
      <a class="kachel" href="unterrichtsmaterialien.php">
        <span class="kachel-symbol" style="background:#e8f6ec"><?= icon('book-open') ?></span>
        <h3>Unterrichtsmaterialien</h3>
        <p>Arbeitsblätter, Werkstätten und Spiele – sortiert nach Fach.</p>
        <span class="pfeil-link">Zu den Materialien <?= icon('arrow-right') ?></span>
      </a>
      <a class="kachel" href="raetsellabor.php">
        <span class="kachel-symbol" style="background:var(--orange-zart)"><?= icon('puzzle') ?></span>
        <h3>Rätsellabor</h3>
        <p>Knobeln, tüfteln und Codes knacken – direkt im Browser.</p>
        <span class="pfeil-link">Ins Rätsellabor <?= icon('arrow-right') ?></span>
      </a>
      <a class="kachel" href="tools.php">
        <span class="kachel-symbol" style="background:#e6f1fb"><?= icon('laptop') ?></span>
        <h3>Lerntools</h3>
        <p>Digitale Werkzeuge, die den Unterricht ergänzen und abwechslungsreicher machen.</p>
        <span class="pfeil-link">Zu den Lerntools <?= icon('arrow-right') ?></span>
      </a>
      <a class="kachel" href="uebungslabor.php">
        <span class="kachel-symbol" style="background:#fdf3d0"><?= icon('gamepad-2') ?></span>
        <h3>Übungslabor</h3>
        <p>Spiele und Übungen zum Festigen – nach Fach geordnet und direkt im Browser spielbar.</p>
        <span class="pfeil-link">Ins Übungslabor <?= icon('arrow-right') ?></span>
      </a>
      <a class="kachel" href="<?= e(ARBEITSBLATT_URL) ?>" target="_blank" rel="noopener">
        <span class="kachel-symbol" style="background:#f1e9fb"><?= icon('file-text') ?></span>
        <h3>Arbeitsblattgenerator</h3>
        <p>Eigene Arbeitsblätter schnell und einfach selbst erstellen.</p>
        <span class="pfeil-link">Zum Arbeitsblattgenerator <?= icon('arrow-right') ?><span class="sr"> (öffnet in neuem Tab)</span></span>
      </a>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/fuss.php'; ?>
