<?php
/**
 * Wird von jeder Seite als Erstes geladen:
 * Einstellungen, Sitzung (Login) und kleine Hilfsfunktionen.
 */

declare(strict_types=1);

// ---------- Einstellungen ----------
const SEITENNAME      = 'fabulousteaching';
const RAETSELLABOR_URL = 'https://raetsellabor.fabulousteaching.ch';
// Rätsellabor freigeben: auf true stellen, dann geht die Labortür wieder auf.
const RAETSELLABOR_OFFEN = false;
const INSTAGRAM_URL   = 'https://www.instagram.com/fabulous_teaching/';
const VOKABOOM_URL    = 'https://vokaboom.fabulousteaching.ch';
const TEILMAL_URL     = 'https://teilmal.fabulousteaching.ch';
// Teilmal freigeben: auf true stellen, dann führen Logo und Knopf in den Lerntools wieder zu Teilmal.
const TEILMAL_OFFEN   = false;
const ADVENTSKALENDER_URL = 'https://adventskalender.fabulousteaching.ch';
const KLASSENTAFEL_URL = 'https://classroomscreen.fabulousteaching.ch';
const ARBEITSBLATT_URL = 'https://arbeitsblattgenerator.fabulousteaching.ch';
const BENUTZER_DATEI  = __DIR__ . '/../daten/benutzer.php';
const MATERIAL_DATEI  = __DIR__ . '/../daten/materialien.php';
const GESCHUETZT_ORDNER = __DIR__ . '/../daten/dateien';
// Was in der Verwaltung angelegt wird, liegt nur auf dem Server (nie im Repository):
const INHALT_DATEI     = __DIR__ . '/../daten/inhalt.json';
const SICHERUNG_ORDNER = __DIR__ . '/../daten/sicherung';
const UPLOAD_ORDNER    = __DIR__ . '/../uploads';

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/textformat.php';
require_once __DIR__ . '/bausteine.php';
require_once __DIR__ . '/inhalt.php';
require_once __DIR__ . '/zahlung.php';

// ---------- Sitzung ----------
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

session_name('ft_sitzung');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);

/** Startet die Sitzung (setzt ein Cookie). Nur dort aufrufen, wo es nötig ist: Login. */
function sitzung_starten(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

// Wer schon ein Sitzungs-Cookie hat (angemeldet), bekommt seine Sitzung zurück.
// Alle anderen bleiben ohne Cookie unterwegs.
if (isset($_COOKIE[session_name()])) {
    sitzung_starten();
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');

// ---------- Hilfsfunktionen ----------

/** Text sicher für HTML ausgeben. */
function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Name der angemeldeten Person oder null. */
function angemeldet(): ?string
{
    return isset($_SESSION['benutzer']) ? (string) $_SESSION['benutzer'] : null;
}

// Der Login-Knopf erscheint nur auf Geräten, auf denen du dich schon angemeldet hast.
// Alle anderen sehen ihn nicht; die Login-Seite bleibt unter /login.php erreichbar.
// (Reine Anzeige – geschützt bleibt alles durch Benutzername und Passwort.)
const LOGIN_KNOPF_COOKIE = 'ft_login_knopf';

function login_knopf_zeigen(): bool
{
    return angemeldet() !== null || ($_COOKIE[LOGIN_KNOPF_COOKIE] ?? '') === '1';
}

/** Merkt sich (oder vergisst), dass auf diesem Gerät der Login-Knopf erscheinen soll. */
function login_knopf_merken(bool $ja): void
{
    global $https;
    setcookie(LOGIN_KNOPF_COOKIE, $ja ? '1' : '', [
        'expires'  => $ja ? time() + 400 * 86400 : time() - 3600,
        'path'     => '/',
        'secure'   => (bool) $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[LOGIN_KNOPF_COOKIE] = $ja ? '1' : '';
}

/** Leitet zur Login-Seite weiter, wenn niemand angemeldet ist. */
function login_erforderlich(): void
{
    if (angemeldet() === null) {
        $ziel = $_SERVER['REQUEST_URI'] ?? '/bereich.php';
        header('Location: login.php?weiter=' . rawurlencode($ziel));
        exit;
    }
}

/** Schutz gegen gefälschte Formulare (CSRF). */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_feld(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_pruefen(): bool
{
    $gesendet = $_POST['csrf'] ?? '';
    return is_string($gesendet) && hash_equals(csrf_token(), $gesendet);
}

/** Alle Konten: ['name' => 'passwort-hash', ...] */
function benutzer_laden(): array
{
    if (!is_file(BENUTZER_DATEI)) {
        return [];
    }
    $liste = include BENUTZER_DATEI;
    return is_array($liste) ? $liste : [];
}

/** Nur interne Weiterleitungen zulassen (z. B. "/bereich.php"). */
function sicheres_ziel(?string $ziel): string
{
    $ziel = (string) $ziel;
    if ($ziel === '' || $ziel[0] !== '/' || str_starts_with($ziel, '//') || str_contains($ziel, '\\')) {
        return 'bereich.php';
    }
    return $ziel;
}

// ---------- Konten und Rollen ----------
// Ein Konto ist entweder nur ein Passwort-Hash (ältere Form = Administrator)
// oder ['hash' => '…', 'rolle' => 'admin' | 'mitglied'].

function konto_hash($eintrag): string
{
    return is_array($eintrag) ? (string) ($eintrag['hash'] ?? '') : (string) $eintrag;
}

function konto_rolle($eintrag): string
{
    return is_array($eintrag) ? (string) ($eintrag['rolle'] ?? 'mitglied') : 'admin';
}

function ist_admin(): bool
{
    $wer = angemeldet();
    if ($wer === null) {
        return false;
    }
    $konten = benutzer_laden();
    return isset($konten[$wer]) && konto_rolle($konten[$wer]) === 'admin';
}

/** Nur für Administratoren: sonst Login bzw. «kein Zugriff». */
function verwaltung_erforderlich(): void
{
    login_erforderlich();
    if (!ist_admin()) {
        http_response_code(403);
        exit('Kein Zugriff: Diese Seite ist nur für Administratoren.');
    }
}

/** Kurze Meldung für die nächste Seite (nach einer Weiterleitung). */
function meldung_setzen(string $text, string $art = 'ok'): void
{
    $_SESSION['meldung'] = [$text, $art];
}

function meldung_ausgeben(): string
{
    if (empty($_SESSION['meldung'])) {
        return '';
    }
    [$text, $art] = $_SESSION['meldung'];
    unset($_SESSION['meldung']);
    $icon = $art === 'fehler' ? 'x' : 'shield-check';
    return '<div class="meldung meldung-' . e($art) . '" role="status">' . icon($icon) . '<span>' . e($text) . '</span></div>';
}
