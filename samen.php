<?php
// RopUit, Samen gaan: het afgeschermde deel, op uitnodiging. Alleen wie de beheerder uitnodigt en zelf ja zegt, ziet oproepen, namen, foto's en nummers.
// Inloggen gaat zonder wachtwoord: een code of knop in de mail. De beheerder logt net zo in, met het adres hieronder.
// Alle gegevens staan buiten public_html. Dit bestand bevat zelf geen geheimen.
declare(strict_types=1);
ini_set('display_errors', '0');
date_default_timezone_set('Europe/Amsterdam');
const MAP = __DIR__ . '/../ropuit-samen';
const BEHEER = 'info@regiobrief.nl';
const SITE = 'https://ropuit.regiobrief.nl/';
const KOEK = '__Host-ropuit';
const DASHBOARD = 'https://claude.ai/artifact/QQzmPxtAjKiHmBh12zUrQU'; // alleen de beheerder krijgt deze link te zien

function stop(int $c, string $t): never { http_response_code($c); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); exit($t); }
function gegevens(?callable $f = null): array {
    if (!is_dir(MAP . '/foto') && !@mkdir(MAP . '/foto', 0700, true) && !is_dir(MAP . '/foto')) stop(500, 'De opslag is niet bereikbaar.');
    $slot = fopen(MAP . '/slot', 'c');
    if (!$slot || !flock($slot, $f ? LOCK_EX : LOCK_SH)) stop(500, 'De opslag is bezet. Probeer het zo nog eens.');
    $pad = MAP . '/samen.json'; $d = ['leden' => [], 'oproepen' => [], 'voor' => [], 'logins' => [], 'sessies' => [], 'druk' => [], 'zout' => '', 'teksten' => [], 'gaan' => [], 'aanvragen' => []];
    if (is_file($pad)) { $x = json_decode((string)file_get_contents($pad), true); if (!is_array($x)) stop(500, 'De gegevens zijn niet leesbaar.'); $d = $x + $d; }
    if ($f) {
        $nu = time();
        if ($d['zout'] === '') $d['zout'] = bin2hex(random_bytes(16));
        if (!array_filter($d['leden'], fn($l) => $l['mail'] === BEHEER)) $d['leden'][nieuwId()] = ['naam' => 'Anne', 'plaats' => 'Zuidhorn', 'mail' => BEHEER, 'tel' => '06 - 2348 0007', 'ja' => $nu, 'foto' => 0, 'post' => true];
        // Opruimen: verlopen logins, oproepen van gisteren, oude voordrachten
        $d['logins'] = array_filter($d['logins'], fn($l) => $l['tot'] > $nu);
        $d['sessies'] = array_filter($d['sessies'], fn($s) => $s['tot'] > $nu && isset($d['leden'][$s['lid']]));
        $d['oproepen'] = array_filter($d['oproepen'], fn($o) => $o['tot'] > $nu && isset($d['leden'][$o['van']]));
        // Ik ga: per uitje wie er gaat. De dag na het uitje verdwijnt alles vanzelf.
        foreach ($d['gaan'] as $i => $u) $d['gaan'][$i]['wie'] = array_filter($u['wie'], fn($k) => isset($d['leden'][$k]), ARRAY_FILTER_USE_KEY);
        $d['gaan'] = array_filter($d['gaan'], fn($u) => $u['tot'] > $nu && $u['wie']);
        $d['aanvragen'] = array_filter($d['aanvragen'], fn($a) => $a['tijd'] > $nu - 60 * 86400);
        unset($d['vragen']); $d['voor'] = array_filter($d['voor'], fn($v) => $v['tijd'] > $nu - 60 * 86400 && isset($d['leden'][$v['van']]));
        if ($f($d) !== false) {
            $s = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (file_put_contents("$pad.nieuw", $s) !== strlen($s) || !@chmod("$pad.nieuw", 0600) || !rename("$pad.nieuw", $pad)) stop(500, 'Bewaren is niet gelukt.');
        }
    }
    flock($slot, LOCK_UN);
    return $d;
}
function nieuwId(): string { return 'a' . bin2hex(random_bytes(7)); }
function hasj(string $s): string { return hash('sha256', $s); }
// Telt pogingen. Het IP-adres zelf wordt niet bewaard.
function teVaak(array &$d, string $soort, string $wie, int $max, int $sec): bool {
    $nu = time(); $d['druk'] = array_values(array_filter($d['druk'], fn($x) => $x[2] > $nu - 86400));
    $k = substr(hash_hmac('sha256', $wie, $d['zout'] . date('Ymd')), 0, 20);
    if (count(array_filter($d['druk'], fn($x) => $x[0] === $k && $x[1] === $soort && $x[2] > $nu - $sec)) >= $max) return true;
    $d['druk'][] = [$k, $soort, $nu]; return false;
}
$POST_UIT = [];
// De teksten van de mails. De beheerder kan ze aanpassen; dan staat zijn versie in de gegevens en blijft dit het origineel.
// Per mail: naam, wanneer hij gaat, onderwerp, tekst, woorden die erin moeten blijven, woorden die ingevuld worden.
const WOORD = ['naam' => 'de naam van wie de mail krijgt', 'wie' => 'de naam van de ander', 'plaats' => 'de woonplaats van de ander', 'uitje' => 'waar de oproep over gaat', 'link' => 'de link waarmee iemand meteen binnenkomt', 'code' => 'de code van 6 cijfers', 'pagina' => 'het adres van Samen gaan', 'mail' => 'het mailadres van wie de mail krijgt', 'nummer' => 'het telefoonnummer van de ander', 'bericht' => 'wat de ander zegt', 'anderen' => 'wie er nog meer gaan, of een tip als er niemand anders gaat'];
const TEKSTEN = [
    'uitnodiging' => ['De uitnodiging', 'Gaat naar iemand die jij uitnodigt.', 'Uitnodiging van Anne: samen op stap', "Hallo,\n\nAnne Martini nodigt je uit voor Samen gaan. Dat is een klein groepje bekenden dat elkaar meevraagt voor een uitje.\n\nDoe je mee? Tik dan hierop:\n{link}\n\nJe vult daar je naam, je woonplaats en je telefoonnummer in. Een wachtwoord is niet nodig. De link werkt twee weken en is alleen voor jou.\n\nBewaar deze mail. Later opnieuw inloggen, of op een ander toestel? Ga dan naar:\n{pagina}\nVul daar dit mailadres in: {mail}\n\nWil je niet meedoen? Dan hoef je niets te doen.\n\nVragen? Bel of app Anne: 06 - 2348 0007.", ['link'], ['link', 'pagina', 'mail']],
    'voordracht' => ['De uitnodiging na een voordracht', 'Gaat naar iemand die een deelnemer heeft voorgedragen, als jij hem uitnodigt.', '{wie} dacht aan jou: samen op stap', "Hallo {naam},\n\n{wie} vertelde dat jij het misschien leuk vindt om samen op stap te gaan. Daarom nodig ik je graag uit voor Samen gaan. Dat is een klein groepje bekenden dat elkaar meevraagt voor een uitje.\n\nDoe je mee? Tik dan hierop:\n{link}\n\nJe vult daar je naam, je woonplaats en je telefoonnummer in. Een wachtwoord is niet nodig. De link werkt twee weken en is alleen voor jou.\n\nBewaar deze mail. Later opnieuw inloggen, of op een ander toestel? Ga dan naar:\n{pagina}\nVul daar dit mailadres in: {mail}\n\nWil je niet meedoen? Dan hoef je niets te doen.\n\nVragen? Bel of app Anne Martini: 06 - 2348 0007.", ['link'], ['naam', 'wie', 'link', 'pagina', 'mail']],
    'oproep' => ['Er is een nieuwe oproep', 'Gaat naar alle deelnemers als iemand een oproep plaatst.', '{wie} vraagt: wie gaat er mee?', "Hallo {naam},\n\n{wie} uit {plaats} heeft een oproep geplaatst: {uitje}.\n\nGa je mee? Kijk op:\n{pagina}\n\nWil je deze mails niet meer? Zet ze dan uit bij Mijn gegevens.", ['pagina'], ['naam', 'wie', 'plaats', 'uitje', 'pagina']],
    'mee' => ['Iemand gaat mee', 'Gaat naar wie de oproep plaatste.', '{wie} gaat met je mee', "Hallo {naam},\n\nLeuk nieuws: {wie} uit {plaats} gaat met je mee naar: {uitje}.\n\nJij neemt nu contact op om af te spreken. Bel of app {wie}:\n{nummer}\n\nSpreek samen af hoe laat jullie gaan, waar jullie elkaar zien en wie er rijdt.\n\nJe oproep vind je hier:\n{pagina}", ['wie', 'nummer'], ['naam', 'wie', 'plaats', 'uitje', 'nummer', 'pagina']],
    'nietmee' => ['Iemand gaat toch niet mee', 'Gaat naar wie de oproep plaatste.', '{wie} gaat toch niet mee', "Hallo {naam},\n\n{wie} gaat toch niet mee naar: {uitje}.\n\nJe oproep blijft gewoon staan.", ['wie'], ['naam', 'wie', 'uitje']],
    'zegt' => ['Iemand zegt iets tegen je', 'Gaat naar een deelnemer die op Ik ga heeft getikt, als een ander op het gezichtje tikt.', '{wie} zegt iets tegen je', "Hallo {naam},\n\n{wie} uit {plaats} zag dat jij gaat naar: {uitje}.\n\n{wie} zegt:\n{bericht}\n\nWil je reageren? Bel of app {wie}:\n{nummer}\n\nBekijk wie er nog meer gaan:\n{pagina}", ['wie', 'bericht', 'nummer'], ['naam', 'wie', 'plaats', 'uitje', 'bericht', 'nummer', 'pagina']],
    'gezelschap' => ['Iemand gaat en zoekt gezelschap', 'Gaat naar alle deelnemers als iemand na Ik ga kiest voor: stuur alle deelnemers een berichtje.', '{wie} gaat op stap. Ga je mee?', "Hallo {naam},\n\n{wie} uit {plaats} gaat naar: {uitje}.\n\n{wie} zegt:\n{bericht}\n\nLijkt het je wat? Tik hier op het gezichtje van {wie} en stuur een berichtje:\n{pagina}\n\nWil je deze mails niet meer? Zet ze dan uit bij Mijn gegevens.", ['pagina'], ['naam', 'wie', 'plaats', 'uitje', 'bericht', 'pagina']],
    'herinnering' => ['Nog niemand heeft gereageerd', 'Gaat een of twee dagen voor het uitje naar wie gezelschap zocht en nog niets heeft gehoord.', 'Je gaat binnenkort op stap', "Hallo {naam},\n\nBinnenkort ga je naar: {uitje}.\n\nEr heeft nog niemand op je gereageerd. {anderen}\n\nBekijk het uitje hier:\n{pagina}", ['pagina'], ['naam', 'uitje', 'anderen', 'pagina']],
    'code' => ['De code om in te loggen', 'Gaat naar een deelnemer die opnieuw inlogt.', 'Je code voor RopUit: {code}', "Hallo {naam},\n\nJe code om in te loggen is:\n\n{code}\n\nTyp deze code in op de pagina die je open hebt staan.\n\nIs die pagina weg? Tik dan hierop:\n{link}\n\nDe code werkt een uur. Heb je hier niet om gevraagd? Dan hoef je niets te doen. Geef de code nooit aan iemand anders.", ['code', 'link'], ['naam', 'code', 'link']],
    'groet' => ['De afsluiting', 'Staat onder elke mail.', '', "Groet,\nRopUit, van de Regiobrief\n" . SITE, [], []],
];
function tekstVan(string $k): array { $e = $GLOBALS['D']['teksten'][$k] ?? null; return $e ? [$e['o'], $e['t']] : [TEKSTEN[$k][2], TEKSTEN[$k][3]]; }
function mailen(string $naar, string $onderwerp, string $tekst): void { $GLOBALS['POST_UIT'][] = [$naar, $onderwerp, $tekst . "\n\n" . tekstVan('groet')[1]]; }
// Maakt onderwerp en tekst. Met 'aanhef' komt die in plaats van de eerste regel, met 'zin' komt er een eigen zinnetje onder.
function briefTekst(string $k, array $w): array {
    [$o, $t] = tekstVan($k); if ($k === 'mee' && !str_contains($t, '{nummer}')) $t .= "\n\nHet nummer van {wie}: {nummer}"; // ook in een eerder aangepaste tekst
    $a = (string)($w['aanhef'] ?? ''); $z = (string)($w['zin'] ?? '');
    if ($a !== '' || $z !== '') {
        $eerste = preg_match('/^[^\n]{1,60},[ \t]*(\n+|$)/u', $t, $m) ? rtrim($m[0]) : ''; $rest = $eerste === '' ? $t : ltrim(substr($t, strlen($m[0])), "\n");
        if ($a !== '') { $eerste = '{aanhef}'; if (!preg_match('/[,.!?:]$/u', $a)) $w['aanhef'] = $a . ','; }
        $t = implode("\n\n", array_filter([$eerste, $z === '' ? '' : '{zin}', $rest], fn($x) => $x !== ''));
    }
    $v = []; foreach ($w as $x => $b) $v['{' . $x . '}'] = (string)$b;
    if (($w['naam'] ?? '') === '') { $o = str_replace(' {naam}', '', $o); $t = str_replace(' {naam}', '', $t); }
    return [strtr($o, $v), strtr($t, $v)];
}
function brief(string $naar, string $k, array $w): void { mailen($naar, ...briefTekst($k, $w)); }
function verstuur(): void {
    foreach ($GLOBALS['POST_UIT'] as [$n, $o, $t]) @mail($n, '=?UTF-8?B?' . base64_encode($o) . '?=', chunk_split(base64_encode($t)),
        'From: RopUit <' . BEHEER . ">\r\nMIME-Version: 1.0\r\nAuto-Submitted: auto-generated\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64", '-f' . BEHEER);
    $GLOBALS['POST_UIT'] = [];
}
function koekje(string $n, string $v, int $tot): void { setcookie($n, $v, ['expires' => $tot, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']); }
function naar(string $p = ''): never {
    header('Cache-Control: no-store'); header('Location: samen.php' . $p, true, 303);
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    verstuur(); exit;
}
$h = fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$p = function (string $k, int $max = 200): string {
    $v = $_POST[$k] ?? ''; if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) return '';
    return mb_substr(trim((string)preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $v)), 0, $max);
};
$g = function (string $k, int $max = 120): string {
    $v = $_GET[$k] ?? ''; if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) return '';
    return mb_substr(trim((string)preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $v)), 0, $max);
};
$cijfers = fn(string $t): string => (string)preg_replace('/\D/', '', $t);
$int = function (string $t) use ($cijfers): string { $n = $cijfers($t); return str_starts_with($n, '0031') ? substr($n, 2) : (str_starts_with($n, '31') ? $n : '31' . ltrim($n, '0')); };
$goedTel = fn(string $t): bool => preg_match('/^[0-9 +()\-]+$/', $t) === 1 && strlen($cijfers($t)) >= 10 && strlen($cijfers($t)) <= 13;
$goedMail = fn(string $m): bool => strlen($m) <= 120 && filter_var($m, FILTER_VALIDATE_EMAIL) !== false;
$datum = fn(string $s): string => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && $s >= date('Y-m-d') && $s <= date('Y-m-d', time() + 400 * 86400) ? $s : '';
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$VERVOER = ['', 'Ik heb 1 plek in de auto', 'Ik heb 2 plekken in de auto', 'Ik heb 3 plekken in de auto', 'Ik zoek iemand met een auto'];

