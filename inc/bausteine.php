<?php
/**
 * Wiederverwendbare Bausteine: Aquarell-Klecks, Materialkachel und Detailansicht.
 */

/** Oranger Aquarell-Klecks wie im Logo (als Hintergrund hinter Bildern). */
function klecks(string $id = 'k1', string $farbe = '#f7a15c'): string
{
    $id = e($id);
    $farbe = e($farbe);
    return <<<SVG
<svg class="klecks" viewBox="0 0 400 400" aria-hidden="true" focusable="false">
  <defs>
    <filter id="{$id}-f" x="-25%" y="-25%" width="150%" height="150%">
      <feTurbulence type="fractalNoise" baseFrequency="0.012" numOctaves="3" seed="7" result="n"/>
      <feDisplacementMap in="SourceGraphic" in2="n" scale="52" xChannelSelector="R" yChannelSelector="G" result="d"/>
      <feGaussianBlur in="d" stdDeviation="1.2"/>
    </filter>
    <filter id="{$id}-f2" x="-25%" y="-25%" width="150%" height="150%">
      <feTurbulence type="fractalNoise" baseFrequency="0.018" numOctaves="2" seed="21" result="n"/>
      <feDisplacementMap in="SourceGraphic" in2="n" scale="38" xChannelSelector="G" yChannelSelector="R"/>
    </filter>
    <radialGradient id="{$id}-g" cx="45%" cy="40%" r="62%">
      <stop offset="0" stop-color="#fdd2ab"/>
      <stop offset=".7" stop-color="{$farbe}"/>
      <stop offset="1" stop-color="#f3934b"/>
    </radialGradient>
  </defs>
  <g filter="url(#{$id}-f)" opacity=".45">
    <path fill="{$farbe}" d="M205 22c70 4 128 36 150 94s16 112-14 160-84 96-152 94-118-34-146-88S16 166 42 112 135 18 205 22z"/>
  </g>
  <g filter="url(#{$id}-f2)">
    <path fill="url(#{$id}-g)" d="M200 48c60 0 112 26 134 78s12 100-12 144-72 86-132 84-104-30-130-78S30 168 52 120 140 48 200 48z"/>
  </g>
</svg>
SVG;
}

/**
 * Vorschaubild ganz zeigen (nichts abgeschnitten). Die freie Fläche füllt eine
 * weichgezeichnete Kopie desselben Bildes (der Browser lädt es nur einmal).
 */
function vorschaubild_html(string $src): string
{
    $s = e($src);
    return '<img class="bild-grund" src="' . $s . '" alt="" aria-hidden="true" loading="lazy">'
        . '<img class="bild-ganz" src="' . $s . '" alt="" loading="lazy">';
}

/** Kurzbeschreibung für die Kachel: eigenes Feld, sonst der Anfang der Beschreibung (ohne Zwischentitel). */
function material_kurz(array $m): string
{
    if (trim($m['kurz']) !== '') {
        return trim($m['kurz']);
    }
    return kurz_aus_beschreibung($m['beschreibung'], $m['titel']);
}

