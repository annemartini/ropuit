<?php
// RopUit, Lekker thuis: haalt de berichten van Wist u dat en Weet je het nog? uit de senioren-app (RSS van Socie) en de podcast De Verbiending op.
// Alles wordt bewaard buiten public_html. Werkt een bron even niet, dan blijft het laatst opgehaalde staan.
// Een bericht hier niet tonen: zet in Socie bij dat bericht "Uitsluiten van de RSS" aan.
declare(strict_types=1);
ini_set('display_errors', '0');
const MAP = __DIR__ . '/../ropuit-thuis';
const VERS = 3 * 3600;  // zo lang is een opgehaalde lijst goed
const WACHT = 600;      // na een mislukte poging pas na 10 minuten opnieuw
const VERSIE = 1;
const BRON = [
    'wist' => 'https://api.socie.nl/v2/public/rss/0d46698be7de2fabb0d52d88cef5c6aa473ec8b2c70b49daabba8926034971fc/EwLgcyfZof79hkWq',
    'weet' => 'https://api.socie.nl/v2/public/rss/0b3506f704f3743c6d9b1a6b429dcec94275367e5ae116764a500f81e6fc70fc/wG5RhRL78hiSTPbt',
    'pod' => 'https://anchor.fm/s/db9583c4/podcast/rss',
];
// Oudere berichten die niet op RopUit passen: de terechtstellingen, reclame voor de app, cijfers, en een tekst die nog niet klopt.
const NIET = '/verdenking van hekserij|gepublceerd op de website van de Regiobrief|AlleCijfers\.nl|afgevoerdmee/iu';
// Bij dit bericht staat een kaart met een watermerk. De tekst mag wel, de foto niet.
const GEENFOTO = '/keileemrug/iu';