// Wie is er binnen?
$sleutel = (string)($_COOKIE[KOEK] ?? ''); $D = gegevens(); $S = $sleutel !== '' ? ($D['sessies'][hasj($sleutel)] ?? null) : null;
if ($S && ($S['tot'] < time() || !isset($D['leden'][$S['lid']]))) $S = null;
$ik = $S ? $S['lid'] : ''; $IK = $S ? $D['leden'][$ik] : null; $baas = $IK && $IK['mail'] === BEHEER; $doetMee = $IK && !empty($IK['ja']);

// --- Ik ga ---
const ZEG = ['Gezellig als er iemand meegaat. Vraag me gerust!', 'Ik ga liever niet alleen', 'Ik heb plek in de auto', 'Ik zoek iemand met een auto', 'Ik hoop je daar te zien'];
const VOLGORDE = [4, 0, 1, 2, 3];
const VERVOLG = ['Gezellig! Hoe wil je het doen?', 'Dan zoeken we iemand die met je meegaat', 'Fijn! Wie mag er met je meerijden?', 'Dan zoeken we iemand die je kan meenemen'];
function uitjeId(string $wat, string $datum): string { return 'u' . substr(hasj(mb_strtolower($wat) . '|' . $datum), 0, 16); }
function opsomming(array $n): string { $n = array_values($n); $l = array_pop($n); return $n ? implode(', ', $n) . ' en ' . $l : (string)$l; }
// Korte zinnen om tegen iemand te zeggen. Welke er staan, hangt af van wat jullie allebei hebben gekozen.
function zinnen(array $u, string $ik, string $wie): array {
    $mij = $u['wie'][$ik]['z'] ?? null; $z = $u['wie'][$wie]['z'] ?? -1;
    return [($mij === null ? 'ook' : 'leuk') => $mij === null ? 'Wat leuk dat jij gaat. Ik ga ook!' : 'Wat leuk, jij gaat ook!', 'samen' => 'Zullen we samen gaan?'] + ($z === 2 || $mij === 3 ? ['mag' => 'Mag ik met je meerijden?'] : []) + ($z === 3 || $mij === 2 ? ['kan' => 'Je kunt wel met mij meerijden.'] : []);
}
// Zoekt iemand gezelschap en heeft niemand gereageerd? Dan gaat er kort van tevoren een keer een vriendelijke mail uit. Loopt mee met gewone bezoeken, tussen 9 en 20 uur.
function herinner(): void {
    $uur = (int)date('G'); if ($uur < 9 || $uur >= 20) return; $van = date('Y-m-d', time() + 86400); $tot = date('Y-m-d', time() + 2 * 86400);
    $moet = fn(array $u, array $w): bool => $u['datum'] >= $van && $u['datum'] <= $tot && $w['z'] >= 0 && $w['z'] < 4 && empty($w['her']) && empty($w['reactie']) && $w['tijd'] < time() - 20 * 3600;
    $ja = false; foreach ($GLOBALS['D']['gaan'] as $u) foreach ($u['wie'] as $w) $ja = $ja || $moet($u, $w);
    if (!$ja) return; $post = [];
    gegevens(function (&$d) use ($moet, &$post) { foreach ($d['gaan'] as $i => $u) foreach ($u['wie'] as $k => $w) if ($moet($u, $w)) {
        $d['gaan'][$i]['wie'][$k]['her'] = time(); $n = array_map(fn($x) => $d['leden'][$x]['naam'], array_diff(array_keys($u['wie']), [$k]));
        $post[] = [$d['leden'][$k], $u['wat'] . ', ' . $u['wanneer'], $i, $n ? opsomming($n) . (count($n) > 1 ? ' gaan' : ' gaat') . ' ook. Vraag gerust of jullie samen kunnen gaan.' : (empty($w['post']) ? 'Je kunt alle deelnemers nog een berichtje sturen.' : 'Misschien wil iemand uit je familie of een van je buren wel mee.')];
    } });
    foreach ($post as [$l, $wat, $i, $t]) brief($l['mail'], 'herinnering', ['naam' => $l['naam'], 'uitje' => $wat, 'anderen' => $t, 'pagina' => SITE . "samen.php?u=$i"]);
}

if (isset($_GET['stand'])) {
    header('Content-Type: application/json'); header('Cache-Control: no-store'); $uit = ['ok' => function_exists('imagecreatefromjpeg') && function_exists('mail'), 'lid' => (bool)$doetMee, 'versie' => 13];
    if ($doetMee) {
        $uit += ['naam' => $IK['naam'], 'zegel' => $S['zegel'], 'gaan' => []];
        foreach ($D['gaan'] as $i => $u) if ($u['tot'] > time()) { $w = []; foreach ($u['wie'] as $k => $x) if (isset($D['leden'][$k])) $w[] = ['id' => $k, 'naam' => $D['leden'][$k]['naam'], 'foto' => (int)$D['leden'][$k]['foto'], 'zegt' => $x['z'] >= 0, 'ik' => $k === $ik]; if ($w) $uit['gaan'][] = ['id' => $i, 'wat' => $u['wat'], 'datum' => $u['datum'], 'wie' => $w]; }
    }
    echo json_encode($uit + ($baas ? ['beheer' => DASHBOARD] : []));
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    herinner(); verstuur(); exit;
}