/** Bildet aus einer formatierten Beschreibung eine Kurzbeschreibung (höchstens etwa 140 Zeichen). */
function kurz_aus_beschreibung(string $html, string $titel = ''): string
{
    $klar = fn(string $h) => trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    $titelKlein = mb_strtolower(trim($titel), 'UTF-8');
    $teile = [];
    preg_match_all('~<(p|li|h[1-6])\b[^>]*>(.*?)</\1>~su', $html, $bloecke, PREG_SET_ORDER);
    foreach ($bloecke as $b) {
        // Zeilenumbrüche als Leerzeichen; fette Bezeichnung am Anfang («Beschreibung:») weglassen
        $b[2] = preg_replace('~^\s*<(b|strong)\b[^>]*>[^<]{1,40}:(?:\s|<br\s*/?>)*</\1>(?:\s|<br\s*/?>)*~iu', '', preg_replace('~<br\s*/?>~i', ' <br>', $b[2]) ?? '') ?? '';
        $text = $klar($b[2]);
        if ($text === '') {
            continue;
        }
        // Zwischentitel überspringen: Überschriften, nur fett, gleich wie der Titel, kurze Zeile ohne Satzende am Anfang
        $zwischentitel = $b[1][0] === 'h'
            || preg_match('~^\s*<(b|strong)\b[^>]*>.*</\1>\s*:?\s*$~su', $b[2])
            || mb_strtolower(rtrim($text, ' :!'), 'UTF-8') === $titelKlein
            || (!$teile && $b[1] === 'p' && mb_strlen($text) < 45 && !preg_match('~[.!?]$~u', $text));
        if (!$zwischentitel) {
            $teile[] = $text;
        }
        if (mb_strlen(implode(' ', $teile)) > 200) {
            break;
        }
    }
    $text = $teile ? implode(' ', $teile) : $klar($html);
    if (mb_strlen($text) <= 140) {
        return $text;
    }
    // erstes Satzende zwischen 40 und 140 Zeichen (nicht nach Abkürzungen wie «inkl.» oder «z. B.»)
    $abk = ['inkl', 'bzw', 'usw', 'ca', 'evtl', 'ggf', 'z', 'b', 'd', 'h', 'u', 'a', 'nr', 'vgl', 'etc', 'bspw', 'min', 'max', 'kl', 'zb'];
    if (preg_match_all('~[.!?](?=\s|$)~u', $text, $treffer, PREG_OFFSET_CAPTURE)) {
        foreach ($treffer[0] as [$zeichen, $pos]) {
            $satz = substr($text, 0, $pos + strlen($zeichen));
            $laenge = mb_strlen($satz);
            if ($laenge > 140) {
                break;
            }
            if ($laenge < 40) {
                continue;
            }
            if ($zeichen === '.' && preg_match('~(?:^|[\s(])([\p{L}.]{1,5})\.$~u', $satz, $w) && in_array(mb_strtolower(str_replace('.', '', $w[1]), 'UTF-8'), $abk, true)) {
                continue;
            }
            return $satz;
        }
    }
    $kurz = mb_substr($text, 0, 120);
    return rtrim(mb_substr($kurz, 0, (int) (mb_strrpos($kurz, ' ') ?: 120)), " ,;:-–") . ' …';
}

/** Fach (Name, Symbol, Farbe) für die Darstellung: das erste vorhandene. */
function material_fach(array $m, array $faecher): array
{
    $sammlung = null;
    foreach ($m['faecher'] as $k) {
        if (isset($faecher[$k])) {
            if (!fach_ist_sammlung($faecher[$k])) {
                return $faecher[$k];
            }
            $sammlung ??= $faecher[$k]; // «Spiele» nur, wenn sonst kein Fach
        }
    }
    return $sammlung ?? ['name' => 'Allgemein', 'icon' => 'file-text', 'farbe' => '#f7a15c'];
}

/** Knopf zum Material: Öffnen, Herunterladen, In den Warenkorb, Login oder «Folgt bald». */
function material_knopf(array $m): string
{
    $wer = angemeldet();
    if (!RAETSELLABOR_OFFEN && $m['link'] !== '' && str_starts_with($m['link'], RAETSELLABOR_URL)) {
        return '<span class="knopf aus" aria-disabled="true">' . icon('lock') . ' Bald verfügbar</span>';
    }
    if ($m['link'] !== '') {
        return '<a class="knopf" href="' . e($m['link']) . '" target="_blank" rel="noopener">Öffnen ' . icon('external-link') . '</a>';
    }
    if (!material_hat_dateien($m)) {
        return '<span class="knopf aus" aria-disabled="true">Folgt bald</span>';
    }
    if ($m['preis'] > 0) {
        if (!verkauf_offen()) {
            return '<span class="knopf aus" aria-disabled="true">' . icon('shopping-cart') . ' Bald erhältlich</span>';
        }
        $imKorb = in_array($m['id'], korb_ids(), true);
        return '<form class="korb-form" method="post" action="warenkorb.php" data-titel="' . e($m['titel']) . '">'
            . '<input type="hidden" name="aktion" value="dazu"><input type="hidden" name="id" value="' . e($m['id']) . '">'
            . '<button class="knopf korb-knopf' . ($imKorb ? ' im-korb' : '') . '" type="submit" data-id="' . e($m['id']) . '">'
            . ($imKorb ? icon('circle-check') . ' Im Warenkorb' : icon('shopping-cart') . ' In den Warenkorb') . '</button></form>';
    }
    if ($m['nur_angemeldet'] && !$wer) {
        $weiter = rawurlencode($_SERVER['REQUEST_URI'] ?? '/unterrichtsmaterialien.php');
        return '<a class="knopf knopf-hell" href="login.php?weiter=' . $weiter . '">' . icon('lock') . ' Anmelden zum Download</a>';
    }
    $mehrere = count($m['dateien']) > 1 || (!$m['dateien'] && $m['paket']);
    return '<a class="knopf" href="download.php?material=' . rawurlencode($m['id']) . '">' . icon('download')
        . ($mehrere ? ' Alle Dateien herunterladen (ZIP)' : ' Herunterladen') . '</a>';
}

