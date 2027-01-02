<?php
// RopUit bijwerken. Open deze pagina en de website haalt zelf de nieuwste index.html en de nieuwste programma's (.php) op van GitHub.
// Het adres staat vast, dus er kan nooit iets anders worden opgehaald. Lukt het niet, dan blijft de oude versie staan.
// Van elk programma dat wordt vervangen, blijft de vorige versie bewaard in de map ropuit-vorige, buiten de website.
// Zet ook eenmalig de afzender van het postvak goed (een adres op regiobrief.nl, anders weigeren mailboxen de mail).
declare(strict_types=1);
ini_set('display_errors', '0');
const BLAD = __DIR__ . '/index.html';
const VAK = __DIR__ . '/postvak.php';
const LIJST = 'https://api.github.com/repos/annemartini/ropuit/contents/?ref=main';
const RUW = 'https://raw.githubusercontent.com/annemartini/ropuit/';
const VORIGE = __DIR__ . '/../ropuit-vorige';
const BRON = ['https://api.github.com/repos/annemartini/ropuit/contents/index.html?ref=main', 'https://raw.githubusercontent.com/annemartini/ropuit/main/index.html'];
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');

function schrijf(string $pad, string $s): bool {
    $n = $pad . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($n, $s) !== strlen($s) || !@chmod($n, 0644) || !@rename($n, $pad)) { @unlink($n); return false; }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($pad, true);
    return true;
}
function haal(string $u, string $soort = 'application/vnd.github.raw+json'): array {
    if (!function_exists('curl_init')) return ['', 'curl ontbreekt op de server'];
    $c = curl_init($u);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => 'ropuit.regiobrief.nl', CURLOPT_HTTPHEADER => ["Accept: $soort"]]);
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
// Programma's: alleen .php-bestanden uit de hoofdmap op GitHub, alleen als ze nieuw zijn, heel zijn aangekomen en geen taalfout hebben.
function programmasBijwerken(): array {
    [$s, $f] = haal(LIJST, 'application/vnd.github+json'); $l = json_decode($s, true);
    if (!is_array($l) || !array_is_list($l)) return ["De programma's konden nu niet worden bekeken ($f). Er is niets veranderd."];
    if (!is_dir(VORIGE) && !@mkdir(VORIGE, 0700, true)) return ["De programma's: de map voor de vorige versies kan niet worden gemaakt. Er is niets veranderd."];
    $pad = VORIGE . '/versies.json'; $v = json_decode((string)@file_get_contents($pad), true) ?: []; $uit = []; $n = 0;
    foreach ($l as $x) {
        $naam = (string)($x['name'] ?? ''); $sha = (string)($x['sha'] ?? '');
        if (($x['type'] ?? '') !== 'file' || !preg_match('/^[a-z][a-z0-9-]{1,30}\.php$/', $naam) || !preg_match('/^[a-f0-9]{40}$/', $sha)) continue;
        $n++; if (($v[$naam] ?? '') === $sha && is_file(__DIR__ . "/$naam")) continue;
        [$s, $f] = haal("https://api.github.com/repos/annemartini/ropuit/contents/$naam?ref=main"); if ($s === '') [$s, $f] = haal(RUW . "main/$naam");
        if ($s === '' || sha1('blob ' . strlen($s) . "\0" . $s) !== $sha) { $uit[] = "$naam: niet goed aangekomen. De oude versie staat er nog."; continue; }
        try { if (!str_starts_with($s, "<?php\n// RopUit")) throw new Exception(); token_get_all($s, TOKEN_PARSE); } catch (Throwable $e) { $uit[] = "$naam: het nieuwe bestand klopt niet. De oude versie staat er nog."; continue; }
        $doel = __DIR__ . "/$naam"; $oud = is_file($doel) ? (string)file_get_contents($doel) : null;
        if ($oud !== $s) {
            if ($oud !== null && !schrijf(VORIGE . "/$naam.txt", $oud)) { $uit[] = "$naam: de vorige versie kon niet worden bewaard. Er is niets veranderd."; continue; }
            if (!schrijf($doel, $s)) { $uit[] = "$naam: kon niet worden opgeslagen. De oude versie staat er nog."; continue; }
            $uit[] = "$naam: bijgewerkt.";
        }
        $v[$naam] = $sha; schrijf($pad, (string)json_encode($v));
    }
    return $uit ?: ["De programma's zijn al de nieuwste versie ($n op GitHub)."];
}
function vakHerstellen(): string {
    $s = (string)@file_get_contents(VAK);
    if ($s === '') return 'Het postvak is niet gevonden.';
    $a = '$van = "postvak@$host";'; $b = '$van = ($GLOBALS[\'t\'][\'laposta\'][\'afzender\'] ?? \'\') ?: \'ropuit@regiobrief.nl\';';
    if (strpos($s, $b) !== false) return 'De afzender van het postvak staat goed.';
    if (substr_count($s, $a) !== 1) return 'De afzender van het postvak kon niet worden aangepast.';
    return schrijf(VAK, str_replace($a, $b, $s)) ? 'De afzender van het postvak is hersteld.' : 'Het postvak kon niet worden opgeslagen.';
}

