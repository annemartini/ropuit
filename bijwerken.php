<?php
// RopUit bijwerken. Open deze pagina en de website haalt zelf de nieuwste index.html op van GitHub.
// Het adres staat vast, dus er kan nooit iets anders worden opgehaald. Lukt het niet, dan blijft de oude versie staan.
// Zet ook eenmalig de afzender van het postvak goed (een adres op regiobrief.nl, anders weigeren mailboxen de mail).
declare(strict_types=1);
ini_set('display_errors', '0');
const BLAD = __DIR__ . '/index.html';
const VAK = __DIR__ . '/postvak.php';
const BRON = ['https://api.github.com/repos/annemartini/ropuit/contents/index.html?ref=main', 'https://raw.githubusercontent.com/annemartini/ropuit/main/index.html'];
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');

function schrijf(string $pad, string $s): bool {
    $n = $pad . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($n, $s) !== strlen($s) || !@chmod($n, 0644) || !@rename($n, $pad)) { @unlink($n); return false; }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($pad, true);
    return true;
}
function haal(string $u): array {
    if (!function_exists('curl_init')) return ['', 'curl ontbreekt op de server'];
    $c = curl_init($u);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => 'ropuit.regiobrief.nl', CURLOPT_HTTPHEADER => ['Accept: application/vnd.github.raw+json']]);
    $s = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); $f = curl_errno($c);
    return $code === 200 && is_string($s) ? [$s, ''] : ['', "code $code, curl $f"];
}
function bladBijwerken(): string {
    $oud = (string)@file_get_contents(BLAD); $fout = [];
    foreach (BRON as $u) {
        [$s, $f] = haal($u);
        if ($s === '') { $fout[] = $f; continue; }
        if (strlen($s) < 100000 || strlen($s) > 3000000 || strpos($s, '<title>RopUit: uitjes voor senioren') === false || substr(rtrim($s), -7) !== '</html>') { $fout[] = 'bestand niet compleet'; continue; }
        if ($s === $oud) return 'RopUit is al de nieuwste versie.';
        return schrijf(BLAD, $s) ? 'Gelukt! RopUit is bijgewerkt.' : 'Ophalen lukt, maar opslaan niet. De oude versie staat er nog.';
    }
    return 'Ophalen lukt nu niet (' . implode('; ', $fout) . '). De oude versie staat er nog.';
}
function vakHerstellen(): string {
    $s = (string)@file_get_contents(VAK);
    if ($s === '') return 'Het postvak is niet gevonden.';
    $a = '$van = "postvak@$host";'; $b = '$van = ($GLOBALS[\'t\'][\'laposta\'][\'afzender\'] ?? \'\') ?: \'ropuit@regiobrief.nl\';';
    if (strpos($s, $b) !== false) return 'De afzender van het postvak staat goed.';
    if (substr_count($s, $a) !== 1) return 'De afzender van het postvak kon niet worden aangepast.';
    return schrijf(VAK, str_replace($a, $b, $s)) ? 'De afzender van het postvak is hersteld.' : 'Het postvak kon niet worden opgeslagen.';
}

// Hooguit eens per halve minuut
$slot = @fopen(sys_get_temp_dir() . '/ropuit-bijwerken-' . md5(__DIR__), 'c+');
if (!$slot) $regels = ['De server kan nu niets bewaren.'];
elseif (!flock($slot, LOCK_EX | LOCK_NB) || time() - (int)stream_get_contents($slot) < 30) $regels = ['Er is net al gekeken. Wacht een halve minuut en ververs dan deze pagina.'];
else {
    ftruncate($slot, 0); rewind($slot); fwrite($slot, (string)time()); fflush($slot);
    $regels = [bladBijwerken(), vakHerstellen()];
}
?><!DOCTYPE html>
<html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>RopUit bijwerken</title>
<style>body{margin:0;background:#123f7a;color:#0f2747;font:20px/1.5 Verdana,sans-serif}main{max-width:640px;margin:auto;padding:18px 14px}h1{color:#fff}p{background:#fff;border-radius:16px;padding:18px;margin:0 0 14px}a{color:#fff}</style></head>
<body><main><h1>RopUit bijwerken</h1><?php foreach ($regels as $r) echo '<p>' . htmlspecialchars($r, ENT_QUOTES, 'UTF-8') . '</p>'; ?>
<p>Versie: <?= substr((string)@sha1_file(BLAD), 0, 8) ?></p><a href="./">Naar RopUit</a></main></body></html>