/** Kleine Kachel für die Bibliothek: Titelbild, Titel, Kurzbeschreibung, Preis. $rang: [fach => Platz] (Reihenfolge im Fach). */
function material_kachel(array $m, array $faecher, bool $admin = false, array $rang = []): string
{
    $m = material_normalisieren($m);
    $schluessel = array_values(array_filter($m['faecher'], fn($k) => isset($faecher[$k])));
    $fach = material_fach($m, $faecher);
    $fachText = fach_namen($m, $faecher) ?: $fach['name'];
    $kurz = material_kurz($m);
    $themenNamen = material_themen_namen($m, $faecher, true);
    $themenAlle = material_themen_erweitert($m, $faecher); // mit übergeordneten, für den Filter
    $klassenText = klassen_text($m['klassen']);
    $paket = material_ist_paket($m);
    $vorteil = $m['paket'] ? paket_vorteil($m) : null;
    $suche = mb_strtolower(implode(' ', [
        $m['titel'], $kurz, text_formatiert_klartext($m['beschreibung']), $fachText, implode(' ', $themenNamen), $m['typ'], implode(' ', $m['schlagwoerter']),
        $klassenText, $paket ? 'materialpaket paket' : '', material_ist_gratis($m) ? 'gratis freebie freebies kostenlos' : '',
    ]), 'UTF-8');
    $bild = $m['bild'] !== '' ? vorschaubild_html($m['bild']) : icon($fach['icon']);
    if ($m['preis'] > 0 && $vorteil) {
        $preis = '<span class="mat-preis">' . e(chf($m['preis'])) . ' <s title="Einzeln gekauft">' . e(chf($vorteil['einzeln'])) . '</s></span>';
    } elseif ($m['preis'] > 0) {
        $preis = '<span class="mat-preis">' . e(chf($m['preis'])) . '</span>';
    } elseif (material_hat_dateien($m) || $m['link'] !== '') {
        $preis = '<span class="mat-preis gratis">' . ($m['nur_angemeldet'] ? icon('lock') . ' Mit Login' : 'Gratis') . '</span>';
    } else {
        $preis = '<span class="mat-preis folgt">Folgt bald</span>';
    }
    $abzeichen = '';
    if ($paket)                 { $abzeichen .= '<span class="badge badge-paket">' . icon('package') . ' Materialpaket</span>'; }
    if (material_ist_neu($m))   { $abzeichen .= '<span class="badge badge-neu">Neu</span>'; }
    if ($m['beispiel'])         { $abzeichen .= '<span class="badge badge-beispiel">Beispiel</span>'; }
    if ($m['status'] === 'entwurf') { $abzeichen .= '<span class="badge badge-entwurf">Entwurf</span>'; }

    $folien = array_map(fn($f) => [$f['src'], $f['unscharf'] ? 1 : 0], array_slice(material_folien($m), 0, 10));

    ob_start(); ?>
<a class="mat-kachel<?= $paket ? ' ist-paket' : '' ?>" href="material.php?id=<?= e(rawurlencode($m['id'])) ?>" data-id="<?= e($m['id']) ?>"<?= $m['klassen'] ? ' data-klassen="' . e(implode(' ', $m['klassen'])) . '"' : '' ?><?= $folien ? ' data-folien="' . e(json_encode($folien, JSON_UNESCAPED_SLASHES)) . '"' : '' ?> style="--f:<?= e($fach['farbe']) ?>" data-fach="<?= e(implode(' ', $schluessel)) ?>"<?= $rang ? ' data-rang="' . e(material_rang_text($rang)) . '"' : '' ?><?= $themenAlle ? ' data-themen="' . e(implode(' ', $themenAlle)) . '"' : '' ?> data-suche="<?= e($suche) ?>">
  <span class="mat-bild"><?= $bild ?><?php if ($abzeichen): ?><span class="abzeichen links"><?= $abzeichen ?></span><?php endif; ?><?php if ($admin): ?><span class="mat-bearbeiten" data-bearbeiten="<?= e(material_bearbeiten_url($m['id'], 'bibliothek')) ?>" title="Bearbeiten"><?= icon('pencil') ?><span class="sr">Bearbeiten</span></span><span class="mat-bearbeiten mat-verschieben" data-verschieben="<?= e($m['id']) ?>" title="Verschieben (Fach und Unterkategorie)"><?= icon('folder-input') ?><span class="sr">Verschieben</span></span><?php endif; ?></span>
  <span class="mat-text">
    <span class="mat-fach"><?= e($fachText) ?></span>
    <strong class="mat-titel"><?= e($m['titel']) ?></strong>
    <span class="mat-kurz"><?= e($kurz) ?></span>
    <span class="mat-fuss"><?= $preis ?><?php if ($klassenText !== ''): ?><span class="mat-klassen"><?= e($klassenText) ?></span><?php endif; ?></span>
    <?php if ($m['preis'] > 0 && $vorteil): ?><span class="mat-spar" title="gegenüber dem Einzelkauf">Du sparst <?= $vorteil['prozent'] ?> %</span><?php endif; ?>
  </span>
</a>
<?php
    return (string) ob_get_clean();
}

