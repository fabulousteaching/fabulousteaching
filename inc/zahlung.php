<?php
/**
 * Verkauf von Materialien über Payrexx (TWINT, Karten, PostFinance).
 *
 * - Einstellungen (Payrexx-Instanz, API-Schlüssel, Kontakt, Anbieter) liegen nur auf dem Server:
 *   daten/zahlung.php – sie werden in der Verwaltung unter «Zahlungen» eingetragen, nie im Repository.
 * - Bestellungen: daten/bestellungen/<Nummer>.json
 * - Preise immer in Rappen (450 = CHF 4.50).
 *
 * Ablauf: Warenkorb → Payrexx-Zahlungsseite → Payrexx meldet die Zahlung (zahlung-meldung.php)
 * bzw. die Bestellseite fragt nach → Bestellung «bezahlt» → E-Mail mit Download-Link.
 * Eine Zahlung gilt erst als bezahlt, wenn Payrexx selbst sie auf Nachfrage als «confirmed» meldet.
 */

const ZAHLUNG_DATEI  = __DIR__ . '/../daten/zahlung.php';
const GEHEIM_DATEI   = __DIR__ . '/../daten/geheim.php';
const BESTELL_ORDNER = __DIR__ . '/../daten/bestellungen';
const ZAHLUNG_LOG    = __DIR__ . '/../daten/zahlung.log';
const KASSE_ZAEHLER  = __DIR__ . '/../daten/kasse-zaehler.json';
const PAYREXX_API    = 'https://api.payrexx.com/v1.15/';
const DOWNLOAD_TAGE  = 60;   // so lange gelten die Download-Links nach dem Kauf
const DOWNLOAD_MAX   = 20;   // so oft darf jede gekaufte Datei heruntergeladen werden
const PREIS_MIN      = 100;  // CHF 1.00
const PREIS_MAX      = 50000; // CHF 500.00
const KORB_COOKIE    = 'ft_korb';
const ABSENDER       = 'noreply@fabulousteaching.ch'; // nur für mail(), falls kein Postfach eingetragen ist
const SMTP_SERVER    = 'mail.infomaniak.com';
const SEITEN_URL     = 'https://fabulousteaching.ch';
const SEITEN_HOSTS   = ['fabulousteaching.ch', 'www.fabulousteaching.ch'];

// ---------- Einstellungen ----------

/** Einstellungen für den Verkauf (leer, solange nichts eingetragen ist). */
function zahlung_einstellungen(bool $neu = false): array
{
    static $cache = null;
    if ($cache !== null && !$neu) {
        return $cache;
    }
    $e = is_file(ZAHLUNG_DATEI) ? include ZAHLUNG_DATEI : [];
    $e = is_array($e) ? $e : [];
    $modus = (string) ($e['modus'] ?? 'aus');
    return $cache = [
        'instanz'    => (string) ($e['instanz'] ?? ''),
        'schluessel' => (string) ($e['schluessel'] ?? ''),
        'modus'      => in_array($modus, ['aus', 'test', 'an'], true) ? $modus : 'aus',
        'name'       => (string) ($e['name'] ?? ''),
        'adresse'    => (string) ($e['adresse'] ?? ''),
        'kontakt'    => (string) ($e['kontakt'] ?? ''),
        'meldung_an' => (string) ($e['meldung_an'] ?? ''),
        // Postfach für den Versand der E-Mails (SMTP mit Anmeldung, wie von Infomaniak empfohlen)
        'smtp_benutzer' => (string) ($e['smtp_benutzer'] ?? ''),
        'smtp_passwort' => (string) ($e['smtp_passwort'] ?? ''),
        'smtp_server'   => (string) (($e['smtp_server'] ?? '') ?: SMTP_SERVER),
        'smtp_port'     => in_array((int) ($e['smtp_port'] ?? 0), [465, 587], true) ? (int) $e['smtp_port'] : 465,
    ];
}

/** Ist ein Postfach für den Versand eingetragen? */
function smtp_eingerichtet(): bool
{
    $e = zahlung_einstellungen();
    return $e['smtp_benutzer'] !== '' && $e['smtp_passwort'] !== '';
}