function stop(int $c, string $t): never { http_response_code($c); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); exit($t); }
function bewaar(string $pad, string $s): bool {
    $n = $pad . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($n, $s) !== strlen($s) || !@rename($n, $pad)) { @unlink($n); return false; }
    return true;
}
function haal(string $u, int $max, int $sec): string {
    $s = ''; $c = curl_init($u);
    curl_setopt_array($c, [CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_TIMEOUT => $sec, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'ropuit.regiobrief.nl',
        CURLOPT_WRITEFUNCTION => function ($c, string $d) use (&$s, $max): int { $s .= $d; return strlen($s) > $max ? 0 : strlen($d); }]);
    curl_setopt_array($c, [CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS]);
    $ok = curl_exec($c); return $ok && (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 ? $s : '';
}
function kaal(string $h): string { return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $h)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))); }
function lees(string $soort, string $s): ?array {
    if ($s === '' || stripos($s, '<!DOCTYPE') !== false) return null;
    $x = @simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    if (!$x || !isset($x->channel)) return null;
    $l = [];
    foreach ($x->channel->item as $i) {
        $t = trim((string)$i->title); $h = (string)$i->description; $d = strtotime((string)$i->pubDate); $e = (string)($i->enclosure['url'] ?? '');
        if ($t === '' || !$d || $d > time()) continue;
        $dag = (new DateTime("@$d"))->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('Y-m-d');
        if ($soort === 'pod') {
            if (!str_starts_with($e, 'https://')) continue;
            $u = array_reverse(explode(':', (string)$i->children('http://www.itunes.com/dtds/podcast-1.0.dtd')->duration)); $sec = 0; foreach ($u as $k => $v) $sec += (int)$v * 60 ** $k;
            $o = kaal($h);
            if (mb_strlen($o) > 340) { $k = mb_substr($o, 0, 340); $p = mb_strrpos($k, '. '); $o = $p > 80 ? mb_substr($k, 0, $p + 1) : rtrim((string)preg_replace('/\s\S*$/u', '', $k)) . '…'; }
            $w = (string)$i->link;
            $l[] = [trim((string)preg_replace('/^#\d+\s*/', '', $t)), $dag, (int)round($sec / 60), $o, str_starts_with($w, 'https://') ? $w : '', $e];
            if (count($l) === 5) break;
        } else {
            if (preg_match(NIET, kaal($h)) || mb_strlen(kaal($h)) < 20) continue;
            $f = ''; if (str_starts_with($e, 'https://api.socie.nl/') && !preg_match(GEENFOTO, kaal($h))) $f = substr(hash('sha256', $e), 0, 24);
            $l[] = [$t, $dag, $h, $f, $f ? $e : ''];
        }
    }
    return $l ?: null;
}
function gegevens(): array {
    if (!is_dir(MAP . '/foto') && !@mkdir(MAP . '/foto', 0700, true) && !is_dir(MAP . '/foto')) stop(500, 'De opslag is niet bereikbaar.');
    $pad = MAP . '/thuis.json'; $lees = fn(): array => json_decode((string)@file_get_contents($pad), true) ?: [];
    $d = $lees(); $oud = fn(array $d): array => array_filter(array_keys(BRON), fn($k) => ($d['tot'][$k] ?? 0) < time() || ($d['versie'] ?? 0) !== VERSIE);
    if (!$oud($d)) return $d;
    // Een bezoeker haalt op. De anderen krijgen zolang de vorige lijst; is die er nog niet, dan wachten ze even.
    $slot = fopen(MAP . '/slot', 'c'); if (!$slot) return $d;
    if (!flock($slot, empty($d['lijst']) ? LOCK_EX : LOCK_EX | LOCK_NB)) return $d;
    $d = $lees();
    if ($oud($d)) {
        foreach ($oud($d) as $k) { $n = lees($k, haal(BRON[$k], 6000000, 8)); if ($n !== null) $d['lijst'][$k] = $n; $d['tot'][$k] = time() + ($n !== null ? VERS : WACHT); }
        $d['versie'] = VERSIE; bewaar($pad, (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        // Foto's die nergens meer bij horen, gaan na een maand weg.
        $houd = array_merge(...array_map(fn($k) => array_column($d['lijst'][$k] ?? [], 3), ['wist', 'weet']));
        foreach (glob(MAP . '/foto/*.jpg') ?: [] as $f) if (!in_array(basename($f, '.jpg'), $houd, true) && filemtime($f) < time() - 30 * 86400) @unlink($f);
    }
    flock($slot, LOCK_UN); return $d;
}
function foto(string $id): never {
    if (!preg_match('/^[a-f0-9]{24}$/', $id)) stop(404, 'Niet gevonden.');
    $pad = MAP . "/foto/$id.jpg";
    if (!is_file($pad)) {
        $d = json_decode((string)@file_get_contents(MAP . '/thuis.json'), true) ?: []; $u = '';
        foreach (['wist', 'weet'] as $k) foreach ($d['lijst'][$k] ?? [] as $b) if ($b[3] === $id) $u = $b[4];
        if ($u === '') stop(404, 'Niet gevonden.');
        $mis = MAP . "/foto/$id.mis"; if (is_file($mis) && filemtime($mis) > time() - WACHT) stop(404, 'De foto is er nu niet.');
        $s = haal($u, 15000000, 15); $m = $s !== '' ? @getimagesizefromstring($s) : false;
        $i = $m && $m[0] * $m[1] <= 30000000 ? @imagecreatefromstring($s) : false;
        if (!$i) { @touch($mis); stop(404, 'De foto is er nu niet.'); }
        $b = min(900, imagesx($i)); $h = (int)round(imagesy($i) * $b / imagesx($i)); $n = imagecreatetruecolor($b, max(1, $h));
        imagefill($n, 0, 0, (int)imagecolorallocate($n, 255, 255, 255)); imagecopyresampled($n, $i, 0, 0, 0, 0, $b, max(1, $h), imagesx($i), imagesy($i));
        ob_start(); imageinterlace($n, true); imagejpeg($n, null, 78); if (!bewaar($pad, (string)ob_get_clean())) stop(500, 'Bewaren is niet gelukt.');
        @unlink($mis);
    }
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($pad)); header('Cache-Control: public, max-age=2592000'); header('X-Content-Type-Options: nosniff'); readfile($pad); exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) stop(405, 'Dit kan niet.');
if (isset($_GET['foto'])) foto((string)(is_string($_GET['foto']) ? $_GET['foto'] : ''));
$d = gegevens(); $uit = ['ok' => !empty($d['lijst'])];
foreach (array_keys(BRON) as $k) $uit[$k] = array_map(fn($b) => $k === 'pod' ? $b : array_slice($b, 0, 4), $d['lijst'][$k] ?? []);
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
echo json_encode($uit, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