/** Bilder des Einblicks der Reihe nach: [['src' => …, 'unscharf' => bool, 'name' => …, 'nr' => Seite, 'anzahl' => Seiten der PDF], …] */
function material_folien(array $m): array
{
    $folien = [];
    foreach ($m['seiten'] as $s) {
        $letzteUnscharf = null;
        foreach ($s['bilder'] as $b) {
            $folien[] = ['src' => $b['pfad'], 'unscharf' => !$b['scharf'], 'name' => $s['name'], 'nr' => $b['nr'], 'anzahl' => $s['anzahl'], 'rest' => 0];
            if (!$b['scharf']) {
                $letzteUnscharf = count($folien) - 1;
            }
        }
        // nicht gezeigte Seiten: «+ N weitere Seiten» bei der letzten verschwommenen
        $rest = max(0, $s['anzahl'] - count($s['bilder']));
        if ($rest && $letzteUnscharf !== null) {
            $folien[$letzteUnscharf]['rest'] = $rest;
        }
    }
    return $folien;
}

/**
 * Bild der Detailansicht: Titelbild, danach als Slides Seite 1 jeder PDF (mit Schriftzug)
 * und die weiteren Seiten verschwommen. Ohne Einblick nur das Titelbild.
 */
function material_bild_slider(array $m, array $fach): string
{
    $titel = $m['bild'] !== '' ? vorschaubild_html($m['bild']) : icon($fach['icon']);
    $folien = material_folien($m);
    if (!$folien) {
        return '<div class="detail-bild">' . $titel . '</div>';
    }
    $wann = $m['preis'] > 0 ? 'nach dem Kauf' : 'nach dem Download';
    $html = '';
    if ($m['bild'] !== '') {
        $html .= '<div class="folie folie-titel">' . $titel . '</div>';
    }
    foreach ($folien as $f) {
        $seite = 'Seite ' . $f['nr'] . ($f['anzahl'] > 0 ? ' von ' . $f['anzahl'] : '');
        if (!$f['unscharf']) {
            $html .= '<figure class="folie folie-seite"><button class="folie-zoom" type="button" title="Grösser anzeigen" data-zoom="' . e($f['src']) . '">'
                . '<img class="seite-bild" src="' . e($f['src']) . '" alt="' . e($seite . ' von ' . $f['name'] . ' (Vorschau)') . '" draggable="false" decoding="async">'
                . '<span class="folie-lupe">' . icon('search') . '</span></button>'
                . '<figcaption><span>' . e($f['name']) . '</span> · ' . e($seite) . '</figcaption></figure>';
        } else {
            $rest = $f['rest'] ? '<br>+ ' . $f['rest'] . ' weitere ' . ($f['rest'] === 1 ? 'Seite' : 'Seiten') : '';
            $html .= '<figure class="folie folie-unscharf" aria-label="' . e($seite) . ' (unscharf)">'
                . '<img class="seite-bild" src="' . e($f['src']) . '" alt="" draggable="false" decoding="async">'
                . '<figcaption><strong>' . e($seite) . '</strong>vollständig ' . e($wann) . $rest . '</figcaption></figure>';
        }
    }
    $anzahl = count($folien) + ($m['bild'] !== '' ? 1 : 0);
    return '<div class="detail-bild slider" data-slider>'
        . '<div class="slider-spur" data-slider-spur tabindex="0" role="region" aria-label="Titelbild und Einblick in die Seiten">' . $html . '</div>'
        . '<button class="slider-pfeil zurueck" type="button" data-slider-schritt="-1" aria-label="Vorheriges Bild">' . icon('chevron-left') . '</button>'
        . '<button class="slider-pfeil weiter" type="button" data-slider-schritt="1" aria-label="Nächstes Bild">' . icon('chevron-right') . '</button>'
        . '<span class="slider-zahl" data-slider-zahl aria-hidden="true">1 / ' . $anzahl . '</span>'
        . '</div>';
}