function zahlung_speichern(array $e): bool
{
    if (!ordner_sicherstellen(dirname(ZAHLUNG_DATEI))) {
        return false;
    }
    $daten = array_intersect_key($e, array_flip(['instanz', 'schluessel', 'modus', 'name', 'adresse', 'kontakt', 'meldung_an',
        'smtp_benutzer', 'smtp_passwort', 'smtp_server', 'smtp_port']));
    $php = "<?php\n// Einstellungen für den Verkauf – nur auf dem Server, nie ins Repository.\nreturn " . var_export($daten, true) . ";\n";
    $tmp = ZAHLUNG_DATEI . '.tmp';
    if (file_put_contents($tmp, $php, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    $ok = rename($tmp, ZAHLUNG_DATEI);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(ZAHLUNG_DATEI, true);
    }
    zahlung_einstellungen(true);
    return $ok;
}

/** Sind Instanz und API-Schlüssel eingetragen? */
function zahlung_eingerichtet(): bool
{
    $e = zahlung_einstellungen();
    return $e['instanz'] !== '' && $e['schluessel'] !== '';
}

/** Darf die aktuelle Person kaufen? «test» = nur die Administratorin sieht die Kaufen-Knöpfe. */
function verkauf_offen(): bool
{
    $e = zahlung_einstellungen();
    if (!zahlung_eingerichtet() || $e['modus'] === 'aus') {
        return false;
    }
    return $e['modus'] === 'an' || ist_admin();
}

/** Zufälliges Geheimnis der Website (für Formular-Prüfsummen), wird beim ersten Gebrauch angelegt. */
function seiten_geheimnis(): string
{
    static $geheim = null;
    if ($geheim !== null) {
        return $geheim;
    }
    $wert = is_file(GEHEIM_DATEI) ? include GEHEIM_DATEI : '';
    if (!is_string($wert) || strlen($wert) < 32) {
        $wert = bin2hex(random_bytes(32));
        if (ordner_sicherstellen(dirname(GEHEIM_DATEI))) {
            @file_put_contents(GEHEIM_DATEI, "<?php\nreturn '" . $wert . "';\n", LOCK_EX);
            @chmod(GEHEIM_DATEI, 0600);
        }
    }
    return $geheim = $wert;
}

/** Adresse der Website für Links in E-Mails und für Payrexx. */
function seiten_url(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (in_array($host, SEITEN_HOSTS, true)) {
        return 'https://' . $host;
    }
    if (preg_match('/^(localhost|127\.0\.0\.1)(:\d{1,5})?$/', $host)) {
        return 'http://' . $host; // nur beim Testen auf dem eigenen Rechner
    }
    return SEITEN_URL;
}

// ---------- Preise ----------

/** 450 → «CHF 4.50» */
function chf(int $rappen): string
{
    return 'CHF ' . number_format($rappen / 100, 2, '.', "'");
}

/** «4.50», «4,50», «4.–», «4» → 450; ungültig → null */
function preis_lesen(string $text): ?int
{
    $text = trim(str_replace(["'", ' ', 'CHF', 'chf', 'Fr.', '–', '-'], '', $text));
    $text = str_replace(',', '.', $text);
    if ($text === '' || !preg_match('/^\d{1,4}(\.\d{0,2})?$/', $text)) {
        return null;
    }
    return (int) round(((float) $text) * 100);
}

/** Kann dieses Material gekauft werden (veröffentlicht, Preis, Datei vorhanden)? */
function material_kaeuflich(array $m): bool
{
    return $m['status'] === 'veroeffentlicht' && $m['preis'] > 0 && material_hat_dateien($m) && $m['link'] === '';
}

// ---------- Payrexx ----------

/**
 * Eine Anfrage an die Payrexx-Schnittstelle (wie im offiziellen PHP-SDK: Schlüssel im Kopf «x-api-key»).
 * Rückgabe: ['ok' => true, 'daten' => [...]] oder ['ok' => false, 'fehler' => '…']
 */
function payrexx_anfrage(string $methode, string $modell, $id = 0, array $daten = []): array
{
    $e = zahlung_einstellungen();
    if (!zahlung_eingerichtet()) {
        return ['ok' => false, 'fehler' => 'Payrexx ist noch nicht eingerichtet.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'fehler' => 'Auf dem Server fehlt die PHP-Erweiterung cURL.'];
    }
    // Nur für Tests auf dem eigenen Rechner kann eine andere Adresse gesetzt werden (Umgebungsvariable).
    $basis = getenv('FT_PAYREXX_API') ?: PAYREXX_API;
    $url = rtrim($basis, '/') . '/' . rawurlencode($modell) . '/' . rawurlencode((string) $id) . '/';
    $abfrage = ['instance' => $e['instanz']];
    if ($methode === 'GET') {
        $abfrage += ['model' => $modell, 'id' => $id] + $daten;
    }
    $url .= '?' . http_build_query($abfrage, '', '&', PHP_QUERY_RFC3986);

    $kopf = ['x-api-key: ' . $e['schluessel'], 'Accept: application/json'];
    $ch = curl_init($url);
    $optionen = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $methode,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_USERAGENT      => 'fabulousteaching.ch',
    ];
    if ($methode !== 'GET') {
        $kopf[] = 'Content-Type: application/json';
        $optionen[CURLOPT_POSTFIELDS] = json_encode(['model' => $modell] + $daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $optionen[CURLOPT_HTTPHEADER] = $kopf;
    curl_setopt_array($ch, $optionen);
    $antwort = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $fehler = curl_error($ch);
    unset($ch); // curl_close() ist seit PHP 8.5 veraltet; die Verbindung schliesst sich von selbst

    if ($antwort === false) {
        return ['ok' => false, 'fehler' => 'Keine Verbindung zu Payrexx (' . $fehler . ').'];
    }
    $json = json_decode((string) $antwort, true);
    if (!is_array($json)) {
        return ['ok' => false, 'fehler' => 'Unerwartete Antwort von Payrexx (HTTP ' . $code . ').'];
    }
    if (!isset($json['data']) || !is_array($json['data'])) {
        return ['ok' => false, 'fehler' => trim((string) ($json['message'] ?? 'Payrexx meldet einen Fehler')) . ' (HTTP ' . $code . ').'];
    }
    $d = $json['data'];
    if ($d && array_keys($d) === range(0, count($d) - 1)) {
        $d = is_array($d[0] ?? null) ? $d[0] : [];
    }
    return ['ok' => true, 'daten' => $d];
}

/** Prüft Instanz und Schlüssel (Payrexx «SignatureCheck»). */
function payrexx_verbindung_pruefen(): array
{
    return payrexx_anfrage('GET', 'SignatureCheck');
}

function zahlung_log(string $text): void
{
    if (ordner_sicherstellen(dirname(ZAHLUNG_LOG))) {
        @file_put_contents(ZAHLUNG_LOG, date('c') . ' ' . str_replace(["\r", "\n"], ' ', $text) . "\n", FILE_APPEND | LOCK_EX);
    }
}

/** Die letzten Einträge im Zahlungsprotokoll, neueste zuerst: [[Zeit, Text], …] */
function zahlung_log_letzte(int $anzahl = 15): array
{
    if (!is_file(ZAHLUNG_LOG) || !($f = @fopen(ZAHLUNG_LOG, 'r'))) {
        return [];
    }
    $groesse = (int) filesize(ZAHLUNG_LOG);
    fseek($f, max(0, $groesse - 16384));
    $text = (string) stream_get_contents($f);
    fclose($f);
    $zeilen = array_slice(array_values(array_filter(explode("\n", $text), fn($z) => preg_match('/^\d{4}-\d\d-\d\dT/', $z))), -$anzahl);
    return array_reverse(array_map(fn($z) => [(string) strtok($z, ' '), (string) substr($z, strpos($z, ' ') + 1)], $zeilen));
}

// ---------- Bestellungen ----------

function bestellung_pfad(string $nr): ?string
{
    return preg_match('/^FT-\d{6}-[A-Z0-9]{5}$/', $nr) ? BESTELL_ORDNER . '/' . $nr . '.json' : null;
}

function bestellung_laden(string $nr): ?array
{
    $pfad = bestellung_pfad($nr);
    if ($pfad === null || !is_file($pfad)) {
        return null;
    }
    $b = json_decode((string) file_get_contents($pfad), true);
    return is_array($b) ? $b : null;
}

function bestellung_speichern(array $b): bool
{
    $pfad = bestellung_pfad((string) ($b['nr'] ?? ''));
    if ($pfad === null || !ordner_sicherstellen(BESTELL_ORDNER)) {
        return false;
    }
    $tmp = $pfad . '.tmp';
    $json = json_encode($b, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    return rename($tmp, $pfad);
}

/** Alle Bestellungen, neueste zuerst. */
function bestellungen_alle(): array
{
    $liste = [];
    foreach (glob(BESTELL_ORDNER . '/FT-*.json') ?: [] as $datei) {
        $b = json_decode((string) file_get_contents($datei), true);
        if (is_array($b)) {
            $liste[] = $b;
        }
    }
    usort($liste, fn($a, $b) => strcmp((string) ($b['erstellt'] ?? ''), (string) ($a['erstellt'] ?? '')));
    return $liste;
}

/** Legt eine neue (noch unbezahlte) Bestellung an. */
function bestellung_anlegen(string $email, array $materialien): array
{
    $zeichen = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $code = '';
        for ($i = 0; $i < 5; $i++) {
            $code .= $zeichen[random_int(0, strlen($zeichen) - 1)];
        }
        $nr = 'FT-' . date('ymd') . '-' . $code;
    } while (is_file((string) bestellung_pfad($nr)));

    $positionen = [];
    $summe = 0;
    foreach ($materialien as $m) {
        $positionen[] = ['id' => $m['id'], 'titel' => $m['titel'], 'preis' => $m['preis'], 'datei' => $m['datei']];
        $summe += $m['preis'];
    }
    return [
        'nr'         => $nr,
        'schluessel' => bin2hex(random_bytes(16)),
        'status'     => 'offen',
        'erstellt'   => date('c'),
        'email'      => $email,
        'betrag'     => $summe,
        'positionen' => $positionen,
        'payrexx'    => ['gateway' => null, 'link' => '', 'status' => ''],
        'bezahlt_am' => '',
        'downloads'  => (object) [],
        'mail'       => false,
    ];
}

/** Link zur Bestellseite (mit geheimem Schlüssel). */
function bestellung_link(array $b): string
{
    return seiten_url() . '/bestellung.php?nr=' . rawurlencode($b['nr']) . '&k=' . rawurlencode($b['schluessel']);
}

function bestellung_schluessel_ok(?array $b, string $k): bool
{
    return $b !== null && $k !== '' && hash_equals((string) $b['schluessel'], $k);
}

/** Gelten die Download-Links noch? */
function bestellung_gueltig_bis(array $b): int
{
    return strtotime((string) $b['bezahlt_am']) + DOWNLOAD_TAGE * 86400;
}

/** Erstellt bei Payrexx die Zahlungsseite für eine Bestellung. */
function payrexx_zahlungsseite(array $b): array
{
    $titel = implode(', ', array_map(fn($p) => $p['titel'], $b['positionen']));
    if (mb_strlen($titel) > 90) {
        $titel = mb_substr($titel, 0, 88) . ' …';
    }
    $basis = seiten_url();
    return payrexx_anfrage('POST', 'Gateway', 0, [
        'amount'             => (int) $b['betrag'],
        'currency'           => 'CHF',
        'purpose'            => 'fabulousteaching ' . $b['nr'] . ': ' . $titel,
        'referenceId'        => $b['nr'],
        'successRedirectUrl' => bestellung_link($b),
        'failedRedirectUrl'  => $basis . '/warenkorb.php?zahlung=fehlgeschlagen',
        'cancelRedirectUrl'  => $basis . '/warenkorb.php?zahlung=abgebrochen',
        'skipResultPage'     => true,
        'fields'             => ['email' => ['value' => $b['email'], 'name' => []]],
    ]);
}

/**
 * Fragt bei Payrexx nach, ob die Bestellung bezahlt ist, und schliesst sie dann ab (E-Mails).
 * Wird von der Bestellseite und von der Meldung (Webhook) aufgerufen; doppelt aufrufen schadet nicht.
 * Rückgabe: die (evtl. aktualisierte) Bestellung.
 */
function bestellung_bestaetigen(string $nr, int $mindestAbstand = 0): ?array
{
    $pfad = bestellung_pfad($nr);
    if ($pfad === null || !is_file($pfad)) {
        return null;
    }
    $lock = @fopen($pfad . '.lock', 'c');
    if ($lock) {
        flock($lock, LOCK_EX);
    }
    try {
        $b = bestellung_laden($nr);
        if ($b !== null && $b['status'] === 'bezahlt') {
            return bestellung_mail_nachholen($b); // falls der Versand beim Bezahlen abbrach
        }
        if ($b === null || empty($b['payrexx']['gateway'])) {
            return $b;
        }
        if ($mindestAbstand > 0 && isset($b['geprueft']) && time() - (int) $b['geprueft'] < $mindestAbstand) {
            return $b;
        }
        $b['geprueft'] = time();
        $r = payrexx_anfrage('GET', 'Gateway', (int) $b['payrexx']['gateway']);
        if (!$r['ok']) {
            zahlung_log($nr . ' Nachfrage fehlgeschlagen: ' . $r['fehler']);
            bestellung_speichern($b);
            return $b;
        }
        $g = $r['daten'];
        $status = (string) ($g['status'] ?? '');
        $bezahlt = $status === 'confirmed';
        foreach ((array) ($g['invoices'] ?? []) as $rechnung) {
            foreach ((array) ($rechnung['transactions'] ?? []) as $t) {
                if (is_array($t) && ($t['status'] ?? '') === 'confirmed') {
                    $bezahlt = true;
                    $b['payrexx']['transaktion'] = $t['id'] ?? null;
                }
            }
        }
        $b['payrexx']['status'] = $status;
        if ($bezahlt) {
            $b['status'] = 'bezahlt';
            $b['bezahlt_am'] = date('c');
            bestellung_speichern($b);
            zahlung_log($nr . ' bezahlt (' . chf((int) $b['betrag']) . ')');
            $b = bestellung_mail_nachholen($b);
        } else {
            bestellung_speichern($b);
        }
        return $b;
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/**
 * Schickt die E-Mail mit dem Download-Link, falls sie noch fehlt. Der Versuch wird vorher vermerkt:
 * Bricht er ab, folgt beim nächsten Aufruf (Bestellseite, erneute Meldung von Payrexx) ein weiterer,
 * höchstens drei. Die Meldung an die Anbieterin geht nur beim ersten Versuch mit.
 */
function bestellung_mail_nachholen(array $b): array
{
    $versuche = (int) ($b['mail_versuche'] ?? 0);
    if (!empty($b['mail']) || $versuche >= 3) {
        return $b;
    }
    $b['mail_versuche'] = $versuche + 1;
    bestellung_speichern($b);
    $b['mail'] = kauf_mail_sicher($b, $versuche === 0);
    bestellung_speichern($b);
    return $b;
}

/** kauf_mail_senden(), aber ein Fehler beim Versand bricht nichts ab, sondern steht mit Ursache im Protokoll. */
function kauf_mail_sicher(array $b, bool $meldung = true): bool
{
    try {
        return kauf_mail_senden($b, $meldung);
    } catch (Throwable $t) {
        zahlung_log(($b['nr'] ?? '?') . ' E-Mail: Fehler – ' . get_class($t) . ': ' . $t->getMessage()
            . ' (' . basename($t->getFile()) . ':' . $t->getLine() . ')');
        return false;
    }
}

// ---------- Warenkorb (Cookie mit Material-IDs, ohne Login) ----------

function korb_ids(): array
{
    $roh = (string) ($_COOKIE[KORB_COOKIE] ?? '');
    $ids = array_filter(explode('.', $roh), fn($id) => (bool) preg_match('/^[a-z0-9]{4,32}$/', $id));
    return array_slice(array_values(array_unique($ids)), 0, 50);
}

function korb_setzen(array $ids): void
{
    $ids = array_slice(array_values(array_unique($ids)), 0, 50);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie(KORB_COOKIE, implode('.', $ids), [
        'expires'  => $ids ? time() + 30 * 86400 : time() - 3600,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => false, // die Seite aktualisiert den Warenkorb auch per JavaScript
        'samesite' => 'Lax',
    ]);
    $_COOKIE[KORB_COOKIE] = implode('.', $ids);
}

/** Materialien im Warenkorb, die man (noch) kaufen kann. */
function korb_materialien(): array
{
    $alle = inhalt_laden()['materialien'];
    $liste = [];
    foreach (korb_ids() as $id) {
        $i = material_finden($alle, $id);
        if ($i !== null && material_kaeuflich($alle[$i])) {
            $liste[] = $alle[$i];
        }
    }
    return $liste;
}

// ---------- Schutz der Kasse ----------

function kasse_token(): string
{
    $t = time();
    return $t . '.' . substr(hash_hmac('sha256', 'kasse|' . $t, seiten_geheimnis()), 0, 32);
}

function kasse_token_ok(string $token): bool
{
    [$t, $mac] = array_pad(explode('.', $token, 2), 2, '');
    if (!ctype_digit($t) || time() - (int) $t > 3 * 3600) {
        return false;
    }
    return hash_equals(substr(hash_hmac('sha256', 'kasse|' . $t, seiten_geheimnis()), 0, 32), $mac);
}

/** Höchstens 15 Bestellversuche pro Stunde und Gerät. */
function kasse_gedrosselt(): bool
{
    $wer = hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . seiten_geheimnis());
    $jetzt = time();
    $daten = is_file(KASSE_ZAEHLER) ? json_decode((string) file_get_contents(KASSE_ZAEHLER), true) : [];
    $daten = is_array($daten) ? $daten : [];
    foreach ($daten as $k => $zeiten) {
        $daten[$k] = array_values(array_filter((array) $zeiten, fn($z) => $jetzt - (int) $z < 3600));
        if (!$daten[$k]) {
            unset($daten[$k]);
        }
    }
    $zuViel = count($daten[$wer] ?? []) >= 15;
    if (!$zuViel) {
        $daten[$wer][] = $jetzt;
    }
    @file_put_contents(KASSE_ZAEHLER, json_encode($daten), LOCK_EX);
    return $zuViel;
}

// ---------- E-Mails ----------

/** Grund, warum die letzte E-Mail nicht verschickt werden konnte (für das Zahlungsprotokoll). */
function mail_letzter_fehler(?string $neu = null): string
{
    static $fehler = '';
    if ($neu !== null) {
        $fehler = $neu;
    }
    return $fehler;
}

/**
 * Einfache Text-E-Mail. Ist in Verwaltung → Zahlungen ein Postfach eingetragen, geht sie angemeldet über
 * dessen Mailserver (SMTP) und mit dieser Adresse als Absender; sonst über die PHP-Funktion mail().
 */
function mail_senden(string $an, string $betreff, string $text, string $antwortAn = ''): bool
{
    mail_letzter_fehler('');
    if (!filter_var($an, FILTER_VALIDATE_EMAIL)) {
        mail_letzter_fehler('ungültige Empfängeradresse');
        return false;
    }
    $e = zahlung_einstellungen();
    $smtp = smtp_eingerichtet();
    $von = $smtp ? $e['smtp_benutzer'] : ABSENDER;
    if ($antwortAn === '' || !filter_var($antwortAn, FILTER_VALIDATE_EMAIL) || strcasecmp($antwortAn, $von) === 0) {
        $antwortAn = '';
    }
    $betreff = str_replace(["\r", "\n"], ' ', $betreff);
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    // Nur zum Testen auf dem eigenen Rechner: E-Mails als Datei ablegen statt verschicken.
    $testOrdner = getenv('FT_MAIL_ORDNER');
    if ($testOrdner) {
        return (bool) @file_put_contents(rtrim($testOrdner, '/') . '/' . date('His') . '-' . bin2hex(random_bytes(3)) . '.txt',
            "An: $an\nBetreff: $betreff\nVon: $von\nReply-To: $antwortAn\nWeg: " . ($smtp ? 'Postfach' : 'mail()') . "\n\n" . $text);
    }

    if ($smtp) {
        $r = smtp_senden($e, $von, $an, mail_nachricht($von, $an, $betreff, $text, $antwortAn));
        if (!$r['ok']) {
            mail_letzter_fehler($r['fehler']);
        }
        return $r['ok'];
    }
    if (!function_exists('mail')) {
        mail_letzter_fehler('die PHP-Funktion mail() ist auf dem Server abgeschaltet, und unter Zahlungen ist kein Postfach für den Versand eingetragen');
        return false;
    }
    $kopf = [
        'From'                      => 'fabulousteaching <' . $von . '>',
        'MIME-Version'              => '1.0',
        'Content-Type'              => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => '8bit',
    ];
    if ($antwortAn !== '') {
        $kopf['Reply-To'] = $antwortAn;
    }
    $ok = @mail($an, '=?UTF-8?B?' . base64_encode($betreff) . '?=', $text, $kopf, '-f' . $von);
    if (!$ok) {
        mail_letzter_fehler('mail() meldet einen Fehler');
    }
    return $ok;
}

/** Vollständige Nachricht (Kopfzeilen und Text) für den Versand per SMTP, Zeilenenden CRLF. */
function mail_nachricht(string $von, string $an, string $betreff, string $text, string $antwortAn = ''): string
{
    $kopf = [
        'Date: ' . date('r'),
        'From: fabulousteaching <' . $von . '>',
        'To: <' . $an . '>',
        'Subject: ' . mb_encode_mimeheader($betreff, 'UTF-8', 'B', "\r\n"),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr((string) strrchr($von, '@'), 1) . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: quoted-printable',
    ];
    if ($antwortAn !== '') {
        $kopf[] = 'Reply-To: <' . $antwortAn . '>';
    }
    return implode("\r\n", $kopf) . "\r\n\r\n" . quoted_printable_encode(str_replace("\n", "\r\n", $text));
}

/**
 * Verschickt eine fertige Nachricht per SMTP mit Anmeldung (Port 465 verschlüsselt, oder 587 mit STARTTLS).
 * Das Zertifikat des Servers wird geprüft. Fehlermeldungen enthalten nie das Passwort.
 */
function smtp_senden(array $e, string $von, string $an, string $nachricht): array
{
    $server = $e['smtp_server'];
    $port = (int) $e['smtp_port'];
    $ctx = stream_context_create(['ssl' => [
        'verify_peer'       => true,
        'verify_peer_name'  => true,
        'peer_name'         => $server,
        'SNI_enabled'       => true,
    ]]);
    $fehlerNr = 0;
    $fehlerText = '';
    $warnungen = '';
    set_error_handler(function (int $nr, string $text) use (&$warnungen): bool {
        $warnungen .= $text . ' ';
        return true;
    });
    try {
        $s = stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . $server . ':' . $port, $fehlerNr, $fehlerText, 15, STREAM_CLIENT_CONNECT, $ctx);
    } finally {
        restore_error_handler();
    }
    if (!$s) {
        $alles = $warnungen . ' ' . $fehlerText;
        $grund = match (true) {
            (bool) preg_match('/certificate|peer name/i', $alles)              => 'Zertifikat des Mailservers ungültig',
            (bool) preg_match('/getaddrinfo|getaddresses|not known/i', $alles) => 'Servername nicht gefunden',
            (bool) preg_match('/refused/i', $alles)                            => 'Verbindung abgelehnt',
            (bool) preg_match('/timed out/i', $alles)                          => 'Zeitüberschreitung',
            default                                                            => trim((string) $fehlerText),
        };
        return ['ok' => false, 'fehler' => 'keine Verbindung zum Mailserver ' . $server . ':' . $port . ($grund !== '' ? ' (' . $grund . ')' : '')];
    }
    stream_set_timeout($s, 20);
    $lesen = function () use ($s): array {
        $alles = '';
        while (($zeile = fgets($s, 1024)) !== false) {
            $alles .= $zeile;
            if (strlen($zeile) < 4 || $zeile[3] !== '-') {
                return [(int) substr($zeile, 0, 3), trim((string) preg_replace('/\s+/', ' ', $alles))];
            }
        }
        return [0, 'keine Antwort vom Mailserver'];
    };
    $befehl = function (string $zeile, array $erwartet, string $schritt) use ($s, $lesen): string {
        if (@fwrite($s, $zeile . "\r\n") === false) {
            throw new RuntimeException($schritt . ': Verbindung unterbrochen');
        }
        [$code, $antwort] = $lesen();
        if (!in_array($code, $erwartet, true)) {
            throw new RuntimeException($schritt . ' abgelehnt (' . mb_substr($antwort, 0, 200) . ')');
        }
        return $antwort;
    };
    try {
        [$code, $antwort] = $lesen();
        if ($code !== 220) {
            throw new RuntimeException('Mailserver antwortet nicht wie erwartet (' . mb_substr($antwort, 0, 200) . ')');
        }
        $name = (string) (parse_url(SEITEN_URL, PHP_URL_HOST) ?: 'fabulousteaching.ch');
        $ehlo = $befehl('EHLO ' . $name, [250], 'Begrüssung');
        if ($port !== 465) {
            if (!preg_match('/\bSTARTTLS\b/i', $ehlo)) {
                throw new RuntimeException('der Mailserver bietet keine Verschlüsselung (STARTTLS) an');
            }
            $befehl('STARTTLS', [220], 'Verschlüsselung');
            if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('Verschlüsselung mit dem Mailserver hat nicht geklappt (Zertifikat?)');
            }
            $ehlo = $befehl('EHLO ' . $name, [250], 'Begrüssung');
        }
        try {
            if (preg_match('/\bAUTH[ =][^\r\n]*\bPLAIN\b/i', $ehlo)) {
                $befehl('AUTH PLAIN ' . base64_encode("\0" . $e['smtp_benutzer'] . "\0" . $e['smtp_passwort']), [235], 'Anmeldung');
            } else {
                $befehl('AUTH LOGIN', [334], 'Anmeldung');
                $befehl(base64_encode($e['smtp_benutzer']), [334], 'Anmeldung');
                $befehl(base64_encode($e['smtp_passwort']), [235], 'Anmeldung');
            }
        } catch (RuntimeException $x) {
            throw new RuntimeException($x->getMessage() . ' – stimmen Postfach-Adresse und Passwort?');
        }
        $befehl('MAIL FROM:<' . $von . '>', [250], 'Absender');
        $befehl('RCPT TO:<' . $an . '>', [250, 251], 'Empfänger');
        $befehl('DATA', [354], 'Nachricht');
        // Zeilen, die mit einem Punkt beginnen, verdoppeln den Punkt (sonst wäre das das Ende der Nachricht)
        $daten = (string) preg_replace('/^\./m', '..', rtrim($nachricht, "\r\n"));
        $befehl($daten . "\r\n.", [250], 'Nachricht');
        @fwrite($s, "QUIT\r\n");
        return ['ok' => true, 'fehler' => ''];
    } catch (RuntimeException $x) {
        return ['ok' => false, 'fehler' => $x->getMessage()];
    } finally {
        fclose($s);
    }
}

/** E-Mail an die Käuferin (Download-Link) und, falls gewünscht ($meldung), eine Meldung an die Anbieterin. */
function kauf_mail_senden(array $b, bool $meldung = true): bool
{
    $e = zahlung_einstellungen();
    $liste = implode("\n", array_map(fn($p) => '- ' . $p['titel'] . ' (' . chf((int) $p['preis']) . ')', $b['positionen']));
    $bis = date('d.m.Y', bestellung_gueltig_bis($b));
    $fragen = $e['kontakt'] !== ''
        ? "Bei Fragen antworte einfach auf diese E-Mail oder schreib an {$e['kontakt']}."
        : 'Bei Fragen melde dich über fabulousteaching.ch.';
    $text = "Grüezi\n\n"
        . "Vielen Dank für deinen Einkauf bei fabulousteaching!\n\n"
        . "Bestellung: {$b['nr']}\n"
        . 'Bezahlt: ' . chf((int) $b['betrag']) . ' am ' . date('d.m.Y', strtotime((string) $b['bezahlt_am'])) . "\n\n"
        . $liste . "\n\n"
        . "Hier kannst du deine Materialien herunterladen:\n" . bestellung_link($b) . "\n\n"
        . 'Der Link gilt bis am ' . $bis . '. Jede Datei kannst du bis zu ' . DOWNLOAD_MAX . " Mal herunterladen.\n"
        . "Die Materialien sind für deinen eigenen Unterricht bestimmt (siehe AGB: " . seiten_url() . "/agb.php).\n\n"
        . $fragen . "\n\n"
        . "Herzliche Grüsse\nfabulousteaching\n";
    $ok = mail_senden((string) $b['email'], 'Deine Materialien von fabulousteaching (' . $b['nr'] . ')', $text, $e['kontakt']);
    if (!$ok) {
        zahlung_log($b['nr'] . ' E-Mail an die Käuferin: Fehler – ' . mail_letzter_fehler());
    }
    if ($meldung && $e['meldung_an'] !== '') {
        $meldungOk = mail_senden($e['meldung_an'], 'Neuer Verkauf: ' . chf((int) $b['betrag']) . ' (' . $b['nr'] . ')',
            "Neuer Verkauf auf fabulousteaching.ch\n\nBestellung: {$b['nr']}\nBetrag: " . chf((int) $b['betrag'])
            . "\nKäuferin: {$b['email']}\n\n" . $liste . "\n\nAlle Verkäufe: " . seiten_url() . "/verwaltung-verkaeufe.php\n");
        if (!$meldungOk) {
            zahlung_log($b['nr'] . ' Verkaufsmeldung an dich: Fehler – ' . mail_letzter_fehler());
        }
    }
    return $ok;
}

// ---------- Angaben für Impressum, AGB und Datenschutz ----------

/** Name, Adresse und E-Mail der Anbieterin als HTML-Block (oder ein Hinweis, falls noch leer). */
function anbieter_html(): string
{
    $e = zahlung_einstellungen();
    if ($e['name'] === '' && $e['adresse'] === '' && $e['kontakt'] === '') {
        return '<p class="anbieter"><em>Die Angaben zur Anbieterin werden hier ergänzt.</em></p>';
    }
    $teile = [];
    if ($e['name'] !== '') {
        $teile[] = '<strong>' . e($e['name']) . '</strong>';
    }
    if ($e['adresse'] !== '') {
        $teile[] = nl2br(e(trim($e['adresse'])));
    }
    if ($e['kontakt'] !== '') {
        $teile[] = 'E-Mail: <a href="mailto:' . e($e['kontakt']) . '">' . e($e['kontakt']) . '</a>';
    }
    return '<p class="anbieter">' . implode('<br>', $teile) . '</p>';
}
