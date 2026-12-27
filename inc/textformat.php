<?php
/**
 * Formatierter Text (Beschreibung der Materialien).
 *
 * Die Verwaltung schreibt mit einer kleinen Formatierungsleiste. Der Browser liefert
 * dabei <font face|size|color>, <span style="background-color">, <b>, <i>, <u>, Listen
 * und Absätze. Gespeichert wird nur eine streng gefilterte Fassung mit eigenen Klassen:
 *
 *   <p>, <br>, <b>, <i>, <u>, <ul>, <ol>, <li>, <span class="tx-…">
 *
 * Alles andere (Skripte, Links, Bilder, Attribute, fremde Stile) fällt weg. Gespeicherter
 * Text beginnt immer mit <p>, <ul> oder <ol>; ältere Beschreibungen ohne Formatierung
 * werden weiterhin als reiner Text angezeigt.
 */

/** Erlaubte Formatierungen: Klasse => [Gruppe, Wert im Browser] */
const TEXT_FORMATE = [
    // Schrift (execCommand fontName)
    'tx-standard'   => ['schrift', 'Figtree'],
    'tx-rund'       => ['schrift', 'Nunito'],
    'tx-verspielt'  => ['schrift', 'Fredoka'],
    'tx-hand'       => ['schrift', 'Patrick Hand'],
    // Grösse (execCommand fontSize 1–7)
    'tx-klein'      => ['groesse', '2'],
    'tx-normal'     => ['groesse', '3'],
    'tx-gross'      => ['groesse', '5'],
    'tx-riesig'     => ['groesse', '6'],
    // Schriftfarbe (execCommand foreColor)
    'tx-tinte'      => ['farbe', '#5f554c'],   // Standard (wie der Kartentext)
    'tx-schwarz'    => ['farbe', '#221d19'],
    'tx-orange'     => ['farbe', '#b2531b'],
    'tx-rot'        => ['farbe', '#c4302b'],
    'tx-gruen'      => ['farbe', '#2c7a3f'],
    'tx-blau'       => ['farbe', '#2361a6'],
    'tx-lila'       => ['farbe', '#7442b8'],
    // Textmarker (execCommand hiliteColor)
    'tx-mark-gelb'  => ['marker', '#fff0a3'],
    'tx-mark-gruen' => ['marker', '#d3f4cf'],
    'tx-mark-rosa'  => ['marker', '#ffd8e6'],
    'tx-mark-blau'  => ['marker', '#d5eaff'],
];

/** Höchstlänge der Kurzbeschreibung (sichtbare Zeichen) */
const BESCHREIBUNG_MAX = 2000;
const KURZ_MAX = 160; // Kurzbeschreibung für die Übersicht

/** Ist der gespeicherte Text schon formatiert (neues Format)? */
function text_ist_formatiert(string $s): bool
{
    return (bool) preg_match('~^\s*<(p|ul|ol)[\s>]~i', $s);
}

/** Formatierten oder alten, reinen Text sicher als HTML ausgeben. */
function text_formatiert_html(?string $s): string
{
    $s = trim((string) $s);
    if ($s === '') {
        return '';
    }
    if (!text_ist_formatiert($s)) {
        return '<p>' . str_replace("\n", '<br>', e(str_replace(["\r\n", "\r"], "\n", $s))) . '</p>';
    }
    return text_formatiert_bereinigen($s);
}