/** Alle Angaben zu einem Material (Detailansicht im Fenster und auf material.php). */
/** Link zum Bearbeiten; danach geht es zurück in die Bibliothek bzw. auf die Seite des Materials. */
function material_bearbeiten_url(string $id, string $zurueck = ''): string
{
    return 'verwaltung-material.php?id=' . rawurlencode($id) . ($zurueck !== '' ? '&zurueck=' . rawurlencode($zurueck) : '');
}

/**
 * Nur für Administratoren: Fenster «Verschieben» in der Bibliothek – Fächer und Unterkategorien
 * zum Ankreuzen (welche angekreuzt sind, setzt das Skript von der Kachel aus).
 */
function verschieben_fenster_html(array $faecher): string
{
    ob_start(); ?>
<dialog class="detail-fenster verschieben-fenster" id="verschieben-fenster" aria-labelledby="verschieben-titel">
  <form method="post" action="verwaltung-verschieben.php" data-verschieben-form>
    <?= csrf_feld() ?><input type="hidden" name="id" value="">
    <button class="detail-zu" type="button" data-verschieben-zu aria-label="Schliessen"><?= icon('x') ?></button>
    <h2 id="verschieben-titel"><?= icon('folder-input') ?> Verschieben</h2>
    <p class="verschieben-material" data-verschieben-name></p>
    <div class="feld">
      <span class="feld-titel">Fach <small>(eines oder mehrere)</small></span>
      <div class="auswahl">
        <?php foreach ($faecher as $k => $f): ?>
          <label class="auswahl-chip" style="--f:<?= e($f['farbe']) ?>"><input type="checkbox" name="faecher[]" value="<?= e($k) ?>"><?= icon($f['icon']) ?><span><?= e($f['name']) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php foreach ($faecher as $k => $f): if (!($themen = fach_themen($f))) { continue; } ?>
      <div class="feld v-themen-wahl" data-themen-fach="<?= e($k) ?>" hidden>
        <span class="feld-titel"><?= e($f['name']) ?>: Unterkategorie</span>
        <div class="auswahl">
          <?php foreach ($themen as $t): if ($t['eltern'] !== '') { continue; }
            $wert = $k . '/' . $t['schluessel'];
            $chip = '<label class="auswahl-chip"><input type="checkbox" name="themen[]" value="' . e($wert) . '"><span>' . e($t['name']) . '</span></label>';
            if (!($kinder = themen_kinder($themen, $t['schluessel']))) { echo $chip; continue; } ?>
            <span class="v-themen-gruppe" role="group" aria-label="<?= e($t['name']) ?>">
              <?= $chip ?><span class="v-themen-pfeil" aria-hidden="true">›</span>
              <?php foreach ($kinder as $c): ?>
                <label class="auswahl-chip v-themen-kind"><input type="checkbox" name="themen[]" value="<?= e($k . '/' . $c['schluessel']) ?>" data-eltern="<?= e($wert) ?>"><span><?= e($c['name']) ?></span></label>
              <?php endforeach; ?>
            </span>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <p class="verschieben-hinweis"><?= icon('gift') ?> «Freebies» ergibt sich aus dem Preis: Alles Gratis steht automatisch dort.</p>
    <p class="meldung meldung-fehler" data-verschieben-fehler role="alert" hidden></p>
    <div class="verschieben-knoepfe">
      <button class="knopf" type="submit">Speichern</button>
      <button class="knopf knopf-hell" type="button" data-verschieben-zu>Abbrechen</button>
      <a class="pfeil-link" href="verwaltung-faecher.php">Fächer und Unterkategorien verwalten</a>
    </div>
  </form>
</dialog>
<?php
    return (string) ob_get_clean();
}

