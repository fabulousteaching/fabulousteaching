<?php
/**
 * Inhalte der Website: Fächer und Unterrichtsmaterialien.
 *
 * - Grundeinstellung (Fächer, Zyklen, Beispiele) steht in daten/materialien.php (Repository).
 * - Sobald in der Verwaltung etwas gespeichert wird, gilt daten/inhalt.json (nur auf dem Server).
 *   Vor jedem Speichern wird die alte Fassung in daten/sicherung/ abgelegt.
 * - Hochgeladene Dateien: öffentlich in uploads/materialien/, geschützt in daten/dateien/,
 *   Vorschaubilder in uploads/vorschau/.
 */

const ERLAUBTE_ENDUNGEN = ['pdf', 'doc', 'docx', 'odt', 'rtf', 'txt', 'ppt', 'pptx', 'odp', 'key',
    'xls', 'xlsx', 'ods', 'zip', 'png', 'jpg', 'jpeg', 'mp3', 'm4a', 'mp4'];
const BILD_ENDUNGEN = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const MATERIALARTEN = ['Arbeitsblatt', 'Werkstatt', 'Unterrichtseinheit', 'Lernkontrolle', 'Spiel',
    'Präsentation', 'Poster', 'Karteikarten', 'Materialpaket', 'Online'];
const FACH_SYMBOLE = ['book-open', 'calculator', 'earth', 'flask-conical', 'atom', 'microscope', 'languages',
    'palette', 'scissors', 'music', 'volleyball', 'laptop', 'puzzle', 'dices', 'package', 'pencil', 'graduation-cap', 'heart', 'sparkles', 'file-text'];

// ---------- Lesen ----------

/** Fächer, Zyklen und alle Materialien (inkl. Entwürfe). */
function inhalt_laden(bool $neu = false): array
{
    static $cache = null;
    if ($cache !== null && !$neu) {
        return $cache;
    }
    $basis = include MATERIAL_DATEI;
    $json  = is_file(INHALT_DATEI) ? json_decode((string) file_get_contents(INHALT_DATEI), true) : null;
    $quelle = is_array($json) ? $json : ['faecher' => $basis['faecher'] ?? [], 'materialien' => $basis['materialien'] ?? []];

    $materialien = [];
    foreach (array_values($quelle['materialien'] ?? []) as $i => $m) {
        if (is_array($m)) {
            $materialien[] = material_normalisieren($m, $i);
        }
    }
    $materialien = pakete_aufloesen($materialien);
    $faecher = is_array($quelle['faecher'] ?? null) ? $quelle['faecher'] : [];
    // einmalige Anpassungen – nicht, während gerade gespeichert wird (sonst wartet das Speichern auf sich selbst)
    if (is_array($json) && !speichern_laeuft() && ($angepasst = preise_anpassen($faecher, $materialien)) !== null) {
        $materialien = $angepasst;
    }
    if (is_array($json) && !speichern_laeuft() && ($umgebaut = umbau_anwenden($faecher, $materialien)) !== null) {
        [$faecher, $materialien] = $umgebaut;
    }
    return $cache = [
        'faecher'     => $faecher,
        'zyklen'      => $basis['zyklen'] ?? [],
        'materialien' => $materialien,
        'gespeichert' => is_array($json),
    ];
}

/** Für die öffentlichen Seiten: nur veröffentlichte Materialien;
 *  solche «nur nach dem Login» nur für Angemeldete (Besucher haben kein Login). */
function materialien_laden(): array
{
    $d = inhalt_laden();
    $wer = angemeldet();
    $d['materialien'] = array_values(array_filter($d['materialien'],
        fn($m) => $m['status'] === 'veroeffentlicht' && ($wer !== null || !$m['nur_angemeldet'])));
    return $d;
}

/** Jedes Material hat dieselben Felder – auch alte Einträge aus daten/materialien.php. */
function material_normalisieren(array $m, int $i = 0): array
{
    $faecher = $m['faecher'] ?? (isset($m['fach']) ? [$m['fach']] : []);
    $tags = $m['schlagwoerter'] ?? [];
    if (is_string($tags)) {
        $tags = array_filter(array_map('trim', explode(',', $tags)));
    }
    // Dateien: Liste «dateien»; ältere Einträge haben nur die Felder datei/datei_pfad/datei_name
    $dateien = [];
    $roh = array_key_exists('dateien', $m) ? (array) $m['dateien']
        : (($m['datei'] ?? '') !== '' ? [['datei' => $m['datei'], 'datei_pfad' => $m['datei_pfad'] ?? '', 'datei_name' => $m['datei_name'] ?? '']] : []);
    foreach ($roh as $t) {
        if (is_array($t) && (string) ($t['datei'] ?? '') !== '') {
            $eintrag = [
                'datei'      => (string) $t['datei'],
                'datei_pfad' => (string) ($t['datei_pfad'] ?? ''),
                'datei_name' => (string) (($t['datei_name'] ?? '') !== '' ? $t['datei_name'] : $t['datei']),
            ];
            if (isset($t['scharf']) && is_array($t['scharf'])) {
                $eintrag['scharf'] = seiten_nummern($t['scharf']); // Seiten, die im Einblick lesbar sind (sonst nur Seite 1)
            }
            if (!empty($t['geprueft'])) {
                $eintrag['geprueft'] = true; // Regel «Seite 1 = Titelbild → Seiten 2 und 3 lesbar» ist angewendet
            }
            $dateien[] = $eintrag;
        }
    }
    $erste = $dateien[0] ?? ['datei' => '', 'datei_pfad' => '', 'datei_name' => ''];
    return [
        'id'             => (string) ($m['id'] ?? substr(md5(($m['titel'] ?? '') . '|' . $i), 0, 12)),
        'titel'          => (string) ($m['titel'] ?? ''),
        'beschreibung'   => (string) ($m['beschreibung'] ?? ''),
        'faecher'        => array_values(array_map('strval', (array) $faecher)),
        'zyklen'         => array_values(array_map('intval', (array) ($m['zyklen'] ?? []))),
        // Klassenstufen (0 = Kindergarten, 1–9); leer: Vorschlag (Herkunft), aus dem Zyklus oder «(4. Klasse)» im Titel
        'klassen'        => klassen_normalisieren($m['klassen'] ?? [])
            ?: (klassen_vorschlag()[(string) ($m['quelle'] ?? '')] ?? (klassen_aus_zyklen((array) ($m['zyklen'] ?? [])) ?: klassen_aus_titel((string) ($m['titel'] ?? '')))),
        // Materialpaket: enthaltene Materialien (IDs; «q:Herkunft» wird beim Laden aufgelöst)
        'paket'          => paket_normalisieren(array_key_exists('paket', $m) ? $m['paket']
            : array_map(fn($q) => 'q:' . $q, pakete_vorschlag()[(string) ($m['quelle'] ?? '')] ?? [])),
        'themen'         => array_values(array_unique(array_filter(array_map('strval', (array) ($m['themen'] ?? [])),
            fn($t) => (bool) preg_match('~^[a-z0-9-]{1,80}/[a-z0-9-]{1,60}$~', $t)))), // Unterkategorien: «fach/thema»
        'typ'            => (string) ($m['typ'] ?? ''),
        'umfang'         => (string) ($m['umfang'] ?? ''),
        'schlagwoerter'  => array_values(array_map('strval', (array) $tags)),
        'bild'           => (string) ($m['bild'] ?? ''),
        'kurz'           => (string) ($m['kurz'] ?? ''), // Kurzbeschreibung für die Übersicht
        'dateien'        => $dateien,
        'seiten'         => material_seiten_normalisieren($m['seiten'] ?? []), // Einblick (Vorschaubilder der PDF-Seiten)
        'einblick_aus'   => !empty($m['einblick_aus']),
        // Die erste Datei (für Prüfungen wie «hat eine Datei»; Quelle ist die Liste «dateien»)
        'datei'          => $erste['datei'],
        'datei_pfad'     => $erste['datei_pfad'],
        'datei_name'     => $erste['datei_name'],
        'link'           => (string) ($m['link'] ?? ''),
        'nur_angemeldet' => !empty($m['nur_angemeldet']) && empty($m['preis']),
        'preis'          => max(0, (int) ($m['preis'] ?? 0)), // in Rappen, 0 = gratis
        'neu'            => !empty($m['neu']),
        'beispiel'       => !empty($m['beispiel']),
        'status'         => ($m['status'] ?? 'veroeffentlicht') === 'entwurf' ? 'entwurf' : 'veroeffentlicht',
        'erstellt'       => (string) ($m['erstellt'] ?? ''),
        'veroeffentlicht_am' => (string) ($m['veroeffentlicht_am'] ?? ''),
        'geaendert'      => (string) ($m['geaendert'] ?? ''),
        'quelle'         => (string) ($m['quelle'] ?? ''), // Kennung aus dem Import (verhindert doppelte Einträge)
    ];
}

/** Einblick-Bilder: pro PDF Name, Seitenzahl, Seite 1 (mit Schriftzug) und weitere (verschwommen). */
function material_seiten_normalisieren($roh): array
{
    $ok = fn($p) => is_string($p) && preg_match('~^uploads/seiten/[A-Za-z0-9_-]+/[A-Za-z0-9_-]+\.(jpg|webp|png)$~', $p);
    $liste = [];
    foreach ((array) $roh as $s) {
        if (!is_array($s)) {
            continue;
        }
        $bilder = [];
        if (isset($s['bilder']) && is_array($s['bilder'])) {
            foreach ($s['bilder'] as $b) {
                if (is_array($b) && $ok($b['pfad'] ?? null)) {
                    $bilder[] = ['pfad' => (string) $b['pfad'], 'nr' => max(1, (int) ($b['nr'] ?? 1)), 'scharf' => !empty($b['scharf'])];
                }
            }
        } else { // älteres Format: Seite 1 scharf («erste»), danach verschwommen («weitere»)
            if ($ok($s['erste'] ?? null)) {
                $bilder[] = ['pfad' => (string) $s['erste'], 'nr' => 1, 'scharf' => true];
            }
            foreach (array_values((array) ($s['weitere'] ?? [])) as $i => $p) {
                if ($ok($p)) {
                    $bilder[] = ['pfad' => (string) $p, 'nr' => $i + 2, 'scharf' => false];
                }
            }
        }
        $liste[] = [
            'name'   => (string) ($s['name'] ?? ''),
            'anzahl' => max(0, (int) ($s['anzahl'] ?? 0)),
            'bilder' => $bilder,
        ];
    }
    return $liste;
}

/** Seitennummern bereinigen: ganze Zahlen ab 1, ohne Doppelte, aufsteigend. */
function seiten_nummern($roh): array
{
    $n = array_values(array_unique(array_filter(array_map('intval', (array) $roh), fn($x) => $x >= 1 && $x <= 9999)));
    sort($n);
    return array_slice($n, 0, 500);
}

/**
 * Das Abzeichen «Neu» gilt einen Monat ab der ersten Veröffentlichung
 * (bei älteren Einträgen ohne dieses Datum ab dem Erstellen). Ohne Datum: unbegrenzt.
 */
function material_neu_bis(array $m): ?int
{
    $start = $m['veroeffentlicht_am'] !== '' ? $m['veroeffentlicht_am'] : $m['erstellt'];
    $zeit = $start !== '' ? strtotime($start) : false;
    return $zeit ? (int) strtotime('+1 month', $zeit) : null;
}

/** Zeigt das Material (gerade) das Abzeichen «Neu»? */
function material_ist_neu(array $m): bool
{
    if (!$m['neu']) {
        return false;
    }
    if ($m['status'] !== 'veroeffentlicht' && $m['veroeffentlicht_am'] === '') {
        return true; // Entwurf: der Monat beginnt erst mit dem Veröffentlichen
    }
    $bis = material_neu_bis($m);
    return $bis === null || time() < $bis;
}

/** Namen der Fächer eines Materials, z. B. «Deutsch · NMG». */
function fach_namen(array $m, array $faecher): string
{
    $namen = $sammlungen = [];
    foreach ($m['faecher'] as $k) {
        if (isset($faecher[$k])) {
            if (fach_ist_sammlung($faecher[$k])) {
                $sammlungen[] = $faecher[$k]['name']; // z. B. «Spiele» nur, wenn sonst kein Fach
            } else {
                $namen[] = $faecher[$k]['name'];
            }
        }
    }
    return implode(' · ', $namen ?: $sammlungen);
}