// Een foto, alleen voor deelnemers
if (isset($_GET['foto'])) {
    $id = $g('foto', 20);
    if (!$doetMee || !preg_match('/^a[a-f0-9]{14}$/', $id) || (empty($D['leden'][$id]['ja']) && !$baas) || !is_file(MAP . "/foto/$id.jpg")) stop(404, 'Niet gevonden');
    header('Content-Type: image/jpeg'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile(MAP . "/foto/$id.jpg"); exit;
}

function inloggen(string $lid): void {
    $s = bin2hex(random_bytes(32));
    gegevens(function (&$d) use ($s, $lid) { $d['sessies'][hasj($s)] = ['lid' => $lid, 'tot' => time() + 180 * 86400, 'zegel' => bin2hex(random_bytes(16)), 'meld' => '']; });
    koekje(KOEK, $s, time() + 180 * 86400);
}
function wegMet(array &$d, string $id): void {
    unset($d['leden'][$id]);
    $d['oproepen'] = array_filter($d['oproepen'], fn($o) => $o['van'] !== $id);
    foreach ($d['oproepen'] as &$o) $o['mee'] = array_values(array_diff($o['mee'], [$id])); unset($o);
    $d['voor'] = array_filter($d['voor'], fn($v) => $v['van'] !== $id);
    foreach ($d['gaan'] as $i => $u) { unset($d['gaan'][$i]['wie'][$id]); if (!$d['gaan'][$i]['wie']) unset($d['gaan'][$i]); }
    $d['sessies'] = array_filter($d['sessies'], fn($s) => $s['lid'] !== $id); $d['logins'] = array_filter($d['logins'], fn($l) => $l['lid'] !== $id);
    @unlink(MAP . "/foto/$id.jpg");
}
$meld = function (string $t) use ($sleutel): void { gegevens(function (&$d) use ($t, $sleutel) { if (isset($d['sessies'][hasj($sleutel)])) $d['sessies'][hasj($sleutel)]['meld'] = $t; }); };
// Welke mail een genodigde krijgt, en wat erin wordt ingevuld.
$uitnodiging = fn(array $l, string $link): array => [empty($l['via']) ? 'uitnodiging' : 'voordracht', ['naam' => $l['naam'], 'wie' => $l['via'] ?? '', 'link' => $link, 'pagina' => SITE . 'samen.php', 'mail' => $l['mail'], 'aanhef' => $l['aanhef'] ?? '', 'zin' => $l['zin'] ?? '']];
$uitnodigen = function (string $id) use ($uitnodiging): void {
    $link = bin2hex(random_bytes(32)); $m = ''; $l = [];
    gegevens(function (&$d) use ($id, $link, &$m, &$l) {
        if (!isset($d['leden'][$id])) return false; $l = $d['leden'][$id]; $m = $l['mail'];
        $d['logins'] = array_filter($d['logins'], fn($l) => $l['lid'] !== $id);
        $d['logins'][nieuwId()] = ['lid' => $id, 'link' => hasj($link), 'code' => '', 'koek' => '', 'tot' => time() + 14 * 86400, 'n' => 0];
    });
    if ($m !== '') brief($m, ...$uitnodiging($l, SITE . "samen.php?in=$link"));
};

// Kwam de beheerder voor een beheerpagina? Dan komt hij daar na het inloggen ook uit.
const DOORLOOP = ['postvak' => 'postvak.php', 'tips' => 'beheer.php', 'cijfers' => 'cijfers.php', 'sponsors' => 'sponsor.php'];
$naarBeheer = ''; foreach ([$p('b', 12), $g('b', 12), $g('p', 12) === 'tekst' ? 'teksten' : $g('p', 12)] as $x) if ($naarBeheer === '' && in_array($x, ['beheer', 'teksten', 'postvak', 'tips', 'cijfers', 'sponsors'], true)) $naarBeheer = $x;
$NODIG = null; $fout = ''; $doe = $_SERVER['REQUEST_METHOD'] === 'POST' ? $p('doe', 20) : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bron = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($bron !== '' && preg_replace('~^https?://~', '', $bron) !== ($_SERVER['HTTP_HOST'] ?? '')) stop(403, 'Dat kan alleen via RopUit zelf.');

    // --- Zonder inloggen ---
    // Iemand wil graag meedoen. Dat komt van de voorpagina. Anne ziet het in beheer en beslist zelf of hij een uitnodiging stuurt.
    if ($doe === 'aanmelden') {
        header('Content-Type: application/json'); header('Cache-Control: no-store'); $a = ['naam' => $p('naam', 40), 'plaats' => $p('plaats', 40), 'mail' => mb_strtolower($p('mail')), 'tel' => $p('tel', 20), 'tijd' => time()]; $uit = ['ok' => true];
        if ($p('website') !== '') $a = null;
        elseif ($a['naam'] === '' || $a['plaats'] === '') $uit = ['fout' => 'Vul je naam en je woonplaats in.'];
        elseif (!$goedMail($a['mail'])) $uit = ['fout' => 'Je mailadres klopt niet helemaal. Kijk het nog even na.'];
        elseif ($a['tel'] !== '' && !$goedTel($a['tel'])) $uit = ['fout' => 'Je telefoonnummer klopt niet helemaal. Kijk het nog even na.'];
        else {
            $druk = false; $al = ''; gegevens(function (&$d) use ($a, $ip, &$druk, &$al) {
                if (teVaak($d, 'aanmelden', $ip, 5, 86400) || count($d['aanvragen']) >= 200) { $druk = true; return; }
                foreach ($d['leden'] as $l) if ($l['mail'] === $a['mail']) { $al = empty($l['ja']) ? 'Let op: dit mailadres heeft al een uitnodiging gehad. Stuur die zo nodig nog een keer.' : 'Let op: dit mailadres doet al mee. Misschien lukt het inloggen niet.'; return; }
                $d['aanvragen'] = array_filter($d['aanvragen'], fn($x) => $x['mail'] !== $a['mail']); $d['aanvragen'][nieuwId()] = $a;
            });
            if ($druk) $uit = ['fout' => 'Dat lukt nu even niet. Bel of app Anne: 06 - 2348 0007.'];
            else mailen(BEHEER, "{$a['naam']} uit {$a['plaats']} wil graag meedoen", "Hallo Anne,\n\n{$a['naam']} uit {$a['plaats']} wil graag meedoen met Samen gaan.\n\nMailadres: {$a['mail']}\n" . ($a['tel'] !== '' ? "Telefoon: {$a['tel']}\n" : '') . "\n" . ($al !== '' ? "$al\n\nNaar beheer:\n" : "Uitnodigen of niet? Dat beslis jij hier:\n") . SITE . 'samen.php?p=beheer');
        }
        echo json_encode($uit); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        verstuur(); exit;
    }
    if ($doe === 'mail') {
        $m = mb_strtolower($p('mail'));
        if (!$goedMail($m)) $fout = 'Dit mailadres klopt niet helemaal. Kijk het nog even na.';
        else {
            $koek = bin2hex(random_bytes(16)); $druk = false; $post = null;
            gegevens(function (&$d) use ($m, $ip, $koek, &$druk, &$post) {
                if (teVaak($d, 'mail', $ip, 12, 3600) || teVaak($d, 'mail', $m, 5, 3600)) { $druk = true; return; }
                $lid = array_key_first(array_filter($d['leden'], fn($l) => $l['mail'] === $m));
                if ($lid === null) return;
                $link = bin2hex(random_bytes(32)); $code = (string)random_int(100000, 999999);
                $d['logins'][nieuwId()] = ['lid' => $lid, 'link' => hasj($link), 'code' => hash_hmac('sha256', $code, $d['zout'] . $koek), 'koek' => hasj($koek), 'tot' => time() + 3600, 'n' => 0];
                $post = [$d['leden'][$lid]['naam'], $code, $link];
            });
            if ($druk) $fout = 'Er zijn net al veel mails aangevraagd. Probeer het over een uur nog eens.';
            else {
                if ($post) brief($m, 'code', ['naam' => $post[0], 'code' => $post[1], 'link' => SITE . "samen.php?in={$post[2]}"]);
                koekje('ropuit_code', $koek, time() + 3600); naar('?p=code' . ($naarBeheer ? "&b=$naarBeheer" : ''));
            }
        }
    }
    if ($doe === 'code') {
        $koek = is_string($_COOKIE['ropuit_code'] ?? null) ? $_COOKIE['ropuit_code'] : ''; $c = $cijfers($p('code', 20)); $wie = '';
        gegevens(function (&$d) use ($koek, $c, $ip, &$wie) {
            if ($koek === '' || teVaak($d, 'code', $ip, 20, 3600)) return;
            foreach ($d['logins'] as $i => $l) if (hash_equals($l['koek'], hasj($koek))) {
                if (++$d['logins'][$i]['n'] > 5) { unset($d['logins'][$i]); return; }
                if (hash_equals($l['code'], hash_hmac('sha256', $c, $d['zout'] . $koek))) { $wie = $l['lid']; unset($d['logins'][$i]); }
                return;
            }
        });
        if ($wie !== '') { inloggen($wie); koekje('ropuit_code', '', 1); naar($naarBeheer ? "?p=$naarBeheer" : (isset($_COOKIE['ropuit_wens']) ? '?p=nieuw' : '')); }
        $fout = 'Deze code klopt niet, of hij werkt niet meer. Kijk of het de nieuwste mail is, of vraag een nieuwe code aan.'; $_GET['p'] = 'code';
    }
    if ($doe === 'link') {
        $x = $p('in', 80); $wie = '';
        gegevens(function (&$d) use ($x, &$wie) { foreach ($d['logins'] as $i => $l) if (hash_equals($l['link'], hasj($x))) { $wie = $l['lid']; unset($d['logins'][$i]); } });
        if ($wie !== '') { inloggen($wie); naar(isset($_COOKIE['ropuit_wens']) ? '?p=nieuw' : ''); }
        $fout = 'Deze knop werkt niet meer. Vul hieronder je mailadres in, dan krijg je een nieuwe mail.';
    }

    // --- Ingelogd ---
    if (!in_array($doe, ['mail', 'code', 'link'], true)) {
        if (!$S) naar();
        if (!hash_equals($S['zegel'], $p('zegel', 40))) stop(403, 'Deze pagina is verlopen. Ga terug en ververs de pagina.');
        $id = $p('id', 20);
        if ($doe === 'uit') { gegevens(function (&$d) use ($sleutel) { unset($d['sessies'][hasj($sleutel)]); }); koekje(KOEK, '', 1); naar(); }
        if ($doe === 'ja' && !$doetMee) {
            $n = ['naam' => $p('naam', 40), 'plaats' => $p('plaats', 40), 'tel' => $p('tel', 20)];
            if ($n['naam'] === '' || $n['plaats'] === '') $fout = 'Vul je naam en je woonplaats in.';
            elseif (!$goedTel($n['tel'])) $fout = 'Je telefoonnummer klopt niet helemaal. Kijk het nog even na.';
            else {
                gegevens(function (&$d) use ($ik, $n) { if (isset($d['leden'][$ik])) { $d['leden'][$ik] = $n + ['ja' => time()] + $d['leden'][$ik]; unset($d['leden'][$ik]['aanhef'], $d['leden'][$ik]['zin']); } });
                mailen(BEHEER, "{$n['naam']} doet mee met Samen gaan", "Hallo Anne,\n\n{$n['naam']} uit {$n['plaats']} heeft je uitnodiging aangenomen.\n\nBekijk alle deelnemers:\n" . SITE . 'samen.php?p=beheer');
                $meld('Welkom! Je doet nu mee. Zet er gerust een foto van jezelf bij.'); naar('?p=ik');
            }
        }
        if ($doe === 'stop' && !$baas) { gegevens(function (&$d) use ($ik) { wegMet($d, $ik); }); $wie = $IK['naam'] ?: $IK['mail']; mailen(BEHEER, "$wie doet niet mee met Samen gaan", "Hallo Anne,\n\n$wie doet niet (meer) mee. Alle gegevens zijn verwijderd."); koekje(KOEK, '', 1); naar('?p=weg'); }
        if (!$doetMee && $fout === '') naar();
        if (!$doetMee) $doe = 'ja';
        // --- Ik ga ---
        if ($doe === 'ikga') {
            $w = $p('wat', 100); $dag = $datum($p('datum', 10)); $wn = $p('wanneer', 100); if ($w === '' || $dag === '') naar(); $u = uitjeId($w, $dag); $druk = false;
            gegevens(function (&$d) use ($w, $dag, $wn, $u, $ik, &$druk) {
                if (isset($d['gaan'][$u]['wie'][$ik])) return false; if (teVaak($d, 'ikga', $ik, 40, 86400)) { $druk = true; return; }
                $d['gaan'][$u] ??= ['wat' => $w, 'wanneer' => $wn, 'datum' => $dag, 'tot' => strtotime("$dag 23:59:59"), 'wie' => []];
                $d['gaan'][$u]['wie'][$ik] = ['z' => -1, 'stap' => 1, 'tijd' => time()];
            });
            if ($druk) { $meld('Je hebt vandaag al heel vaak op Ik ga getikt. Morgen kan het weer.'); naar(); } naar("?u=$u");
        }
        if (in_array($doe, ['gakeus', 'gastap', 'ganiet', 'gapost', 'zeg'], true)) {
            $u = $D['gaan'][$id] ?? null; if (!$u) { $meld('Dit uitje is voorbij, of er gaat nu niemand meer heen.'); naar(); }
            $mijn = function (callable $f) use ($id, $ik): void { gegevens(function (&$d) use ($f, $id, $ik) { if (!isset($d['gaan'][$id]['wie'][$ik])) return false; $f($d['gaan'][$id]['wie'][$ik]); }); };
            if ($doe === 'gakeus') { $z = max(0, min(4, (int)$p('z', 1))); $mijn(function (&$w) use ($z) { $w['z'] = $z; $w['stap'] = $z === 4 ? 3 : 2; }); naar("?u=$id"); }
            if ($doe === 'gastap') { $n = $p('s', 1); $mijn(function (&$w) use ($n) { if ($n === '0') $w['z'] = -1; $w['stap'] = $n === '1' ? 1 : 3; }); naar("?u=$id"); }
            if ($doe === 'ganiet') { gegevens(function (&$d) use ($id, $ik) { unset($d['gaan'][$id]['wie'][$ik]); if (empty($d['gaan'][$id]['wie'])) unset($d['gaan'][$id]); }); $meld("Je staat niet meer bij: {$u['wat']}."); naar(); }
            if ($doe === 'gapost') {
                $aan = []; $druk = false; $z = -1; gegevens(function (&$d) use ($id, $ik, &$aan, &$druk, &$z) {
                    if (!isset($d['gaan'][$id]['wie'][$ik])) return false; $w = &$d['gaan'][$id]['wie'][$ik]; if (!empty($w['post']) || $w['z'] < 0 || $w['z'] > 3) { $w['stap'] = 3; return; }
                    if (teVaak($d, 'plaats', $ik, 6, 86400)) { $druk = true; return; } $w['post'] = time(); $w['stap'] = 3; $z = $w['z'];
                    foreach ($d['leden'] as $k => $l) if ($k !== $ik && !empty($l['ja']) && !empty($l['post'])) $aan[] = $l;
                });
                if ($druk) $meld('Je hebt vandaag al veel berichtjes rondgestuurd. Morgen kan het weer.');
                foreach ($aan as $l) brief($l['mail'], 'gezelschap', ['naam' => $l['naam'], 'wie' => $IK['naam'], 'plaats' => $IK['plaats'], 'uitje' => $u['wat'] . ', ' . $u['wanneer'], 'bericht' => ZEG[$z], 'pagina' => SITE . "samen.php?u=$id"]);
                naar("?u=$id");
            }
            $w = $p('wie', 20); if ($w === $ik || !isset($u['wie'][$w], $D['leden'][$w])) { $meld('Deze deelnemer gaat toch niet.'); naar("?u=$id"); }
            $zin = $p('zin', 8); $t = $zin !== '' ? (zinnen($u, $ik, $w)[$zin] ?? '') : $p('tekst', 300);
            if ($t === '') { $fout = 'Typ eerst wat je wilt zeggen.'; $_GET['u'] = $id; $_GET['wie'] = $w; }
            else {
                $druk = false; gegevens(function (&$d) use ($id, $ik, $w, $zin, &$druk) {
                    if (teVaak($d, 'zeg', $ik, 20, 86400)) { $druk = true; return; } if (!isset($d['gaan'][$id]['wie'][$w])) return;
                    $d['gaan'][$id]['wie'][$w]['reactie'] = time(); if ($zin === 'ook' && !isset($d['gaan'][$id]['wie'][$ik])) $d['gaan'][$id]['wie'][$ik] = ['z' => -1, 'stap' => 3, 'tijd' => time()];
                    if (isset($d['gaan'][$id]['wie'][$ik])) { $x = &$d['gaan'][$id]['wie'][$ik]; if ($x['stap'] === 2) $x['stap'] = 3; $x['vroeg'] = array_values(array_unique([...($x['vroeg'] ?? []), $w])); }
                });
                $l = $D['leden'][$w];
                if ($druk) $meld('Je hebt vandaag al veel berichtjes gestuurd. Morgen kan het weer.');
                else { brief($l['mail'], 'zegt', ['naam' => $l['naam'], 'wie' => $IK['naam'], 'plaats' => $IK['plaats'], 'uitje' => $u['wat'] . ', ' . $u['wanneer'], 'bericht' => $t, 'nummer' => $IK['tel'], 'pagina' => SITE . "samen.php?u=$id"]); $meld("{$l['naam']} krijgt een mail met je berichtje en je telefoonnummer, en kan je bellen of appen." . ($zin === 'ook' ? ' Jij staat nu ook bij de gezichtjes.' : '')); }
                naar("?u=$id");
            }
        }
        if ($doe === 'plaats') {
            $o = ['van' => $ik, 'soort' => $p('soort') === '2' ? 2 : 1, 'wat' => $p('wat', 100), 'wanneer' => $p('wanneer', 100), 'datum' => $datum($p('datum', 10)), 'vervoer' => max(0, min(4, (int)$p('vervoer', 2))), 'mee' => [], 'tijd' => time()];
            if ($o['wat'] === '' || ($o['wanneer'] === '' && $o['datum'] === '')) { $fout = 'Vul nog even in waar je heen wilt en wanneer.'; $_GET['p'] = 'nieuw'; }
            else {
                $o['tot'] = $o['datum'] !== '' ? strtotime($o['datum'] . ' 23:59:59') : time() + 45 * 86400; $druk = false; $aan = [];
                gegevens(function (&$d) use ($o, $ik, &$druk, &$aan) {
                    if (teVaak($d, 'plaats', $ik, 6, 86400)) { $druk = true; return; }
                    $d['oproepen'][nieuwId()] = $o; foreach ($d['leden'] as $k => $l) if ($k !== $ik && !empty($l['ja']) && !empty($l['post'])) $aan[] = $l;
                });
                koekje('ropuit_wens', '', 1);
                if ($druk) { $meld('Je hebt vandaag al veel oproepen geplaatst. Morgen kan het weer.'); naar(); }
                foreach ($aan as $l) brief($l['mail'], 'oproep', ['naam' => $l['naam'], 'wie' => $IK['naam'], 'plaats' => $IK['plaats'], 'uitje' => $o['wat'], 'pagina' => SITE . 'samen.php']);
                $meld('Je oproep staat erin.' . ($aan ? ' De andere deelnemers krijgen een mail.' : '')); naar();
            }
        }
        if ($doe === 'mee' || $doe === 'niet') {
            $r = null; gegevens(function (&$d) use ($id, $ik, $doe, &$r) {
                if (!isset($d['oproepen'][$id]) || $d['oproepen'][$id]['van'] === $ik) return false;
                $m = $d['oproepen'][$id]['mee']; $was = in_array($ik, $m, true); if ($was === ($doe === 'mee')) return false;
                $d['oproepen'][$id]['mee'] = $was ? array_values(array_diff($m, [$ik])) : [...$m, $ik]; $r = [$d['leden'][$d['oproepen'][$id]['van']], $d['oproepen'][$id]['wat']];
            });
            if ($r) {
                brief($r[0]['mail'], $doe === 'mee' ? 'mee' : 'nietmee', ['naam' => $r[0]['naam'], 'wie' => $IK['naam'], 'plaats' => $IK['plaats'], 'uitje' => $r[1], 'nummer' => $IK['tel'], 'pagina' => SITE . 'samen.php']);
                $meld($doe === 'mee' ? "Leuk! {$r[0]['naam']} krijgt een mail met jouw nummer en neemt contact met je op. Hoor je niets? Bel of app dan zelf, het nummer staat bij de oproep." : "{$r[0]['naam']} krijgt een mail dat je niet meegaat.");
            }
            naar();
        }
        if ($doe === 'oproepweg') { gegevens(function (&$d) use ($id, $ik, $baas) { if (isset($d['oproepen'][$id]) && ($baas || $d['oproepen'][$id]['van'] === $ik)) unset($d['oproepen'][$id]); }); $meld('De oproep is weg.'); naar($p('terug') === 'beheer' ? '?p=beheer' : ''); }
        if ($doe === 'draagvoor') {
            $v = ['van' => $ik, 'naam' => $p('naam', 40), 'mail' => mb_strtolower($p('mail')), 'tekst' => $p('tekst', 300), 'tijd' => time()];
            if ($v['naam'] === '' || !$goedMail($v['mail'])) $fout = 'Kijk de naam en het mailadres nog even na.';
            elseif ($p('mag') !== 'ja') $fout = 'Vraag eerst of diegene het goedvindt, en zet dan het vinkje.';
            else {
                $druk = false; $nieuw = false;
                gegevens(function (&$d) use ($v, $ik, &$druk, &$nieuw) {
                    if (teVaak($d, 'voor', $ik, 5, 86400)) { $druk = true; return; }
                    if (array_filter(array_merge($d['leden'], $d['voor']), fn($l) => $l['mail'] === $v['mail'])) return;
                    $d['voor'][nieuwId()] = $v; $nieuw = true;
                });
                if ($nieuw) mailen(BEHEER, "{$IK['naam']} draagt {$v['naam']} voor", "Hallo Anne,\n\n{$IK['naam']} uit {$IK['plaats']} kent iemand die graag mee wil doen: {$v['naam']}.\n\n" . ($v['tekst'] !== '' ? "{$IK['naam']} schrijft: {$v['tekst']}\n\n" : '') . "Uitnodigen of niet? Dat beslis jij hier:\n" . SITE . 'samen.php?p=beheer');
                $meld($druk ? 'Je hebt vandaag al vijf mensen voorgedragen. Morgen kan het weer.' : "Dank je wel! Anne kijkt of hij {$v['naam']} uitnodigt."); naar();
            }
            $_GET['p'] = 'voor';
        }
        if ($doe === 'gegevens') {
            $n = $p('plaats', 40); $t = $p('tel', 20);
            if ($n === '' || !$goedTel($t)) { $fout = 'Kijk je woonplaats en je telefoonnummer nog even na.'; $_GET['p'] = 'ik'; }
            else { $post = $p('post') === 'ja'; gegevens(function (&$d) use ($ik, $n, $t, $post) { $d['leden'][$ik] = ['plaats' => $n, 'tel' => $t, 'post' => $post] + $d['leden'][$ik]; }); $meld('Je gegevens zijn bewaard.'); naar('?p=ik'); }
        }
        if ($doe === 'foto') {
            $f = $_FILES['foto'] ?? null; $ok = false; $i = false;
            if (is_array($f) && !is_array($f['error']) && $f['error'] === UPLOAD_ERR_OK && $f['size'] <= 8e6) $i = @getimagesize($f['tmp_name']);
            if ($i && in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) && $i[0] * $i[1] <= 13e6 && min($i[0], $i[1]) >= 40) {
                $b = $i[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : @imagecreatefrompng($f['tmp_name']);
                if ($b) { $k = min($i[0], $i[1]); $u = imagecreatetruecolor(240, 240); imagefill($u, 0, 0, imagecolorallocate($u, 255, 255, 255)); imagecopyresampled($u, $b, 0, 0, intdiv($i[0] - $k, 2), intdiv($i[1] - $k, 2), 240, 240, $k, $k); $ok = imagejpeg($u, MAP . "/foto/$ik.jpg", 86); @chmod(MAP . "/foto/$ik.jpg", 0600); }
            }
            if ($ok) { gegevens(function (&$d) use ($ik) { $d['leden'][$ik]['foto'] = time(); }); $meld('Mooi! Je foto staat erbij.'); naar('?p=ik'); }
            $fout = 'Deze foto lukt niet. Kies een andere foto.'; $_GET['p'] = 'ik';
        }
        if ($doe === 'fotoweg') { gegevens(function (&$d) use ($ik) { $d['leden'][$ik]['foto'] = 0; }); @unlink(MAP . "/foto/$ik.jpg"); $meld('Je foto is weg.'); naar('?p=ik'); }

        // --- Alleen de beheerder ---
        if (!$baas && $fout === '') stop(403, 'Dat kan alleen de beheerder.');
        if (in_array($doe, ['tekst', 'tekstproef', 'tekstterug'], true)) {
            $k = $p('t', 20); if (!isset(TEKSTEN[$k])) naar('?p=teksten');
            if ($doe === 'tekstterug') { gegevens(function (&$d) use ($k) { unset($d['teksten'][$k]); }); $meld('De oorspronkelijke tekst staat er weer.'); naar("?p=tekst&t=$k"); }
            $v = $_POST['tekst'] ?? ''; $v = is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '';
            $v = mb_substr(trim((string)preg_replace(['/\r\n?/', '/[^\P{C}\n\x{200D}]+/u'], ["\n", ' '], $v)), 0, 4000); $o = $k === 'groet' ? '' : $p('onderwerp', 150);
            $mis = array_filter(TEKSTEN[$k][4], fn($w) => !str_contains($v, '{' . $w . '}')); preg_match_all('/\{([^{}\n]*)\}/u', "$o $v", $m); $vreemd = array_diff($m[1], TEKSTEN[$k][5]);
            if ($v === '' || ($k !== 'groet' && $o === '')) $fout = 'Vul het onderwerp en de tekst in.';
            elseif ($mis) $fout = 'In de tekst moet dit blijven staan: {' . implode('} en {', $mis) . '}. Zonder dat werkt de mail niet.';
            elseif ($vreemd) $fout = 'Dit kan RopUit hier niet invullen: {' . implode('} en {', $vreemd) . '}. Haal het weg, of kijk of je het goed hebt getypt.';
            else {
                gegevens(function (&$d) use ($k, $o, $v) { if ([$o, $v] === [TEKSTEN[$k][2], TEKSTEN[$k][3]]) unset($d['teksten'][$k]); else $d['teksten'][$k] = ['o' => $o, 't' => $v]; });
                if ($doe === 'tekstproef') { $GLOBALS['D']['teksten'][$k] = ['o' => $o, 't' => $v]; brief(BEHEER, $k === 'groet' ? 'nietmee' : $k, ['naam' => 'Anne', 'wie' => 'Riet', 'plaats' => 'Leek', 'uitje' => 'Meezingcafé, Grootegast', 'code' => '123456', 'nummer' => '06 - 1234 5678', 'bericht' => 'Zullen we samen gaan?', 'anderen' => 'Klaas en Tineke gaan ook. Vraag gerust of jullie samen kunnen gaan.', 'link' => SITE . 'samen.php', 'pagina' => SITE . 'samen.php', 'mail' => 'riet@voorbeeld.nl']); $GLOBALS['POST_UIT'][0][1] = 'Proef: ' . $GLOBALS['POST_UIT'][0][1]; }
                $meld($doe === 'tekstproef' ? 'Je tekst is bewaard. Je krijgt een proef in je mail.' : 'Je tekst is bewaard. Vanaf nu gaat de mail zo de deur uit.'); naar("?p=tekst&t=$k");
            }
            $_GET['p'] = 'tekst'; $_GET['t'] = $k;
        }
        if ($doe === 'voorja') {
            $nid = nieuwId(); $w = ''; gegevens(function (&$d) use ($id, $nid, &$w) {
                if (!isset($d['voor'][$id])) return false; $v = $d['voor'][$id]; unset($d['voor'][$id]);
                if (array_filter($d['leden'], fn($x) => $x['mail'] === $v['mail'])) return; $w = $v['naam'];
                $d['leden'][$nid] = ['naam' => $v['naam'], 'plaats' => '', 'mail' => $v['mail'], 'tel' => '', 'ja' => 0, 'foto' => 0, 'post' => true, 'via' => $d['leden'][$v['van']]['naam']];
            });
            if ($w !== '') { $uitnodigen($nid); $meld("De uitnodiging is verstuurd naar $w."); } else $meld('Deze persoon was al uitgenodigd.');
            naar('?p=beheer');
        }
        if ($doe === 'aanvraagweg') { gegevens(function (&$d) use ($id) { unset($d['aanvragen'][$id]); }); $meld('De aanmelding is weggegooid. Er gaat geen mail uit.'); naar('?p=beheer'); }
        if ($doe === 'voornee') { gegevens(function (&$d) use ($id) { unset($d['voor'][$id]); }); $meld('De voordracht is weggegooid. Er gaat geen mail uit.'); naar('?p=beheer'); }
        // Uitnodigen in twee stappen: invullen en bekijken, dan pas versturen. Met een id gaat het om iemand die al een uitnodiging kreeg.
        if (in_array($doe, ['bekijk', 'aanpas', 'voegtoe', 'opnieuw'], true)) {
            $l = $D['leden'][$id] ?? null; if ($l && !empty($l['ja'])) { $meld('Diegene doet al mee.'); naar('?p=beheer'); }
            if ($id !== '' && !$l) { $meld('Deze uitnodiging is er niet meer.'); naar('?p=beheer'); }
            $NODIG = $doe === 'opnieuw' ? ['mail' => $l['mail'], 'aanhef' => $l['aanhef'] ?? '', 'zin' => $l['zin'] ?? ''] : ['mail' => $l ? $l['mail'] : mb_strtolower($p('mail')), 'aanhef' => $p('aanhef', 60), 'zin' => $p('zin', 500)];
            if (!$goedMail($NODIG['mail'])) $fout = 'Dit mailadres klopt niet helemaal. Kijk het nog even na.';
            elseif (!$l && array_filter($D['leden'], fn($x) => $x['mail'] === $NODIG['mail'])) $fout = 'Dit mailadres is al uitgenodigd. Je vindt het hieronder bij Deelnemers.';
            elseif ($doe === 'voegtoe') {
                $nid = $l ? $id : nieuwId(); $dub = false; gegevens(function (&$d) use ($NODIG, $nid, $l, &$dub) {
                    if ($l) { if (!isset($d['leden'][$nid])) { $dub = true; return false; } $d['leden'][$nid] = $NODIG + $d['leden'][$nid]; return; }
                    if (array_filter($d['leden'], fn($x) => $x['mail'] === $NODIG['mail'])) { $dub = true; return false; }
                    $a = array_values(array_filter($d['aanvragen'], fn($x) => $x['mail'] === $NODIG['mail']))[0] ?? []; $d['leden'][$nid] = ['naam' => $a['naam'] ?? '', 'plaats' => $a['plaats'] ?? '', 'tel' => $a['tel'] ?? '', 'ja' => 0, 'foto' => 0, 'post' => true] + $NODIG;
                    $d['aanvragen'] = array_filter($d['aanvragen'], fn($x) => $x['mail'] !== $NODIG['mail']); $d['voor'] = array_filter($d['voor'], fn($v) => $v['mail'] !== $NODIG['mail']);
                });
                if (!$dub) { $uitnodigen($nid); $meld("De uitnodiging is verstuurd naar {$NODIG['mail']}."); } naar('?p=beheer');
            }
            $NODIG['id'] = $l ? $id : ''; $_GET['p'] = $fout === '' && $doe === 'bekijk' ? 'bekijk' : ($l ? 'opnieuw' : 'beheer');
        }
        if ($doe === 'verwijder') { gegevens(function (&$d) use ($id) { if (isset($d['leden'][$id]) && $d['leden'][$id]['mail'] !== BEHEER) wegMet($d, $id); }); $meld('Deze deelnemer is verwijderd, met alle gegevens en oproepen.'); naar('?p=beheer'); }
        if ($fout === '' && !$NODIG) naar();
    }
}