/** Nur für Administratoren: direkt aus der Bibliothek bearbeiten oder ein-/ausblenden. */
function material_admin_leiste(array $m, string $zurueck): string
{
    $entwurf = $m['status'] === 'entwurf';
    return '<div class="detail-admin" aria-label="Verwaltung">'
        . '<span class="detail-admin-status ' . ($entwurf ? 'entwurf' : 'aktiv') . '">' . ($entwurf ? 'Entwurf – nicht sichtbar' : 'Veröffentlicht') . '</span>'
        . '<a class="knopf knopf-klein" href="' . e(material_bearbeiten_url($m['id'], $zurueck)) . '">' . icon('pencil') . ' Bearbeiten</a>'
        . (material_hat_dateien($m) ? '<a class="knopf knopf-klein knopf-hell" href="verwaltung-ansehen.php?id=' . e(rawurlencode($m['id'])) . '">' . icon('eye') . ' Original ansehen</a>' : '')
        . '<form method="post" action="verwaltung.php">' . csrf_feld()
        . '<input type="hidden" name="aktion" value="status"><input type="hidden" name="id" value="' . e($m['id']) . '">'
        . '<input type="hidden" name="zurueck" value="' . e($zurueck) . '">'
        . '<button class="knopf knopf-klein knopf-hell" type="submit">' . ($entwurf ? 'Veröffentlichen' : 'Ausblenden (Entwurf)') . '</button></form>'
        . '<span class="detail-admin-hinweis">Nur für dich sichtbar</span>'
        . '</div>';
}