function material_finden(array $materialien, string $id): ?int
{
    foreach ($materialien as $i => $m) {
        if ($m['id'] === $id) {
            return $i;
        }
    }
    return null;
}

// ---------- Import ----------

const IMPORT_ORDNER = __DIR__ . '/../daten/import';

/** Vorbereitetes Import-Paket (daten/import/materialien.json) oder null. */
function import_paket(): ?array
{
    $datei = IMPORT_ORDNER . '/materialien.json';
    $d = is_file($datei) ? json_decode((string) file_get_contents($datei), true) : null;
    return is_array($d) && is_array($d['materialien'] ?? null) ? $d : null;
}

/** Eintrag des Import-Pakets zu einer Herkunft oder null. */
function import_eintrag(string $quelle): ?array
{
    foreach (import_paket()['materialien'] ?? [] as $p) {
        if ($quelle !== '' && (string) ($p['quelle'] ?? '') === $quelle) {
            return $p;
        }
    }
    return null;
}

/** Pfad eines Titelbilds im Paket (nur «bilder/name.webp»), sonst null. */
function import_bild_pfad(string $bild): ?string
{
    if (!preg_match('~^bilder/[A-Za-z0-9_-]+\.webp$~', $bild)) {
        return null;
    }
    $pfad = IMPORT_ORDNER . '/' . $bild;
    return is_file($pfad) ? $pfad : null;
}

/** Kopiert ein Titelbild aus dem Paket zu den Vorschaubildern. */
function import_bild_kopieren(string $bild, string $id): string
{
    $quelle = import_bild_pfad($bild);
    if (!$quelle || !ordner_sicherstellen(UPLOAD_ORDNER . '/vorschau')) {
        return '';
    }
    $ziel = 'uploads/vorschau/' . $id . '-' . time() . '.webp';
    return @copy($quelle, __DIR__ . '/../' . $ziel) ? $ziel : '';
}

/** Ein Feld eines Paket-Eintrags so, wie es beim Übernehmen gespeichert wird. */
function import_feld(array $p, string $feld)
{
    switch ($feld) {
        case 'titel':        return mb_substr(trim((string) ($p['titel'] ?? '')), 0, 120);
        case 'kurz':         return trim(mb_substr((string) ($p['kurz'] ?? ''), 0, KURZ_MAX));
        case 'beschreibung': return text_formatiert_bereinigen((string) ($p['beschreibung'] ?? ''));
        case 'typ':          return mb_substr((string) ($p['typ'] ?? ''), 0, 40);
        case 'umfang':       return mb_substr((string) ($p['umfang'] ?? ''), 0, 40);
        case 'preis':
            $preis = max(0, (int) ($p['preis'] ?? 0));
            return $preis > 0 ? min(PREIS_MAX, max(PREIS_MIN, $preis)) : 0;
    }
    return null;
}

/** Neues Material aus einem Paket-Eintrag (wie «Materialien übernehmen»). $keys: Schlüssel der Fächer. */
function import_material_neu(array $p, array $faecher, array $keys, bool $neu, string $status): array
{
    $id = bin2hex(random_bytes(6));
    $q = (string) ($p['quelle'] ?? '');
    $jetzt = date('c');
    return material_normalisieren([
        'id'                 => $id,
        'titel'              => import_feld($p, 'titel'),
        'kurz'               => import_feld($p, 'kurz'),
        'beschreibung'       => import_feld($p, 'beschreibung'),
        'faecher'            => vorschlag_faecher_ergaenzen($faecher, array_values(array_unique($keys)), $q), // evtl. auch «Spiele»
        'zyklen'             => (array) ($p['zyklen'] ?? []),
        'typ'                => import_feld($p, 'typ'),
        'umfang'             => import_feld($p, 'umfang'),
        'schlagwoerter'      => array_slice((array) ($p['schlagwoerter'] ?? []), 0, 20),
        'bild'               => import_bild_kopieren((string) ($p['bild'] ?? ''), $id),
        'preis'              => import_feld($p, 'preis'),
        'neu'                => $neu,
        'status'             => $status,
        'erstellt'           => $jetzt,
        'veroeffentlicht_am' => $status === 'veroeffentlicht' ? $jetzt : '',
        'geaendert'          => $jetzt,
        'quelle'             => $q,
        'themen'             => vorschlag_themen($faecher, $keys, $q),
    ]);
}

/** Wie viele angelegte Materialien könnten noch die Kurzbeschreibung aus dem Paket bekommen? */
function import_kurz_offen(array $materialien): int
{
    $paket = import_paket();
    if (!$paket) {
        return 0;
    }
    $kurz = [];
    foreach ($paket['materialien'] as $p) {
        if (trim((string) ($p['kurz'] ?? '')) !== '') {
            $kurz[(string) ($p['quelle'] ?? '')] = true;
        }
    }
    return count(array_filter($materialien, fn($m) => $m['quelle'] !== '' && isset($kurz[$m['quelle']]) && trim($m['kurz']) === ''));
}

/** Wie viele Materialien aus dem Paket sind noch nicht angelegt? */
function import_offen(array $materialien): int
{
    $paket = import_paket();
    if (!$paket) {
        return 0;
    }
    $da = array_flip(array_filter(array_column($materialien, 'quelle')));
    return count(array_filter($paket['materialien'], fn($p) => !isset($da[(string) ($p['quelle'] ?? '')])));
}

/** Dateinamen vergleichbar machen (gross/klein, Leerzeichen/Unterstrich, «Datei (1).pdf» vom Browser). */
function import_dateiname(string $name): string
{
    $name = mb_strtolower(basename(str_replace('\\', '/', $name)), 'UTF-8');
    $name = (string) preg_replace('~\s*\(\d+\)(?=\.[a-z0-9]+$)~u', '', $name);
    return (string) preg_replace('~[\s_]+~u', '_', trim($name));
}

/**
 * Lösungen (z. B. «… - Lösung.pdf», «… Erklärungen für Lehrperson.pdf») zeigt der Einblick nur verschwommen,
 * damit niemand die Antworten vor dem Kauf lesen kann. Rückgabe: Zusatzfelder für den Dateieintrag.
 */
function datei_einblick_vorgabe(string $name): array
{
    if (class_exists('Normalizer')) {
        $name = (string) Normalizer::normalize($name, Normalizer::FORM_C);
    }
    return preg_match('~l(ö|oe)sung|lehrperson~iu', $name) ? ['scharf' => []] : [];
}

/**
 * Angelegte Materialien, zu denen das Paket Dateinamen kennt (Feld «dateien»).
 * Rückgabe: Index in $materialien → ['soll' => Dateinamen, 'fehlt' => noch fehlende Dateinamen]
 */
function import_dateien_stand(array $materialien): array
{
    $soll = [];
    foreach (import_paket()['materialien'] ?? [] as $p) {
        $namen = array_values(array_filter(array_map('strval', (array) ($p['dateien'] ?? [])), 'strlen'));
        if ($namen && ($p['quelle'] ?? '') !== '') {
            $soll[(string) $p['quelle']] = $namen;
        }
    }
    $stand = [];
    foreach ($materialien as $i => $m) {
        if ($m['quelle'] === '' || !isset($soll[$m['quelle']]) || $m['link'] !== '') {
            continue;
        }
        $da = [];
        foreach (material_dateien_vorhanden($m) as [, $name]) {
            $da[import_dateiname($name)] = true;
        }
        $stand[$i] = [
            'soll'  => $soll[$m['quelle']],
            'fehlt' => array_values(array_filter($soll[$m['quelle']], fn($n) => !isset($da[import_dateiname($n)]))),
        ];
    }
    return $stand;
}

// ---------- Speichern ----------

function ordner_sicherstellen(string $pfad): bool
{
    return is_dir($pfad) || @mkdir($pfad, 0755, true);
}

/** Läuft gerade inhalt_speichern()? (mit $an setzen) */
function speichern_laeuft(?bool $an = null): bool
{
    static $laeuft = false;
    if ($an !== null) {
        $laeuft = $an;
    }
    return $laeuft;
}

/**
 * Speichert Fächer und Materialien. Legt vorher eine Sicherung an (die letzten 30 bleiben).
 * $sparsam: keine neue Sicherung, wenn die letzte weniger als 30 Minuten alt ist – für Seiten, die
 * viele Materialien nacheinander speichern (sonst wären danach alle älteren Fassungen verdrängt).
 */

function inhalt_speichern(array $faecher, array $materialien, bool $sparsam = false): bool
{
    speichern_laeuft(true);
    $lock = @fopen(INHALT_DATEI . '.lock', 'c');
    if ($lock) {
        flock($lock, LOCK_EX);
    }
    try {
        if (is_file(INHALT_DATEI) && !($sparsam && sicherung_frisch()) && ordner_sicherstellen(SICHERUNG_ORDNER)) {
            @copy(INHALT_DATEI, SICHERUNG_ORDNER . '/inhalt-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.json');
            $alte = glob(SICHERUNG_ORDNER . '/inhalt-*.json') ?: [];
            sort($alte);
            foreach (array_slice($alte, 0, max(0, count($alte) - 30)) as $f) {
                @unlink($f);
            }
        }
        $json = json_encode(['faecher' => $faecher, 'materialien' => array_values($materialien)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tmp = INHALT_DATEI . '.tmp';
        if ($json === false || file_put_contents($tmp, $json) === false) {
            return false;
        }
        $ok = rename($tmp, INHALT_DATEI);
        inhalt_laden(true);
        return $ok;
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        speichern_laeuft(false);
    }
}

/** Gibt es eine Sicherung aus den letzten 30 Minuten? */
function sicherung_frisch(): bool
{
    // Die Zeit steht im Namen (inhalt-JJJJMMTT-HHMMSS-xxxx.json)
    foreach (glob(SICHERUNG_ORDNER . '/inhalt-*.json') ?: [] as $f) {
        $zeit = DateTime::createFromFormat('Ymd-His', substr(basename($f), 7, 15));
        if ($zeit && time() - $zeit->getTimestamp() < 1800) {
            return true;
        }
    }
    return false;
}

// ---------- Dateien ----------

/** «Wortarten Detektive (Kl. 3).pdf» → «wortarten-detektive-kl-3» */
function datei_slug(string $text): string
{
    $text = strtr(mb_strtolower($text, 'UTF-8'), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'à' => 'a', 'ç' => 'c']);
    $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    return substr($text !== '' ? $text : 'material', 0, 60);
}

function ini_bytes(string $wert): int
{
    $wert = trim($wert);
    $zahl = (int) $wert;
    switch (strtolower(substr($wert, -1))) {
        case 'g': $zahl *= 1024;
        // weiter
        case 'm': $zahl *= 1024;
        // weiter
        case 'k': $zahl *= 1024;
    }
    return $zahl;
}

/** Grösste Datei, die der Server annimmt (in Bytes). */
function upload_limit(): int
{
    $werte = array_filter([ini_bytes((string) ini_get('upload_max_filesize')), ini_bytes((string) ini_get('post_max_size'))]);
    return $werte ? min($werte) : 2 * 1024 * 1024;
}

function groesse_text(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, '.', "'") . ' MB';
    }
    return max(1, (int) round($bytes / 1024)) . ' KB';
}

function upload_fehler_text(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Die Datei ist zu gross (höchstens ' . groesse_text(upload_limit()) . ').',
        UPLOAD_ERR_PARTIAL => 'Die Datei wurde nur teilweise übertragen. Bitte noch einmal versuchen.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'Der Server konnte die Datei nicht speichern.',
        default => 'Beim Hochladen ist ein Fehler aufgetreten.',
    };
}

/** Liegt die Datei geschützt (nur nach dem Login oder nach dem Kauf erhältlich)? */
function material_geschuetzt(array $m): bool
{
    return $m['nur_angemeldet'] || $m['preis'] > 0;
}

/** Ort einer Materialdatei auf dem Server – geschützt (daten/dateien) oder öffentlich. */
function teil_ort(array $t, bool $geschuetzt): string
{
    if ($geschuetzt) {
        return GESCHUETZT_ORDNER . '/' . basename($t['datei']);
    }
    if (($t['datei_pfad'] ?? '') !== '') {
        return __DIR__ . '/../' . $t['datei_pfad'];
    }
    return __DIR__ . '/../downloads/' . basename($t['datei']);
}