// Uitje meegegeven vanaf RopUit
$wens = ['wat' => $g('wat', 100), 'wanneer' => $g('wanneer', 100), 'datum' => $datum($g('datum', 10))];
if ($wens['wat'] !== '' && !$doetMee) koekje('ropuit_wens', (string)json_encode($wens, JSON_UNESCAPED_UNICODE), time() + 7200);
if ($wens['wat'] === '' && is_string($_COOKIE['ropuit_wens'] ?? null)) { $x = json_decode($_COOKIE['ropuit_wens'], true); if (is_array($x) && is_string($x['wat'] ?? null) && is_string($x['wanneer'] ?? null)) $wens = ['wat' => mb_substr($x['wat'], 0, 100), 'wanneer' => mb_substr($x['wanneer'], 0, 100), 'datum' => $datum(is_string($x['datum'] ?? null) ? $x['datum'] : '')]; }

// ---------- De pagina's ----------
$P = $g('p', 12); if ($g('wat') !== '' && $doetMee) $P = 'nieuw'; if ($g('u') !== '') $P = 'uitje';
$zegel = $S ? '<input type="hidden" name="zegel" value="' . $h($S['zegel']) . '">' : '';
$knop = fn(string $doe, string $t, string $c = '', string $id = '', string $extra = ''): string => "<form method=\"post\" action=\"samen.php\">$zegel<input type=\"hidden\" name=\"id\" value=\"{$h($id)}\">$extra<button class=\"b $c\" name=\"doe\" value=\"$doe\">$t</button></form>";
$link = fn(string $u, string $t, string $c = ''): string => "<a class=\"b $c\" href=\"{$h($u)}\">$t</a>";
$zeker = fn(string $t, string $uitleg, string $knop): string => "<details class=\"zeker\"><summary>$t</summary><p>$uitleg</p>$knop</details>";
$foto = function (string $id, string $c = '') use ($D, $h): string {
    $l = $D['leden'][$id] ?? null; if (!$l) return '';
    return $l['foto'] ? "<img class=\"pf $c\" alt=\"Foto van {$h($l['naam'])}\" src=\"samen.php?foto=$id&amp;v={$l['foto']}\">" : "<span class=\"pf $c\" aria-hidden=\"true\">" . $h(mb_strtoupper(mb_substr($l['naam'] ?: '?', 0, 1))) . '</span>';
};
// De rij gezichtjes onder een uitje. Het gele ballonnetje betekent: diegene zegt er iets bij.
$gezichten = function (string $uid, array $wie) use ($D, $h, $foto, $ik): string {
    $r = ''; foreach ($wie as $k => $x) if (isset($D['leden'][$k])) $r .= "<a class=\"g" . ($k === $ik ? ' ik' : '') . "\" href=\"samen.php?u=$uid&amp;wie=$k\">{$foto((string)$k)}" . ($x['z'] >= 0 ? '<i><svg viewBox="0 0 20 20" role="img" aria-label="zegt er iets bij"><path d="M3 3h14v10H9l-4 4v-4H3z"/></svg></i>' : '') . '<span>' . ($k === $ik ? 'Jij' : $h($D['leden'][$k]['naam'])) . '</span></a>';
    return "<div class=\"gz\">$r</div>";
};
$bel = function (array $l) use ($h, $int): string { $n = $int($l['tel']); $o = "<a class=\"b blauw\" href=\"tel:+$n\">Bel {$h($l['naam'])}</a>"; return '<div class="twee">' . $o . (str_starts_with($n, '316') ? "<a class=\"b blauw\" href=\"https://wa.me/$n\" target=\"_blank\" rel=\"noopener\">App {$h($l['naam'])}</a>" : '') . "</div><p class=\"s\">{$h($l['naam'])}: {$h($l['tel'])}</p>"; };
$MND = ['', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december']; $DAG = ['Zondag', 'Maandag', 'Dinsdag', 'Woensdag', 'Donderdag', 'Vrijdag', 'Zaterdag'];
$mooi = fn(string $s): string => ($t = strtotime($s . ' 12:00')) ? $DAG[(int)date('w', $t)] . ' ' . date('j', $t) . ' ' . $MND[(int)date('n', $t)] : '';
$veld = fn(string $n, string $l, string $w = '', string $t = 'text', string $x = ''): string => "<label>$l<input name=\"$n\" type=\"$t\" value=\"{$h($w)}\" $x></label>";
// Het vak om iemand uit te nodigen, met een eigen aanhef en een persoonlijk zinnetje.
$nodigUit = fn(array $n): string => "<form method=\"post\" action=\"samen.php\" class=\"k in\">$zegel<input type=\"hidden\" name=\"id\" value=\"{$h($n['id'])}\">" . ($n['id'] === '' ? '<h3>Iemand uitnodigen</h3>' . $veld('mail', 'Mailadres', $n['mail'], 'email', 'maxlength="120" autocomplete="off" required') : "<p>Aan: <strong>{$h($n['mail'])}</strong></p>")
    . $veld('aanhef', 'Hoe begin je de mail?', $n['aanhef'], 'text', 'maxlength="60" autocomplete="off"') . '<p class="s">Bijvoorbeeld: Beste Jan, Hoi Klaas of Beste familie De Vries. Laat je het leeg, dan begint de mail met de gewone begroeting.</p><label>Persoonlijk zinnetje (hoeft niet)<textarea name="zin" rows="3" maxlength="500">' . $h($n['zin']) . '</textarea></label><p class="s">Bijvoorbeeld: Leuk dat we elkaar zondag spraken!</p>'
    . '<button class="b geel" name="doe" value="bekijk">Bekijk de mail</button><p class="s">Je ziet eerst hoe de mail eruitziet. Daarna verstuur je hem.</p></form>';
$kop = ''; $o = ''; $terug = $link('samen.php', 'Terug', 'klein');

$in = $g('in', 80);
if ($in !== '' && $doe === '') { $kop = 'Welkom bij Samen gaan'; $o = "<div class=\"k\"><p>Een klein groepje bekenden vraagt elkaar mee voor een uitje. Fijn dat je even komt kijken.</p><form method=\"post\" action=\"samen.php\"><input type=\"hidden\" name=\"in\" value=\"{$h($in)}\"><button class=\"b geel\" name=\"doe\" value=\"link\">Ga verder</button></form></div>"; }
elseif (!$S) {
    if ($P === 'code') { $kop = 'Kijk in je mail'; $o = ($naarBeheer ? $link("samen.php?p=$naarBeheer", 'Terug', 'klein') : $terug) . '<div class="k"><p>' . ($naarBeheer ? 'Je krijgt' : 'Doe je mee met Samen gaan? Dan krijg je') . ' binnen een paar minuten een mail van RopUit met een code van 6 cijfers.</p><form method="post" action="samen.php" class="in">' . ($naarBeheer ? '<input type="hidden" name="b" value="' . $naarBeheer . '">' : '') . $veld('code', 'Typ hier de code', '', 'text', 'inputmode="numeric" autocomplete="one-time-code" maxlength="10" required') . '<button class="b geel" name="doe" value="code">Log in</button></form></div><div class="k"><p class="s"><strong>Geen mail?</strong> Kijk ook bij Spam of Ongewenste mail. Of ga terug en kijk of je het goede mailadres hebt ingevuld.</p></div>'; }
    elseif ($P === 'weg') { $kop = 'Je bent afgemeld'; $o = '<div class="k"><p>Je naam, je nummer, je foto en je oproepen zijn verwijderd. Bedankt dat je hebt meegedaan.</p></div>' . $link('./', 'Terug naar RopUit', 'geel'); }
    elseif ($naarBeheer) { $kop = 'RopUit beheer'; $o = '<form method="post" action="samen.php" class="k in"><input type="hidden" name="b" value="' . $naarBeheer . '"><h3>Even inloggen</h3>' . $veld('mail', 'Mailadres van de beheerder', $p('mail') ?: BEHEER, 'email', 'maxlength="120" autocomplete="email" required') . '<button class="b geel" name="doe" value="mail">Stuur mij een code</button><p class="s">Daarna kun je overal bij: samen gaan, postvak, tips en cijfers. Je blijft op dit toestel ingelogd.</p></form>'; }
    else {
        $kop = 'Samen gaan?';
        $o = '<p>Liever niet alleen op stap? Hier vraagt een klein groepje bekenden elkaar mee voor een uitje. Meedoen kan als Anne je heeft uitgenodigd. Nog geen uitnodiging? Tik op RopUit op <strong>Liever samen op stap?</strong></p>' . ($wens['wat'] !== '' ? "<p class=\"ok\">Je koos: <strong>{$h($wens['wat'])}</strong>. Log in om iemand mee te vragen.</p>" : '')
            . '<form method="post" action="samen.php" class="k in"><h3>Doe je mee? Log in</h3>' . $veld('mail', 'Je mailadres', $p('mail'), 'email', 'maxlength="120" autocomplete="email" required') . '<button class="b geel" name="doe" value="mail">Stuur mij een code</button><p class="s">Je krijgt een mail met een code van 6 cijfers. Een wachtwoord is niet nodig. Daarna blijf je op dit toestel ingelogd.</p></form>'
            . $link('./', 'Terug naar RopUit');
    }
} elseif (!$doetMee) {
    $w = fn(string $k, int $n): string => $doe === 'ja' ? $p($k, $n) : (string)$IK[$k];
    $kop = 'Leuk! Doe je mee?';
    $o = '<div class="k"><h3>Zo werkt het</h3><ol><li>Je kiest een uitje uit RopUit, of je bedenkt zelf iets.</li><li>Je plaatst een oproep: ik ga, wie gaat er mee?</li><li>Wil iemand mee? Dan krijg je een mail, en zie je elkaars nummer.</li><li>Jullie bellen of appen om af te spreken.</li></ol></div>'
        . '<form method="post" action="samen.php" class="k in">' . $zegel . '<h3>Wie ben je?</h3>' . $veld('naam', 'Je naam', $w('naam', 40), 'text', 'maxlength="40" autocomplete="name" required') . $veld('plaats', 'Je woonplaats', $w('plaats', 40), 'text', 'maxlength="40" required') . $veld('tel', 'Je telefoonnummer', $w('tel', 20), 'tel', 'maxlength="20" autocomplete="tel" required')
        . '<p>De andere deelnemers zien je naam en je woonplaats, en je foto als je die er straks bij zet. Je nummer zien alleen de mensen met wie je op stap gaat, en Anne. Stuur je iemand een berichtje, dan ziet diegene ook je nummer.</p><button class="b geel" name="doe" value="ja">Ja, ik doe mee</button></form>'
        . '<div class="k"><h3>Goed om te weten</h3><ul><li>Spreek de eerste keer af op de plek zelf.</li><li>Geef of leen geen geld aan elkaar.</li><li>Klopt er iets niet? Bel of app Anne: 06 - 2348 0007.</li><li>Stoppen kan altijd. Dan worden je gegevens verwijderd.</li></ul></div>' . $knop('stop', 'Nee, ik doe niet mee');
} elseif ($P === 'uitje') {
    $uid = $g('u', 20); $u = $D['gaan'][$uid] ?? null; $w = $g('wie', 20);
    if (!$u || $u['tot'] < time()) { $kop = 'Samen gaan'; $o = '<div class="k"><p>Dit uitje is voorbij, of er gaat nu niemand meer heen.</p></div>' . $link('samen.php', 'Bekijk wie er waarheen gaat', 'geel') . $link('./', 'Naar RopUit'); }
    elseif ($w !== '' && isset($u['wie'][$w], $D['leden'][$w])) {
        $l = $D['leden'][$w]; $z = $u['wie'][$w]['z']; $mij = $w === $ik; $kop = $mij ? 'Dit ben jij' : $h($l['naam']);
        $o = $link("samen.php?u=$uid", 'Terug', 'klein') . "<div class=\"k\"><div class=\"rij\">{$foto($w, 'groot')}<div>" . ($mij ? 'Zo zien de andere deelnemers jou.' : "<strong>{$h($l['naam'])}</strong><br>uit {$h($l['plaats'])}") . "<br>gaat naar {$h($u['wat'])}</div></div>" . ($z < 0 ? '' : '<p class="zegt">“' . ZEG[$z] . '”</p>') . '</div>';
        if (!$mij) {
            $ex = "<input type=\"hidden\" name=\"wie\" value=\"$w\">"; $o .= "<div class=\"k\"><h3>Zeg iets tegen {$h($l['naam'])}</h3><p class=\"s\">{$h($l['naam'])} krijgt een mail met je berichtje en je telefoonnummer.</p>";
            foreach (zinnen($u, $ik, $w) as $k => $t) $o .= $knop('zeg', $t, 'geel', $uid, $ex . "<input type=\"hidden\" name=\"zin\" value=\"$k\">");
            $o .= "<form method=\"post\" action=\"samen.php\" class=\"in\">$zegel$ex<input type=\"hidden\" name=\"id\" value=\"$uid\"><label>Of in je eigen woorden<textarea name=\"tekst\" rows=\"3\" maxlength=\"300\" required></textarea></label><button class=\"b licht\" name=\"doe\" value=\"zeg\">Stuur mijn eigen woorden</button></form></div>";
        }
    } else {
        $kop = $h($u['wat']); $m = $u['wie'][$ik] ?? null; $an = array_diff_key($u['wie'], [$ik => 1]); $n = count($u['wie']); $o = "<p>{$h($u['wanneer'])}</p>"; $niet = $knop('ganiet', 'Ik ga toch niet', 'tekst', $uid);
        $stap = fn(string $s, string $t, string $c): string => $knop('gastap', $t, $c, $uid, "<input type=\"hidden\" name=\"s\" value=\"$s\">");
        if (!$m) { $x = ''; foreach (['wat', 'wanneer', 'datum'] as $k) $x .= "<input type=\"hidden\" name=\"$k\" value=\"{$h($u[$k])}\">"; $o .= $knop('ikga', 'Ik ga', 'geel', '', $x); }
        elseif ($m['stap'] === 1) {
            $o .= '<div class="k ja"><h3>Leuk, jij gaat!</h3><p>Wil je er iets bij zeggen? Het hoeft niet.</p>';
            foreach (VOLGORDE as $z) $o .= $knop('gakeus', ZEG[$z], 'keus' . ($m['z'] === $z ? ' aan' : ''), $uid, "<input type=\"hidden\" name=\"z\" value=\"$z\">");
            $o .= $stap('0', 'Nee hoor, ik geef het alleen door', 'geel') . $niet . '</div>';
        } elseif ($m['stap'] === 2) {
            $o .= '<div class="k ja"><h3>' . VERVOLG[$m['z']] . '</h3><p>De anderen lezen bij jouw gezichtje: “' . ZEG[$m['z']] . '”. Je kunt ook zelf iets doen:</p>' . (empty($m['post']) ? $knop('gapost', 'Stuur alle deelnemers een berichtje', 'geel', $uid) : '')
                . ($an ? '<p><strong>Of vraag iemand die ook gaat:</strong></p>' . $gezichten($uid, $an) : '') . $stap('3', 'Klaar, ik wacht het even af', 'wit') . $stap('1', 'Terug', 'tekst') . '</div>';
        } else {
            $vr = array_filter($m['vroeg'] ?? [], fn($k) => isset($D['leden'][$k])); $vn = $h(opsomming(array_map(fn($k) => $D['leden'][$k]['naam'], $vr)));
            $o .= '<div class="k ja"><h3>Het is geregeld, jij gaat!</h3>' . ($m['z'] < 0 ? '' : '<p>Bij jouw gezichtje staat: “' . ZEG[$m['z']] . '”.</p>') . (empty($m['post']) ? '' : '<p>De andere deelnemers hebben een mail gekregen.</p>') . ($m['z'] >= 0 && $m['z'] < 4 ? '<p>Reageert er iemand? Dan krijg jij een mail met het telefoonnummer.</p>' : '') . ($vr ? "<p>Je hebt een berichtje gestuurd naar $vn.</p>" : '') . $stap('1', 'Iets veranderen', 'tekst') . $niet . '</div>';
        }
        if ($an || !$m || $m['stap'] !== 2) $o .= '<div class="k"><h3>' . ($n === 1 ? ($m ? 'Jij bent de eerste' : '1 deelnemer gaat') : "$n deelnemers gaan") . '</h3>' . (!$m || $m['stap'] !== 2 ? $gezichten($uid, $u['wie']) . ($an ? '<p class="s">Tik op een gezichtje om iets te zeggen.</p>' : '') : '<p>' . $h(opsomming(array_map(fn($k) => $k === $ik ? 'jij' : ($D['leden'][$k]['naam'] ?? ''), array_keys($an + $u['wie'])))) . '</p>') . '</div>';
        $o .= $link('./', 'Terug naar RopUit') . $link('samen.php', 'Wie gaat er nog meer op stap?');
    }
} elseif ($P === 'nieuw') {
    $w = $doe === 'plaats' ? ['wat' => $p('wat', 100), 'wanneer' => $p('wanneer', 100), 'datum' => $datum($p('datum', 10))] : $wens; $vast = $w['wat'] !== '' && $doe !== 'plaats';
    $kop = 'Wie gaat er mee?'; $s = $p('soort') === '2';
    $o = $terug . ($vast ? '' : '<div class="k"><p>Wil je naar een uitje uit RopUit? Zoek het daar op en tik op <strong>Samen gaan?</strong> Dan is alles al ingevuld.</p>' . $link('./', 'Kies een uitje uit RopUit', 'licht') . '</div>')
        . '<form method="post" action="samen.php" class="k in">' . $zegel . ($vast ? '' : '<h3>Of bedenk zelf iets</h3>') . $veld('wat', 'Waar wil je heen?', $w['wat'], 'text', 'maxlength="100" required') . $veld('wanneer', 'Wanneer?', $w['wanneer'], 'text', 'maxlength="100" placeholder="Bijvoorbeeld: een droge middag"') . $veld('datum', 'Weet je de dag al?', $w['datum'], 'date', 'min="' . date('Y-m-d') . '"') . '<p class="s">Na die dag verdwijnt je oproep vanzelf. Zonder dag blijft hij zes weken staan.</p>'
        . '<fieldset><legend>Wat past bij jou?</legend><label class="kies"><input type="radio" name="soort" value="1"' . ($s ? '' : ' checked') . '> Ik ga sowieso. Wie gaat er mee?</label><label class="kies"><input type="radio" name="soort" value="2"' . ($s ? ' checked' : '') . '> Ik ga graag als er iemand meegaat.</label></fieldset><label>Vervoer<select name="vervoer">';
    foreach ($VERVOER as $i => $t) $o .= "<option value=\"$i\"" . ((int)$p('vervoer', 2) === $i ? ' selected' : '') . '>' . ($t ?: 'Ik zeg er niets over') . '</option>';
    $o .= '</select></label><button class="b geel" name="doe" value="plaats">Plaats mijn oproep</button></form>';
} elseif ($P === 'ik') {
    $kop = 'Mijn gegevens';
    $o = $terug . "<div class=\"k\"><div class=\"rij\">{$foto($ik, 'groot')}<div><strong>{$h($IK['naam'])}</strong><br>{$h($IK['plaats'])}</div></div><form method=\"post\" action=\"samen.php\" enctype=\"multipart/form-data\" class=\"in\" id=\"ff\">$zegel<label>" . ($IK['foto'] ? 'Een andere foto kiezen' : 'Zet je foto erbij') . '<input type="file" name="foto" id="fo" accept="image/*" required></label><button class="b geel" name="doe" value="foto">Bewaar deze foto</button></form>' . ($IK['foto'] ? $knop('fotoweg', 'Haal mijn foto weg', 'licht') : '') . '<p class="s">Alleen de deelnemers zien je foto.</p></div>'
        . "<form method=\"post\" action=\"samen.php\" class=\"k in\">$zegel" . $veld('plaats', 'Je woonplaats', $doe === 'gegevens' ? $p('plaats', 40) : $IK['plaats'], 'text', 'maxlength="40" required') . $veld('tel', 'Je telefoonnummer', $doe === 'gegevens' ? $p('tel', 20) : $IK['tel'], 'tel', 'maxlength="20" required') . '<label class="kies"><input type="checkbox" name="post" value="ja"' . (!empty($IK['post']) ? ' checked' : '') . '> Mail mij als er een nieuwe oproep is</label><button class="b geel" name="doe" value="gegevens">Bewaar</button><p class="s">Je mailadres is ' . $h($IK['mail']) . '. Klopt dat niet meer? Laat het Anne weten.</p></form>'
        . $knop('uit', 'Uitloggen op dit toestel') . ($baas ? '' : $zeker('Ik wil niet meer meedoen', 'Je naam, je nummer, je foto en je oproepen worden dan meteen verwijderd. Dat kan niet ongedaan worden gemaakt.', $knop('stop', 'Ja, verwijder alles', 'rood')));
} elseif ($P === 'voor') {
    $kop = 'Ik weet nog iemand';
    $o = $terug . '<p>Ken je iemand die dit ook leuk vindt? Geef het door aan Anne. Hij beslist wie hij uitnodigt, zodat het een groepje bekenden blijft.</p><form method="post" action="samen.php" class="k in">' . $zegel . $veld('naam', 'Wie is het?', $p('naam', 40), 'text', 'maxlength="40" autocomplete="off" required') . $veld('mail', 'Het mailadres', $p('mail'), 'email', 'maxlength="120" autocomplete="off" required') . '<label>Hoe ken je elkaar? (hoeft niet)<textarea name="tekst" rows="3" maxlength="300">' . $h($p('tekst', 300)) . '</textarea></label><label class="kies"><input type="checkbox" name="mag" value="ja" required> Ik heb gevraagd of ik dit mailadres mag doorgeven.</label><button class="b geel" name="doe" value="draagvoor">Geef door aan Anne</button><p class="s">Alleen Anne ziet dit.</p></form>';
} elseif ($P === 'wie') {
    $kop = 'Wie doen er mee?'; $o = $terug;
    foreach ($D['leden'] as $i => $l) if (!empty($l['ja'])) $o .= "<div class=\"k\"><div class=\"rij\">{$foto($i)}<div><strong>{$h($l['naam'])}</strong><br>{$h($l['plaats'])}</div></div></div>";
} elseif ($baas && $P === 'teksten') {
    $kop = 'Teksten van de mails'; $o = $link('samen.php?p=beheer', 'Terug', 'klein') . '<p>Kies een mail om hem te lezen of te veranderen.</p>';
    foreach (TEKSTEN as $k => $t) $o .= "<a class=\"k kiesmail\" href=\"samen.php?p=tekst&amp;t=$k\"><strong>{$t[0]}</strong><span>{$t[1]}</span>" . (isset($D['teksten'][$k]) ? '<span class="label">Door jou aangepast</span>' : '') . '</a>';
} elseif ($baas && $P === 'tekst' && isset(TEKSTEN[$g('t', 20)])) {
    $k = $g('t', 20); $t = TEKSTEN[$k]; $e = tekstVan($k); $eigen = isset($D['teksten'][$k]);
    if ($fout !== '') $e = [$p('onderwerp', 150), is_string($_POST['tekst'] ?? null) ? $_POST['tekst'] : ''];
    $kop = $t[0]; $o = $link('samen.php?p=teksten', 'Terug', 'klein') . "<p>{$t[1]}</p><form method=\"post\" action=\"samen.php\" class=\"k in\">$zegel<input type=\"hidden\" name=\"t\" value=\"$k\">" . ($k === 'groet' ? '' : $veld('onderwerp', 'Onderwerp', $e[0], 'text', 'maxlength="150" required')) . '<label>Tekst<textarea name="tekst" class="brief" rows="' . ($k === 'groet' ? 5 : 16) . '" maxlength="4000" required>' . $h($e[1]) . '</textarea></label>';
    if ($t[5]) { $o .= '<div class="uitleg"><p><strong>Woorden tussen { } vult RopUit zelf in.</strong> Laat ze staan zoals ze zijn.</p><ul>'; foreach ($t[5] as $w) $o .= "<li><strong>{{$w}}</strong>: " . WOORD[$w] . (in_array($w, $t[4], true) ? '. Moet blijven staan.' : '') . '</li>'; $o .= '</ul></div>'; }
    $o .= '<button class="b geel" name="doe" value="tekst">Bewaar</button><button class="b licht" name="doe" value="tekstproef">Bewaar en mail mij een proef</button></form>' . ($k === 'groet' ? '' : '<p class="s">Onder elke mail komt vanzelf de afsluiting. Die pas je apart aan.</p>')
        . ($eigen ? $zeker('Zet de oorspronkelijke tekst terug', 'Jouw eigen versie verdwijnt dan.', $knop('tekstterug', 'Ja, zet terug', 'rood', '', "<input type=\"hidden\" name=\"t\" value=\"$k\">")) : '');
} elseif ($baas && $NODIG && $P === 'bekijk') {
    $l = $NODIG + ($D['leden'][$NODIG['id']] ?? ['naam' => '']); [$w, $t] = briefTekst(...$uitnodiging($l, '[hier komt de eigen link te staan]')); $x = ''; foreach ($NODIG as $k => $v) $x .= "<input type=\"hidden\" name=\"$k\" value=\"{$h($v)}\">";
    $kop = 'Zo ziet de mail eruit'; $o = "<div class=\"k\"><p class=\"s\">Aan: <strong>{$h($NODIG['mail'])}</strong><br>Onderwerp: <strong>{$h($w)}</strong></p><div class=\"mailtje\">{$h($t . "\n\n" . tekstVan('groet')[1])}</div></div><form method=\"post\" action=\"samen.php\" class=\"in\">$zegel$x<button class=\"b geel\" name=\"doe\" value=\"voegtoe\">Verstuur de uitnodiging</button><button class=\"b\" name=\"doe\" value=\"aanpas\">Nog iets veranderen</button></form>";
} elseif ($baas && $NODIG && $P === 'opnieuw') {
    $kop = 'Nog een keer uitnodigen'; $o = $link('samen.php?p=beheer', 'Terug', 'klein') . $nodigUit($NODIG) . '<p class="s">De link uit de vorige mail werkt daarna niet meer.</p>';
} elseif ($baas && $P === 'beheer') {
    $kop = 'Beheer van Samen gaan'; $o = $terug . $nodigUit($NODIG ?? ['mail' => '', 'aanhef' => '', 'zin' => '', 'id' => '']);
    if ($D['aanvragen']) { $x = '<h3>Willen graag meedoen</h3>';
        foreach ($D['aanvragen'] as $i => $a) $x .= "<div class=\"k\"><p><strong>{$h($a['naam'])}</strong> uit {$h($a['plaats'])}<br>{$h($a['mail'])}</p>" . $knop('bekijk', "Nodig {$h($a['naam'])} uit", 'geel', '', '<input type="hidden" name="mail" value="' . $h($a['mail']) . '"><input type="hidden" name="aanhef" value="' . $h('Beste ' . (preg_match('/^(fam|mevr|mw|meneer|dhr|de heer)/i', $a['naam']) ? $a['naam'] : explode(' ', $a['naam'])[0])) . '">') . ($a['tel'] !== '' ? $bel($a) : '') . $zeker('Niet uitnodigen', 'De gegevens worden weggegooid. Er gaat geen mail uit.', $knop('aanvraagweg', 'Gooi weg', 'rood', $i)) . '</div>';
        $o = $terug . $x . substr($o, strlen($terug)); }
    if ($D['voor']) $o .= '<h3>Voorgedragen door deelnemers</h3>';
    foreach ($D['voor'] as $i => $v) { $w = $D['leden'][$v['van']] ?? null; if (!$w) continue; $o .= "<div class=\"k\"><p><strong>{$h($v['naam'])}</strong><br>{$h($v['mail'])}</p><p>Voorgedragen door {$h($w['naam'])} uit {$h($w['plaats'])}." . ($v['tekst'] !== '' ? "<br>“{$h($v['tekst'])}”" : '') . '</p>' . $knop('voorja', "Nodig {$h($v['naam'])} uit", 'geel', $i) . $bel($w) . $zeker('Niet uitnodigen', 'De gegevens worden weggegooid. Er gaat geen mail uit. Vertel het zelf even aan ' . $h($w['naam']) . '.', $knop('voornee', 'Gooi weg', 'rood', $i)) . '</div>'; }
    $o .= $link('samen.php?p=teksten', 'Teksten van de mails'); $o .= '<h3>Deelnemers</h3>';
    foreach ($D['leden'] as $i => $l) $o .= "<div class=\"k\"><div class=\"rij\">{$foto($i)}<div>" . ($l['naam'] !== '' ? "<strong>{$h($l['naam'])}</strong><br>{$h($l['plaats'])}<br><span class=\"s\">{$h($l['tel'])}<br>{$h($l['mail'])}</span>" : "<strong>{$h($l['mail'])}</strong>" . (($l['aanhef'] ?? '') !== '' ? "<br><span class=\"s\">{$h($l['aanhef'])}</span>" : '')) . '</div></div>' . (empty($l['ja']) ? '<p class="label">Uitgenodigd, doet nog niet mee</p>' . (!empty($l['via']) ? "<p class=\"s\">Voorgedragen door {$h($l['via'])}</p>" : '') . $knop('opnieuw', 'Stuur de uitnodiging nog eens', 'licht', $i) : '') . ($l['mail'] === BEHEER ? '' : $zeker("Verwijder {$h($l['naam'] ?: 'deze uitnodiging')}", 'Alle gegevens en oproepen van deze deelnemer worden dan verwijderd.', $knop('verwijder', 'Ja, verwijder', 'rood', $i))) . '</div>';
    $o .= '<h3>Oproepen</h3>' . ($D['oproepen'] ? '' : '<p>Er staan nu geen oproepen.</p>');
    foreach ($D['oproepen'] as $i => $x) $o .= "<div class=\"k\"><p><strong>{$h($D['leden'][$x['van']]['naam'] ?? '')}:</strong> {$h($x['wat'])}</p>" . $knop('oproepweg', 'Haal deze oproep weg', 'licht', $i, '<input type="hidden" name="terug" value="beheer">') . '</div>';
} else {
    $kop = 'Wie gaat er mee?'; $u = (int)date('G'); $groet = $u < 5 ? 'Goedenavond' : ($u < 12 ? 'Goedemorgen' : ($u < 18 ? 'Goedemiddag' : 'Goedenavond'));
    $o = "<p><strong>$groet {$h($IK['naam'])}, welkom!</strong> Alleen de deelnemers zien deze pagina.</p>" . ($baas ? $link('samen.php?p=beheer', $D['aanvragen'] ? 'Iemand wil meedoen: bekijk' : ($D['voor'] ? 'Iemand is voorgedragen: bekijk' : 'Iemand uitnodigen'), $D['aanvragen'] || $D['voor'] ? 'geel' : 'licht') : '') . $link('samen.php?p=nieuw', 'Zelf een oproep plaatsen', 'geel') . ($IK['foto'] ? '' : $link('samen.php?p=ik', 'Zet je foto erbij', 'licht'));
    $lijst = array_filter($D['oproepen'], fn($x) => $x['tot'] > time() && isset($D['leden'][$x['van']])); uasort($lijst, fn($a, $b) => [$a['datum'] ?: '9', -$a['tijd']] <=> [$b['datum'] ?: '9', -$b['tijd']]);
    $uit = array_filter($D['gaan'], fn($u) => $u['tot'] > time()); uasort($uit, fn($a, $b) => $a['datum'] <=> $b['datum']);
    if ($uit) { $o .= '<h3>Hier gaan deelnemers heen</h3>'; foreach ($uit as $i => $u) $o .= "<article class=\"k\"><div><p class=\"wat\">{$h($u['wat'])}</p><p>{$h($u['wanneer'])}</p></div>{$gezichten($i, $u['wie'])}" . $link("samen.php?u=$i", isset($u['wie'][$ik]) ? 'Jij gaat. Bekijk het uitje' : 'Bekijk het uitje', 'licht') . '</article>'; $o .= '<h3>Oproepen</h3>'; }
    if (!$lijst) $o .= '<div class="k"><p>Er staan nu geen oproepen.' . ($uit ? '' : ' Zoek een uitje in RopUit en tik op Ik ga. Dan staat jouw gezichtje erbij.') . '</p></div>';
    foreach ($lijst as $i => $x) {
        $l = $D['leden'][$x['van']]; $mijn = $x['van'] === $ik; $ga = in_array($ik, $x['mee'], true); $m = array_values(array_filter($x['mee'], fn($z) => isset($D['leden'][$z])));
        $namen = array_map(fn($z) => $z === $ik ? 'jij' : $h($D['leden'][$z]['naam']), $m); $laatste = array_pop($namen);
        $o .= "<article class=\"k\"><div class=\"rij\">{$foto($x['van'])}<div><strong>" . ($mijn ? 'Jouw oproep' : "{$h($l['naam'])} uit {$h($l['plaats'])}") . '</strong><br>' . ($x['soort'] === 1 ? ($mijn ? 'Ik ga sowieso. Wie gaat er mee?' : 'gaat sowieso. Wie gaat er mee?') : ($mijn ? 'Ik ga graag als er iemand meegaat.' : 'gaat graag als er iemand meegaat.')) . "</div></div><p class=\"wat\">{$h($x['wat'])}</p><p>" . ($x['wanneer'] !== '' ? $h($x['wanneer']) : $h($mooi($x['datum']))) . '</p>' . ($x['vervoer'] ? "<p class=\"label\">{$VERVOER[$x['vervoer']]}</p>" : '')
            . ($m ? '<div class="mee">' . implode('', array_map(fn($z) => $foto($z, 'mini'), $m)) . '<span>' . ($namen ? ucfirst(implode(', ', $namen)) . ' en ' . $laatste . ' gaan mee' : ucfirst((string)$laatste) . ' gaat mee') . '</span></div>' : '');
        if ($mijn) { foreach ($m as $z) $o .= $bel($D['leden'][$z]); $o .= $knop('oproepweg', 'Haal mijn oproep weg', 'licht', $i); }
        elseif ($ga) $o .= $bel($l) . $knop('niet', 'Ik ga toch niet mee', 'licht', $i);
        else $o .= $knop('mee', 'Ik ga mee', 'geel', $i);
        $o .= '</article>';
    }
    $o .= $link('samen.php?p=wie', 'Wie doen er mee?') . ($baas ? '' : $link('samen.php?p=voor', 'Ik weet nog iemand')) . $link('samen.php?p=ik', 'Mijn gegevens') . $link('./', 'Terug naar RopUit') . '<p class="s">Klopt er iets niet? Bel of app Anne: 06 - 2348 0007.</p>';
}
$nonce = base64_encode(random_bytes(16)); $snel = '';
if ($baas && isset(DOORLOOP[$P])) {
    // Zelfde sessie als beheer.php, cijfers.php en postvak.php maken na het wachtwoord. Hier heeft de beheerder zich al met zijn mail gemeld.
    $t = is_file(__DIR__ . '/../ropuit-tips/tips.json') ? json_decode((string)file_get_contents(__DIR__ . '/../ropuit-tips/tips.json'), true) : null; $ww = is_array($t) ? (string)($t['wachtwoord'] ?? '') : '';
    $kop = 'RopUit beheer';
    if ($ww === '') $o = '<div class="k"><p>Er is nog geen wachtwoord voor deze pagina. Vraag Claude om hulp.</p></div>' . $link('samen.php?p=beheer', 'Terug');
    else {
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        session_name('ropuitbeheer'); session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
        session_start(); session_regenerate_id(true); $_SESSION['wie'] = hash('sha256', $ww); session_write_close();
        $o = '<p>De pagina gaat vanzelf open.</p>' . $link(DOORLOOP[$P], 'Ga verder', 'geel'); $snel = "location.replace('" . DOORLOOP[$P] . "');";
    }
}
$bericht = $S ? $S['meld'] : ''; if ($bericht !== '') $meld('');
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' blob:; script-src 'nonce-$nonce'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
?><!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>RopUit: samen gaan</title><style>
:root{color-scheme:light}*{box-sizing:border-box}body{margin:0;background:#fff5d1;color:#0f2747;font:19px/1.45 'Atkinson Hyperlegible',Verdana,sans-serif}h1,h2,h3,p,ul,ol,fieldset{margin:0}main{max-width:640px;margin:auto;padding:14px 14px 60px;display:grid;gap:14px}
.logo{background:#fff;border-radius:18px;padding:8px 12px;width:200px;display:block}.logo svg{display:block;width:100%;height:auto}.vak{background:#123f7a;color:#fff;border-radius:24px;padding:18px 14px;display:grid;gap:12px;grid-template-columns:minmax(0,1fr)}h1{font-size:27px;line-height:1.2}h3{font-size:21px;line-height:1.25}
.k{background:#fff;color:#0f2747;border-radius:16px;padding:16px 14px;display:grid;gap:12px;grid-template-columns:minmax(0,1fr);overflow-wrap:anywhere}.in{display:grid;gap:14px}form{margin:0}ul,ol{padding-left:26px;display:grid;gap:6px}.rij{display:flex;gap:12px;align-items:center}.rij>div{min-width:0;flex:1}.wat{font-size:22px;font-weight:700;line-height:1.25}
.pf{width:62px;height:62px;border-radius:50%;flex:none;object-fit:cover;display:grid;place-items:center;border:2px solid #0f2747;background:#cfe1f7;color:#123f7a;font-weight:700;font-size:28px}.groot{width:110px;height:110px;font-size:46px}.mini{width:40px;height:40px;font-size:19px}.mee{display:flex;align-items:center;gap:8px;flex-wrap:wrap;border-top:2px solid #cfe1f7;padding-top:12px}
.b{display:grid;place-items:center;min-height:60px;border:0;border-radius:14px;background:#fff;color:#0f2747;font:inherit;font-weight:700;padding:8px 14px;cursor:pointer;width:100%;text-align:center;text-decoration:none}.geel{background:#ffd24a}.blauw{background:#123f7a;color:#fff}.licht{background:#e8f1fc}.rood{background:#b3261e;color:#fff}.klein{min-height:48px;width:auto;justify-self:start}.twee{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px}
.label{background:#e8f1fc;border-radius:8px;padding:4px 10px;font-weight:700;font-size:17px;justify-self:start}label,legend{font-weight:700}label{display:grid;gap:6px}input,select,textarea{font:inherit;color:#0f2747;min-height:56px;border:2px solid #6f87a8;border-radius:12px;padding:8px 12px;width:100%;background:#fff}fieldset{border:0;padding:0;display:grid;gap:10px}legend{margin-bottom:8px;padding:0}.kies{display:flex;gap:12px;align-items:center;font-weight:400;border:2px solid #cfe1f7;border-radius:12px;padding:10px 12px}.kies input{width:26px;height:26px;min-height:0;flex:none;margin:0}
.fout{background:#fff;color:#b3261e;font-weight:700;border-radius:14px;padding:12px 14px}.ok{background:#fff6d6;border-left:6px solid #f2b400;border-radius:10px;padding:12px;color:#0f2747}.s{font-size:17px}.zeker{border:2px solid #b9cbe2;border-radius:14px;padding:12px 14px}.zeker summary{cursor:pointer;font-weight:700;min-height:32px}.zeker p{margin:10px 0}.valstrik{position:absolute;left:-9999px}:focus-visible{outline:4px solid #f2b400;outline-offset:2px}
.ja{background:#dff3e3}.wit{border:2px solid #6f87a8}.b.keus{place-items:center start;text-align:left;font-weight:400;border:2px solid #6f87a8;border-radius:12px;min-height:54px}.b.keus.aan{background:#123f7a;color:#fff;font-weight:700}.b.tekst{background:none;text-decoration:underline;width:auto;min-height:46px;padding:0}.zegt{background:#fff5d1;border-radius:14px;padding:10px 14px}
.gz{display:grid;grid-template-columns:repeat(auto-fill,minmax(70px,1fr));gap:10px 6px}.g{position:relative;display:grid;justify-items:center;gap:2px;font-size:16px;line-height:1.2;color:inherit;text-decoration:none}.g>span:last-child{max-width:100%;overflow:hidden;text-overflow:ellipsis}.g.ik .pf{border:4px solid #2e8b47}.g i{position:absolute;top:-4px;left:calc(50% + 12px);width:26px;height:26px;border-radius:50%;border:2px solid #0f2747;background:#ffd24a;display:grid;place-items:center}.g svg{width:15px;height:15px;fill:#0f2747}
textarea.brief{font-size:18px;line-height:1.5;font-weight:400;resize:vertical}.kiesmail{text-decoration:none;gap:4px}.uitleg{background:#e8f1fc;border-radius:12px;padding:12px;font-size:17px;display:grid;gap:8px}
.mailtje{white-space:pre-line;background:#f6f8fb;border:2px solid #cfe1f7;border-radius:12px;padding:14px;font-size:18px}
</style></head><body><main><a class="logo" href="./" aria-label="RopUit, naar het begin"><svg viewBox="0 0 328 164" role="img" aria-label="RopUit, samen op stap"><path fill="#123f7a" d="M16.6 92.8Q12.1 92.8 10.2 91.4Q8.3 90.1 7.9 87.9Q7.5 85.8 7.5 83.6V32Q7.5 29.8 7.9 27.7Q8.3 25.6 10.2 24.2Q12.1 22.9 16.7 22.9H36.8Q40.6 22.9 45 24.4Q49.4 26 53.3 29.2Q57.2 32.4 59.7 37.2Q62.2 42 62.2 48.6Q62.2 53.2 60.9 57.2Q59.5 61.2 56.9 64.5Q54.2 67.7 50.5 70.2Q46.7 72.6 41.9 74H25.8V83.7Q25.8 85.9 25.4 88Q25 90.1 23.1 91.4Q21.2 92.8 16.6 92.8ZM58.5 90.4Q54 93.8 51.4 93.2Q48.8 92.5 45.8 88.5L27.4 63.5L48.2 60.9L60.6 77.6Q62.6 80.5 63.2 82.5Q63.7 84.5 62.6 86.3Q61.5 88.1 58.5 90.4ZM25.8 55.8H36.8Q37.7 55.8 39 55.5Q40.2 55.1 41.3 54.2Q42.4 53.4 43.2 52Q43.9 50.6 43.9 48.5Q43.9 46.4 42.9 44.8Q41.9 43.1 40.2 42.1Q38.6 41.2 36.6 41.2H25.8ZM164.4 91.7Q159.5 91.7 155.9 89.7Q152.3 87.7 150 84.2Q147.7 80.8 146.6 76.4Q145.5 72 145.6 67.1Q145.7 62.3 146.9 57.8Q148 53.3 150.3 49.8Q152.6 46.3 156.1 44.2Q159.6 42.2 164.4 42.2Q168.8 42.2 173 44.3Q177.1 46.4 180.4 50Q183.7 53.5 185.6 58Q187.5 62.5 187.5 67.3Q187.5 72.3 185.6 76.8Q183.7 81.2 180.5 84.6Q177.2 87.9 173.1 89.8Q168.9 91.7 164.4 91.7ZM145.9 114.1Q141.5 114.1 139.6 112.8Q137.7 111.5 137.4 109.5Q137 107.5 137 105.3V51Q137 48.8 137.4 46.8Q137.7 44.8 139.6 43.4Q141.4 42.1 145.8 42.1Q149.3 42.1 151.6 43Q153.9 44 154.9 46V105.2Q155.1 107.4 154.7 109.5Q154.2 111.5 152.3 112.8Q150.4 114.1 145.9 114.1ZM162 74.7Q164 74.7 165.7 73.7Q167.3 72.7 168.3 71.1Q169.3 69.4 169.3 67.5Q169.3 65.5 168.4 63.9Q167.4 62.2 165.8 61.2Q164.1 60.3 162.1 60.3Q160.1 60.3 158.5 61.3Q156.8 62.3 155.9 63.9Q154.9 65.5 154.9 67.5Q154.9 69.4 155.9 71.1Q156.9 72.7 158.5 73.7Q160.1 74.7 162 74.7Z"/><path fill="#0f2747" d="M222.1 94Q214.5 94 208.8 91Q203 87.9 199.1 82.9Q195.2 77.9 193.2 71.9Q191.3 65.9 191.3 60V32Q191.3 29.7 191.7 27.6Q192.1 25.5 194 24.1Q195.9 22.8 200.5 22.8Q205.1 22.8 207 24.1Q208.9 25.5 209.3 27.6Q209.7 29.7 209.7 32.1V60Q209.7 63.3 210.8 66.9Q211.9 70.5 214.7 73Q217.4 75.6 222.4 75.6Q226.2 75.6 229 73.7Q231.8 71.7 233.4 68.2Q234.9 64.6 234.9 59.9V31.5Q234.9 29.3 235.4 27.3Q235.8 25.4 237.7 24.1Q239.6 22.8 244.1 22.8Q248.7 22.8 250.6 24.2Q252.4 25.6 252.8 27.7Q253.2 29.8 253.2 32.1V60.2Q253.2 66.2 251.2 72.2Q249.2 78.1 245.2 83Q241.3 88 235.5 91Q229.7 94 222.1 94ZM268.5 92.9Q264 92.9 262.1 91.6Q260.2 90.2 259.9 88.1Q259.5 86 259.5 83.8V51.2Q259.5 49 259.9 47Q260.3 44.9 262.2 43.5Q264.1 42.2 268.6 42.2Q273.1 42.2 275 43.5Q276.8 44.9 277.2 47Q277.6 49.1 277.6 51.4V83.9Q277.6 86.1 277.2 88.2Q276.8 90.3 275 91.6Q273.1 92.9 268.5 92.9ZM268.5 37.3Q264 37.3 262.1 35.9Q260.2 34.6 259.9 32.5Q259.5 30.4 259.5 28.2Q259.5 25.9 259.9 23.8Q260.3 21.8 262.2 20.5Q264.1 19.2 268.6 19.2Q273.1 19.2 275 20.5Q276.8 21.9 277.2 24Q277.6 26.1 277.6 28.3Q277.6 30.5 277.2 32.6Q276.8 34.7 275 36Q273.1 37.3 268.5 37.3ZM311.3 92.9Q306 92.9 302.1 91.7Q298.2 90.5 295.7 88Q293.1 85.5 291.9 81.7Q290.6 77.9 290.6 72.8V34Q290.6 31.7 291 29.7Q291.4 27.8 293.3 26.5Q295.2 25.3 299.7 25.3Q304.1 25.3 306 26.6Q307.9 28 308.3 30.1Q308.7 32.2 308.7 34.4V71.9Q308.7 73 308.9 73.8Q309 74.5 309.3 74.9Q309.6 75.3 310.1 75.5Q310.6 75.7 311.4 75.7Q314 75.7 316.1 76.1Q318.1 76.5 319.2 78.2Q320.4 79.9 320.4 83.9Q320.4 88.4 319 90.3Q317.6 92.2 315.5 92.6Q313.4 92.9 311.3 92.9ZM288.5 42.7H300.2L314 42.2Q316.2 42.2 318.2 42.6Q320.3 43 321.6 44.9Q323 46.8 323 51.4Q323 55.6 321.6 57.5Q320.3 59.4 318.2 59.9Q316.2 60.4 313.9 60.4L301.2 60.1H288.1Q284.7 59.9 283.4 57.9Q282.1 55.9 282.1 51.3Q282.1 47 283.7 44.8Q285.3 42.7 288.5 42.7ZM88.4 154.5Q87.1 154.5 86.1 154.1Q85.1 153.8 84.4 153.4Q83.7 152.9 83.3 152.4Q82.9 152 82.8 151.8Q82.4 151.2 82.3 150.8Q82.2 150.4 82.4 150Q82.6 149.6 83.1 149.1Q83.6 148.6 84.1 148.6Q84.6 148.5 85 148.8Q85.5 149.1 85.9 149.6Q86.5 150.3 87.1 150.6Q87.7 150.9 88.3 150.9Q89.1 150.9 89.7 150.7Q90.3 150.5 90.6 150Q90.9 149.6 90.9 148.9Q90.9 148.4 90.5 148Q90.1 147.7 89.4 147.4Q88.7 147.2 87.8 147Q87 146.7 86.2 146.4Q85.6 146.2 85.1 145.9Q84.6 145.6 84.1 145.2Q83.6 144.8 83.3 144.3Q82.9 143.8 82.7 143.1Q82.6 142.4 82.6 141.6Q82.6 140.1 83.3 138.9Q84 137.8 85.3 137.1Q86.6 136.5 88.3 136.5Q89.4 136.5 90.2 136.7Q91.1 136.9 91.6 137.2Q92.2 137.4 92.5 137.7Q92.9 137.9 93 138.1Q93.7 138.8 93.8 139.2Q93.9 139.7 93.3 140.5Q92.6 141.4 92 141.5Q91.4 141.6 90.6 141.1Q90.3 140.8 90 140.6Q89.7 140.3 89.3 140.2Q88.9 140.1 88.2 140.1Q87.8 140.1 87.5 140.2Q87.1 140.3 86.9 140.5Q86.6 140.7 86.5 141Q86.3 141.2 86.3 141.6Q86.3 142.2 86.7 142.5Q87.1 142.9 87.7 143.1Q88.4 143.3 89.2 143.5Q90 143.7 90.8 143.9Q91.5 144.2 92.2 144.5Q92.9 144.9 93.5 145.4Q94 146 94.4 146.8Q94.7 147.7 94.7 148.8Q94.7 150.3 94.1 151.4Q93.6 152.5 92.6 153.2Q91.7 153.8 90.6 154.2Q89.5 154.5 88.4 154.5ZM106.5 154.2Q105.6 154.2 105.1 153.9Q104.7 153.6 104.7 153.1L105 152.7Q104.8 152.9 104.4 153.3Q104 153.6 103.3 153.9Q102.6 154.2 101.6 154.2Q100.5 154.2 99.4 153.7Q98.4 153.2 97.6 152.3Q96.8 151.4 96.3 150.3Q95.9 149.2 95.9 147.9Q95.9 146.7 96.3 145.6Q96.8 144.5 97.6 143.6Q98.4 142.8 99.4 142.2Q100.5 141.8 101.6 141.8Q102.5 141.8 103.2 142Q103.8 142.3 104.3 142.6Q104.7 143 104.9 143.3L104.7 142.9Q104.7 142.3 105.1 142Q105.6 141.7 106.5 141.7Q107.4 141.7 107.8 142Q108.2 142.3 108.3 142.7Q108.4 143.2 108.4 143.7V152.3Q108.4 152.8 108.3 153.2Q108.2 153.7 107.8 153.9Q107.4 154.2 106.5 154.2ZM102.2 150.5Q102.8 150.5 103.3 150.1Q103.9 149.8 104.2 149.2Q104.5 148.7 104.5 147.9Q104.5 147.2 104.2 146.7Q103.9 146.1 103.3 145.8Q102.8 145.4 102.1 145.4Q101.4 145.4 100.8 145.8Q100.3 146.1 99.9 146.7Q99.6 147.3 99.6 148Q99.6 148.7 99.9 149.2Q100.3 149.8 100.8 150.1Q101.4 150.5 102.2 150.5ZM112.2 154.2Q111.3 154.2 110.9 153.9Q110.5 153.7 110.4 153.2Q110.4 152.8 110.4 152.3V143.6Q110.4 143.1 110.4 142.7Q110.5 142.2 110.9 142Q111.3 141.7 112.3 141.7Q113.2 141.7 113.6 142.1Q114 142.4 114 143.3L113.7 143.6Q113.8 143.4 114 143.1Q114.3 142.8 114.7 142.5Q115.1 142.2 115.6 141.9Q116.1 141.7 116.8 141.7Q117.6 141.7 118.2 141.9Q118.9 142.2 119.4 142.6Q120 143.1 120.4 143.8Q120.7 143.3 121.2 142.8Q121.7 142.3 122.4 142Q123.1 141.7 124 141.7Q125.4 141.7 126.4 142.4Q127.4 143.2 128 144.6Q128.5 145.9 128.5 147.9V152.3Q128.5 152.8 128.4 153.3Q128.3 153.7 127.9 154Q127.5 154.2 126.6 154.2Q125.7 154.2 125.3 153.9Q124.9 153.7 124.8 153.2Q124.7 152.8 124.7 152.3V147.8Q124.7 147.1 124.5 146.6Q124.4 146 124 145.7Q123.6 145.4 123.1 145.4Q122.5 145.4 122.1 145.7Q121.7 146 121.5 146.5Q121.3 147.1 121.3 147.9V152.3Q121.3 152.8 121.2 153.3Q121.1 153.7 120.7 154Q120.2 154.2 119.3 154.2Q118.4 154.2 118.1 153.9Q117.7 153.7 117.6 153.2Q117.5 152.8 117.5 152.3V147.8Q117.5 147.1 117.4 146.5Q117.2 146 116.8 145.7Q116.5 145.4 115.9 145.4Q115.3 145.4 114.9 145.8Q114.5 146.1 114.3 146.6Q114.1 147.2 114.1 147.8V152.3Q114.1 152.8 114 153.3Q113.9 153.7 113.5 154Q113.1 154.2 112.2 154.2ZM136.7 154.4Q134.9 154.4 133.6 153.9Q132.4 153.3 131.6 152.4Q130.8 151.4 130.4 150.3Q130 149.1 130 148Q130 146.1 130.9 144.6Q131.7 143.2 133.2 142.4Q134.7 141.5 136.7 141.5Q138.1 141.5 139.2 142Q140.2 142.4 140.9 143.2Q141.6 143.9 141.9 144.8Q142.3 145.6 142.3 146.4Q142.3 147.8 141.6 148.4Q141 149.1 139.9 149.1H134Q134 149.8 134.4 150.2Q134.9 150.7 135.5 150.9Q136.1 151.2 136.8 151.2Q137.4 151.2 137.9 151.1Q138.3 151 138.6 150.9Q139 150.8 139.2 150.7Q139.5 150.6 139.7 150.5Q139.9 150.4 140.1 150.4Q140.5 150.4 140.8 150.6Q141.1 150.8 141.4 151.3Q141.6 151.6 141.6 151.8Q141.7 152.1 141.7 152.3Q141.7 152.9 141.1 153.4Q140.5 153.9 139.4 154.2Q138.2 154.4 136.7 154.4ZM134 147.1H137.9Q138.3 147.1 138.5 146.9Q138.7 146.8 138.7 146.4Q138.7 145.9 138.4 145.6Q138.2 145.2 137.7 145.1Q137.2 144.9 136.6 144.9Q135.9 144.9 135.3 145.2Q134.7 145.5 134.3 146Q134 146.5 134 147.1ZM145.8 154.2Q144.8 154.2 144.4 153.9Q144.1 153.7 144 153.2Q143.9 152.8 143.9 152.3V143.5Q143.9 143.1 144 142.6Q144.1 142.2 144.5 142Q144.9 141.7 145.8 141.7Q146.6 141.7 147 141.9Q147.3 142.2 147.4 142.4Q147.6 142.8 147.6 143Q147.6 143.3 147.6 143.4L147.5 143.8Q147.5 143.5 147.9 143.1Q148.2 142.7 148.7 142.4Q149.2 142.1 149.8 141.9Q150.4 141.7 151 141.7Q152.2 141.7 153.1 142.2Q154 142.6 154.7 143.4Q155.3 144.2 155.7 145.4Q156 146.5 156 147.8V152.3Q156 152.8 155.9 153.3Q155.8 153.7 155.4 153.9Q155.1 154.2 154.1 154.2Q153.2 154.2 152.8 153.9Q152.4 153.7 152.3 153.2Q152.2 152.8 152.2 152.3V147.8Q152.2 147.1 152 146.5Q151.7 146 151.2 145.7Q150.7 145.4 150 145.4Q149.3 145.4 148.7 145.7Q148.2 146 147.9 146.6Q147.6 147.1 147.6 147.8V152.3Q147.6 152.8 147.6 153.3Q147.5 153.7 147.1 153.9Q146.7 154.2 145.8 154.2ZM170 154.4Q168.8 154.4 167.7 154Q166.5 153.5 165.5 152.7Q164.6 151.8 164 150.6Q163.5 149.4 163.5 148Q163.5 146.6 164 145.5Q164.5 144.3 165.4 143.4Q166.3 142.5 167.4 142Q168.6 141.5 169.9 141.5Q171.7 141.5 173.2 142.3Q174.7 143.2 175.5 144.7Q176.4 146.2 176.4 147.9Q176.4 149.5 175.8 150.7Q175.3 151.8 174.3 152.7Q173.4 153.6 172.3 154Q171.1 154.4 170 154.4ZM169.9 150.7Q170.5 150.7 171.2 150.4Q171.8 150.1 172.2 149.4Q172.6 148.8 172.6 147.9Q172.6 147.1 172.3 146.5Q171.9 145.9 171.3 145.6Q170.7 145.2 169.9 145.2Q169.2 145.2 168.6 145.6Q168 145.9 167.6 146.6Q167.3 147.2 167.3 147.9Q167.3 148.8 167.7 149.5Q168.1 150.1 168.7 150.4Q169.3 150.7 169.9 150.7ZM184.5 154Q183.3 154 182.3 153.5Q181.4 153 180.8 152.2Q180.2 151.3 179.9 150.2Q179.6 149.2 179.6 147.9Q179.6 146.7 179.9 145.5Q180.2 144.4 180.9 143.6Q181.5 142.7 182.4 142.2Q183.3 141.7 184.5 141.7Q185.6 141.7 186.7 142.2Q187.7 142.7 188.5 143.6Q189.3 144.4 189.8 145.6Q190.2 146.7 190.2 147.9Q190.2 149.2 189.8 150.3Q189.3 151.4 188.5 152.2Q187.7 153.1 186.7 153.5Q185.6 154 184.5 154ZM179.7 159.4Q178.8 159.4 178.4 159.1Q178 158.9 177.9 158.5Q177.8 158.1 177.8 157.6V143.6Q177.8 143.1 177.9 142.7Q178 142.3 178.4 142Q178.8 141.7 179.7 141.7Q180.4 141.7 180.9 141.9Q181.4 142.2 181.6 142.7V157.6Q181.6 158 181.5 158.4Q181.4 158.9 181 159.1Q180.6 159.4 179.7 159.4ZM184 150.5Q184.7 150.5 185.2 150.1Q185.8 149.8 186.1 149.2Q186.5 148.7 186.5 147.9Q186.5 147.2 186.1 146.7Q185.8 146.1 185.3 145.8Q184.7 145.4 184 145.4Q183.3 145.4 182.8 145.8Q182.2 146.1 181.9 146.7Q181.6 147.2 181.6 147.9Q181.6 148.7 181.9 149.2Q182.2 149.8 182.8 150.1Q183.3 150.5 184 150.5ZM202.3 154.4Q201.6 154.4 200.8 154.3Q200 154.1 199.3 153.8Q198.5 153.6 198 153.2Q197.5 152.8 197.5 152.3Q197.4 152 197.5 151.7Q197.5 151.4 197.7 151.1Q197.9 150.8 198.1 150.5Q198.3 150.2 198.6 150.1Q198.8 150.1 199.2 150.2Q199.6 150.2 200 150.4Q200.4 150.6 200.8 150.8Q201.2 151 201.7 151.2Q202.1 151.3 202.6 151.3Q203.3 151.3 203.7 151.1Q204.1 150.9 204.1 150.6Q204.1 150.3 203.9 150.1Q203.7 149.9 203.5 149.8Q203.2 149.7 202.8 149.6Q202.4 149.4 202 149.3Q201.5 149.2 201.1 149.1Q200.5 148.9 199.9 148.7Q199.3 148.4 198.8 147.9Q198.4 147.5 198.1 146.9Q197.8 146.2 197.8 145.3Q197.8 144.1 198.4 143.2Q199 142.4 200.1 142Q201.2 141.6 202.7 141.6Q203.2 141.6 203.6 141.6Q204.1 141.7 204.5 141.8Q205 141.9 205.4 142.1Q205.8 142.2 206.2 142.5Q207 142.8 207 143.4Q207 144.1 206.6 144.7Q206.3 145.1 206 145.3Q205.7 145.5 205.4 145.4Q205 145.3 204.5 145.1Q204.1 144.8 203.6 144.6Q203 144.4 202.5 144.4Q202.1 144.4 201.8 144.6Q201.5 144.7 201.4 144.9Q201.2 145.1 201.2 145.3Q201.2 145.6 201.4 145.8Q201.6 146 201.9 146.1Q202.2 146.2 202.7 146.3Q203.1 146.4 203.6 146.6Q204.3 146.7 205 146.9Q205.7 147.1 206.3 147.5Q206.9 147.9 207.2 148.6Q207.6 149.2 207.6 150.3Q207.6 152.3 206.2 153.4Q204.8 154.4 202.3 154.4ZM215.7 154.2Q214.4 154.2 213.5 153.9Q212.6 153.7 212 153.1Q211.4 152.5 211.1 151.6Q210.8 150.8 210.8 149.5V139.4Q210.8 138.9 210.9 138.5Q211 138.1 211.4 137.8Q211.8 137.6 212.7 137.6Q213.6 137.6 214 137.8Q214.4 138.1 214.4 138.5Q214.5 138.9 214.5 139.4V149.4Q214.5 149.8 214.6 150Q214.7 150.3 214.8 150.4Q214.9 150.6 215.1 150.6Q215.4 150.7 215.7 150.7Q216.2 150.7 216.7 150.8Q217.1 150.8 217.3 151.2Q217.6 151.6 217.6 152.4Q217.6 153.3 217.3 153.7Q217 154.1 216.6 154.1Q216.1 154.2 215.7 154.2ZM210 141.9H212.8L216.2 141.8Q216.7 141.8 217.1 141.9Q217.5 142 217.8 142.4Q218.1 142.8 218.1 143.7Q218.1 144.6 217.8 145Q217.6 145.4 217.1 145.5Q216.7 145.6 216.2 145.6L212.9 145.5H209.9Q209.2 145.5 208.9 145.1Q208.6 144.7 208.6 143.7Q208.6 142.8 209 142.4Q209.3 141.9 210 141.9ZM229.7 154.2Q228.8 154.2 228.4 153.9Q227.9 153.6 227.9 153.1L228.2 152.7Q228 152.9 227.6 153.3Q227.2 153.6 226.5 153.9Q225.8 154.2 224.8 154.2Q223.7 154.2 222.6 153.7Q221.6 153.2 220.8 152.3Q220 151.4 219.5 150.3Q219.1 149.2 219.1 147.9Q219.1 146.7 219.5 145.6Q220 144.5 220.8 143.6Q221.6 142.8 222.6 142.2Q223.7 141.8 224.8 141.8Q225.7 141.8 226.4 142Q227 142.3 227.5 142.6Q227.9 143 228.1 143.3L227.9 142.9Q227.9 142.3 228.4 142Q228.8 141.7 229.7 141.7Q230.6 141.7 231 142Q231.4 142.3 231.5 142.7Q231.6 143.2 231.6 143.7V152.3Q231.6 152.8 231.5 153.2Q231.4 153.7 231 153.9Q230.6 154.2 229.7 154.2ZM225.4 150.5Q226 150.5 226.6 150.1Q227.1 149.8 227.4 149.2Q227.7 148.7 227.7 147.9Q227.7 147.2 227.4 146.7Q227.1 146.1 226.5 145.8Q226 145.4 225.3 145.4Q224.6 145.4 224 145.8Q223.5 146.1 223.1 146.7Q222.8 147.3 222.8 148Q222.8 148.7 223.1 149.2Q223.5 149.8 224.1 150.1Q224.6 150.5 225.4 150.5ZM240.1 154Q238.9 154 238 153.5Q237 153 236.4 152.2Q235.8 151.3 235.5 150.2Q235.2 149.2 235.2 147.9Q235.2 146.7 235.5 145.5Q235.9 144.4 236.5 143.6Q237.1 142.7 238 142.2Q238.9 141.7 240.1 141.7Q241.2 141.7 242.3 142.2Q243.3 142.7 244.1 143.6Q244.9 144.4 245.4 145.6Q245.8 146.7 245.8 147.9Q245.8 149.2 245.4 150.3Q244.9 151.4 244.1 152.2Q243.3 153.1 242.3 153.5Q241.3 154 240.1 154ZM235.3 159.4Q234.4 159.4 234 159.1Q233.6 158.9 233.6 158.5Q233.5 158.1 233.5 157.6V143.6Q233.5 143.1 233.5 142.7Q233.6 142.3 234 142Q234.4 141.7 235.3 141.7Q236.1 141.7 236.5 141.9Q237 142.2 237.2 142.7V157.6Q237.2 158 237.1 158.4Q237 158.9 236.6 159.1Q236.2 159.4 235.3 159.4ZM239.6 150.5Q240.3 150.5 240.9 150.1Q241.4 149.8 241.8 149.2Q242.1 148.7 242.1 147.9Q242.1 147.2 241.8 146.7Q241.4 146.1 240.9 145.8Q240.3 145.4 239.6 145.4Q239 145.4 238.4 145.8Q237.8 146.1 237.5 146.7Q237.2 147.2 237.2 147.9Q237.2 148.7 237.5 149.2Q237.9 149.8 238.4 150.1Q239 150.5 239.6 150.5Z"/><g transform="translate(59.4 26) scale(.8)"><circle cx="50" cy="50" r="24" fill="#ffd24a" stroke="#f2a900" stroke-width="9"/><path fill="none" stroke="#f2a900" stroke-width="8" stroke-linecap="round" d="M50 7v7M50 86v7M7 50h7M86 50h7M19.6 19.6l5 5M75.4 75.4l5 5M19.6 80.4l5-5M75.4 24.6l5-5"/></g></svg></a><?= $baas ? $link(DASHBOARD, 'Naar beheer', 'geel') : '' ?><section class="vak"><h1><?= $kop ?></h1><?= $fout !== '' ? '<p class="fout" role="alert">' . $h($fout) . '</p>' : '' ?><?= $bericht !== '' ? '<p class="ok" role="status">' . $h($bericht) . '</p>' : '' ?><?= $o ?></section></main>
<script nonce="<?= $nonce ?>">
<?= $snel ?>
// Maakt de foto op het toestel zelf klein en vierkant, voordat hij wordt verstuurd.
const f=document.getElementById('fo');if(f)f.addEventListener('change',()=>{const b=f.files[0];if(!b)return;const g=new Image,u=URL.createObjectURL(b);g.onload=()=>{const c=document.createElement('canvas'),k=Math.min(g.width,g.height);c.width=c.height=480;const x=c.getContext('2d');x.fillStyle='#fff';x.fillRect(0,0,480,480);x.drawImage(g,(g.width-k)/2,(g.height-k)/2,k,k,0,0,480,480);c.toBlob(q=>{if(q){const d=new DataTransfer;d.items.add(new File([q],'foto.jpg',{type:'image/jpeg'}));f.files=d.files}URL.revokeObjectURL(u)},'image/jpeg',.9)};g.src=u});
</script></body></html>
