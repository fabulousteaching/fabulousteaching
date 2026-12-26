<?php
require __DIR__ . '/inc/start.php';

$seite        = 'home';
$beschreibung = 'fabulous teaching – Unterrichtsmaterialien, Rätsel und Ideen aus dem Schulalltag.';

$daten = materialien_laden();
// Vorschau: bis zu drei Materialien – zuerst die mit dem Abzeichen «Neu», dann die obersten der Liste
$vorschau = $daten['materialien'];
usort($vorschau, fn($a, $b) => (int) material_ist_neu($b) <=> (int) material_ist_neu($a));
$neu = array_slice($vorschau, 0, 3);

// Foto für "Über mich" (quadratisch, z. B. 1000 × 1000 px): assets/bilder/ueber-mich.webp (oder .jpg)
// Optional: ueber-mich-bein.webp = freigestelltes Bein, das unten aus dem Rahmen hängt
$foto = null;
foreach (['ueber-mich.webp', 'ueber-mich.jpg'] as $datei) {
    if (is_file(__DIR__ . '/assets/bilder/' . $datei)) { $foto = 'assets/bilder/' . $datei; break; }
}
$bein = is_file(__DIR__ . '/assets/bilder/ueber-mich-bein.webp') ? 'assets/bilder/ueber-mich-bein.webp' : null;

require __DIR__ . '/inc/kopf.php';
?>

<!-- ============ Begrüssung ============ -->
<section class="held">
  <div class="huelle held-innen">
    <div class="held-text">
      <span class="vorzeile"><?= icon('sparkles') ?> Willkommen</span>
      <h1>Unterricht, der <span>fabelhaft</span> wirkt.</h1>
      <p class="lead">Unterrichtsmaterialien, Rätsel und Ideen aus meinem Schulalltag – zum Stöbern, Herunterladen und Ausprobieren.</p>
      <div class="knopf-reihe">
        <a class="knopf" href="unterrichtsmaterialien.php"><?= icon('book-open') ?> Materialien entdecken</a>
        <a class="knopf knopf-hell" href="raetsellabor.php"><?= icon('puzzle') ?> Zum Rätsellabor</a>
      </div>
    </div>
    <div class="held-bild">
      <?= klecks('held') ?>
      <img src="assets/bilder/logo-640.webp" width="640" height="640" alt="Logo von fabulous teaching: eine Lehrperson am Labortisch mit bunten Reagenzgläsern">
      <span class="blase b1"></span><span class="blase b2"></span><span class="blase b3"></span>
    </div>
  </div>
</section>

<!-- ============ Über mich ============ -->
<section class="abschnitt ueber" id="ueber-mich" aria-labelledby="ueber-titel">
  <div class="huelle ueber-innen">
    <div class="foto-buehne<?= ($foto && $bein) ? ' mit-bein' : '' ?>">
      <figure class="foto-rahmen">
        <?php if ($foto): ?>
          <div class="foto-fenster">
            <img class="foto-bild" src="<?= e($foto) ?>" width="1000" height="1000"
                 alt="Porträtfoto: Ich sitze lächelnd in einer weissen Kiste.">
            <?php if ($bein): ?>
              <img class="foto-bein" src="<?= e($bein) ?>" width="800" height="579" alt="">
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="foto-platzhalter"><?= icon('user') ?><span>Hier kommt<br>dein Foto hin</span></div>
        <?php endif; ?>
        <figcaption>Das bin ich!</figcaption>
      </figure>
    </div>

    <div class="ueber-text">
      <span class="vorzeile-klein">Über mich</span>
      <h2 id="ueber-titel">Herzlich willkommen auf meiner Seite!</h2>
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
  </div>
</section>

<!-- ============ Was du hier findest ============ -->
<section class="abschnitt" aria-labelledby="angebot-titel">
  <div class="huelle">
    <div class="abschnitt-kopf">
      <span class="vorzeile">Was du hier findest</span>
      <h2 id="angebot-titel">Drei Türen ins Klassenzimmer</h2>
    </div>
    <div class="kacheln">
      <a class="kachel" href="unterrichtsmaterialien.php">
        <span class="kachel-symbol" style="background:#e8f6ec"><?= icon('book-open') ?></span>
        <h3>Unterrichtsmaterialien</h3>
        <p>Arbeitsblätter, Werkstätten und Spiele – sortiert nach Fach und Zyklus.</p>
        <span class="pfeil-link">Zu den Materialien <?= icon('arrow-right') ?></span>
      </a>
      <a class="kachel" href="raetsellabor.php">
        <span class="kachel-symbol" style="background:var(--orange-zart)"><?= icon('puzzle') ?></span>
        <h3>Rätsellabor</h3>
        <p>Knobeln, tüfteln und Codes knacken – direkt im Browser.</p>
        <span class="pfeil-link">Ins Rätsellabor <?= icon('arrow-right') ?></span>
      </a>
      <a class="kachel" href="<?= angemeldet() ? 'bereich.php' : 'login.php' ?>">
        <span class="kachel-symbol" style="background:#e6f1fb"><?= icon('key-round') ?></span>
        <h3>Login-Bereich</h3>
        <p>Angemeldet gibt es Zugriff auf zusätzliche, geschützte Materialien.</p>
        <span class="pfeil-link"><?= angemeldet() ? 'Zu meinem Bereich' : 'Anmelden' ?> <?= icon('arrow-right') ?></span>
      </a>
    </div>
  </div>
</section>

<?php if ($neu): ?>
<!-- ============ Neu im Materialschrank ============ -->
<section class="abschnitt" style="padding-top:0" aria-labelledby="neu-titel">
  <div class="huelle">
    <div class="abschnitt-kopf zeile-mit-link">
      <div>
        <span class="vorzeile">Frisch aus dem Labor</span>
        <h2 id="neu-titel" style="margin:0">Aus dem Materialschrank</h2>
      </div>
      <a class="pfeil-link" href="unterrichtsmaterialien.php">Alle Materialien <?= icon('arrow-right') ?></a>
    </div>
    <div class="raster">
      <?php foreach ($neu as $m) { echo material_karte($m, $daten['faecher'], $daten['zyklen']); } ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/inc/fuss.php'; ?>