/** Pfad einer Datei (Eintrag aus «dateien») des Materials. */
function material_teil_pfad(array $m, array $t): ?string
{
    return ($t['datei'] ?? '') === '' ? null : teil_ort($t, material_geschuetzt($m));
}

/** Pfad der ersten Datei eines Materials. */
function material_datei_pfad(array $m): ?string
{
    return $m['dateien'] ? material_teil_pfad($m, $m['dateien'][0]) : null;
}

/** Vorhandene Dateien eines Materials: [[Pfad, Anzeigename], …] */
function material_dateien_vorhanden(array $m): array
{
    $liste = [];
    foreach ($m['dateien'] as $t) {
        $pfad = material_teil_pfad($m, $t);
        if ($pfad && is_file($pfad)) {
            $liste[] = [$pfad, $t['datei_name']];
        }
    }
    return $liste;
}

/** Pfad der ersten PDF eines Materials (für das automatische Vorschaubild). */
function material_erste_pdf(array $m): ?string
{
    foreach ($m['dateien'] as $t) {
        $pfad = material_teil_pfad($m, $t);
        if ($pfad && is_file($pfad) && strtolower(pathinfo($pfad, PATHINFO_EXTENSION)) === 'pdf') {
            return $pfad;
        }
    }
    return null;
}

/** Setzt die Dateiliste und die Felder der ersten Datei. */
function material_dateien_setzen(array $m, array $teile): array
{
    $m['dateien'] = array_values($teile);
    $erste = $m['dateien'][0] ?? ['datei' => '', 'datei_pfad' => '', 'datei_name' => ''];
    $m['datei'] = $erste['datei'];
    $m['datei_pfad'] = $erste['datei_pfad'];
    $m['datei_name'] = $erste['datei_name'];
    return $m;
}

/** Löscht alle Dateien eines Materials (nur solche, die die Verwaltung abgelegt hat). */
function material_dateien_loeschen(array $m): void
{
    foreach ($m['dateien'] as $t) {
        eigene_datei_loeschen(material_teil_pfad($m, $t));
    }
}

/** Nur Dateien löschen, die die Verwaltung selbst abgelegt hat. */
function eigene_datei_loeschen(?string $pfad): void
{
    if ($pfad === null || !is_file($pfad)) {
        return;
    }
    $echt = realpath($pfad);
    foreach ([UPLOAD_ORDNER, GESCHUETZT_ORDNER] as $ordner) {
        $o = realpath($ordner);
        if ($echt && $o && str_starts_with($echt, $o . DIRECTORY_SEPARATOR)) {
            @unlink($echt);
            return;
        }
    }
}

/**
 * Verschiebt Dateien zwischen öffentlich und geschützt (wenn sich der Zugriff ändert).
 * Gibt die angepassten Einträge zurück, oder null, wenn es nicht ging (dann bleibt alles, wie es war).
 */
function material_teile_verschieben(array $teile, bool $von, bool $nach): ?array
{
    if ($von === $nach) {
        return $teile;
    }
    $erledigt = [];
    foreach ($teile as $i => $t) {
        $quelle = teil_ort($t, $von);
        if (!is_file($quelle)) {
            continue;
        }
        $name = basename($quelle);
        if ($nach) {
            ordner_sicherstellen(GESCHUETZT_ORDNER);
            $ziel = GESCHUETZT_ORDNER . '/' . $name;
            $pfad = '';
        } else {
            ordner_sicherstellen(UPLOAD_ORDNER . '/materialien');
            $ziel = UPLOAD_ORDNER . '/materialien/' . $name;
            $pfad = 'uploads/materialien/' . $name;
        }
        if (!@rename($quelle, $ziel)) {
            foreach (array_reverse($erledigt) as [$a, $b]) {
                @rename($b, $a);
            }
            return null;
        }
        $erledigt[] = [$quelle, $ziel];
        $teile[$i]['datei'] = $name;
        $teile[$i]['datei_pfad'] = $pfad;
    }
    return $teile;
}

/** Prüft eine hochgeladene Materialdatei. Rückgabe: Fehlertext oder null. */
function material_datei_pruefen(array $upload): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return upload_fehler_text((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE));
    }
    $endung = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($endung, ERLAUBTE_ENDUNGEN, true)) {
        return '«' . (string) ($upload['name'] ?? '') . '»: Dieser Dateityp ist nicht erlaubt. Erlaubt: ' . implode(', ', ERLAUBTE_ENDUNGEN) . '.';
    }
    if (!is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
        return 'Die Datei konnte nicht übernommen werden.';
    }
    return null;
}

/**
 * Nimmt eine hochgeladene Materialdatei an. Der Originalname bleibt als Name beim Herunterladen.
 * Rückgabe: ['ok' => true, 'datei' => …, 'datei_pfad' => …, 'datei_name' => …] oder ['ok' => false, 'fehler' => …]
 */
function material_datei_annehmen(array $upload, string $id, bool $geschuetzt): array
{
    $fehler = material_datei_pruefen($upload);
    if ($fehler !== null) {
        return ['ok' => false, 'fehler' => $fehler];
    }
    $original = str_replace(['/', '\\', "\0"], '', (string) ($upload['name'] ?? 'material'));
    $endung = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    // Eindeutiger Name auf dem Server (gleichnamige Dateien überschreiben sich so nie)
    $name = $id . '-' . substr(datei_slug(pathinfo($original, PATHINFO_FILENAME)), 0, 50) . '-' . bin2hex(random_bytes(3)) . '.' . $endung;
    if ($geschuetzt) {
        $ordner = GESCHUETZT_ORDNER;
        $pfad = '';
    } else {
        $ordner = UPLOAD_ORDNER . '/materialien';
        $pfad = 'uploads/materialien/' . $name;
    }
    if (!ordner_sicherstellen($ordner) || !move_uploaded_file((string) $upload['tmp_name'], $ordner . '/' . $name)) {
        return ['ok' => false, 'fehler' => 'Die Datei konnte auf dem Server nicht gespeichert werden.'];
    }
    @chmod($ordner . '/' . $name, 0644);
    return ['ok' => true, 'datei' => $name, 'datei_pfad' => $pfad, 'datei_name' => $original];
}

/** Alle hochgeladenen Dateien eines Felds (auch «feld[]» mit mehreren Dateien), ohne leere. */
function hochgeladene_dateien(string $feld): array
{
    $f = $_FILES[$feld] ?? null;
    if (!is_array($f) || !isset($f['name'])) {
        return [];
    }
    $liste = [];
    if (is_array($f['name'])) {
        foreach (array_keys($f['name']) as $k) {
            if (is_array($f['name'][$k])) {
                continue; // tiefer verschachtelte Felder gibt es hier nicht
            }
            $liste[$k] = ['name' => $f['name'][$k], 'type' => $f['type'][$k] ?? '', 'tmp_name' => $f['tmp_name'][$k] ?? '',
                'error' => (int) ($f['error'][$k] ?? UPLOAD_ERR_NO_FILE), 'size' => (int) ($f['size'][$k] ?? 0)];
        }
    } else {
        $liste[] = $f;
    }
    // Schlüssel bleiben erhalten (z. B. «ersetzen[2]» → 2)
    return array_filter($liste, fn($u) => (int) ($u['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
}

/**
 * Speichert ein Vorschaubild (verkleinert auf max. 900 px Breite, wenn möglich als WebP).
 * Rückgabe: Pfad relativ zur Website oder null.
 */
function vorschaubild_annehmen(array $upload, string $id, ?string &$fehler = null): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $fehler = upload_fehler_text((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE));
        return null;
    }
    $tmp = (string) $upload['tmp_name'];
    $info = @getimagesize($tmp);
    $endung = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
    if (!$info || !in_array($endung, BILD_ENDUNGEN, true) || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        $fehler = 'Das Vorschaubild muss ein JPG-, PNG-, WebP- oder GIF-Bild sein.';
        return null;
    }
    if (!ordner_sicherstellen(UPLOAD_ORDNER . '/vorschau')) {
        $fehler = 'Der Ordner für Vorschaubilder konnte nicht angelegt werden.';
        return null;
    }
    $basis = 'uploads/vorschau/' . $id . '-' . time();
    $ziel = __DIR__ . '/../' . $basis;

    // Mit GD verkleinern und als WebP speichern (entfernt auch Metadaten)
    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $bild = @imagecreatefromstring((string) file_get_contents($tmp));
        if ($bild) {
            $b = imagesx($bild);
            $h = imagesy($bild);
            if ($b > 900) {
                $neu = imagescale($bild, 900, (int) round($h * 900 / $b));
                if ($neu) {
                    $bild = $neu; // das alte Bild gibt PHP selbst frei
                }
            }
            if (@imagewebp($bild, $ziel . '.webp', 82)) {
                return $basis . '.webp';
            }
        }
    }
    // Sonst unverändert übernehmen (Bild wurde oben geprüft)
    $endung = image_type_to_extension($info[2], false);
    $endung = $endung === 'jpeg' ? 'jpg' : $endung;
    if (move_uploaded_file($tmp, $ziel . '.' . $endung)) {
        return $basis . '.' . $endung;
    }
    $fehler = 'Das Vorschaubild konnte nicht gespeichert werden.';
    return null;
}

/** Versucht, aus der ersten Seite eines PDFs ein Vorschaubild zu machen (nur wenn der Server das kann). */
function vorschaubild_aus_pdf(string $pdf, string $id): ?string
{
    if (!class_exists('Imagick') || !is_file($pdf) || !ordner_sicherstellen(UPLOAD_ORDNER . '/vorschau')) {
        return null;
    }
    try {
        $im = new Imagick();
        $im->setResolution(110, 110);
        $im->readImage($pdf . '[0]');
        $im->setImageBackgroundColor('white');
        $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        $im->thumbnailImage(900, 0);
        $im->setImageFormat('webp');
        $basis = 'uploads/vorschau/' . $id . '-' . time() . '.webp';
        $im->writeImage(__DIR__ . '/../' . $basis);
        $im->clear();
        return $basis;
    } catch (Throwable $e) {
        return null;
    }
}

function vorschaubild_loeschen(string $bild): void
{
    if ($bild !== '' && str_starts_with($bild, 'uploads/vorschau/')) {
        eigene_datei_loeschen(__DIR__ . '/../' . $bild);
    }
}

/** Material, zu dem eine (geschützte) Datei gehört, oder null. */
function material_zur_datei(string $datei): ?array
{
    foreach (inhalt_laden()['materialien'] as $m) {
        foreach ($m['dateien'] as $t) {
            if (basename($t['datei']) === $datei) {
                return $m;
            }
        }
    }
    return null;
}

/** Schickt eine Datei zum Herunterladen an den Browser und beendet das Skript. */
function datei_senden(string $pfad, string $anzeigeName): void
{
    $typen = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'odt'  => 'application/vnd.oasis.opendocument.text',
        'zip'  => 'application/zip',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'mp3'  => 'audio/mpeg',
        'm4a'  => 'audio/mp4',
        'mp4'  => 'video/mp4',
    ];
    $endung = strtolower(pathinfo($pfad, PATHINFO_EXTENSION));
    $name = str_replace(['"', "\r", "\n", '/', '\\'], '', $anzeigeName);
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== $endung) {
        $name .= '.' . $endung;
    }
    header('Content-Type: ' . ($typen[$endung] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($pfad));
    download_kopf($name);
    header('Cache-Control: private, no-store');
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close(); // andere Seiten nicht blockieren, solange die Datei lädt
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    readfile($pfad);
    exit;
}