function material_detail_html(array $m, array $faecher, string $titelTag = 'h2'): string
{
    $m = material_normalisieren($m);
    $fach = material_fach($m, $faecher);
    $fachText = fach_namen($m, $faecher) ?: $fach['name'];
    if ($themenNamen = material_themen_namen($m, $faecher)) {
        $fachText .= ' · ' . implode(' · ', $themenNamen);
    }
    $meta = '';
    if ($m['typ'] !== '')    { $meta .= '<li>' . e($m['typ']) . '</li>'; }
    if ($m['klassen'])       { $meta .= '<li>' . e(klassen_text($m['klassen'])) . '</li>'; }
    if ($m['umfang'] !== '') { $meta .= '<li>' . e($m['umfang']) . '</li>'; }
    if (count($m['dateien']) > 1) { $meta .= '<li>' . count($m['dateien']) . ' Dateien</li>'; }
    $tag = in_array($titelTag, ['h1', 'h2'], true) ? $titelTag : 'h2';
    $preis = $m['preis'] > 0 ? '<span class="detail-preis">' . e(chf($m['preis'])) . '</span>' : '';
    // Materialpaket: Inhalt und Preisvorteil; Einzelmaterial: in welchen Paketen es günstiger zu haben ist
    $teile = paket_teile($m, null, true);
    $vorteil = paket_vorteil($m);
    $inPaketen = array_values(array_filter(pakete_mit($m), fn($p) => paket_vorteil($p) !== null));

    ob_start(); ?>
<article class="detail" style="--f:<?= e($fach['farbe']) ?>" data-titel="<?= e($m['titel']) ?>">
  <div class="detail-seite">
    <?= material_bild_slider($m, $fach) ?>
    <div class="detail-kauf"><?= $preis ?><?= material_knopf($m) ?></div>
    <?php if ($meta): ?><ul class="karte-meta"><?= $meta ?></ul><?php endif; ?>
    <?php if ($vorteil): ?>
      <p class="detail-spar"><?= icon('package') ?> <span>Einzeln gekauft <s><?= e(chf($vorteil['einzeln'])) ?></s> – im Paket sparst du <strong><?= e(chf($vorteil['spart'])) ?> (<?= $vorteil['prozent'] ?> %)</strong>.</span></p>
    <?php endif; ?>
    <?php if (count($m['dateien']) > 1): ?>
      <ul class="detail-dateien"><?php foreach ($m['dateien'] as $t): ?><li><?= icon('file-text') ?> <?= e($t['datei_name']) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
  <div class="detail-haupt">
    <?php if (ist_admin()): ?><?= material_admin_leiste($m, $tag === 'h1' ? 'material' : 'bibliothek') ?><?php endif; ?>
    <span class="karte-fach"><?= e($fachText) ?></span>
    <<?= $tag ?> class="detail-titel"><?= e($m['titel']) ?></<?= $tag ?>>
    <?php if ($teile): ?>
      <section class="detail-paket">
        <h3><?= icon('package') ?> Im Paket enthalten <span><?= count($teile) ?></span></h3>
        <ul>
          <?php foreach ($teile as $t): ?>
            <li><a href="material.php?id=<?= e(rawurlencode($t['id'])) ?>"><?= e($t['titel']) ?></a><span><?= $t['preis'] > 0 ? e(chf($t['preis'])) : (material_hat_dateien($t) ? 'Gratis' : 'Folgt bald') ?></span></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
    <?php foreach (array_slice($inPaketen, 0, 2) as $p): $pv = paket_vorteil($p); ?>
      <a class="detail-im-paket" href="material.php?id=<?= e(rawurlencode($p['id'])) ?>"><?= icon('package') ?>
        <span>Auch im <strong><?= e($p['titel']) ?></strong> – <?= $pv['anzahl'] ?> Materialien für <?= e(chf($p['preis'])) ?>, du sparst <?= $pv['prozent'] ?> %</span><?= icon('chevron-right') ?></a>
    <?php endforeach; ?>
    <div class="detail-beschr formatiert"><?= text_formatiert_html($m['beschreibung']) ?></div>
  </div>
</article>
<?php
    return (string) ob_get_clean();
}

/**
 * Logo des Rätsellabors («Puzzle-Kolben»), wie auf raetsellabor.fabulousteaching.ch.
 * Farben: Kolben #F28C38, Umriss schwarz.
 */
function raetsellabor_kolben(string $klasse = 'kolben'): string
{
    $f = '#F28C38';
    return '<svg class="' . e($klasse) . '" viewBox="0 4 100 160" aria-hidden="true" focusable="false">'
        . '<circle cx="34" cy="21" r="5.2" fill="' . $f . '"/><circle cx="42" cy="13" r="5.6" fill="' . $f . '"/>'
        . '<circle cx="54" cy="12" r="5.8" fill="' . $f . '"/><circle cx="64" cy="19" r="5.4" fill="' . $f . '"/>'
        . '<circle cx="66" cy="31" r="5" fill="' . $f . '"/><circle cx="60" cy="41" r="4.6" fill="' . $f . '"/>'
        . '<circle cx="53" cy="49" r="4.2" fill="' . $f . '"/><circle cx="50" cy="59" r="3.8" fill="' . $f . '"/>'
        . '<circle cx="50" cy="72" r="3.5" fill="' . $f . '"/><circle cx="51" cy="94" r="2.4" fill="' . $f . '"/>'
        . '<circle cx="48.5" cy="103" r="1.8" fill="' . $f . '"/>'
        . '<path d="M27.4 132 H42 C44 129 40 124 44.5 121 C47 119.3 53 119.3 55.5 121 C60 124 56 129 58 132 H72.6 L84 152 Q88 160 79 160 H21 Q12 160 16 152 Z" fill="' . $f . '"/>'
        . '<path d="M40 82 V110 L16 152 Q12 160 21 160 H79 Q88 160 84 152 L60 110 V82" fill="none" stroke="#000" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<path d="M33 82 H67" fill="none" stroke="#000" stroke-width="5" stroke-linecap="round"/>'
        . '</svg>';
}