// Wie nog niet is ingelogd, gaat naar het inlogscherm met de code per mail in plaats van het oude wachtwoord.
// Nood: achter het adres ?wachtwoord=1 typen, dan komt het oude scherm terug.
function codeInloggen(string $blad, string $naam, string $p): string {
    $pad = __DIR__ . '/' . $blad; $s = (string)@file_get_contents($pad);
    if ($s === '') return "$naam: niet gevonden.";
    if (strpos($s, '// code-inlog') !== false) return "$naam: inloggen met een code staat goed.";
    $a = "\nsession_start();\n";
    if (!is_file(__DIR__ . '/samen.php') || substr_count($s, $a) !== 1 || strpos($s, "session_name('ropuitbeheer')") === false) return "$naam: kon niet worden aangepast. Er is niets veranderd.";
    $n = str_replace($a, $a . "if (\$_SERVER['REQUEST_METHOD'] === 'GET' && empty(\$_SESSION['wie']) && !isset(\$_GET['wachtwoord'])) { header('Cache-Control: no-store'); header('Location: samen.php?p=$p', true, 302); exit; } // code-inlog\n", $s);
    $n = str_replace("session_destroy(); header('Location: $blad'", "session_destroy(); header('Location: ./'", $n);
    try { token_get_all($n, TOKEN_PARSE); } catch (Throwable $e) { return "$naam: kon niet worden aangepast. Er is niets veranderd."; }
    return schrijf($pad, $n) ? "$naam: je logt nu in met een code per mail." : "$naam: kon niet worden opgeslagen.";
}

// De sponsorpagina gebruikt dezelfde inlog met een code.
function sponsorInloggen(): string {
    $pad = __DIR__ . '/samen.php'; $s = (string)@file_get_contents($pad);
    if (!is_file(__DIR__ . '/sponsor.php')) return 'Sponsors: sponsor.php staat er nog niet.';
    if (strpos($s, "'sponsor.php'") !== false) return 'Sponsors: inloggen met een code staat goed.';
    $n = preg_replace("/(const DOORLOOP = \[[^\]]*?),?\s*\];/", "$1, 'sponsors' => 'sponsor.php'];", $s, -1, $a);
    $n = str_replace("'postvak', 'tips', 'cijfers'], true)", "'postvak', 'tips', 'cijfers', 'sponsors'], true)", (string)$n, $c);
    try { if ($a !== 1 || $c !== 1) throw new Exception(); token_get_all($n, TOKEN_PARSE); } catch (Throwable $e) { return 'Sponsors: inloggen kon niet worden gekoppeld. Er is niets veranderd.'; }
    return schrijf($pad, $n) ? 'Sponsors: je logt in met een code per mail.' : 'Sponsors: kon niet worden opgeslagen.';
}

// Hooguit eens per halve minuut
$slot = @fopen(sys_get_temp_dir() . '/ropuit-bijwerken-' . md5(__DIR__), 'c+');
if (!$slot) $regels = ['De server kan nu niets bewaren.'];
elseif (!flock($slot, LOCK_EX | LOCK_NB) || time() - (int)stream_get_contents($slot) < 30) $regels = ['Er is net al gekeken. Wacht een halve minuut en ververs dan deze pagina.'];
else {
    ftruncate($slot, 0); rewind($slot); fwrite($slot, (string)time()); fflush($slot);
    $regels = [bladBijwerken(), ...programmasBijwerken(), vakHerstellen(), codeInloggen('postvak.php', 'Postvak', 'postvak'), codeInloggen('beheer.php', 'Tips en foto’s', 'tips'), codeInloggen('cijfers.php', 'Cijfers', 'cijfers'), sponsorInloggen()];
}
?><!DOCTYPE html>
<html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>RopUit bijwerken</title>
<style>body{margin:0;background:#123f7a;color:#0f2747;font:20px/1.5 Verdana,sans-serif}main{max-width:640px;margin:auto;padding:18px 14px}h1{color:#fff}p{background:#fff;border-radius:16px;padding:18px;margin:0 0 14px}a{color:#fff}</style></head>
<body><main><h1>RopUit bijwerken</h1><?php foreach ($regels as $r) echo '<p>' . htmlspecialchars($r, ENT_QUOTES, 'UTF-8') . '</p>'; ?>
<p>Versie: <?= substr((string)@sha1_file(BLAD), 0, 8) ?></p><a href="./">Naar RopUit</a></main></body></html>