/** Dateiname für Content-Disposition: lesbarer Name und ASCII-Ersatz. */
function download_kopf(string $name): void
{
    $name = str_replace(['"', "\r", "\n", '/', '\\'], '', $name);
    $ascii = preg_replace('/[^A-Za-z0-9._ ()-]/', '_', strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue']));
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
}

/**
 * Schickt mehrere Dateien als ZIP (ohne Kompression – PDFs sind schon komprimiert) und beendet das Skript.
 * $teile = [[Pfad, Name in der ZIP-Datei], …]
 */
function zip_senden(array $teile, string $zipName): void
{
    $eintraege = [];
    $gesehen = [];
    foreach ($teile as [$pfad, $name]) {
        // «Ordner/Datei.pdf» bleibt als Ordner erhalten (Pakete); sonst keine Pfadzeichen
        $stufen = array_filter(array_map(fn($x) => trim(str_replace(['\\', "\0", '..'], '-', $x)), explode('/', (string) $name)), 'strlen');
        $name = implode('/', array_slice($stufen, -2)) ?: basename($pfad);
        $ordner = str_contains($name, '/') ? dirname($name) . '/' : '';
        $basis = pathinfo($name, PATHINFO_FILENAME);
        $endung = pathinfo($name, PATHINFO_EXTENSION);
        for ($n = 2; isset($gesehen[mb_strtolower($name, 'UTF-8')]); $n++) {
            $name = $ordner . $basis . ' (' . $n . ')' . ($endung !== '' ? '.' . $endung : '');
        }
        $gesehen[mb_strtolower($name, 'UTF-8')] = true;
        $d = getdate((int) filemtime($pfad));
        $eintraege[] = [
            'pfad'   => $pfad,
            'name'   => $name,
            'groesse'=> (int) filesize($pfad),
            'crc'    => (int) hexdec((string) hash_file('crc32b', $pfad)),
            'zeit'   => ($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2),
            'datum'  => (max(0, $d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday'],
        ];
    }
    $laenge = 22;
    foreach ($eintraege as $e) {
        $laenge += 30 + 46 + 2 * strlen($e['name']) + $e['groesse'];
    }
    if (!str_ends_with(strtolower($zipName), '.zip')) {
        $zipName .= '.zip';
    }
    header('Content-Type: application/zip');
    header('Content-Length: ' . $laenge);
    download_kopf($zipName);
    header('Cache-Control: private, no-store');
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    $offset = 0;
    $zentral = '';
    foreach ($eintraege as $e) {
        $kopf = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $e['zeit'], $e['datum'], $e['crc'], $e['groesse'], $e['groesse'], strlen($e['name']), 0) . $e['name'];
        echo $kopf;
        readfile($e['pfad']);
        $zentral .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $e['zeit'], $e['datum'], $e['crc'], $e['groesse'], $e['groesse'],
            strlen($e['name']), 0, 0, 0, 0, 0, $offset) . $e['name'];
        $offset += strlen($kopf) + $e['groesse'];
    }
    echo $zentral;
    echo pack('VvvvvVVv', 0x06054b50, 0, 0, count($eintraege), count($eintraege), strlen($zentral), $offset, 0);
    exit;
}

/** Alle Dateien eines Materials senden: eine direkt, mehrere als ZIP (benannt nach dem Titel). */
function material_dateien_senden(array $m, array $vorhanden): void
{
    if (count($vorhanden) === 1) {
        datei_senden($vorhanden[0][0], basename(str_replace('\\', '/', $vorhanden[0][1])));
    }
    $titel = trim(preg_replace('~[\\\\/:*?"<>|]+~', ' ', $m['titel']) ?? '') ?: 'Material';
    zip_senden($vorhanden, mb_substr($titel, 0, 80));
}

// ---------- Einblick (Vorschaubilder der PDF-Seiten) ----------

const EINBLICK_ORDNER = __DIR__ . '/../uploads/seiten';

/** Löscht die Einblick-Bilder eines Materials (ganzer Ordner). */
function material_einblick_loeschen(array $m): void
{
    $ordner = [];
    foreach (material_seiten_normalisieren($m['seiten'] ?? []) as $s) {
        foreach ($s['bilder'] as $b) {
            $ordner[dirname($b['pfad'])] = true;
        }
    }
    foreach (array_keys($ordner) as $o) {
        if (!preg_match('~^uploads/seiten/[A-Za-z0-9_-]+$~', $o)) {
            continue;
        }
        $pfad = __DIR__ . '/../' . $o;
        foreach (glob($pfad . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($pfad);
    }
}

/**
 * Übernimmt die im Browser erzeugten Einblick-Bilder (Feld «einblick[]») samt Beschreibung («einblick_info», JSON).
 * Rückgabe: Liste für das Feld «seiten» oder null, wenn nichts Brauchbares kam.
 */
function einblick_annehmen(string $id): ?array
{
    $info = json_decode((string) ($_POST['einblick_info'] ?? ''), true);
    $bilder = hochgeladene_dateien('einblick');
    if (!is_array($info) || !$bilder || count($bilder) > 400) {
        return null;
    }
    $ordnerName = preg_replace('~[^A-Za-z0-9_-]~', '', $id) . '-' . bin2hex(random_bytes(4));
    $ordner = EINBLICK_ORDNER . '/' . $ordnerName;
    if (!ordner_sicherstellen($ordner)) {
        return null;
    }
    // Bilder prüfen und speichern: nur echte JPG/WebP/PNG, scharfe Seiten höchstens 1600 px, verschwommene klein
    $gespeichert = [];
    foreach ($bilder as $k => $b) {
        if (($b['error'] ?? 1) !== UPLOAD_ERR_OK || ($b['size'] ?? 0) > 3 * 1024 * 1024 || !is_uploaded_file((string) $b['tmp_name'])) {
            continue;
        }
        $g = @getimagesize((string) $b['tmp_name']);
        $typen = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_PNG => 'png'];
        if (!$g || !isset($typen[$g[2]]) || $g[0] > 1600 || $g[1] > 2400) {
            continue;
        }
        $name = 'b' . $k . '.' . $typen[$g[2]];
        if (move_uploaded_file((string) $b['tmp_name'], $ordner . '/' . $name)) {
            @chmod($ordner . '/' . $name, 0644);
            $gespeichert[$k] = ['pfad' => 'uploads/seiten/' . $ordnerName . '/' . $name, 'breite' => $g[0]];
        }
    }
    $liste = [];
    foreach (array_slice($info, 0, 50) as $d) {
        if (!is_array($d)) {
            continue;
        }
        $eintraege = [];
        foreach (array_slice((array) ($d['bilder'] ?? []), 0, 80) as $x) {
            $k = is_array($x) ? (int) ($x['k'] ?? -1) : -1;
            if (!isset($gespeichert[$k])) {
                continue;
            }
            $scharf = !empty($x['scharf']);
            // verschwommene Seiten werden nur in kleiner Grösse angenommen
            if (!$scharf && $gespeichert[$k]['breite'] > 200) {
                continue;
            }
            $eintraege[] = ['pfad' => $gespeichert[$k]['pfad'], 'nr' => max(1, (int) ($x['nr'] ?? 1)), 'scharf' => $scharf];
        }
        $liste[] = ['name' => mb_substr((string) ($d['name'] ?? ''), 0, 160), 'anzahl' => max(0, (int) ($d['anzahl'] ?? 0)), 'bilder' => $eintraege];
    }
    if (!$liste) {
        @rmdir($ordner);
        return null;
    }
    return material_seiten_normalisieren($liste);
}

/** Vorhandene PDFs eines Materials: [['nr' => Index in «dateien», 'name' => Anzeigename], …] */
function material_pdfs(array $m): array
{
    $liste = [];
    foreach ($m['dateien'] as $nr => $t) {
        $pfad = material_teil_pfad($m, $t);
        if ($pfad && is_file($pfad) && strtolower(pathinfo($pfad, PATHINFO_EXTENSION)) === 'pdf') {
            $liste[] = ['nr' => $nr, 'name' => $t['datei_name'], 'scharf' => $t['scharf'] ?? [1], 'regel' => einblick_regel_offen_teil($t)];
        }
    }
    return $liste;
}

/**
 * Regel für den Einblick: Ist Seite 1 einer PDF dasselbe Bild wie das Titelbild, sind auch die Seiten 2 und 3 lesbar.
 * Geprüft wird im Browser (PDF.js); offen ist die Regel bei PDFs, die noch nicht geprüft sind und bei denen noch
 * die Vorgabe gilt (nur Seite 1 lesbar). Von Hand gewählte Seiten bleiben, wie sie sind.
 */
function einblick_regel_offen_teil(array $t): bool
{
    return empty($t['geprueft']) && ($t['scharf'] ?? [1]) === [1];
}

/** Muss bei diesem Material die Einblick-Regel noch geprüft werden (Titelbild und PDF vorhanden, Einblick an)? */
function einblick_regel_offen(array $m): bool
{
    if ($m['bild'] === '' || $m['einblick_aus'] || $m['link'] !== '') {
        return false;
    }
    foreach (material_pdfs($m) as $p) {
        if ($p['regel']) {
            return true;
        }
    }
    return false;
}

/** Fehlt bei diesem Material der Einblick (PDF vorhanden, Einblick nicht abgeschaltet)? */
function einblick_fehlt(array $m): bool
{
    return !$m['seiten'] && !$m['einblick_aus'] && $m['link'] === '' && material_pdfs($m);
}

/** Wohin nach dem Bearbeiten aus der Bibliothek («bibliothek») bzw. von der Seite des Materials («material»)? */
function material_zurueck_url(array $m, string $zurueck, string $filter = ''): string
{
    $id = (string) ($m['id'] ?? '');
    if ($zurueck === 'material' && $id !== '') {
        return 'material.php?id=' . rawurlencode($id);
    }
    // in der Bibliothek mit derselben Auswahl (Fach, Unterkategorie, Klassenstufen, Suche) und das Material
    // gleich wieder öffnen – sofern es dort zu sehen ist
    $abfrage = bibliothek_filter($filter);
    if ($id !== '' && ($m['status'] ?? '') === 'veroeffentlicht') {
        $abfrage .= ($abfrage !== '' ? '&' : '') . 'zeige=' . rawurlencode($id);
    }
    return 'unterrichtsmaterialien.php' . ($abfrage !== '' ? '?' . $abfrage : '');
}

// ---------- Unterkategorien (pro Fach) ----------

/**
 * Unterkategorien eines Fachs: [['schluessel' => …, 'name' => …, 'eltern' => …], …] in der gewählten Reihenfolge.
 * «eltern» ist leer oder der Schlüssel einer übergeordneten Unterkategorie (nur eine Ebene tiefer,
 * z. B. «Schall und Licht» → «Schall», «Licht»).
 */
function fach_themen(array $fach): array
{
    $liste = [];
    foreach ((array) ($fach['themen'] ?? []) as $t) {
        $s = is_array($t) ? (string) ($t['schluessel'] ?? '') : '';
        $n = is_array($t) ? trim((string) ($t['name'] ?? '')) : '';
        $e = is_array($t) ? (string) ($t['eltern'] ?? '') : '';
        if (preg_match('~^[a-z0-9-]{1,60}$~', $s) && $n !== '' && !in_array($s, array_column($liste, 'schluessel'), true)) {
            $liste[] = ['schluessel' => $s, 'name' => $n, 'eltern' => $e];
        }
    }
    return themen_ordnen($liste);
}

/**
 * Prüft die Ebenen: Wer selbst untergeordnete hat, steht oben; «eltern» muss eine Unterkategorie der obersten Ebene sein.
 * Rückgabe in Anzeige-Reihenfolge: jede oberste Unterkategorie, direkt danach ihre untergeordneten.
 */
function themen_ordnen(array $liste): array
{
    $schluessel = array_column($liste, 'schluessel');
    $elternVon = array_filter(array_column($liste, 'eltern'), fn($e) => $e !== '');
    foreach ($liste as &$t) {
        if ($t['eltern'] === $t['schluessel'] || in_array($t['schluessel'], $elternVon, true)) {
            $t['eltern'] = ''; // hat selbst untergeordnete → bleibt oben
        }
    }
    unset($t);
    $oben = array_column(array_filter($liste, fn($t) => $t['eltern'] === ''), 'schluessel');
    foreach ($liste as &$t) {
        if ($t['eltern'] !== '' && (!in_array($t['eltern'], $schluessel, true) || !in_array($t['eltern'], $oben, true))) {
            $t['eltern'] = '';
        }
    }
    unset($t);
    $sortiert = [];
    foreach ($liste as $t) {
        if ($t['eltern'] === '') {
            $sortiert[] = $t;
            foreach ($liste as $kind) {
                if ($kind['eltern'] === $t['schluessel']) {
                    $sortiert[] = $kind;
                }
            }
        }
    }
    return $sortiert;
}

/** Untergeordnete Unterkategorien von $eltern (aus einer Liste von fach_themen()). */
function themen_kinder(array $themen, string $eltern): array
{
    return array_values(array_filter($themen, fn($t) => $eltern !== '' && $t['eltern'] === $eltern));
}

/** Für das Speichern: «eltern» nur, wenn gesetzt. */
function thema_speicherform(array $t): array
{
    return ['schluessel' => $t['schluessel'], 'name' => $t['name']] + (($t['eltern'] ?? '') !== '' ? ['eltern' => $t['eltern']] : []);
}

/**
 * Unterkategorien eines Materials inkl. der übergeordneten: «nmg/schall» zählt auch zu «nmg/schall-und-licht».
 */
function material_themen_erweitert(array $m, array $faecher): array
{
    $liste = $m['themen'];
    foreach ($m['themen'] as $wert) {
        [$fk, $s] = array_pad(explode('/', $wert, 2), 2, '');
        foreach (isset($faecher[$fk]) ? fach_themen($faecher[$fk]) : [] as $t) {
            if ($t['schluessel'] === $s && $t['eltern'] !== '') {
                $liste[] = $fk . '/' . $t['eltern'];
            }
        }
    }
    return array_values(array_unique($liste));
}

/** Neuer, im Fach eindeutiger Schlüssel für eine Unterkategorie. */
function thema_schluessel(array $fach, string $name): string
{
    $basis = substr(datei_slug($name), 0, 50) ?: 'thema';
    $da = array_column(fach_themen($fach), 'schluessel');
    $neu = $basis;
    for ($n = 2; in_array($neu, $da, true); $n++) {
        $neu = $basis . '-' . $n;
    }
    return $neu;
}

/** Unterkategorien eines Materials in einem Fach (Schlüssel, in der Reihenfolge des Fachs). */
function material_themen_in(array $m, string $fachKey, array $fach): array
{
    $gewaehlt = array_flip($m['themen']);
    $liste = [];
    foreach (fach_themen($fach) as $t) {
        if (isset($gewaehlt[$fachKey . '/' . $t['schluessel']])) {
            $liste[] = $t;
        }
    }
    return $liste;
}

/**
 * Namen der Unterkategorien eines Materials (über alle seine Fächer). Bei zwei Ebenen nur die genauere
 * («Schall», nicht «Schall und Licht · Schall»); mit $mitEltern auch die übergeordnete (für die Suche).
 */
function material_themen_namen(array $m, array $faecher, bool $mitEltern = false): array
{
    $namen = [];
    foreach ($m['faecher'] as $k) {
        if (!isset($faecher[$k])) {
            continue;
        }
        $alle = fach_themen($faecher[$k]);
        $gewaehlt = array_column(material_themen_in($m, $k, $faecher[$k]), 'schluessel');
        foreach ($alle as $t) {
            if ($t['eltern'] !== '') {
                continue;
            }
            $kinder = array_filter(themen_kinder($alle, $t['schluessel']), fn($c) => in_array($c['schluessel'], $gewaehlt, true));
            if ($kinder && $mitEltern) {
                $namen[] = $t['name'];
            }
            if ($kinder) {
                array_push($namen, ...array_column($kinder, 'name'));
            } elseif (in_array($t['schluessel'], $gewaehlt, true)) {
                $namen[] = $t['name'];
            }
        }
    }
    return array_values(array_unique($namen));
}

/** Vorschlag für Unterkategorien (daten/import/unterkategorien.json): ['Fachname' => [['name', 'warum', 'quellen'], …]] */
function unterkategorien_vorschlag(): array
{
    $datei = IMPORT_ORDNER . '/unterkategorien.json';
    $d = is_file($datei) ? json_decode((string) file_get_contents($datei), true) : null;
    return is_array($d['faecher'] ?? null) ? $d['faecher'] : [];
}

/** Fach mit diesem Namen (gross/klein egal) oder null. */
function fach_nach_name(array $faecher, string $name): ?string
{
    $klein = mb_strtolower(trim($name), 'UTF-8');
    foreach ($faecher as $k => $f) {
        if (mb_strtolower(trim((string) ($f['name'] ?? '')), 'UTF-8') === $klein) {
            return (string) $k;
        }
    }
    return null;
}

/** Offene Vorschläge: Fächer, die es gibt, die noch keine Unterkategorien haben. ['fachKey' => Vorschlag] */
function unterkategorien_offen(array $faecher): array
{
    $offen = [];
    foreach (unterkategorien_vorschlag() as $name => $themen) {
        $k = fach_nach_name($faecher, (string) $name);
        if ($k !== null && !fach_themen($faecher[$k]) && is_array($themen)) {
            $offen[$k] = $themen;
        }
    }
    return $offen;
}

/**
 * Unterkategorien laut Vorschlag für ein neu übernommenes Material – nur in Fächern, deren
 * Unterkategorien schon angelegt sind (der Schlüssel bleibt beim Umbenennen gleich; gelöschte fallen weg).
 */
function vorschlag_themen(array $faecher, array $fachKeys, string $quelle): array
{
    if ($quelle === '') {
        return [];
    }
    $themen = [];
    foreach (unterkategorien_vorschlag() as $fachName => $vorschlaege) {
        $k = fach_nach_name($faecher, (string) $fachName);
        if ($k === null || !in_array($k, $fachKeys, true) || !($da = array_column(fach_themen($faecher[$k]), 'schluessel'))) {
            continue;
        }
        foreach ((array) $vorschlaege as $v) {
            $schluessel = substr(datei_slug((string) ($v['name'] ?? '')), 0, 50);
            if (in_array($quelle, array_map('strval', (array) ($v['quellen'] ?? [])), true) && in_array($schluessel, $da, true)) {
                $themen[] = $k . '/' . $schluessel;
            }
        }
    }
    return $themen;
}

// ---------- Klassenstufen ----------

const KLASSEN = [0 => 'Kindergarten', 1 => '1. Klasse', 2 => '2. Klasse', 3 => '3. Klasse', 4 => '4. Klasse',
    5 => '5. Klasse', 6 => '6. Klasse', 7 => '7. Klasse', 8 => '8. Klasse', 9 => '9. Klasse'];

function klassen_normalisieren($roh): array
{
    $roh = array_filter((array) $roh, fn($x) => is_int($x) || (is_string($x) && preg_match('~^[0-9]$~', $x)));
    $k = array_values(array_unique(array_filter(array_map('intval', $roh), fn($n) => $n >= 0 && $n <= 9)));
    sort($k);
    return $k;
}

/** Ältere Einträge ohne Klassenstufen: aus dem Zyklus (1 = KG–2., 2 = 3.–6., 3 = 7.–9.). */
function klassen_aus_zyklen(array $zyklen): array
{
    $k = [];
    foreach (array_map('intval', $zyklen) as $z) {
        $k = array_merge($k, [1 => [0, 1, 2], 2 => [3, 4, 5, 6], 3 => [7, 8, 9]][$z] ?? []);
    }
    return klassen_normalisieren($k);
}

/** Letzter Ausweg: «(4. Klasse)», «5./6. Klasse» oder «3.–6. Klasse» im Titel. */
function klassen_aus_titel(string $titel): array
{
    if (preg_match('~\b([1-9])\.\s*(?:[-–/]|bis)\s*([1-9])\.\s*Klasse~u', $titel, $x)) {
        return range(min((int) $x[1], (int) $x[2]), max((int) $x[1], (int) $x[2]));
    }
    return preg_match_all('~\b([1-9])\.\s*Klasse~u', $titel, $x) ? klassen_normalisieren($x[1]) : [];
}

/** Zyklen passend zu den Klassenstufen (bleiben für ältere Teile erhalten). */
function klassen_zu_zyklen(array $klassen): array
{
    $z = [];
    foreach ($klassen as $k) {
        $z[] = $k <= 2 ? 1 : ($k <= 6 ? 2 : 3);
    }
    $z = array_values(array_unique($z));
    sort($z);
    return $z;
}

/** «3.–5. Klasse», «KG–2. Klasse», «1. und 3. Klasse», «Kindergarten». */
function klassen_text(array $klassen): string
{
    if (!$klassen) {
        return '';
    }
    if ($klassen === [0]) {
        return 'Kindergarten';
    }
    $name = fn(int $n) => $n === 0 ? 'KG' : $n . '.';
    $teile = [];
    $start = $vorher = null;
    foreach (array_merge($klassen, [null]) as $k) {
        if ($start !== null && ($k === null || $k !== $vorher + 1)) {
            $teile[] = $start === $vorher ? $name($start) : $name($start) . ($vorher - $start === 1 ? '/' : '–') . $name($vorher);
            $start = null;
        }
        if ($k !== null && $start === null) {
            $start = $k;
        }
        $vorher = $k;
    }
    $letzter = array_pop($teile);
    return ($teile ? implode(', ', $teile) . ' und ' : '') . $letzter . ' Klasse';
}

// ---------- Vorschläge (daten/import/*.json, nur Lesen) ----------

function vorschlag_datei(string $name): array
{
    static $cache = [];
    if (!isset($cache[$name])) {
        $pfad = IMPORT_ORDNER . '/' . $name . '.json';
        $d = is_file($pfad) ? json_decode((string) file_get_contents($pfad), true) : null;
        $cache[$name] = is_array($d) ? $d : [];
    }
    return $cache[$name];
}

/** Herkunft → Klassenstufen */
function klassen_vorschlag(): array
{
    static $k = null;
    return $k ??= array_map('klassen_normalisieren', (array) (vorschlag_datei('klassen')['klassen'] ?? []));
}

/** Herkunft des Pakets → Herkünfte der enthaltenen Materialien */
function pakete_vorschlag(): array
{
    return array_map(fn($l) => array_values(array_map('strval', (array) $l)), (array) (vorschlag_datei('pakete')['pakete'] ?? []));
}

/** Herkünfte der Spiele */
function spiele_vorschlag(): array
{
    return array_values(array_map('strval', (array) (vorschlag_datei('spiele')['spiele'] ?? [])));
}

// ---------- Materialpakete ----------

function paket_normalisieren($roh): array
{
    return array_slice(array_values(array_unique(array_filter(array_map('strval', (array) $roh),
        fn($x) => (bool) preg_match('~^(q:[a-z0-9-]{1,80}|[a-z0-9-]{1,40})$~', $x)))), 0, 200);
}

/** «q:Herkunft» durch die ID ersetzen (fehlende weglassen), sich selbst nie enthalten. */
function pakete_aufloesen(array $materialien): array
{
    $nachQuelle = [];
    foreach ($materialien as $m) {
        if ($m['quelle'] !== '') {
            $nachQuelle[$m['quelle']] = $m['id'];
        }
    }
    foreach ($materialien as &$m) {
        if ($m['paket']) {
            $ids = [];
            foreach ($m['paket'] as $x) {
                $id = str_starts_with($x, 'q:') ? ($nachQuelle[substr($x, 2)] ?? null) : $x;
                if ($id !== null && $id !== $m['id']) {
                    $ids[] = $id;
                }
            }
            $m['paket'] = array_values(array_unique($ids));
        }
    }
    unset($m);
    return $materialien;
}

/** Ein Materialpaket: mit Inhalt verknüpft oder als Materialart «…paket». */
function material_ist_paket(array $m): bool
{
    return (bool) $m['paket'] || mb_stripos($m['typ'], 'paket') !== false;
}

/** Enthaltene Materialien (in der gespeicherten Reihenfolge). $nurOeffentlich: nur veröffentlichte. */
function paket_teile(array $m, ?array $alle = null, bool $nurOeffentlich = false): array
{
    if (!$m['paket']) {
        return [];
    }
    $alle ??= inhalt_laden()['materialien'];
    $nachId = array_column($alle, null, 'id');
    $teile = [];
    foreach ($m['paket'] as $id) {
        if (isset($nachId[$id]) && (!$nurOeffentlich || $nachId[$id]['status'] === 'veroeffentlicht')) {
            $teile[] = $nachId[$id];
        }
    }
    return $teile;
}

/**
 * Preisvorteil eines Pakets gegenüber den veröffentlichten Einzelmaterialien.
 * ['einzeln' => Rappen, 'spart' => Rappen, 'prozent' => int] oder null (kein Vorteil / nicht verknüpft).
 */
function paket_vorteil(array $m, ?array $alle = null): ?array
{
    $teile = paket_teile($m, $alle, true);
    $einzeln = array_sum(array_column($teile, 'preis'));
    if (count($teile) < 2 || $einzeln <= $m['preis']) {
        return null;
    }
    $spart = $einzeln - $m['preis'];
    return ['einzeln' => $einzeln, 'spart' => $spart, 'prozent' => (int) round($spart * 100 / $einzeln), 'anzahl' => count($teile)];
}

/** Veröffentlichte Pakete, die dieses Material enthalten. */
function pakete_mit(array $m, ?array $alle = null): array
{
    $alle ??= inhalt_laden()['materialien'];
    return array_values(array_filter($alle, fn($p) => $p['status'] === 'veroeffentlicht' && in_array($m['id'], $p['paket'], true)));
}

/**
 * Dateien, die man beim Herunterladen bzw. nach dem Kauf erhält: [[Pfad, Name], …].
 * Eigene Dateien; hat ein Paket keine, die Dateien der enthaltenen Materialien (je in einem Ordner).
 */
function material_lieferdateien(array $m, ?array $alle = null, int $tiefe = 0): array
{
    $eigene = material_dateien_vorhanden($m);
    if ($eigene || !$m['paket'] || $tiefe > 2) {
        return $eigene;
    }
    $liste = [];
    $gesehen = [];
    foreach (paket_teile($m, $alle) as $t) {
        $ordner = trim(preg_replace('~[\\\\/:*?"<>|]+~', ' ', $t['titel']) ?? '') ?: 'Material';
        foreach (material_lieferdateien($t, $alle, $tiefe + 1) as [$pfad, $name]) {
            if (!isset($gesehen[$pfad])) {
                $gesehen[$pfad] = true;
                $liste[] = [$pfad, mb_substr($ordner, 0, 80) . '/' . $name];
            }
        }
    }
    return $liste;
}

/** Gibt es etwas zum Herunterladen (eigene Dateien oder Dateien im Paket)? */
function material_hat_dateien(array $m): bool
{
    if ($m['dateien']) {
        return true;
    }
    foreach (paket_teile($m) as $t) {
        if ($t['dateien'] || ($t['paket'] && material_hat_dateien(array_merge($t, ['paket' => []])))) {
            return true;
        }
    }
    return false;
}

// ---------- Sammlungen (z. B. «Spiele»): Reiter über alle Fächer ----------

function fach_ist_sammlung(array $f): bool
{
    return !empty($f['sammlung']);
}

// ---------- Reihenfolge in der Bibliothek ----------

/** Sortierschlüssel eines Titels: klein, ohne Akzente und Satzzeichen; «10'000» und «1 Million» als Zahlen. */
function ordnung_titel(string $titel): string
{
    $t = mb_strtolower(str_replace("\u{00a0}", ' ', $titel), 'UTF-8');
    $t = strtr($t, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u', 'ç' => 'c', 'ß' => 'ss']);
    $t = (string) preg_replace("/(\\d)['’](?=\\d{3})/u", '$1', $t);
    $t = (string) preg_replace_callback('/(\d+)\s*(?:millionen|million|mio\.?)/u', fn($x) => (string) ((int) $x[1] * 1000000), $t);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t)); // «Materialpaket: …» wie «Materialpaket …»
}

/** Genaueste Unterkategorie eines Materials in einem Fach (für die Reihenfolge), oder null. */
function material_ordnungs_thema(array $m, string $fach, array $pos, array $eltern): ?string
{
    $s = [];
    foreach ($m['themen'] as $t) {
        [$f, $k] = explode('/', $t, 2) + [1 => ''];
        if ($f === $fach && isset($pos[$k])) {
            $s[$k] = true;
        }
    }
    $s = array_keys($s);
    // übergeordnete weglassen, wenn eine genauere dabei ist
    $s = array_values(array_filter($s, fn($k) => !array_filter($s, fn($o) => $eltern[$o] === $k)));
    if (!$s) {
        return null;
    }
    usort($s, fn($a, $b) => $pos[$a] <=> $pos[$b]);
    $obere = array_values(array_unique(array_map(fn($k) => $eltern[$k], $s)));
    // passt zu mehreren genaueren derselben übergeordneten (z. B. Schall und Licht): zur übergeordneten
    return count($s) > 1 && count($obere) === 1 && $obere[0] !== '' ? $obere[0] : $s[0];
}

/**
 * Thematische Reihenfolge der Bibliothek. In jedem Fach: nach Unterkategorien (Reihenfolge des Fachs).
 * Darin zuerst die Materialpakete (die kleineren innerhalb der grösseren), jedes direkt gefolgt von seinen
 * Materialien in der Reihenfolge des Pakets; danach Einzelnes nach Titel. Tiefere Klassenstufen zuerst.
 * Rückgabe: [Materialien für «Alle Fächer» (nach Fach geordnet), [id => [fach => Platz im Fach]]]
 */
function materialien_ordnen(array $materialien, array $faecher): array
{
    $nachId = array_column($materialien, null, 'id');
    $titel = $kmin = $teile = [];
    foreach ($materialien as $m) {
        $titel[$m['id']] = ordnung_titel($m['titel']);
        $kmin[$m['id']] = $m['klassen'] ? min($m['klassen']) : 99;
        $teile[$m['id']] = array_values(array_filter((array) $m['paket'], fn($id) => isset($nachId[$id]) && $id !== $m['id']));
    }
    $flach = function (string $id, int $tiefe = 0) use (&$flach, $teile): array {
        $alle = [];
        foreach ($teile[$id] ?? [] as $t) {
            $alle[$t] = true;
            if ($tiefe < 3) {
                $alle += $flach($t, $tiefe + 1);
            }
        }
        return $alle;
    };
    $inhalt = []; // Paket → alle enthaltenen Materialien (auch über enthaltene Pakete)
    foreach ($materialien as $m) {
        if (material_ist_paket($m)) {
            $inhalt[$m['id']] = $flach($m['id']);
        }
    }
    $vergleich = fn(array $a, array $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]] ?: strnatcmp($a[3], $b[3]);

    // Reihenfolge der Materialien eines Pakets: wie im Paket gespeichert – ausser sie verteilen sich in einem
    // Fach genau auf die genaueren Unterkategorien einer übergeordneten (z. B. NMG › Epochen: Steinzeit,
    // Römer, Wikinger, Mittelalter); dann in deren Reihenfolge, und zwar in allen Fächern gleich
    $reihe = array_intersect_key($teile, $inhalt);
    $sortiert = [];
    foreach ($faecher as $fk => $f) {
        if (fach_ist_sammlung($f)) {
            continue;
        }
        $themen = fach_themen($f);
        $pos = array_flip(array_column($themen, 'schluessel'));
        $eltern = array_column($themen, 'eltern', 'schluessel');
        foreach ($reihe as $p => $ts) {
            if (isset($sortiert[$p]) || count($ts) < 2) {
                continue;
            }
            $spez = [];
            foreach ($ts as $t) {
                $spez[$t] = material_ordnungs_thema($nachId[$t], (string) $fk, $pos, $eltern);
            }
            $obere = array_unique(array_map(fn($s) => $s === null ? '' : $eltern[$s], $spez));
            if (count($obere) === 1 && reset($obere) !== '') {
                usort($ts, fn($a, $b) => $pos[$spez[$a]] <=> $pos[$spez[$b]]);
                $reihe[$p] = $ts;
                $sortiert[$p] = true;
            }
        }
    }

    $rang = [];
    $proFach = [];
    foreach ($faecher as $fk => $f) {
        if (fach_ist_sammlung($f)) {
            continue;
        }
        $fk = (string) $fk;
        $themen = fach_themen($f);
        $pos = array_flip(array_column($themen, 'schluessel'));
        $eltern = array_column($themen, 'eltern', 'schluessel');
        $gruppen = [];
        foreach ($materialien as $m) {
            if (in_array($fk, $m['faecher'], true)) {
                $s = material_ordnungs_thema($m, $fk, $pos, $eltern);
                $gruppen[$s === null ? PHP_INT_MAX : $pos[$eltern[$s] !== '' ? $eltern[$s] : $s]][$m['id']] = $s;
            }
        }
        ksort($gruppen);
        $liste = [];
        foreach ($gruppen as $g => $spez) {
            $oben = $g === PHP_INT_MAX ? null : $themen[$g]['schluessel'];
            $hatKinder = $oben !== null && in_array($oben, $eltern, true);
            $spos = fn(string $id) => $spez[$id] === null ? PHP_INT_MAX : $pos[$spez[$id]];
            $pakete = array_values(array_filter(array_keys($spez), fn($id) => isset($inhalt[$id])));
            // Paket $q steckt ganz in Paket $p (IDs nur aus Ziffern sind als Array-Schlüssel Zahlen)
            $unter = fn(string $q, string $p) => $q !== $p && $inhalt[$q] && count($inhalt[$q]) < count($inhalt[$p])
                && !array_diff_key($inhalt[$q], $inhalt[$p] + [$p => true]);
            $gesetzt = $platz = [];
            $setze = function (string $id, int $tiefe = 0) use (&$setze, &$gesetzt, &$platz, $spez, $reihe, $inhalt, $pakete, $unter): void {
                if (isset($gesetzt[$id])) {
                    return;
                }
                $gesetzt[$id] = true;
                $platz[] = $id;
                if (!isset($inhalt[$id]) || $tiefe > 4) {
                    return;
                }
                foreach ($reihe[$id] as $t) {
                    if (!array_key_exists($t, $spez)) {
                        continue; // nicht in diesem Fach
                    }
                    if (isset($gesetzt[$t])) {
                        continue;
                    }
                    // ein kleineres Paket mit diesem Material, das ganz in diesem steckt: zuerst jenes, mit seinen Materialien
                    $qs = array_values(array_filter($pakete, fn($q) => !isset($gesetzt[$q]) && isset($inhalt[$q][$t]) && $unter($q, $id)));
                    if ($qs) {
                        usort($qs, fn($a, $b) => count($inhalt[$b]) <=> count($inhalt[$a]));
                        $setze($qs[0], $tiefe + 1);
                    }
                    $setze($t, $tiefe + 1);
                }
            };
            $einheiten = [];
            $wurzeln = array_values(array_filter($pakete, fn($p) => !array_filter($pakete, fn($q) => $unter($p, $q))));
            usort($wurzeln, fn($a, $b) => $vergleich([$spos($a), 0, $kmin[$a], $titel[$a]], [$spos($b), 0, $kmin[$b], $titel[$b]]));
            foreach ($wurzeln as $w) {
                $vorher = count($platz);
                $setze($w);
                $einheiten[] = [[$spos($w), 0, $kmin[$w], $titel[$w]], array_slice($platz, $vorher)];
            }
            foreach (array_keys($spez) as $id) {
                if (!isset($gesetzt[$id])) {
                    // nur der übergeordneten zugeordnet (z. B. «Schreiben»): nach den genaueren
                    $sp = $hatKinder && $spez[$id] === $oben ? PHP_INT_MAX - 1 : $spos($id);
                    $vorher = count($platz);
                    $setze($id);
                    $einheiten[] = [[$sp, 1, 0, $titel[$id]], array_slice($platz, $vorher)];
                }
            }
            usort($einheiten, fn($a, $b) => $vergleich($a[0], $b[0]));
            foreach ($einheiten as [, $ids]) {
                array_push($liste, ...$ids);
            }
        }
        foreach ($liste as $n => $id) {
            $rang[$id][$fk] = $n;
        }
        $proFach[$fk] = $liste;
    }

    // «Alle Fächer»: jedes Material beim ersten seiner Fächer (Reihenfolge der Reiter)
    $alle = $drin = [];
    foreach ($proFach as $fk => $liste) {
        foreach ($liste as $id) {
            if (!isset($drin[$id]) && array_key_first($rang[$id]) === $fk) {
                $drin[$id] = true;
                $alle[] = $nachId[$id];
            }
        }
    }
    $rest = array_values(array_filter($materialien, fn($m) => !isset($drin[$m['id']])));
    usort($rest, fn($a, $b) => (int) material_ist_paket($b) <=> (int) material_ist_paket($a) ?: strnatcmp($titel[$a['id']], $titel[$b['id']]));
    return [array_merge($alle, $rest), $rang];
}

