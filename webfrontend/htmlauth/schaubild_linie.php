<?php
if (!function_exists('ld_config')) {
    $ld_sb = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $ld_sb . '/ld_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('ld_schaubild')) {

function ld_schaubild_befehle()
{
    return array('starten' => 'start', 'anhalten' => 'stop', 'automatik' => 'auto', 'heim' => 'home', 'feierabend' => 'eod', 'handbetrieb' => 'man',
        'auftrag' => 'job', 'kante' => 'kante', 'party' => 'party', 'pause' => 'pause', 'regenverzoegerung' => 'regenverz', 'tastensperre' => 'sperre',
        'zone' => 'zone', 'mehrzeit' => 'mehrzeit', 'aktualisieren' => 'aktualisieren', 'messer_gewechselt' => 'blade_reset');
}

function ld_schaubild_cfg()
{
    $z = null;
    return ld_config($z, false);
}

function ld_schaubild_adresse($cmd, $nr, array $c, $p = '')
{
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '' ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST']) : (gethostname() ?: 'loxberry');
    return 'http://' . $host . '/plugins/' . ld_paths()['plugin'] . '/mower.php?cmd=' . $cmd . $p . '&token=' . rawurlencode((string) $c['aktionstoken']) . ($nr > 1 ? '&dev=' . $nr : '');
}

function ld_schaubild_regler($nr, array $m, array $s, array $c, $viele)
{
    $worte = array('starten' => 'STARTEN', 'anhalten' => 'ANHALTEN', 'automatik' => 'AUTOMATIK', 'heim' => 'HEIM', 'auftrag' => 'AUFTRAG',
        'kante' => 'KANTE', 'party' => 'PARTY', 'regenverzoegerung' => 'REGENVERZ', 'messer_gewechselt' => 'MESSER');
    $namen = array_merge($s['maeht'] < 0 ? array('starten', 'anhalten') : array($s['maeht'] === 1 ? 'anhalten' : 'starten'), array('heim', 'automatik'));
    if ($viele < 4) { $namen[] = 'auftrag'; }
    if ($viele < 3) { $namen = array_merge($namen, array('messer_gewechselt')); }
    if ($viele === 1) { $namen = array_merge($namen, array('kante', 'party', 'regenverzoegerung')); }
    $aus = array();
    foreach ($namen as $b) {
        $cmd = ld_schaubild_befehle()[$b];
        $r = array('id' => $b . '_' . $nr, 'name' => ld_t('BEFEHL.K_' . $worte[$b]), 'befehl' => ($nr > 1 ? '{nr}/' : '') . $b, 'rueckmeldung' => false, 'gefahr' => true,
            'frage' => sprintf(ld_t($b === 'messer_gewechselt' ? 'BILD.F_MESSER' : 'BILD.F_BEFEHL'), $m['name']));
        if ($b === 'auftrag') { $r = array('frage' => sprintf(ld_t('BILD.F_AUFTRAG'), $m['name']), 'einheit' => 'min', 'anfang' => 60, 'schritt' => 30, 'hilfe' => ld_t('BILD.R_AUFTRAG')) + $r; }
        if ($b === 'regenverzoegerung') { $r += array('einheit' => 'min', 'wert' => $s['regenverz'] >= 0 ? $s['regenverz'] : null, 'schritt' => 30); }
        if ($b === 'party') { $r['wert'] = $s['party'] >= 0 ? $s['party'] : null; }
        if ($nr > 1) { $r['teile'] = array('nr' => (string) $nr); }
        if (trim((string) $c['aktionstoken']) !== '') { $r['http'] = ld_schaubild_adresse($cmd, $nr, $c, in_array($b, array('auftrag', 'regenverzoegerung', 'party'), true) ? '&p={w}' : ''); }
        $aus[] = $r;
    }
    return $aus;
}

function ld_schaubild_karte($nr, array $m, array $s, $da, array $L)
{
    $k = array('name' => $m['name'], 'text' => ld_state_text($s), 'werte' => array(), 'regler' => array(),
        'lage' => !$da ? 'weg' : ($s['fehler'] > 0 ? 'fehler' : ($s['messer_warn'] === 1 || $s['regen'] === 1 ? 'warn' : ($s['maeht'] === 1 ? 'an' : 'aus'))));
    $w = function ($name, $wert, $einheit, $stellen = 0) use (&$k, $L) { $k['werte'][] = array($name, schaubild_mit($wert, array('einheit' => $einheit, 'stellen' => $stellen), $L)); };
    if ($da) {
        if ($s['modus'] >= 0) { $k['werte'][] = array(ld_t('BILD.MODUS'), ld_t('MODUS.M' . (int) $s['modus'])); }
        if ($s['naechster'] >= 0) { $k['werte'][] = array(ld_t('BILD.NAECHSTER'), schaubild_wochentag(time() + 60 * $s['naechster'], $L) . ' ' . date('H:i', time() + 60 * $s['naechster'])); }
        if ($s['stunden'] >= 0) { $w(ld_t('BILD.STUNDEN'), $s['stunden'], 'h'); }
        if ($s['akkutemp'] > -999) { $w(ld_t('BILD.AKKUTEMP'), $s['akkutemp'], '°C', 1); }
        if ($s['wlan'] > -999) { $w('WLAN', $s['wlan'], 'dBm'); }
        if ($s['regen'] === 1) { $k['werte'][] = array(ld_t('BILD.REGEN'), $s['regenrest'] > 0 ? sprintf(ld_t('BILD.REGEN_REST'), schaubild_dauer(60 * $s['regenrest'], $L)) : ld_t('TEXT.JA')); }
        if ($s['zone'] > 0) { $k['werte'][] = array(ld_t('BILD.ZONE'), (string) $s['zone']); }
        if ($s['fehler'] > 0) { $k['werte'][] = array(ld_t('BILD.FEHLER'), $s['lfehler'] > 0 ? ld_lfehler_text($s['lfehler'], ld_sprache()) : ld_lstatus_text($s['lcode'], ld_sprache())); }
    }
    $f = ld_fehler_von($nr);
    $f = end($f);
    if (isset($f['ts'], $f['text']) && !($s['fehler'] > 0)) { $k['werte'][] = array(ld_t('BILD.LETZTER_FEHLER'), date('d.m. H:i', (int) $f['ts']) . ' ' . (string) $f['text']); }
    return $k;
}

function ld_schaubild()
{
    $L = ld_schaubild_linie();
    $c = ld_schaubild_cfg();
    $vorher = ld_nur_lesen();
    ld_nur_lesen(true);
    $alle = ld_mowers();
    $d = ld_dienst_stand();
    $stand = null;
    $ringe = $karten = $regler = $spuren = $akku = $temp = $tage = $plan = array();
    $jetzt = time();
    $klassen = array('maeht' => 'gut', 'laedt' => 'plan', 'faehrt' => 1, 'regen' => 'warn', 'stoerung' => 'schlecht', 'wartung' => 'ernst', 'steht' => 'grau');
    foreach ($alle as $nr => $m) {
        $s = ld_state($nr, $d);
        $da = !empty($s['ok']);
        if ($s['ts'] > 0) { $stand = $stand === null ? $s['ts'] : min($stand, $s['ts']); }
        $vor = count($alle) > 1 ? $m['name'] . ': ' : '';
        $ringe[] = array('name' => $vor . ld_t('BILD.AKKU'), 'wert' => $da && $s['batterie'] >= 0 ? $s['batterie'] : null, 'einheit' => '%', 'min' => 0, 'max' => 100,
            'unter' => $s['laedt'] === 1 ? ld_t('BILD.LAEDT') : '', 'art' => $da && $s['batterie'] < 20 ? 'warn' : 'gut');
        $ringe[] = array('name' => $vor . ld_t('BILD.MESSER'), 'wert' => $s['messerh'] >= 0 ? $s['messerh'] : null, 'einheit' => 'h', 'min' => 0, 'max' => max($m['blade_hours'], (int) $s['messerh']),
            'unter' => $s['messer_rest'] < 0 ? '' : ($s['messer_rest'] > 0 ? sprintf(ld_t('BILD.MESSER_REST'), schaubild_mit($s['messer_rest'], array('einheit' => 'h'), $L)) : ld_t('BILD.MESSER_FAELLIG')),
            'art' => $s['messer_warn'] === 1 ? 'warn' : 'plan', 'marken' => array(array('name' => ld_t('BILD.WECHSEL'), 'wert' => $m['blade_hours'])));
        $k = ld_schaubild_karte($nr, $m, $s, $da, $L);
        $neu = ld_schaubild_regler($nr, $m, $s, $c, count($alle));
        foreach (count($regler) + count($neu) > 12 ? array() : $neu as $r) { $regler[] = $r; $k['regler'][] = $r['id']; }
        $karten[] = $k;
        $str = array();
        foreach ($s['plan'] as $x) { $str[] = array('von' => $x[0], 'bis' => min($x[1], $jetzt + 7 * 86400), 'art' => 'plan'); }
        if ($str) { $plan[] = array('name' => $m['name'], 'strecken' => $str); }
        if (empty($c['stat_ein'])) { continue; }
        $v = ld_verlauf_lesen($m['kennung']);
        $str = array();
        foreach ($v['s'] as $x) {
            if ($x[1] < $jetzt - 86400 || !isset($klassen[$x[2]])) { continue; }
            $str[] = array('von' => max($x[0], $jetzt - 86400), 'bis' => max($x[1], $x[0] + 60), 'art' => $klassen[$x[2]], 'text' => ld_t('BILD.Z_' . strtoupper($x[2])));
        }
        $spuren[] = array('name' => $m['name'], 'strecken' => $str);
        foreach ($v['p'] as $x) {
            if ($x[0] < $jetzt - 86400) { continue; }
            $akku[$nr][] = array($x[0], $x[1]);
            $temp[$nr][] = array($x[0], $x[2]);
        }
        foreach (ld_verlauf_tage($m['kennung'], $jetzt) as $tag => $min) { $tage[$tag][$nr] = $min; }
    }
    ld_nur_lesen($vorher);
    $teile = array(
        array('art' => 'ring', 'id' => 'akku', 'titel' => ld_t('BILD.T_RING'), 'ringe' => $ringe, 'leer' => ld_t('BILD.LEER')),
        array('art' => 'karten', 'id' => 'maeher', 'titel' => ld_t('BILD.T_KARTEN'), 'karten' => $karten, 'leer' => ld_t('BILD.LEER')),
    );
    if ($alle && !empty($c['stat_ein'])) {
        $legende = array();
        foreach ($klassen as $n => $a) { $legende[$a] = ld_t('BILD.Z_' . strtoupper($n)); }
        $leer = ld_t('BILD.LEER_VERLAUF');
        $reihen = function (array $q) use ($alle) {
            $aus = array();
            foreach ($q as $nr => $p) { if (array_filter(array_column($p, 1), 'is_numeric')) { $aus[] = array('name' => $alle[$nr]['name'], 'punkte' => $p); } }
            return $aus;
        };
        $balken = array();
        foreach ($tage as $tag => $je) {
            $x = array('name' => schaubild_wochentag($tag, $L), 'text' => date('d.m.', $tag), 'jetzt' => date('Ymd', $tag) === date('Ymd', $jetzt));
            $da = array_filter($je, 'is_int');
            $x['wert'] = $da ? array_sum($da) : null;
            if (count($alle) > 1) { $x['teile'] = array(); foreach ($je as $n => $w) { $x['teile'][] = array($alle[$n]['name'], (int) $w); } } else { $x['art'] = 'gut'; }
            $balken[] = $x;
        }
        $teile[] = array('art' => 'zeitleiste', 'id' => 'tag', 'titel' => ld_t('BILD.T_TAG'), 'text' => ld_t('BILD.X_TAG'), 'von' => $jetzt - 86400, 'bis' => $jetzt, 'jetzt' => $jetzt, 'legende' => $legende, 'spuren' => $spuren, 'leer' => $leer);
        $teile[] = array('art' => 'verlauf', 'id' => 'akkulauf', 'titel' => ld_t('BILD.T_AKKU'), 'einheit' => '%', 'min' => 0, 'max' => 100, 'von' => $jetzt - 86400, 'bis' => $jetzt, 'luecke' => 1200, 'reihen' => $reihen($akku), 'leer' => $leer);
        $teile[] = array('art' => 'verlauf', 'id' => 'temperatur', 'titel' => ld_t('BILD.T_TEMP'), 'einheit' => '°C', 'stellen' => 1, 'von' => $jetzt - 86400, 'bis' => $jetzt, 'luecke' => 1200, 'reihen' => $reihen($temp), 'leer' => $leer);
        $teile[] = array('art' => 'balken', 'id' => 'woche', 'titel' => ld_t('BILD.T_WOCHE'), 'einheit' => 'min', 'balken' => $balken, 'legende' => count($alle) > 1 ? array_column(array_values($alle), 'name') : array(), 'leer' => $leer);
    }
    if ($plan) { $teile[] = array('art' => 'zeitleiste', 'id' => 'plan', 'titel' => ld_t('BILD.T_PLAN'), 'text' => ld_t('BILD.X_PLAN'), 'von' => $jetzt, 'bis' => $jetzt + 7 * 86400, 'spuren' => $plan); }
    return array('stand' => $stand, 'alt_ab' => 60 * ld_frist_min($c), 'regler' => $regler, 'teile' => $teile,
        'hinweis' => $alle && empty($c['stat_ein']) ? ld_t('BILD.H_VERLAUF_AUS') : '');
}

function ld_schaubild_speichern($block)
{
    $c = ld_schaubild_cfg();
    $c['schaubild'] = $block;
    return ld_config_speichern($c, true) ? true : ld_t('BILD.F_SPEICHERN');
}

function ld_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'ld_t',
        'titel' => 'Landroid',
        'bild' => 'ld_schaubild',
        'cfg' => 'ld_schaubild_cfg',
        'speichern' => 'ld_schaubild_speichern',
        'sperre' => function ($b) { return empty(ld_schaubild_cfg()['steuern_ein']) && !in_array(basename((string) $b), array('messer_gewechselt', 'aktualisieren'), true) ? ld_t('BILD.F_STEUERN_AUS') : ''; },
        'befehle' => function () {
            if (!ld_bruecke_laden()) { return array(); }
            $z = require dirname(ld_bruecke_datei()) . '/befehle_zuordnung.php';
            foreach ($z['befehle'] as $b => $x) {
                $z['befehle'][$b]['tun'] = function ($w, $t) use ($b, $x) {
                    $nr = isset($t['nr']) ? (int) $t['nr'] : 1;
                    $cmd = ld_schaubild_befehle()[basename($b)];
                    if ($cmd === 'blade_reset') {
                        $g = '';
                        $s = '';
                        $ok = ld_blade_reset($nr, $g, $s, 'web') === 1;
                        return array($ok, $ok ? '' : ($s !== '' ? $s : strtoupper((string) $g)));
                    }
                    $r = ld_command($cmd, $nr, $x['art'] === 'puls' ? '' : (string) $w, false, 'web');
                    return array((int) $r[0] === 1, (int) $r[0] === 1 ? '' : (string) $r[1]);
                };
            }
            return $z;
        },
    );
    return $L;
}

}
return ld_schaubild_linie();