/** Nur der lesbare Text (für Suche, Zeichenzähler, Beschreibungen in Meta-Tags). */
function text_formatiert_klartext(?string $s): string
{
    $s = (string) $s;
    if (text_ist_formatiert($s)) {
        $s = preg_replace('~<(br|/p|/li|/ul|/ol)\b[^>]*>~i', ' ', $s) ?? '';
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return trim(preg_replace('~\s+~u', ' ', $s) ?? '');
}

/**
 * Filtert Eingaben aus der Formatierungsleiste (oder reinen Text) auf das erlaubte Format.
 * Rückgabe: leerer Text oder HTML, das mit <p>, <ul> oder <ol> beginnt.
 */
function text_formatiert_bereinigen(?string $eingabe): string
{
    $eingabe = trim(str_replace(["\r\n", "\r"], "\n", (string) $eingabe));
    if ($eingabe === '') {
        return '';
    }
    // Reiner Text (z. B. ohne JavaScript eingegeben): Zeilen bleiben erhalten
    if (!preg_match('~<\s*[/!?a-z]~i', $eingabe)) {
        return '<p>' . str_replace("\n", '<br>', e(html_entity_decode($eingabe, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) . '</p>';
    }
    if (!class_exists('DOMDocument')) {
        // Ohne DOM-Erweiterung lieber alles als Text behandeln
        $text = text_formatiert_klartext('<p>' . $eingabe . '</p>');
        return $text === '' ? '' : '<p>' . e($text) . '</p>';
    }

    $doc = new DOMDocument('1.0', 'UTF-8');
    $alt = libxml_use_internal_errors(true);
    $html = mb_encode_numericentity($eingabe, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
    $doc->loadHTML('<html><body><div id="tf-wurzel">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($alt);

    $wurzel = (new DOMXPath($doc))->query('//div[@id="tf-wurzel"]')->item(0);
    if (!$wurzel) {
        return '';
    }

    $aus = tf_gruppieren($wurzel, 0);

    // Leere Absätze am Anfang und Ende entfernen
    $leer = '(?:<p>(?:\s|<br>)*</p>)';
    $aus = preg_replace('~^' . $leer . '+|' . $leer . '+$~', '', $aus) ?? '';
    return trim($aus);
}

/** Einen Knoten rekursiv in erlaubtes HTML umwandeln. */
function tf_knoten(DOMNode $k, int $tiefe): string
{
    if ($k instanceof DOMText) {
        return e(str_replace("\n", ' ', (string) $k->nodeValue));
    }
    if (!$k instanceof DOMElement) {
        return ''; // Kommentare usw.
    }
    $tag = strtolower($k->tagName);
    if (in_array($tag, ['script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'svg', 'math',
        'head', 'title', 'textarea', 'select', 'button', 'input', 'img', 'video', 'audio', 'canvas', 'form'], true)) {
        return '';
    }
    if ($tag === 'br') {
        return '<br>';
    }
    if ($tiefe > 24) {
        return e((string) $k->textContent);
    }

    if ($tag === 'ul' || $tag === 'ol') {
        return tf_liste($k, $tag, $tiefe);
    }
    if (in_array($tag, ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'section', 'article'], true)) {
        $bloecke = tf_gruppieren($k, $tiefe + 1);
        return $bloecke === '' ? '<p><br></p>' : $bloecke; // leere Zeile bleibt als Abstand
    }

    // Ineinander verschachtelte Formatierungshüllen zu einer zusammenführen (innere gewinnt)
    $klassen = [];
    $kern = $k;
    if ($tag === 'span' || $tag === 'font') {
        $klassen = tf_klassen($k);
        while ($kern->childNodes->length === 1 && $kern->firstChild instanceof DOMElement
            && in_array(strtolower($kern->firstChild->tagName), ['span', 'font'], true)) {
            $kern = $kern->firstChild;
            $klassen = array_merge($klassen, tf_klassen($kern));
        }
    }

    $innen = '';
    foreach ($kern->childNodes as $kind) {
        $innen .= tf_knoten($kind, $tiefe + 1);
    }

    switch ($tag) {
        case 'b':
        case 'strong':
            return tf_leer($innen) ? $innen : '<b>' . $innen . '</b>';
        case 'i':
        case 'em':
            return tf_leer($innen) ? $innen : '<i>' . $innen . '</i>';
        case 'u':
        case 'ins':
            return tf_leer($innen) ? $innen : '<u>' . $innen . '</u>';
        case 'li':
            return '<li>' . tf_br_trimmen(tf_bloecke_entfernen($innen)) . '</li>';
        case 'span':
        case 'font':
            if (tf_leer($innen) || !$klassen) {
                return $innen;
            }
            // feste Reihenfolge: Schrift, Grösse, Farbe, Marker
            $sortiert = array_values(array_filter(array_keys(TEXT_FORMATE), fn($c) => in_array($c, $klassen, true)));
            return '<span class="' . implode(' ', $sortiert) . '">' . $innen . '</span>';
        default:
            return $innen; // unbekannte Elemente: nur den Inhalt behalten
    }
}

/** Liste: nur <li> als Kinder; loser Text und eingerückte Unterlisten landen in Listenpunkten. */
function tf_liste(DOMElement $k, string $tag, int $tiefe): string
{
    $punkte = [];
    $lose = '';
    $abschliessen = function () use (&$punkte, &$lose) {
        if (trim(strip_tags(str_replace('<br>', '', $lose))) !== '') {
            $punkte[] = '<li>' . tf_br_trimmen($lose) . '</li>';
        }
        $lose = '';
    };
    foreach ($k->childNodes as $kind) {
        $name = $kind instanceof DOMElement ? strtolower($kind->tagName) : '';
        if ($name === 'li') {
            $abschliessen();
            $punkt = tf_knoten($kind, $tiefe + 1);
            if (trim(strip_tags(str_replace('<br>', '', $punkt))) !== '') {
                $punkte[] = $punkt;
            }
        } elseif ($name === 'ul' || $name === 'ol') {
            $abschliessen();
            $unter = tf_liste($kind, $name, $tiefe + 1);
            if ($unter === '') {
                continue;
            }
            if ($punkte) {
                // an den vorherigen Punkt anhängen
                $punkte[count($punkte) - 1] = substr($punkte[count($punkte) - 1], 0, -5) . $unter . '</li>';
            } else {
                $punkte[] = '<li>' . $unter . '</li>';
            }
        } else {
            $lose .= tf_bloecke_entfernen(tf_knoten($kind, $tiefe + 1));
        }
    }
    $abschliessen();
    return $punkte ? '<' . $tag . '>' . implode('', $punkte) . '</' . $tag . '>' : '';
}

/** Erlaubte Formatklassen eines <span>/<font> ermitteln (eine pro Gruppe). */
function tf_klassen(DOMElement $k): array
{
    $gefunden = [];
    $nachWert = [];
    foreach (TEXT_FORMATE as $klasse => [$gruppe, $wert]) {
        $nachWert[$gruppe][strtolower($wert)] = $klasse;
    }
    // Schon gespeicherte Klassen
    foreach (preg_split('~\s+~', (string) $k->getAttribute('class')) ?: [] as $c) {
        if (isset(TEXT_FORMATE[$c])) {
            $gefunden[TEXT_FORMATE[$c][0]] = $c;
        }
    }
    // Vom Browser erzeugte Formatierung
    if (strtolower($k->tagName) === 'font') {
        $face = strtolower(trim(explode(',', (string) $k->getAttribute('face'))[0], " \"'"));
        if (isset($nachWert['schrift'][$face])) {
            $gefunden['schrift'] = $nachWert['schrift'][$face];
        }
        $size = trim((string) $k->getAttribute('size'));
        if (isset($nachWert['groesse'][$size])) {
            $gefunden['groesse'] = $nachWert['groesse'][$size];
        }
        $farbe = tf_farbe((string) $k->getAttribute('color'));
        if ($farbe !== null && isset($nachWert['farbe'][$farbe])) {
            $gefunden['farbe'] = $nachWert['farbe'][$farbe];
        }
    }
    $stil = (string) $k->getAttribute('style');
    if ($stil !== '') {
        foreach (['background-color' => 'marker', 'color' => 'farbe'] as $eigenschaft => $gruppe) {
            if (preg_match('~(?:^|;)\s*' . $eigenschaft . '\s*:\s*([^;]+)~i', $stil, $t)) {
                $farbe = tf_farbe($t[1]);
                if ($farbe !== null && isset($nachWert[$gruppe][$farbe])) {
                    $gefunden[$gruppe] = $nachWert[$gruppe][$farbe];
                }
            }
        }
        if (preg_match('~(?:^|;)\s*font-family\s*:\s*([^;,]+)~i', $stil, $t)) {
            $face = strtolower(trim($t[1], " \"'"));
            if (isset($nachWert['schrift'][$face])) {
                $gefunden['schrift'] = $nachWert['schrift'][$face];
            }
        }
    }
    return $gefunden; // Gruppe => Klasse
}

/** Enthält der Teil keinen sichtbaren Text (nur Zeilenumbrüche)? */
function tf_leer(string $s): bool
{
    return trim(str_replace('<br>', '', $s)) === '';
}

/** Farbe als #rrggbb (klein) oder null. Versteht #rgb, #rrggbb und rgb(r, g, b). */
function tf_farbe(string $wert): ?string
{
    $wert = strtolower(trim($wert));
    if (preg_match('~^#([0-9a-f]{3})$~', $wert, $t)) {
        return '#' . $t[1][0] . $t[1][0] . $t[1][1] . $t[1][1] . $t[1][2] . $t[1][2];
    }
    if (preg_match('~^#[0-9a-f]{6}$~', $wert)) {
        return $wert;
    }
    if (preg_match('~^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})~', $wert, $t)) {
        return sprintf('#%02x%02x%02x', min(255, (int) $t[1]), min(255, (int) $t[2]), min(255, (int) $t[3]));
    }
    return null;
}

/** <br> am Anfang und Ende eines Abschnitts entfernen. */
function tf_br_trimmen(string $s): string
{
    return preg_replace('~^(?:\s|<br>)+|(?:\s|<br>)+$~', '', $s) ?? '';
}

/** Absätze innerhalb eines Listenpunkts in Zeilenumbrüche verwandeln (verschachtelte Listen bleiben). */
function tf_bloecke_entfernen(string $s): string
{
    $s = preg_replace('~</p>\s*<p>~', '<br>', $s) ?? '';
    return str_replace(['<p>', '</p>'], '', $s);
}

/** Kinder eines Elements ausgeben; lose Inline-Teile zwischen Blöcken werden zu <p>. */
function tf_gruppieren(DOMNode $eltern, int $tiefe): string
{
    $aus = '';
    $puffer = '';
    foreach ($eltern->childNodes as $k) {
        $teil = tf_knoten($k, $tiefe);
        if (preg_match('~^<(p|ul|ol)[\s>]~', $teil)) {
            if (trim(str_replace('<br>', '', $puffer)) !== '') {
                $aus .= '<p>' . tf_br_trimmen($puffer) . '</p>';
            }
            $puffer = '';
            $aus .= $teil;
        } else {
            $puffer .= $teil;
        }
    }
    if (trim(str_replace('<br>', '', $puffer)) !== '') {
        $aus .= '<p>' . tf_br_trimmen($puffer) . '</p>';
    }
    return $aus;
}