/** Platz pro Fach für data-rang auf der Kachel: «deutsch:3 kunst:12». */
function material_rang_text(array $rang): string
{
    return implode(' ', array_map(fn($f, $n) => $f . ':' . $n, array_keys($rang), $rang));
}

// ---------- Freebies: Reiter mit allen Gratis-Materialien (ergibt sich aus dem Preis) ----------

const FREEBIES = 'freebies';

/** Gratis zum Herunterladen: Preis 0 und etwas zum Öffnen (Datei, Link oder Teile eines Pakets). */
function material_ist_gratis(array $m): bool
{
    return $m['preis'] <= 0 && (material_hat_dateien($m) || $m['link'] !== '');
}

/**
 * Für die Bibliothek: Reiter «Freebies» zuoberst bei den Sammlungen, jedes Gratis-Material zusätzlich darin.
 * Nichts davon wird gespeichert – wer einen Preis auf 0 setzt, landet automatisch hier.
 */
function freebies_dazu(array $faecher, array $materialien): array
{
    $da = false;
    foreach ($materialien as &$m) {
        if (material_ist_gratis($m) && !in_array(FREEBIES, $m['faecher'], true)) {
            $m['faecher'][] = FREEBIES;
            $da = true;
        }
    }
    unset($m);
    if ($da && !isset($faecher[FREEBIES])) {
        $faecher = [FREEBIES => ['name' => 'Freebies', 'icon' => 'gift', 'farbe' => '#3aa856', 'sammlung' => true, 'themen' => []]] + $faecher;
    }
    return [$faecher, $materialien];
}

