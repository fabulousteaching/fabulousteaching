<?php
/**
 * Seitenkopf mit Navigation. Vor dem Einbinden setzen:
 *   $seite        – 'home' | 'materialien' | 'raetsellabor' | 'login'
 *   $titel        – Titel im Browser-Tab (optional)
 *   $beschreibung – Kurzbeschreibung für Suchmaschinen (optional)
 *   $noindex      – true: Seite nicht in Suchmaschinen aufnehmen (z. B. Warenkorb, Bestellung)
 */

$seite        = $seite ?? '';
$tabTitel     = isset($titel) ? $titel . ' · ' . SEITENNAME : SEITENNAME;
$beschreibung = $beschreibung ?? 'Unterrichtsmaterialien, Rätsel und Ideen für den Unterricht.';
$wer          = angemeldet();

$menue = [
    'home'         => ['Home', 'index.php'],
    'materialien'  => ['Unterrichtsmaterialien', 'unterrichtsmaterialien.php'],
    'raetsellabor' => ['Rätsellabor', 'raetsellabor.php'],
    'lerntools'    => ['Lerntools', 'tools.php'],
    'uebungslabor' => ['Übungslabor', 'uebungslabor.php'],
    // drittes Feld true = externe Seite, öffnet in einem neuen Tab
    'arbeitsblatt' => ['Arbeitsblattgenerator', ARBEITSBLATT_URL, true],
];
?>
<!DOCTYPE html>
<html lang="de-CH" class="no-js">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($tabTitel) ?></title>
<meta name="description" content="<?= e($beschreibung) ?>">
<meta name="theme-color" content="#f7a15c">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex, nofollow">
<?php endif; ?><meta property="og:title" content="<?= e($tabTitel) ?>">
<meta property="og:description" content="<?= e($beschreibung) ?>">
<meta property="og:image" content="https://fabulousteaching.ch/assets/bilder/logo-teilen.jpg">
<link rel="icon" type="image/png" href="favicon.png">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<link rel="preload" href="assets/fonts/fraunces-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="assets/fonts/figtree-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/stil.css?v=<?= filemtime(__DIR__ . '/../assets/css/stil.css') ?>">
<script src="assets/js/main.js?v=<?= filemtime(__DIR__ . '/../assets/js/main.js') ?>" defer></script>
<?php foreach (($skripte ?? []) as $skript): ?>
<script src="<?= e($skript) ?>?v=<?= @filemtime(__DIR__ . '/../' . $skript) ?>" defer></script>
<?php endforeach; ?>
</head>
<body class="seite-<?= e($seite) ?>">
<a class="skip" href="#inhalt">Zum Inhalt springen</a>

<header class="kopf">
  <div class="kopf-innen<?= verkauf_offen() ? ' mit-korb' : '' ?>">
    <a class="marke" href="index.php" aria-label="<?= e(SEITENNAME) ?> – zur Startseite">
      <img class="marke-logo" src="assets/bilder/logo-192.webp" width="56" height="56" alt="">
      <span class="marke-text">fabulous<b>teaching</b></span>
    </a>

    <button class="menue-knopf" type="button" aria-expanded="false" aria-controls="hauptmenue">
      <span class="zu"><?= icon('menu') ?></span>
      <span class="auf"><?= icon('x') ?></span>
      <span class="sr">Menü</span>
    </button>

    <nav class="hauptmenue" id="hauptmenue" aria-label="Hauptmenü">
      <ul>
        <?php foreach ($menue as $menueSchluessel => $menueEintrag): ?>
          <?php [$menueName, $menueLink] = $menueEintrag; $menueExtern = !empty($menueEintrag[2]); ?>
          <?php if ($menueExtern): ?>
            <li><a href="<?= e($menueLink) ?>" target="_blank" rel="noopener"><?= e($menueName) ?><span class="sr"> (öffnet in neuem Tab)</span></a></li>
          <?php else: ?>
            <li><a href="<?= e($menueLink) ?>"<?= $seite === $menueSchluessel ? ' aria-current="page"' : '' ?>><?= e($menueName) ?></a></li>
          <?php endif; ?>
        <?php endforeach; ?>
      </ul>
      <?php if ($wer || login_knopf_zeigen()): ?>
      <div class="konto">
        <?php if ($wer): ?>
          <a class="knopf knopf-klein knopf-dunkel konto-bereich" href="bereich.php" title="Mein Bereich"<?= $seite === 'login' ? ' aria-current="page"' : '' ?>><?= icon('user') ?> <span class="konto-text">Mein Bereich</span></a>
        <?php else: ?>
          <a class="knopf knopf-klein knopf-dunkel" href="login.php" title="Login"<?= $seite === 'login' ? ' aria-current="page"' : '' ?>><?= icon('log-in') ?> <span class="konto-text">Login</span></a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </nav>
    <?php if (verkauf_offen()): $korbAnzahl = count(korb_ids()); ?>
      <a class="korb-link" href="warenkorb.php" title="Warenkorb"<?= $seite === 'warenkorb' ? ' aria-current="page"' : '' ?>>
        <?= icon('shopping-cart') ?><span class="sr">Warenkorb</span>
        <span class="korb-zahl" data-korb-zahl<?= $korbAnzahl ? '' : ' hidden' ?>><?= $korbAnzahl ?></span>
      </a>
    <?php endif; ?>
  </div>
</header>

<main id="inhalt">