/** Schlüssel des Reiters «Spiele» (falls angelegt). */
function spiele_fach(array $faecher): ?string
{
    if (isset($faecher['spiele'])) {
        return 'spiele';
    }
    foreach ($faecher as $k => $f) {
        if (fach_ist_sammlung($f) && mb_strtolower(trim((string) ($f['name'] ?? '')), 'UTF-8') === 'spiele') {
            return (string) $k;
        }
    }
    return null;
}

/** Vorschlag «Spiele» offen? Liefert die passenden Materialien (noch kein Reiter angelegt). */
function spiele_offen(array $faecher, array $materialien): array
{
    if (spiele_fach($faecher) !== null) {
        return [];
    }
    $liste = array_flip(spiele_vorschlag());
    return array_values(array_filter($materialien, fn($m) => isset($liste[$m['quelle']])));
}

/** Reiter «Spiele» anlegen und die vorgeschlagenen Spiele zuordnen. Rückgabe: Anzahl zugeordnet. */
function spiele_anlegen(array &$faecher, array &$materialien): int
{
    $k = 'spiele';
    $faecher = [$k => ['name' => 'Spiele', 'icon' => 'dices', 'farbe' => '#d9488b', 'sammlung' => true]] + $faecher;
    $liste = array_flip(spiele_vorschlag());
    $n = 0;
    foreach ($materialien as &$m) {
        if (isset($liste[$m['quelle']]) && !in_array($k, $m['faecher'], true)) {
            $m['faecher'][] = $k;
            $n++;
        }
    }
    unset($m);
    return $n;
}

/** Neu übernommenes Material: in den Reiter «Spiele», falls vorgeschlagen und der Reiter angelegt ist. */
function vorschlag_faecher_ergaenzen(array $faecher, array $fachKeys, string $quelle): array
{
    $k = spiele_fach($faecher);
    if ($k !== null && $quelle !== '' && in_array($quelle, spiele_vorschlag(), true) && !in_array($k, $fachKeys, true)) {
        $fachKeys[] = $k;
    }
    return $fachKeys;
}

// ---------- Zurück dorthin, wo man war ----------

/**
 * Sichere Rücksprungadresse aus einer URL (z. B. dem Referer): nur eigene Seiten, nur Pfad und Abfrage.
 * Rückgabe z. B. «unterrichtsmaterialien.php?fach=mathematik» oder ''.
 */
function eigene_seite_url(string $url): string
{
    if ($url === '') {
        return '';
    }
    $teile = parse_url($url);
    if (!is_array($teile)) {
        return '';
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (isset($teile['host']) && strtolower($teile['host'] . (isset($teile['port']) ? ':' . $teile['port'] : '')) !== $host) {
        return '';
    }
    $seite = basename((string) ($teile['path'] ?? ''));
    if (!preg_match('~^(verwaltung(-[a-z]+)?|unterrichtsmaterialien|material)\.php$~', $seite) || $seite === 'verwaltung-material.php') {
        return '';
    }
    $abfrage = (string) ($teile['query'] ?? '');
    if ($seite === 'unterrichtsmaterialien.php') {
        $abfrage = bibliothek_filter($abfrage);
    } elseif (strlen($abfrage) > 300 || preg_match('~[^A-Za-z0-9_.%=&+,-]~', $abfrage)) {
        $abfrage = '';
    }
    return $seite . ($abfrage !== '' ? '?' . $abfrage : '');
}

/** Nur die Filter der Bibliothek (Fach, Unterkategorie, Klassenstufen, Suche) aus einer Abfrage. */
function bibliothek_filter(string $abfrage): string
{
    parse_str($abfrage, $p);
    $raus = [];
    foreach (['fach' => '~^[a-z0-9-]{1,80}$~', 'thema' => '~^[a-z0-9-]{1,60}$~', 'klasse' => '~^[0-9](,[0-9]){0,9}$~'] as $k => $muster) {
        if (isset($p[$k]) && is_string($p[$k]) && preg_match($muster, $p[$k])) {
            $raus[$k] = $p[$k];
        }
    }
    if (isset($p['suche']) && is_string($p['suche']) && trim($p['suche']) !== '') {
        $raus['suche'] = mb_substr(trim($p['suche']), 0, 80);
    }
    return http_build_query($raus, '', '&', PHP_QUERY_RFC3986);
}

/** Rücksprung aus dem Referer dieser Anfrage. */
function herkunft_url(): string
{
    return eigene_seite_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
}

/**
 * Wohin nach dem Speichern oder Abbrechen eines Materials? Dorthin, wo man vorher war:
 * Bibliothek mit derselben Auswahl (und das Material wieder offen), Seite des Materials
 * oder die Verwaltungsseite (in der Übersicht gleich beim Material).
 * $m ist null bei einem neuen, nicht gespeicherten Material.
 */
function nach_bearbeiten_url(?array $m, string $zurueck, string $weiter): string
{
    $id = (string) ($m['id'] ?? '');
    $seite = (string) strtok($weiter, '?');
    $abfrage = (string) parse_url($weiter, PHP_URL_QUERY);
    if ($zurueck === 'material' && $id !== '') {
        return 'material.php?id=' . rawurlencode($id);
    }
    if ($seite === 'material.php') {
        return $weiter;
    }
    if ($zurueck === 'bibliothek' || $seite === 'unterrichtsmaterialien.php') {
        $filter = $seite === 'unterrichtsmaterialien.php' ? $abfrage : '';
        return $m !== null ? material_zurueck_url($m, 'bibliothek', $filter) : 'unterrichtsmaterialien.php' . ($filter !== '' ? '?' . $filter : '');
    }
    if ($seite !== '' && $seite !== 'verwaltung.php') {
        return $weiter;
    }
    return 'verwaltung.php' . ($id !== '' ? '#m-' . rawurlencode($id) : '');
}

/** Preisvorschlag für ein Paket: rund ein Viertel günstiger als einzeln, auf –.99 endend (in Rappen, 0 = gratis). */
function paket_preis_vorschlag(int $summe): int
{
    if ($summe <= 0) {
        return 0;
    }
    return max(PREIS_MIN, (int) floor($summe * 0.75 / 50) * 50 - 1);
}

/**
 * Vorbelegung für ein neues Materialpaket aus den gewählten Teilen:
 * Fächer und Klassenstufen aller Teile, Materialart, Umfang, Preisvorschlag.
 */
function paket_vorbelegen(array $m, array $ids, array $alle): array
{
    $teile = array_values(array_filter($alle, fn($x) => in_array($x['id'], $ids, true)));
    $faecher = $klassen = [];
    $summe = 0;
    foreach ($teile as $t) {
        $faecher = array_merge($faecher, $t['faecher']);
        $klassen = array_merge($klassen, $t['klassen']);
        $summe += (int) $t['preis'];
    }
    return [
        'paket'   => array_column($teile, 'id'),
        'faecher' => $m['faecher'] ?: array_values(array_unique($faecher)),
        'klassen' => $m['klassen'] ?: klassen_normalisieren($klassen),
        'typ'     => $m['typ'] !== '' ? $m['typ'] : 'Materialpaket',
        'umfang'  => $m['umfang'] !== '' ? $m['umfang'] : ($teile ? count($teile) . ' Materialien' : ''),
        'preis'   => $m['preis'] > 0 ? $m['preis'] : paket_preis_vorschlag($summe),
    ];
}

/**
 * Einmalige Preisänderungen aus daten/import/preise.json (Herkunft → [alter Preis, neuer Preis]).
 * Ein Preis wird nur geändert, wenn noch der alte gesetzt ist (eigene Änderungen bleiben).
 * Wird ein Gratis-Material kostenpflichtig, wandern seine Dateien in den geschützten Ordner
 * (geht das nicht, bleibt es gratis und wird beim nächsten Aufruf wieder versucht).
 * Erledigte Herkünfte stehen in daten/preise-erledigt.json, damit nichts zweimal geändert wird.
 * Rückgabe: die geänderten (und gespeicherten) Materialien oder null.
 */
function preise_anpassen(array $faecher, array $materialien): ?array
{
    $liste = (array) (vorschlag_datei('preise')['preise'] ?? []);
    $datei = dirname(INHALT_DATEI) . '/preise-erledigt.json';
    $erledigt = fn() => is_file($datei) ? array_map('strval', (array) json_decode((string) file_get_contents($datei), true)) : [];
    $vorhanden = array_flip(array_filter(array_column($materialien, 'quelle'), 'strlen'));
    // offen: noch nicht erledigt und schon als Material da (später übernommene haben den neuen Preis schon)
    $offen = array_intersect_key(array_diff_key($liste, array_flip($erledigt())), $vorhanden);
    if (!$offen) {
        return null;
    }
    $lock = @fopen($datei . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { // macht gerade eine andere Anfrage
        if ($lock) {
            fclose($lock);
        }
        return null;
    }
    try {
        $fertig = $erledigt();
        $offen = array_diff_key($offen, array_flip($fertig));
        $n = 0;
        $spaeter = [];   // Herkünfte, deren Dateien sich nicht schützen liessen
        $zurueck = [];   // verschobene Dateien [neu, alt], falls das Speichern scheitert
        foreach ($materialien as &$m) {
            $p = $offen[$m['quelle']] ?? null;
            if (!(is_array($p) && count($p) === 2 && (int) $m['preis'] === (int) $p[0] && (int) $p[1] >= PREIS_MIN)) {
                continue;
            }
            $neu = $m;
            $neu['preis'] = (int) $p[1];
            $teile = material_teile_verschieben($m['dateien'], material_geschuetzt($m), material_geschuetzt($neu));
            if ($teile === null) {
                $spaeter[] = $m['quelle'];
                continue;
            }
            foreach ($teile as $k => $t) {
                if (($t['datei'] ?? '') !== '' && isset($m['dateien'][$k])) {
                    $zurueck[] = [teil_ort($t, material_geschuetzt($neu)), teil_ort($m['dateien'][$k], material_geschuetzt($m))];
                }
            }
            $neu['dateien'] = $teile;
            $neu['geaendert'] = date('c');
            $m = $neu;
            $n++;
        }
        unset($m);
        // zuerst als erledigt vermerken (inhalt_speichern lädt neu und kommt hier wieder vorbei)
        $vermerk = fn(array $liste) => @file_put_contents($datei, json_encode(array_values(array_unique($liste)))) !== false;
        $rueckgaengig = function () use ($zurueck) {
            foreach ($zurueck as [$neu, $alt]) {
                if ($neu !== $alt && is_file($neu) && !is_file($alt)) {
                    @rename($neu, $alt);
                }
            }
        };
        if (!$vermerk(array_merge($fertig, array_diff(array_keys($offen), $spaeter)))) {
            $rueckgaengig();
            return null; // ohne Vermerk lieber nichts ändern
        }
        if (!$n) {
            return null;
        }
        if (!inhalt_speichern($faecher, $materialien)) {
            $rueckgaengig(); // Dateien wieder dorthin, wo die gespeicherten Angaben sie erwarten
            $vermerk($fertig);
            return null;
        }
        return $materialien;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Einmalige Umbauten laut daten/import/umbau.json («umbauten»: Liste mit je einem Namen). Ein Schritt kann
 * - Materialien der Fächer in «von» nach «nach» verschieben und die leeren Fächer löschen,
 *   Unterkategorien (auch zweite Ebene) anlegen und nach Herkunft («quelle») zuordnen,
 * - Materialpaketen Teile hinzufügen («paket_dazu»: Paket-Herkunft → [Teil-Herkunft, …]),
 * - Fächer umbenennen («umbenennen»: alter Name → neuer Name; Schlüssel und Zuordnungen bleiben),
 * - leere Fächer löschen («loeschen»: [Name, …]; ein Fach mit Materialien, auch Entwürfen, bleibt).
 * Ein Schritt läuft erst, wenn seine Materialien übernommen sind, und nur einmal (Vermerk daten/umbau-erledigt.json).
 * Rückgabe: [Fächer, Materialien] oder null (nichts zu tun).
 */
function umbau_anwenden(array $faecher, array $materialien): ?array
{
    $datei = dirname(INHALT_DATEI) . '/umbau-erledigt.json';
    $erledigt = fn() => is_file($datei) ? array_map('strval', (array) json_decode((string) file_get_contents($datei), true)) : [];
    $offen = fn() => array_values(array_filter((array) (vorschlag_datei('umbau')['umbauten'] ?? []),
        fn($u) => is_array($u) && ($u['name'] ?? '') !== '' && !in_array((string) $u['name'], $erledigt(), true)));
    if (!$offen()) {
        return null;
    }
    $lock = @fopen($datei . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { // macht gerade eine andere Anfrage
        if ($lock) {
            fclose($lock);
        }
        return null;
    }
    try {
        $fertig = [];
        $geaendert = false;
        foreach ($offen() as $u) {
            $r = umbau_schritt($u, $faecher, $materialien);
            if ($r !== null) {
                $fertig[] = (string) $u['name'];
                $geaendert = $geaendert || $r;
            }
        }
        if (!$fertig) {
            return null;
        }
        // zuerst als erledigt vermerken (inhalt_speichern lädt neu und kommt hier wieder vorbei)
        if (@file_put_contents($datei, json_encode(array_values(array_unique(array_merge($erledigt(), $fertig))))) === false) {
            return null; // ohne Vermerk lieber nichts ändern
        }
        return $geaendert && inhalt_speichern($faecher, $materialien) ? [$faecher, $materialien] : null;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Vergleichswert eines Felds: Text ohne Tags, Entities und Leerraum (unabhängig von der HTML-Bereinigung), Zahlen als Zahl. */
function umbau_fingerabdruck($wert): string
{
    if (is_int($wert) || is_float($wert)) {
        return (string) (int) $wert;
    }
    $text = html_entity_decode(strip_tags((string) $wert), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return md5((string) preg_replace('~[\s\x{00A0}]+~u', '', $text));
}

/** Ein Umbau-Schritt. Rückgabe: null = noch nicht möglich (später wieder), true = geändert, false = nichts zu ändern. */
function umbau_schritt(array $u, array &$faecher, array &$materialien): ?bool
{
    $nachQuelle = [];
    foreach ($materialien as $i => $m) {
        if ($m['quelle'] !== '') {
            $nachQuelle[$m['quelle']] = $i;
        }
    }
    $vorher = [$faecher, $materialien];

    // Voraussetzung: diese Materialien müssen schon übernommen sein
    foreach ((array) ($u['wenn_da'] ?? []) as $q) {
        if (!isset($nachQuelle[(string) $q])) {
            return null;
        }
    }

    // Materialien aus dem Import-Paket als Entwurf anlegen (wie «Materialien übernehmen»), falls noch nicht da
    foreach ((array) ($u['anlegen'] ?? []) as $q) {
        $q = (string) $q;
        $p = import_eintrag($q);
        if (isset($nachQuelle[$q]) || $p === null) {
            continue;
        }
        $keys = [];
        foreach ((array) ($p['faecher'] ?? []) as $name) {
            $k = fach_nach_name($faecher, (string) $name);
            if ($k === null) {
                [$faecher, $materialien] = $vorher;
                return null; // Fach (noch) nicht vorhanden
            }
            $keys[] = $k;
        }
        $materialien[] = import_material_neu($p, $faecher, $keys, true, 'entwurf');
        $nachQuelle[$q] = array_key_last($materialien);
    }
    $materialien = pakete_aufloesen($materialien); // neue Materialpakete: «q:Herkunft» → IDs der (eben angelegten) Teile

    // Fächer umbenennen (wie «Ändern» in der Verwaltung); schon umbenannt oder nicht vorhanden: nichts zu tun
    foreach ((array) ($u['umbenennen'] ?? []) as $alt => $neu) {
        $k = fach_nach_name($faecher, (string) $alt);
        $neu = trim(mb_substr((string) $neu, 0, 60));
        if ($k !== null && $neu !== '' && fach_nach_name($faecher, $neu) === null) {
            $faecher[$k]['name'] = $neu;
        }
    }

    // leere Fächer löschen (wie in der Verwaltung: nur ohne Materialien)
    foreach ((array) ($u['loeschen'] ?? []) as $name) {
        $k = fach_nach_name($faecher, (string) $name);
        if ($k !== null && !array_filter($materialien, fn($m) => in_array($k, $m['faecher'], true))) {
            unset($faecher[$k]);
        }
    }

    // Materialpaketen Teile hinzufügen
    foreach ((array) ($u['paket_dazu'] ?? []) as $paketQuelle => $teile) {
        $i = $nachQuelle[(string) $paketQuelle] ?? null;
        $ids = array_values(array_filter(array_map(fn($q) => isset($nachQuelle[(string) $q]) ? $materialien[$nachQuelle[(string) $q]]['id'] : null, (array) $teile)));
        if ($i === null || count($ids) !== count((array) $teile)) {
            [$faecher, $materialien] = $vorher;
            return null; // Paket oder Teil noch nicht übernommen
        }
        $m = $materialien[$i];
        $m['paket'] = array_values(array_unique(array_merge($m['paket'], $ids)));
        if (preg_match('~^\d+ Materialien$~', $m['umfang'])) {
            $m['umfang'] = count($m['paket']) . ' Materialien';
        }
        $materialien[$i] = $m;
    }

    // Felder aus dem Import-Paket übernehmen, aber nur, wo noch der alte Stand gilt (von Hand Geändertes bleibt).
    // Angabe je Feld: Fingerabdruck des alten Werts (umbau_fingerabdruck), beim Titelbild md5 der alten Bilddatei.
    foreach ((array) ($u['aus_import'] ?? []) as $q => $felder) {
        $i = $nachQuelle[(string) $q] ?? null;
        $p = import_eintrag((string) $q);
        if ($i === null || $p === null) {
            continue; // nicht (mehr) da: nichts zu tun
        }
        $m = $materialien[$i];
        foreach ((array) $felder as $feld => $alt) {
            if ($feld === 'bild') {
                $pfad = $m['bild'] !== '' ? __DIR__ . '/../' . $m['bild'] : '';
                if ($pfad !== '' && is_file($pfad) && md5_file($pfad) === (string) $alt) {
                    $neu = import_bild_kopieren((string) ($p['bild'] ?? ''), $m['id']);
                    $m['bild'] = $neu !== '' ? $neu : $m['bild'];
                }
            } elseif (in_array($feld, ['titel', 'kurz', 'beschreibung', 'typ', 'umfang', 'preis'], true)
                && umbau_fingerabdruck($m[$feld]) === (string) $alt) {
                $m[$feld] = import_feld($p, $feld);
            }
        }
        $materialien[$i] = $m;
    }

    // Fächer zusammenführen, Unterkategorien
    if (($u['nach'] ?? '') !== '') {
        $themen = array_values(array_filter((array) ($u['themen'] ?? []), fn($t) => is_array($t) && preg_match('~^[a-z0-9-]{1,60}$~', (string) ($t['schluessel'] ?? ''))));
        $quellen = array_flip(array_merge(array_map('strval', (array) ($u['nur_nach'] ?? [])), ...array_map(fn($t) => array_map('strval', (array) ($t['quellen'] ?? [])), $themen ?: [[]])));
        $nach = fach_nach_name($faecher, (string) $u['nach']);
        if ($nach === null || ($quellen && !array_intersect_key($quellen, $nachQuelle))) {
            [$faecher, $materialien] = $vorher;
            return null; // Ziel-Fach fehlt oder Materialien noch nicht übernommen
        }
        $vonListe = array_values(array_filter(array_map(fn($n) => fach_nach_name($faecher, (string) $n), (array) ($u['von'] ?? [])),
            fn($k) => $k !== null && $k !== $nach));
        $nurNach = array_flip(array_map('strval', (array) ($u['nur_nach'] ?? [])));
        $auchNach = array_flip(array_map('strval', (array) ($u['auch_nach'] ?? [])));
        $ausVon = []; // IDs der Materialien, die aus einem «von»-Fach kommen (für Unterkategorien mit «von_fach»)
        foreach ($materialien as &$m) {
            $f = $m['faecher'];
            foreach ($vonListe as $von) {
                if (in_array($von, $f, true)) {
                    $ausVon[$m['id']] = true;
                    $f = array_map(fn($k) => $k === $von ? $nach : $k, $f);
                    $m['themen'] = array_values(array_filter($m['themen'], fn($t) => !str_starts_with($t, $von . '/')));
                }
            }
            if (isset($nurNach[$m['quelle']])) {
                $f = [$nach];
                $m['themen'] = array_values(array_filter($m['themen'], fn($t) => str_starts_with($t, $nach . '/')));
            }
            if (isset($auchNach[$m['quelle']]) && !in_array($nach, $f, true)) {
                $f[] = $nach; // zusätzlich in diesem Fach (die bisherigen bleiben)
            }
            $m['faecher'] = array_values(array_unique($f));
        }
        unset($m);
        // Unterkategorien anlegen (bestehende bleiben, gleiche Schlüssel werden nicht doppelt angelegt)
        $liste = fach_themen($faecher[$nach]);
        foreach ($themen as $t) {
            if (!in_array($t['schluessel'], array_column($liste, 'schluessel'), true)) {
                $liste[] = ['schluessel' => (string) $t['schluessel'], 'name' => trim(mb_substr((string) ($t['name'] ?? ''), 0, 40)), 'eltern' => (string) ($t['eltern'] ?? '')];
            }
        }
        $faecher[$nach]['themen'] = array_map('thema_speicherform', themen_ordnen($liste));
        foreach ($materialien as &$m) {
            if (!in_array($nach, $m['faecher'], true)) {
                continue;
            }
            foreach ($themen as $t) {
                if (in_array($m['quelle'], array_map('strval', (array) ($t['quellen'] ?? [])), true)
                    || (!empty($t['von_fach']) && isset($ausVon[$m['id']]))) {
                    $m['themen'][] = $nach . '/' . $t['schluessel'];
                    if (!empty($t['eltern_ersetzen']) && ($t['eltern'] ?? '') !== '') { // die übergeordnete gilt ohnehin mit
                        $m['themen'] = array_values(array_filter($m['themen'], fn($x) => $x !== $nach . '/' . $t['eltern']));
                    }
                }
            }
            $m['themen'] = array_values(array_unique($m['themen']));
        }
        unset($m);
        foreach ($vonListe as $von) { // leere Fächer löschen
            if (!array_filter($materialien, fn($m) => in_array($von, $m['faecher'], true))) {
                unset($faecher[$von]);
            }
        }
    }
    return [$faecher, $materialien] !== $vorher;
}
