<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
date_default_timezone_set('Europe/Berlin');

require_once __DIR__ . '/sprachausgabe.php';
require_once __DIR__ . '/meldung.php';

require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';
require_once __DIR__ . '/gesund.php';
require_once __DIR__ . '/uhrabgleich.php';

if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/data/plugins')
                && is_file($d . '/config/system/general.json')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

function ld_lbhome()
{
    $h = getenv('LBHOMEDIR');
    if ($h && is_dir($h . '/config/plugins') && is_dir($h . '/data/plugins')) {
        return rtrim($h, '/');
    }
    return lb_wurzel_ermitteln();
}

function ld_paths() {
    static $p = null;
    if ($p !== null) { return $p; }
    $home = ld_lbhome();

    $lbp = basename(rtrim((string) getenv('LBPPLUGINDIR'), '/'));
    $kein_ordner = array('', '.', '/', 'html', 'htmlauth', 'webfrontend', 'plugins');
    $lbp_gilt = !in_array($lbp, $kein_ordner, true);
    $pd = $lbp_gilt ? $lbp : basename(__DIR__);
    if (in_array($pd, $kein_ordner, true)) { $pd = 'worxlandroid'; }

    $gefunden = $home;
    if ($home !== '') {
        $soll = @realpath($home . '/webfrontend/html/plugins/' . basename(__DIR__));
        $ist = @realpath(__DIR__);
        $installiert = ($soll !== false && $ist !== false && $soll === $ist);
        $ausdruecklich = $lbp_gilt && $home === rtrim((string) getenv('LBHOMEDIR'), '/');
        if (!$installiert && !$ausdruecklich) { $home = ''; }
    }
    if ($home !== '') {
        $p = array('config' => $home . '/config/plugins/' . $pd . '/landroid.json',
                   'backup' => $home . '/config/plugins/' . $pd . '.backup.json',
                   'log' => $home . '/log/plugins/' . $pd . '/landroid.log',
                   'datadir' => $home . '/data/plugins/' . $pd,

                   'marke' => $home . '/data/plugins/' . $pd . '.upgrade_laeuft',

                   'flash' => $home . '/data/plugins/' . $pd . '/einmalmeldung.json',
                   'mqtt_stand' => $home . '/config/plugins/' . $pd . '.mqtt_stand.json',
                   'zugang' => $home . '/config/plugins/' . $pd . '/zugang.json',
                   'zugang_backup' => $home . '/config/plugins/' . $pd . '.backup.zugang.json',
                   'dienst' => '/tmp/' . $pd . '/dienst.json',
                   'dienstlog' => $home . '/log/plugins/' . $pd . '/dienst.log',
                   'tmp' => '/tmp/' . $pd, 'lbhome' => $home,

                   'plugin' => $pd, 'archiv' => '');
        return $p;
    }

    $basis = dirname(dirname(__DIR__));
    $p = array('config' => $basis . '/config/landroid.json',
               'backup' => $basis . '/config/landroid.backup.json',
               'log' => $basis . '/log/landroid.log',
               'datadir' => $basis . '/data',
               'marke' => $basis . '/data.upgrade_laeuft',
               'flash' => $basis . '/data/einmalmeldung.json',
               'mqtt_stand' => $basis . '/config/landroid.mqtt_stand.json',
               'zugang' => $basis . '/config/zugang.json', 'zugang_backup' => $basis . '/config/landroid.backup.zugang.json',
               'dienst' => $basis . '/tmp/dienst.json', 'dienstlog' => $basis . '/log/dienst.log',
               'tmp' => $basis . '/tmp', 'lbhome' => '',
               'plugin' => $pd,

               'archiv' => $gefunden);
    return $p;
}

function ld_keine_wurzel_abbruch($programm)
{
    $p = ld_paths();
    if ($p['lbhome'] !== '') { return; }
    if ($p['archiv'] !== '') {
        fwrite(STDERR, $programm . ': Diese Datei liegt nicht in der Installation unter '
            . $p['archiv'] . "\n"
            . '(ausgepacktes Archiv oder Pruefordner). Damit nichts in die Anlage kommt,' . "\n"
            . 'wurde nichts gemessen, nichts gesendet und nichts geschrieben.' . "\n"
            . 'Abhilfe: das installierte Programm aufrufen oder LBHOMEDIR und LBPPLUGINDIR' . "\n"
            . 'ausdruecklich setzen.' . "\n");
        exit(1);
    }
    fwrite(STDERR, $programm . ': Es wurde kein LoxBerry-Wurzelverzeichnis gefunden.' . "\n"
        . '$LBHOMEDIR traegt kein config/plugins und data/plugins, und oberhalb von ' . __DIR__ . "\n"
        . 'traegt kein Verzeichnis config/plugins, data/plugins und config/system/general.json.' . "\n"
        . 'Es wurde nichts gemessen, nichts gesendet und nichts geschrieben.' . "\n");
    exit(1);
}

function ld_upgrade_marke_gilt()
{
    $p = ld_paths();
    if (!is_file($p['marke'])) { return false; }
    $roh = trim((string) @file_get_contents($p['marke']));
    if (preg_match('/^[0-9]{1,12}\z/', $roh) !== 1) { return false; }
    $alter = time() - (int) $roh;
    return $alter >= -300 && $alter < 3600;
}

function ld_vorgaben()
{
    return array(
    'mowers' => array(),
    'blade_hours' => 200,
    'blade_base' => 0,
    'mqtt_enabled' => 0,
    'mqtt_topic' => 'landroid',
    'steuern_ein' => 0,
    'befehle_mqtt_ein' => 0,
    'notify' => array(),
    'tts' => array(),
    'meldung' => meld_vorgaben(ld_meld_anlaesse(), ld_meld_haken_vorgabe()),
    'schaubild' => schaubild_vorgaben(),
    'aktionstoken' => '',
    'stat_ein' => 0,
    'ansage_regeln' => ansage_regeln_vorgaben(),
    'ansage_token_herkunft' => array(),
    ) + ld_schnittstelle()['vorgaben'];
}

function ld_grenzen()
{
    return array('blade_hours' => array(1, 2000), 'blade_base' => array(0, 100000),
        'abruf_min' => array(10, 1440), 'abfrage_min' => array(0, 240), 'grenze_abrufe' => array(50, 180), 'grenze_befehle' => array(1, 250),
        'messer_cloud' => array(0, 1), 'steuern_ein' => array(0, 1),
        'mqtt_enabled' => array(0, 1), 'befehle_mqtt_ein' => array(0, 1), 'stat_ein' => array(0, 1));
}

function ld_zahl_sicher($w, array $grenzen, $vorgabe)
{
    if (is_bool($w)) { $w = $w ? 1 : 0; }
    if (is_float($w) && abs($w) < 1e9) { $w = (int) $w; }
    if (!is_int($w) && !(is_string($w) && preg_match('/^\s*-?[0-9]{1,9}\s*\z/', $w))) { return (int) $vorgabe; }
    return max($grenzen[0], min($grenzen[1], (int) $w));
}

function ld_max_maeher() { return 9; }

function ld_cfg_vervollstaendigen(&$cfg)
{

    $p = ld_paths();
    $roh = is_file($p['config'])
        ? json_decode((string) @file_get_contents($p['config']), true) : null;
    if (!is_array($roh)) { $roh = array(); }
    $fehlten = array();
    foreach (ld_vorgaben() as $k => $v) {
        if (!array_key_exists($k, $roh)) { $fehlten[] = $k; }
        if (!array_key_exists($k, $cfg)) { $cfg[$k] = $v; }
    }

    if (isset($roh['tts']) && is_array($roh['tts'])) {
        list(, $ld_tts_fehlten) = ansage_vervollstaendigen($roh['tts'], 'aus');
        foreach ($ld_tts_fehlten as $ld_n) { $fehlten[] = 'tts.' . $ld_n; }
    }
    return $fehlten;
}

function ld_fassung()
{
    static $v = null;
    if ($v !== null) { return $v; }
    $v = '';
    $p = ld_paths();
    if ($p['lbhome'] !== '') {

        $db = $p['lbhome'] . '/data/system/plugindatabase.json';
        if (is_file($db)) {
            $j = json_decode((string) @file_get_contents($db), true);
            if (is_array($j) && isset($j['plugins']) && is_array($j['plugins'])) {
                foreach ($j['plugins'] as $e) {
                    if (is_array($e) && isset($e['folder'], $e['version'])
                        && (string) $e['folder'] === (string) $p['plugin']) {
                        $v = (string) $e['version'];
                        break;
                    }
                }
            }
        }
    }
    if ($v === '') {

        $cfg = dirname(dirname(__DIR__)) . '/plugin.cfg';
        if (is_file($cfg)) {
            $roh = (string) @file_get_contents($cfg);
            if (preg_match('/^VERSION=([^\r\n]+)/m', $roh, $m)) { $v = trim($m[1]); }
        }
    }
    return $v;
}

function ld_thema_feld()
{
    return array(
        'ok' => 'OK', 'code' => 'CODE', 'status' => '', 'maeherstatus' => '', 'modus' => 'MODUS',
        'batterie' => 'BATT', 'maeht' => 'MAEHT', 'laedt' => 'LAEDT',
        'fehler' => 'FEHLER', 'stunden' => 'STUNDEN', 'dauer' => 'DAUER',
        'messer_rest' => 'MESSER', 'messer_warn' => 'MESSERWARN',
        'temperatur' => 'TEMP', 'feuchte' => 'FEUCHTE', 'wlan' => 'WLAN',
        'timer' => 'TIMER',
    );
}

function ld_cfg_lage()
{
    $p = ld_paths();
    $vorgaben = ld_vorgaben();
    $datei = is_file($p['config'])
        ? json_decode((string) @file_get_contents($p['config']), true) : array();
    if (!is_array($datei)) { $datei = array(); }
    $fehlend = array_values(array_diff(array_keys($vorgaben), array_keys($datei)));
    $fremd   = array_values(array_diff(array_keys($datei), array_keys($vorgaben)));
    sort($fehlend); sort($fremd);
    return array('fehlend' => $fehlend, 'fremd' => $fremd,
                 'anzahl' => count($vorgaben), 'gesetzt' => count($datei));
}

function ld_zweitschrift_schreiben($cfg)
{
    if (!is_array($cfg) || trim((string) (isset($cfg['aktionstoken']) ? $cfg['aktionstoken'] : '')) === '') {
        return false;
    }
    $p = ld_paths();
    $js = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($js === false) { return false; }
    $ok = ld_write_atomic($p['backup'], $js, 0600);
    return $ok;
}

function ld_nur_lesen($setzen = null)
{
    static $an = false;
    if ($setzen !== null) { $an = (bool) $setzen; }
    return $an;
}

function ld_config(&$zustand = null, $erzeugen = true) {

    if (ld_nur_lesen()) { $erzeugen = false; }
    static $gemeldet = false;

    static $erster_zustand = null;
    $p = ld_paths();
    $zustand = 'ok';
    $cfg = null;

    $roh = is_file($p['config']) ? (string) @file_get_contents($p['config']) : null;
    if (!in_array(trim((string) $roh), array('', '{}', '[]'), true)) {
        $cfg = json_decode($roh, true);
        if (!is_array($cfg)) {

            $zustand = 'kaputt';
            $cfg = null;

            if ($erzeugen && !$gemeldet) {
                $gemeldet = true;
                $beiseite = $p['config'] . '.kaputt';

                if (!is_file($beiseite)) { ld_write_atomic($beiseite, $roh, 0600); }

                ld_log_roh('Die Konfigurationsdatei ist kein gueltiges JSON. Sie liegt jetzt als '
                     . basename($beiseite) . '; es wird die Zweitschrift benutzt.');
            }
        }
    }

    if ($cfg === null) {

        $bk = is_file($p['backup']) ? json_decode((string) @file_get_contents($p['backup']), true) : null;
        if (is_array($bk) && $bk) {
            $cfg = $bk;
            $zustand = ($zustand === 'kaputt') ? 'kaputt' : 'zweitschrift';

            if ($erzeugen) {
                if (!is_dir(dirname($p['config']))) { @mkdir(dirname($p['config']), 0775, true); }
                $js = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($js !== false) { ld_write_atomic($p['config'], $js, 0600); }
            }
        } else {
            $cfg = array();
            if ($zustand === 'kaputt') { $zustand = 'kaputt_ohne_zweitschrift'; }
            elseif (in_array(trim((string) $roh), array('', '{}', '[]'), true)) { $zustand = 'leer'; }
        }
    }

    if ($erster_zustand === null || $erster_zustand === 'ok') { $erster_zustand = $zustand; }
    $zustand = $erster_zustand;

    if (!is_array($cfg)) { $cfg = array(); }
    $cfg += ld_vorgaben();
    if (!is_array($cfg['mowers'])) { $cfg['mowers'] = array(); }
    if (!is_array($cfg['notify'])) { $cfg['notify'] = array(); }
    if (!is_array($cfg['tts'])) { $cfg['tts'] = array(); }
    $cfg['notify'] += array('audio' => 0, 'push' => 0, 'fehler' => 1, 'fertig' => 1, 'messer' => 1, 'akku' => 0, 'regen' => 0, 'verbindung' => 0);
    foreach ($cfg['notify'] as $ld_k => $ld_w) { $cfg['notify'][$ld_k] = empty($ld_w) ? 0 : 1; }
    $ld_vor = ld_vorgaben();
    foreach (ld_grenzen() as $ld_k => $ld_g) { $cfg[$ld_k] = ld_zahl_sicher($cfg[$ld_k], $ld_g, $ld_vor[$ld_k]); }
    $cfg['mqtt_topic'] = ld_mqtt_praefix(is_scalar($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : '');
    if (!is_scalar($cfg['aktionstoken'])) { $cfg['aktionstoken'] = ''; }

    if (!$cfg['tts']) { $cfg['tts'] = ansage_werk_block(); }
    list($cfg['tts']) = ansage_vervollstaendigen($cfg['tts'], 'aus');
    return $cfg;
}

function ld_mowers() {
    $cfg = ld_config();
    $iv_vor = $cfg['blade_hours'];
    $np_vor = $cfg['blade_base'];
    $gr = ld_grenzen();
    $out = array(); $n = 0;
    foreach ((array) $cfg['mowers'] as $m) {
        $m = (array) $m;
        $kennung = trim((string) (isset($m['kennung']) && is_scalar($m['kennung']) ? $m['kennung'] : ''));
        if ($kennung === '') { continue; }
        $n++;
        $name = trim((string) (isset($m['name']) && is_scalar($m['name']) ? $m['name'] : ''));
        $eigen_iv = isset($m['blade_hours']) && $m['blade_hours'] !== '';
        $eigen_np = isset($m['blade_base']) && $m['blade_base'] !== '';
        $out[$n] = array('name' => $name !== '' ? $name : 'Rasenmaeher ' . $n, 'kennung' => $kennung,
                         'blade_hours' => $eigen_iv ? ld_zahl_sicher($m['blade_hours'], $gr['blade_hours'], $iv_vor) : $iv_vor,
                         'blade_base'  => $eigen_np ? ld_zahl_sicher($m['blade_base'], $gr['blade_base'], $np_vor) : $np_vor,
                         'blade_eigen' => ($eigen_iv || $eigen_np) ? 1 : 0);
    }
    return $out;
}
function ld_mower($n) { $m = ld_mowers(); $n = max(1, (int) $n); return isset($m[$n]) ? $m[$n] : null; }

function ld_mower_pos($roh, $dev)
{
    if (!is_array($roh) || !isset($roh['mowers']) || !is_array($roh['mowers'])) { return null; }
    $k = 0;
    foreach ($roh['mowers'] as $i => $m) {
        $m = (array) $m;
        if (trim((string) (isset($m['kennung']) && is_scalar($m['kennung']) ? $m['kennung'] : '')) === '') { continue; }
        $k++;
        if ($k === max(1, (int) $dev)) { return $i; }
    }
    return null;
}

function ld_token_erzeugen($laenge = 24) {
    $zeichen = 'abcdefghijkmnpqrstuvwxyz23456789';
    $t = '';
    for ($i = 0; $i < $laenge; $i++) {
        $t .= $zeichen[random_int(0, strlen($zeichen) - 1)];
    }
    return $t;
}
function ld_tmpdir() { $p = ld_paths(); if (!is_dir($p['tmp'])) { @mkdir($p['tmp'], 0775, true); } return $p['tmp']; }

function ld_log_tail($datei, $max = 200, $block = 8192) {
    $fp = @fopen($datei, 'rb');
    if (!$fp) { return array(); }
    fseek($fp, 0, SEEK_END);
    $rest = ftell($fp);
    $puffer = '';
    while ($rest > 0 && substr_count($puffer, "\n") <= $max) {
        $lese = (int) min($block, $rest);
        $rest -= $lese;
        fseek($fp, $rest, SEEK_SET);
        $puffer = fread($fp, $lese) . $puffer;
    }
    fclose($fp);
    $zeilen = preg_split('/\R/', $puffer, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($zeilen)) { return array(); }
    return array_slice($zeilen, -$max);
}

function ld_log_roh($msg) {
    $p = ld_paths(); $f = $p['log'];
    if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
    ld_log_kappen($f);
    @file_put_contents($f, '[' . date('Y-m-d H:i:s') . '] ' . ld_zeile_saeubern($msg) . "\n", FILE_APPEND);
}

function ld_log_kappen($f)
{
    clearstatcache(true, $f);
    if (is_file($f) && filesize($f) > 512000) { ld_write_atomic($f, implode("\n", ld_log_tail($f, 200)) . "\n"); }
}

function ld_log($msg) {
    $p = ld_paths(); $f = $p['log'];
    if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
    ld_log_kappen($f);
    $z = ld_json_lesen($p['zugang']);
    foreach (array('passwort', 'email') as $k) {
        if (isset($z[$k]) && is_string($z[$k]) && strlen($z[$k]) >= 4) { $msg = str_replace($z[$k], '***', $msg); }
    }
    foreach (ld_mowers() as $m) {
        if (strlen($m['kennung']) >= 8) { $msg = str_replace($m['kennung'], ld_kennung_kurz($m['kennung']), $msg); }
    }
    @file_put_contents($f, '[' . date('Y-m-d H:i:s') . '] ' . ld_zeile_saeubern($msg) . "\n", FILE_APPEND);
}

function ld_log_if_changed($key, $line, $klasse = '', $frist = 3600) {
    $f = ld_tmpdir() . '/last_' . $key . '.json';
    $alt = ld_json_lesen($f);
    $alt += array('klasse' => null, 'line' => null, 'ts' => 0, 'zahl' => 0);
    $vergleich = ($klasse !== '') ? 'klasse' : 'line';
    $jetzt = ($klasse !== '') ? $klasse : $line;
    $neu = ($alt[$vergleich] === null) || ((string) $alt[$vergleich] !== (string) $jetzt);
    $ueberfaellig = (time() - (int) $alt['ts']) >= max(60, (int) $frist);
    if (!$neu && !$ueberfaellig) {
        $alt['zahl'] = (int) $alt['zahl'] + 1;
        ld_write_json($f, $alt);
        return false;
    }
    $zusatz = '';
    if (!$neu && (int) $alt['zahl'] > 0) {
        $zusatz = ' (unveraendert, ' . ((int) $alt['zahl'] + 1) . ' gleichartige Meldungen seit '
                . date('H:i', (int) $alt['ts']) . ')';
    }
    ld_log($key . ': ' . $line . $zusatz);
    ld_write_json($f, array('klasse' => ($klasse !== '' ? $klasse : null),
                            'line' => $line, 'ts' => time(), 'zahl' => 0));
    return true;
}

function ld_http_abruf($url, $ctx)
{
    $fp = @fopen($url, 'rb', false, $ctx);
    if ($fp === false) {
        return array(false, 0);
    }
    $meta = @stream_get_meta_data($fp);
    $t = @stream_get_contents($fp);
    @fclose($fp);
    $code = 0;
    $kopf = (is_array($meta) && isset($meta['wrapper_data']) && is_array($meta['wrapper_data']))
        ? $meta['wrapper_data'] : array();
    foreach ($kopf as $z) {
        if (is_string($z) && preg_match('#^HTTP/\S+\s+([0-9]{3})#', $z, $m)) {
            $code = (int) $m[1];
        }
    }
    if ($t === false) { $t = ''; }
    return array($t, $code);
}

function ld_write_atomic($datei, $inhalt, $rechte = 0644) {
    if ($inhalt === false || $inhalt === null) { return false; }
    $inhalt = (string) $inhalt;
    $ordner = dirname($datei);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) { return false; }
    $tmp = $datei . '.' . getmypid() . '.' . mt_rand(1000, 9999) . '.tmp';

    $fh = @fopen($tmp, 'c');
    if ($fh === false) { return false; }
    @chmod($tmp, $rechte);
    $ok = ftruncate($fh, 0) && @fwrite($fh, $inhalt) === strlen($inhalt);
    fflush($fh);
    fclose($fh);
    if (!$ok) { @unlink($tmp); return false; }
    if (!@rename($tmp, $datei)) { @unlink($tmp); return false; }
    return true;
}
function ld_write_json($datei, $daten) {

    $js = json_encode($daten, JSON_INVALID_UTF8_SUBSTITUTE);
    if ($js === false) {
        ld_log_if_changed('json_' . basename($datei),
            'nicht geschrieben - ' . json_last_error_msg());
        return false;
    }
    return ld_write_atomic($datei, $js);
}

function ld_status_text($code) {
    $t = array(0 => 'Status wird ermittelt', 1 => 'parkt', 2 => 'mäht', 3 => 'sucht die Ladestation',
               4 => 'lädt', 5 => 'sucht', 6 => 'Abschluss der Bearbeitung', 7 => 'Fehler',
               8 => 'Schleifensignal verloren', 16 => 'abgeschaltet', 17 => 'schläft', 18 => 'wartet');
    return isset($t[(int) $code]) ? $t[(int) $code] : 'unbekannt (' . (int) $code . ')';
}

function ld_mode_text($mode) {
    $t = array(0 => 'Automatik', 1 => 'Handbetrieb', 2 => 'Pause oder Party', 3 => 'Demo', 4 => 'Auftrag');
    return isset($t[(int) $mode]) ? $t[(int) $mode] : 'unbekannt';
}

function ld_zahl_aus($quelle, $name, $fehlwert, array &$fehlt)
{
    if (!is_array($quelle) || !array_key_exists($name, $quelle)) {
        $fehlt[] = $name;
        return $fehlwert;
    }
    $w = $quelle[$name];
    if (is_bool($w) || is_array($w) || is_object($w) || $w === null || !is_numeric($w) || abs($w + 0) > 2e9) {
        $fehlt[] = $name;
        return $fehlwert;
    }
    return $w + 0;
}

function ld_grund_klasse($grund) { return ((string) $grund !== '') ? (string) $grund : 'ok'; }

function ld_bin()
{
    static $b = null;
    if ($b !== null) { return $b; }
    $p = ld_paths();
    $b = dirname(dirname(__DIR__)) . '/bin';
    if ($p['lbhome'] !== '' && is_dir($p['lbhome'] . '/bin/plugins/' . $p['plugin'])) { $b = $p['lbhome'] . '/bin/plugins/' . $p['plugin']; }
    return $b;
}

function ld_schnittstelle()
{
    static $s = null;
    if ($s !== null) { return $s; }
    $s = ld_json_lesen(ld_bin() . '/schnittstelle.json');
    foreach (array('vorgaben', 'grenzen', 'clouds', 'status', 'fehler', 'fehler_schleife', 'quellen') as $k) {
        if (!isset($s[$k]) || !is_array($s[$k])) { $s[$k] = array(); }
    }
    $s['vorgaben'] += array_fill_keys(array('abruf_min', 'abfrage_min', 'grenze_abrufe', 'grenze_befehle', 'messer_cloud'), 0);
    return $s;
}

function ld_anlass_namen() { return array('fehler', 'fertig', 'messer', 'akku', 'regen', 'verbindung'); }

function ld_kennung_kurz($kennung) { return '…' . substr((string) $kennung, -4); }

function ld_lstatus_text($ls, $sprache = 'de')
{
    $s = ld_schnittstelle()['status'];
    return isset($s[(string) (int) $ls][$sprache]) ? (string) $s[(string) (int) $ls][$sprache] : ($sprache === 'de' ? 'unbekannter Status ' : 'unknown status ') . (int) $ls;
}

function ld_lfehler_text($le, $sprache = 'de')
{
    $s = ld_schnittstelle()['fehler'];
    return isset($s[(string) (int) $le][$sprache]) ? (string) $s[(string) (int) $le][$sprache] : ($sprache === 'de' ? 'unbekannter Fehler ' : 'unknown error ') . (int) $le;
}

function ld_code_aus($ls, $le, $laedt)
{
    $s = ld_schnittstelle();
    if ($le > 0 && $le !== (int) $s['fehler_regen']) { return in_array($le, $s['fehler_schleife'], true) ? 8 : 7; }
    $code = isset($s['status'][(string) $ls]['code']) ? (int) $s['status'][(string) $ls]['code'] : 0;
    return ($code === 1 && $laedt === 1) ? 4 : $code;
}

function ld_gruende()
{
    return array(
        'nicht_konfiguriert' => 'nicht eingerichtet',
        'dienst_steht' => 'der Dienst läuft nicht',
        'kein_zugang' => 'es sind keine Zugangsdaten eingetragen',
        'anmeldung' => 'die Cloud weist die Anmeldung ab',
        'gesperrt' => 'die Cloud hat vorübergehend gesperrt',
        'nicht_verbunden' => 'keine Verbindung zur Cloud',
        'nicht_im_konto' => 'der Mäher steht nicht im Konto',
        'offline' => 'der Mäher ist offline',
        'keine_daten' => 'noch keine Daten vom Mäher',
        'veraltet' => 'der Mäher meldet sich seit längerem nicht',
        'feld_fehlt' => 'dem Mäher fehlen Angaben',
    );
}

function ld_grund_text($grund)
{
    $g = ld_gruende();
    return isset($g[(string) $grund]) ? $g[(string) $grund] : (string) $grund;
}

function ld_dienst_stand()
{
    $f = ld_paths()['dienst'];
    clearstatcache(true, $f);
    return ld_json_lesen($f);
}

function ld_dienst_lebt($d = null)
{
    if ($d === null) { $d = ld_dienst_stand(); }
    return isset($d['ts'], $d['phase']) && $d['phase'] !== 'angehalten' && abs(time() - (int) $d['ts']) < 90;
}

function ld_frist_min(array $cfg)
{
    return $cfg['abfrage_min'] > 0 ? max(35, 2 * $cfg['abfrage_min'] + 5) : max(35, 2 * $cfg['abruf_min'] + 5);
}

function ld_verbindung(array $d, array $m, array $cfg)
{
    if (!ld_dienst_lebt($d)) { return 'dienst_steht'; }
    $jetzt = time();
    $grund = isset($d['grund']) ? (string) $d['grund'] : '';
    $verbunden = !empty($d['verbunden']);
    if (!$verbunden && in_array($grund, array('kein_zugang', 'anmeldung', 'gesperrt'), true)) { return $grund; }
    $alle = isset($d['maeher']) && is_array($d['maeher']) ? $d['maeher'] : array();
    if (!isset($alle[$m['kennung']])) { return !empty($d['abruf_ts']) ? 'nicht_im_konto' : 'nicht_verbunden'; }
    $r = $alle[$m['kennung']];
    if (!$verbunden && $jetzt - (int) (isset($d['getrennt_seit']) ? $d['getrennt_seit'] : 0) > 300) { return 'nicht_verbunden'; }
    if (isset($r['online']) && (int) $r['online'] === 0) { return 'offline'; }
    if (empty($r['dat']) || !is_array($r['dat'])) { return 'keine_daten'; }
    $ts = (int) (isset($r['ts']) ? $r['ts'] : 0);
    if ($cfg['abfrage_min'] === 0) { $ts = max($ts, (int) (isset($d['abruf_ts']) ? $d['abruf_ts'] : 0)); }
    return $jetzt - $ts > 60 * ld_frist_min($cfg) ? 'veraltet' : '';
}

function ld_state_leer($m = null)
{
    return array('ok' => 0, 'name' => $m ? $m['name'] : '-', 'code' => -1, 'text' => 'keine Verbindung',
        'modus' => -1, 'modus_text' => '-', 'batterie' => -1, 'laedt' => -1,
        'fehler' => -1, 'fehlertext' => '', 'stunden' => -1, 'dauer' => -1,
        'messer_rest' => -1, 'messer_warn' => -1, 'temperatur' => -999, 'feuchte' => -1,
        'wlan' => -999, 'timer' => -1, 'maeht' => -1, 'ts' => 0,
        'regen' => -1, 'regenrest' => -1, 'regenverz' => -1, 'party' => -1, 'partyrest' => -1,
        'zone' => -1, 'sperre' => -1, 'mehrzeit' => -999, 'naechster' => -1,
        'akkutemp' => -999, 'akkuvolt' => -1, 'akkuzyk' => -1, 'messerh' => -1, 'strecke' => -1,
        'neigung' => -999, 'roll' => -999, 'lcode' => -1, 'lfehler' => -1, 'alter' => -1, 'online' => -1,
        'messer_min' => -1, 'plan' => array(), 'grund' => 'nicht_konfiguriert', 'grundtext' => '', 'fehlt' => array());
}

function ld_block($q, $name)
{
    return is_array($q) && isset($q[$name]) && is_array($q[$name]) ? $q[$name] : array();
}

function ld_zeitplan($sc, $protokoll, $zone, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $starts = array();
    if ($protokoll === 1) {
        foreach (ld_block($sc, 'slots') as $s) {
            if (!is_array($s) || !isset($s['d'], $s['s'], $s['t']) || (isset($s['e']) && !$s['e']) || (int) $s['t'] <= 0) { continue; }
            $starts[] = array(((int) $s['d']) % 7, (int) $s['s'], (int) $s['t']);
        }
    } else {
        foreach (array('d', 'dd') as $k) {
            foreach (array_slice(array_values(ld_block($sc, $k)), 0, 7) as $tag => $s) {
                if (!is_array($s) || !isset($s[0], $s[1]) || (int) $s[1] <= 0 || preg_match('/^([01]?[0-9]|2[0-3]):([0-5][0-9])\z/', (string) $s[0], $u) !== 1) { continue; }
                $starts[] = array($tag, 60 * (int) $u[1] + (int) $u[2], (int) $s[1]);
            }
        }
    }
    $p = isset($sc['p']) && is_numeric($sc['p']) ? max(-100, min(100, (int) $sc['p'])) : 0;
    foreach ($starts as $i => $s) { $starts[$i][2] = intdiv($s[2] * (100 + $p), 100); }
    $starts = array_filter($starts, function ($s) { return $s[2] > 0; });
    try { $z = new DateTimeZone((string) $zone !== '' ? (string) $zone : date_default_timezone_get()); }
    catch (Exception $e) { $z = new DateTimeZone(date_default_timezone_get()); }
    $aus = array();
    for ($i = 0; $i <= 7; $i++) {
        $t = (new DateTime('@' . $jetzt))->setTimezone($z)->modify('+' . $i . ' day');
        foreach ($starts as $s) {
            if ($s[0] !== (int) $t->format('w')) { continue; }
            $a = (clone $t)->setTime(intdiv($s[1], 60), $s[1] % 60)->getTimestamp();
            if ($a > $jetzt) { $aus[] = array($a, $a + 60 * $s[2]); }
        }
    }
    sort($aus);
    return $aus;
}

function ld_state_lesen(array $st, array $r, array $m, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $dat = ld_block($r, 'dat');
    $cfg = ld_block($r, 'cfg');
    $sc = ld_block($cfg, 'sc');
    $bt = ld_block($dat, 'bt');
    $lauf = ld_block($dat, 'st');
    $prot = isset($r['protokoll']) && (int) $r['protokoll'] === 1 ? 1 : 0;
    $schnitt = ld_schnittstelle();
    $fehlt = array();
    $egal = array();
    $zahl = function ($q, $n, $ersatz) use (&$egal) { return ld_zahl_aus($q, $n, $ersatz, $egal); };

    $ls = (int) ld_zahl_aus($dat, 'ls', -1, $fehlt);
    $le = (int) ld_zahl_aus($dat, 'le', -1, $fehlt);
    $lade = (int) $zahl($bt, 'c', -1);
    $st['lcode'] = $ls;
    $st['lfehler'] = $le;
    $st['batterie'] = (int) ld_zahl_aus($bt, 'p', -1, $fehlt);
    if ($ls >= 0) {
        $st['code'] = ld_code_aus($ls, max(0, $le), $lade);
        $st['maeht'] = $st['code'] === 2 ? 1 : 0;
    }
    $st['laedt'] = $lade < 0 ? -1 : ($lade === 1 ? 1 : 0);
    $regen = $le === (int) $schnitt['fehler_regen'];
    $st['fehler'] = ($le > 0 && !$regen) ? $le : ($st['code'] === 7 ? 1 : ($le < 0 ? -1 : 0));
    $st['fehlertext'] = ($le > 0 && !$regen) ? ld_lfehler_text($le) : ($st['code'] === 7 ? ld_lstatus_text($ls) : '');
    $st['text'] = $ls < 0 ? 'Status nicht geliefert'
        : ($st['fehlertext'] !== '' ? 'Fehler: ' . $st['fehlertext'] : ($regen ? 'Regenverzögerung' : ld_lstatus_text($ls)));

    $wt = $zahl($lauf, 'wt', -1);
    $st['stunden'] = $wt >= 0 ? (int) floor($wt / 60) : -1;
    $b = $zahl($lauf, 'b', -1);
    if ($b >= 0) {
        $null = max(60 * $m['blade_base'], (int) (isset($r['messer_null']) ? $r['messer_null'] : 0));
        $min = max(0, $b - $null);
        $st['messer_min'] = (int) $b;
        $st['messerh'] = round($min / 60, 1);
        $st['messer_rest'] = max(0, $m['blade_hours'] - (int) floor($min / 60));
        $st['messer_warn'] = $st['messer_rest'] <= 0 ? 1 : 0;
    }
    $d = $zahl($lauf, 'd', -1);
    $st['strecke'] = $d >= 0 ? round($d / 1000, 1) : -1;
    $seit = (int) (isset($r['seit']) ? $r['seit'] : 0);
    $st['dauer'] = $seit > 0 ? min(10000, max(0, intdiv($jetzt - $seit, 60))) : -1;

    $st['wlan'] = min(0, (int) $zahl($dat, 'rsi', -999));
    $st['sperre'] = isset($dat['lk']) ? ((int) $zahl($dat, 'lk', 0) > 0 ? 1 : 0) : -1;
    $st['akkutemp'] = round((float) $zahl($bt, 't', -999), 1);
    $st['akkuvolt'] = round((float) $zahl($bt, 'v', -1), 2);
    $st['akkuzyk'] = (int) $zahl($bt, 'nr', -1);
    $lage = array_values(ld_block($dat, 'dmp'));
    $st['neigung'] = isset($lage[0]) && is_numeric($lage[0]) ? round((float) $lage[0], 1) : -999;
    $st['roll'] = isset($lage[1]) && is_numeric($lage[1]) ? round((float) $lage[1], 1) : -999;

    $rain = ld_block($dat, 'rain');
    if ($rain) {
        $st['regen'] = (int) $zahl($rain, 's', 0) === 1 ? 1 : 0;
        $rest = (int) $zahl($rain, 'cnt', -1);
        $cloud = isset($schnitt['clouds'][$r['cloud']]) ? $schnitt['clouds'][$r['cloud']] : array();
        $st['regenrest'] = $rest > 0 && !empty($cloud['regen_in_s']) ? (int) ceil($rest / 60) : $rest;
    }
    $st['regenverz'] = (int) $zahl($cfg, 'rd', -1);

    $rest = 0;
    if ($prot === 0 && isset($sc['m'])) {
        $art = (int) $zahl($sc, 'm', -1);
        $rest = max(0, (int) $zahl($sc, 'distm', 0));
        $st['party'] = $art === 2 ? 1 : 0;
        $st['partyrest'] = $rest;
        $st['timer'] = $art === 1 && $rest === 0 ? 1 : 0;
        $st['modus'] = $art === 2 || $rest > 0 ? 2 : ($art === 1 ? 0 : 1);
        if ((int) $zahl(ld_block($sc, 'ots'), 'wtm', 0) > 0 && in_array($st['code'], array(2, 5), true)) { $st['modus'] = 4; }
    } elseif ($prot === 1 && isset($sc['enabled'])) {
        $an = (int) $zahl($sc, 'enabled', 0) === 1;
        $rest = max(0, (int) $zahl($sc, 'paused', 0));
        $st['party'] = $an ? 0 : 1;
        $st['partyrest'] = $rest;
        $st['timer'] = $an && $rest === 0 ? 1 : 0;
        $st['modus'] = $rest > 0 || !$an ? 2 : 0;
        if ((int) $zahl(ld_block($dat, 'sc'), 'once', 0) > 0) { $st['modus'] = 4; }
    } else {
        $fehlt[] = 'sc';
    }
    $st['modus_text'] = ld_mode_text($st['modus']);
    $st['mehrzeit'] = $prot === 0 && isset($sc['p']) ? (int) $zahl($sc, 'p', -999) : -999;
    if ($st['timer'] === 1) {
        $plan = ld_zeitplan($sc, $prot, isset($r['zeitzone']) && $r['zeitzone'] !== '' ? $r['zeitzone'] : (isset($cfg['tz']) && is_string($cfg['tz']) ? $cfg['tz'] : ''), $jetzt);
        $st['plan'] = array_values(array_filter($plan, function ($x) use ($jetzt) { return $x[0] < $jetzt + 7 * 86400; }));
        $st['naechster'] = $plan ? (int) ceil(($plan[0][0] - $jetzt) / 60) : -1;
    }
    if ($prot === 1) {
        $st['zone'] = (int) $zahl(ld_block($dat, 'cut'), 'z', -1);
    } elseif (ld_block($cfg, 'mz')) {
        $folge = array_values(ld_block($cfg, 'mzv'));
        $lz = (int) $zahl($dat, 'lz', -1);
        $st['zone'] = !array_filter($cfg['mz']) ? 0 : (isset($folge[$lz]) && is_numeric($folge[$lz]) ? (int) $folge[$lz] + 1 : -1);
    }

    $namen = array('ls' => 'code', 'p' => 'batterie', 'sc' => 'timer', 'le' => 'fehler');
    foreach (array_unique($fehlt) as $f) { if (isset($namen[$f])) { $st['fehlt'][] = $namen[$f]; } }
    if (in_array('sc', $fehlt, true)) { $st['fehlt'][] = 'modus'; }
    if ($wt < 0) { $st['fehlt'][] = 'stunden'; }
    return $st;
}

function ld_state_text(array $st, $sprache = null)
{
    $sprache = $sprache === null ? ld_sprache() : $sprache;
    if (empty($st['ok'])) { return ld_t('GRUND.' . strtoupper($st['grund'])); }
    if ($sprache === 'de') { return (string) $st['text']; }
    if ($st['lcode'] < 0) { return 'Status not supplied'; }
    if ($st['fehler'] > 0) { return 'Error: ' . ($st['lfehler'] > 0 ? ld_lfehler_text($st['lfehler'], 'en') : ld_lstatus_text($st['lcode'], 'en')); }
    return $st['lfehler'] === (int) ld_schnittstelle()['fehler_regen'] ? ld_lfehler_text($st['lfehler'], 'en') : ld_lstatus_text($st['lcode'], 'en');
}

function ld_state_melden($dev, array $st)
{
    ld_log_if_changed('status_' . (int) $dev, 'Status=' . $st['text'] . ' Modus=' . $st['modus_text']
        . ' Batterie=' . $st['batterie'] . '% Fehler=' . $st['fehler'] . ' Stunden=' . $st['stunden'],
        $st['grund'] === '' ? '' : ld_grund_klasse($st['grund']));
}

function ld_befehle_tafel()
{
    return array(
        'start' => array('dienst' => 'start'), 'stop' => array('dienst' => 'stop'), 'home' => array('dienst' => 'home'),
        'auto' => array('dienst' => 'auto'), 'man' => array('dienst' => 'man'), 'manuell' => array('dienst' => 'man'), 'eod' => array('dienst' => 'eod'),
        'job' => array('dienst' => 'job', 'von' => 30, 'bis' => 480, 'schritt' => 30),
        'kante' => array('dienst' => 'kante'),
        'party' => array('dienst' => 'party', 'von' => 0, 'bis' => 1, 'schritt' => 1),
        'pause' => array('dienst' => 'pause', 'von' => 1, 'bis' => 1440, 'schritt' => 1),
        'regenverz' => array('dienst' => 'regen', 'von' => 0, 'bis' => 720, 'schritt' => 30),
        'zone' => array('dienst' => 'zone', 'von' => 1, 'bis' => 4, 'schritt' => 1),
        'sperre' => array('dienst' => 'sperre', 'von' => 0, 'bis' => 1, 'schritt' => 1),
        'mehrzeit' => array('dienst' => 'mehrzeit', 'von' => -100, 'bis' => 100, 'schritt' => 1),
        'drehmoment' => array('dienst' => 'drehmoment', 'von' => -50, 'bis' => 50, 'schritt' => 1),
        'sicherheim' => array('dienst' => 'sicher_heim'), 'neustart' => array('dienst' => 'neustart'),
        'aktualisieren' => array('dienst' => 'aktualisieren'),
    );
}

function ld_param_lesen($cmd, array $b, $param)
{
    $roh = trim((string) $param);
    if (!isset($b['von'])) {
        return $roh === '' ? array(0, 0, '') : array(null, 0, 'Der Befehl ' . $cmd . ' kennt keinen Parameter p');
    }
    $kante = 0;
    if ($cmd === 'job' && strpos($roh, '=') !== false) {
        $t = array();
        foreach (explode('&', $roh) as $stueck) {
            if ($stueck === '') { continue; }
            list($k, $v) = array_pad(explode('=', $stueck, 2), 2, '');
            $k = strtolower(trim($k));
            if (in_array($k, array('start', 'end', 'after'), true)) { return array(null, 0, 'Den Auftragsparameter ' . $k . ' gibt es beim Landroid nicht - erlaubt: duration, kante'); }
            if (!in_array($k, array('duration', 'kante'), true)) { return array(null, 0, 'Unbekannter Auftragsparameter: ' . ld_kuerzen($k, 40) . ' (erlaubt: duration, kante)'); }
            $t[$k] = trim($v);
        }
        $roh = isset($t['duration']) ? $t['duration'] : '';
        if (isset($t['kante'])) {
            if (!in_array($t['kante'], array('0', '1'), true)) { return array(null, 0, 'Unzulässiger Wert für kante: ' . ld_kuerzen($t['kante'], 20) . ' (erlaubt: 0 oder 1)'); }
            $kante = (int) $t['kante'];
        }
    }
    $spanne = $b['von'] . ' bis ' . $b['bis'] . ($b['schritt'] > 1 ? ' in Schritten von ' . $b['schritt'] : '');
    if (preg_match('/^-?[0-9]{1,5}(?:\.0+)?\z/', $roh) !== 1) {
        return array(null, 0, 'Der Befehl ' . $cmd . ' braucht eine ganze Zahl von ' . $spanne . ' als Parameter p'
            . ($roh !== '' ? ' - nicht: ' . ld_kuerzen($roh, 40) : ''));
    }
    $n = (int) $roh;
    if ($n < $b['von'] || $n > $b['bis'] || $n % $b['schritt'] !== 0) {
        return array(null, 0, 'Der Wert ' . $n . ' für ' . $cmd . ' liegt nicht im Bereich ' . $spanne);
    }
    return array($n, $kante, '');
}

function ld_dienst_auftrag(array $a, $frist = 12.0)
{
    $p = ld_paths();
    if (!ld_dienst_lebt()) { return array('ok' => 0, 'grund' => 'dienst_steht', 'text' => 'Der Dienst läuft nicht'); }
    $ein = $p['datadir'] . '/auftraege';
    $aus = $p['datadir'] . '/antworten';
    foreach (array($ein, $aus) as $o) { if (!is_dir($o)) { @mkdir($o, 0700, true); } }
    $nr = time() . '_' . bin2hex(random_bytes(8));
    if (!ld_write_atomic($ein . '/' . $nr . '.json', json_encode($a + array('ts' => time())), 0600)) {
        return array('ok' => 0, 'grund' => 'schreibfehler', 'text' => 'Der Auftrag an den Dienst liess sich nicht schreiben');
    }
    $bis = microtime(true) + $frist;
    while (microtime(true) < $bis) {
        clearstatcache(true, $aus . '/' . $nr . '.json');
        if (is_file($aus . '/' . $nr . '.json')) {
            $r = ld_json_lesen($aus . '/' . $nr . '.json');
            @unlink($aus . '/' . $nr . '.json');
            return $r + array('ok' => 0, 'grund' => 'unbekannt', 'text' => 'Die Antwort des Dienstes ist nicht lesbar');
        }
        usleep(100000);
    }
    if (@unlink($ein . '/' . $nr . '.json')) {
        return array('ok' => 0, 'grund' => 'dienst_steht', 'text' => 'Der Dienst hat den Auftrag nicht angenommen - es wurde nichts gesendet');
    }
    return array('ok' => 0, 'grund' => 'keine_antwort', 'text' => 'Der Dienst hat nicht rechtzeitig geantwortet - Ausgang unbekannt, der Befehl kann trotzdem gewirkt haben');
}

function ld_zugang_lesen()
{
    $p = ld_paths();
    $leer = array('cloud' => 'worx', 'email' => '', 'passwort' => '');
    $form = function ($d) use ($leer) {
        $aus = $leer;
        foreach ($leer as $k => $v) { if (isset($d[$k]) && is_string($d[$k])) { $aus[$k] = $d[$k]; } }
        if (!isset(ld_schnittstelle()['clouds'][$aus['cloud']])) { $aus['cloud'] = 'worx'; }
        return $aus;
    };
    $z = $form(ld_json_lesen($p['zugang']));
    if ($z['email'] !== '' && $z['passwort'] !== '') { return $z; }
    if (is_file($p['zugang']) && !in_array(trim((string) @file_get_contents($p['zugang'])), array('', '{}', '[]'), true)
        && is_array(json_decode((string) @file_get_contents($p['zugang']), true))) { return $z; }
    $b = $form(ld_json_lesen($p['zugang_backup']));
    if ($b['email'] === '' || $b['passwort'] === '') { return $z; }
    if (!ld_nur_lesen() && $p['lbhome'] !== '' && is_dir(dirname($p['zugang'])) && ld_write_atomic($p['zugang'], json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0600)) {
        ld_log_roh('Die Zugangsdaten waren leer oder nicht lesbar und wurden aus der Zweitschrift wiederhergestellt.');
    }
    return $b;
}

function ld_zugang_da()
{
    $z = ld_zugang_lesen();
    return $z['email'] !== '' && $z['passwort'] !== '';
}

function ld_zugang_pruefen(array $z)
{
    $l = array();
    if (!is_string($z['cloud']) || !isset(ld_schnittstelle()['clouds'][$z['cloud']])) { $l['cloud'] = ld_t('ZUGANG.F_CLOUD'); }
    if (!is_string($z['email']) || strlen($z['email']) > 200 || filter_var($z['email'], FILTER_VALIDATE_EMAIL) === false) { $l['email'] = ld_t('ZUGANG.F_EMAIL'); }
    if (!is_string($z['passwort']) || $z['passwort'] === '' || strlen($z['passwort']) > 200 || preg_match('/[\x00-\x1F\x7F]/', $z['passwort']) === 1) { $l['passwort'] = ld_t('ZUGANG.F_PASSWORT'); }
    return $l;
}

function ld_zugang_speichern(array $z)
{
    $p = ld_paths();
    $js = json_encode(array('cloud' => (string) $z['cloud'], 'email' => (string) $z['email'], 'passwort' => (string) $z['passwort']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($js === false || !ld_write_atomic($p['zugang'], $js, 0600)) { return false; }
    ld_write_atomic($p['zugang_backup'], $js, 0600);
    return true;
}

function ld_zugang_loeschen()
{
    $p = ld_paths();
    $ok = ld_write_atomic($p['zugang'], '{}', 0600);
    foreach (array($p['zugang_backup'], $p['datadir'] . '/sitzung.json') as $f) { if (is_file($f) && !@unlink($f)) { $ok = false; } }
    return $ok;
}

function ld_sicherung_zugang($w)
{
    if (!is_array($w)) { return array(null, array(ld_t('ZUGANG.F_FORM'))); }
    $w = array_intersect_key($w, array('cloud' => 1, 'email' => 1, 'passwort' => 1)) + array('cloud' => '', 'email' => '', 'passwort' => '');
    if ($w['email'] === '' && $w['passwort'] === '') { return array(null, array()); }
    $alt = ld_zugang_lesen();
    if ($w['passwort'] === '' && $w['email'] === $alt['email'] && $w['cloud'] === $alt['cloud']) { $w['passwort'] = $alt['passwort']; }
    $l = ld_zugang_pruefen($w);
    return $l ? array(null, array_values($l)) : array($w, array());
}

function ld_dienst_sh($befehl)
{
    $f = ld_bin() . '/dienst.sh';
    if (!is_file($f)) { return array(127, 'dienst.sh fehlt'); }
    $aus = array();
    $rc = 1;
    @exec('bash ' . escapeshellarg($f) . ' ' . escapeshellarg($befehl) . ' </dev/null 2>&1', $aus, $rc);
    return array((int) $rc, trim(implode("\n", $aus)));
}

function ld_dienst_soll() { return is_file(ld_paths()['datadir'] . '/soll_laufen'); }

function ld_rohdaten(array $d)
{
    $weg = array('sn', 'uuid', 'mac', 'mac_address', 'name', 'endpunkt', 'themen', 'thema_ein', 'thema_aus', 'benutzer', 'coo', 'gps', 'lat', 'lon', 'lng', 'latitude', 'longitude', 'pos', 'rtk', 'ssid', 'bssid', 'ip', 'imei', 'iccid', 'zeitzone', 'tz', 'token', 'grundtext');
    $saeubern = function ($w) use (&$saeubern, $weg) {
        if (!is_array($w)) { return $w; }
        foreach ($w as $k => $v) { $w[$k] = is_string($k) && in_array(strtolower($k), $weg, true) ? '***' : $saeubern($v); }
        return $w;
    };
    $maeher = isset($d['maeher']) && is_array($d['maeher']) ? $d['maeher'] : array();
    $nummern = array_filter(array_map('strval', array_keys($maeher)), function ($k) { return strlen($k) >= 4; });
    $d['maeher'] = array_values($maeher);
    if (isset($d['zaehler']) && is_array($d['zaehler'])) {
        foreach (array('befehle', 'abfragen') as $k) { if (isset($d['zaehler'][$k]) && is_array($d['zaehler'][$k])) { $d['zaehler'][$k] = array_values($d['zaehler'][$k]); } }
    }
    return str_replace($nummern, '***', (string) json_encode($saeubern($d), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function ld_verlauf_datei($kennung, $dauerhaft = false)
{
    return ($dauerhaft ? ld_paths()['datadir'] : ld_tmpdir()) . '/verlauf_' . substr(sha1((string) $kennung), 0, 12) . '.json';
}

function ld_verlauf_lesen($kennung)
{
    $f = ld_verlauf_datei($kennung);
    $d = ld_json_lesen(is_file($f) ? $f : ld_verlauf_datei($kennung, true));
    return array('p' => ld_block($d, 'p'), 's' => ld_block($d, 's'), 'fest' => isset($d['fest']) ? (int) $d['fest'] : 0);
}

function ld_verlauf_klasse(array $st)
{
    $c = (int) $st['code'];
    if (empty($st['ok'])) { return 'weg'; }
    $k = array(2 => 'maeht', 4 => 'laedt', 3 => 'faehrt', 5 => 'faehrt', 7 => 'stoerung', 8 => 'stoerung', 18 => 'wartung');
    return isset($k[$c]) ? $k[$c] : ((int) $st['regen'] === 1 || $st['lfehler'] === (int) ld_schnittstelle()['fehler_regen'] ? 'regen' : 'steht');
}

function ld_verlauf_merken(array $stand, $jetzt = null)
{
    if (empty(ld_config()['stat_ein'])) { return; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    foreach (ld_mowers() as $n => $m) {
        if (!isset($stand[$n])) { continue; }
        $st = $stand[$n];
        $v = ld_verlauf_lesen($m['kennung']);
        $ab = $jetzt - 8 * 86400;
        $v['s'] = array_values(array_filter($v['s'], function ($x) use ($ab, $jetzt) { return is_array($x) && count($x) === 3 && $x[1] >= $ab && $x[0] <= $jetzt + 300; }));
        $v['p'] = array_values(array_filter($v['p'], function ($x) use ($jetzt) { return is_array($x) && count($x) === 3 && $x[0] >= $jetzt - 90000 && $x[0] <= $jetzt + 300; }));
        $kl = ld_verlauf_klasse($st);
        $i = count($v['s']) - 1;
        if ($i >= 0 && $jetzt - $v['s'][$i][1] <= 300) {
            $v['s'][$i][1] = $jetzt;
            if ($v['s'][$i][2] !== $kl) { $v['s'][] = array($jetzt, $jetzt, $kl); }
        } else {
            $v['s'][] = array($jetzt, $jetzt, $kl);
        }
        $i = count($v['p']) - 1;
        if ($i < 0 || $jetzt - $v['p'][$i][0] >= 290) {
            $da = !empty($st['ok']);
            $v['p'][] = array($jetzt, $da && $st['batterie'] >= 0 ? (int) $st['batterie'] : null, $da && $st['akkutemp'] > -999 ? $st['akkutemp'] : null);
        }
        $fest = $jetzt - $v['fest'] >= 1800 || $v['fest'] > $jetzt;
        if ($fest) { $v['fest'] = $jetzt; }
        ld_write_json(ld_verlauf_datei($m['kennung']), $v);
        if ($fest) { ld_write_json(ld_verlauf_datei($m['kennung'], true), $v); }
    }
}

function ld_verlauf_tage($kennung, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $v = ld_verlauf_lesen($kennung);
    $aus = array();
    for ($i = 6; $i >= 0; $i--) {
        $von = strtotime(date('Y-m-d', strtotime('-' . $i . ' day', $jetzt)));
        $bis = strtotime('+1 day', $von);
        $s = 0;
        $da = false;
        foreach ($v['s'] as $x) {
            if ($x[1] < $von || $x[0] >= $bis) { continue; }
            $da = $da || $x[2] !== 'weg';
            if ($x[2] === 'maeht') { $s += min($x[1], $bis) - max($x[0], $von); }
        }
        $aus[$von] = $da ? (int) round($s / 60) : null;
    }
    return $aus;
}

function ld_zaehler($dev = null)
{
    $d = ld_dienst_stand();
    $z = isset($d['zaehler']) && is_array($d['zaehler']) && isset($d['zaehler']['tag']) && $d['zaehler']['tag'] === date('Y-m-d') ? $d['zaehler'] : array();
    $m = $dev === null ? null : ld_mower($dev);
    $je = function ($k) use ($z, $m) { $w = ld_block($z, $k); return $m === null ? array_sum($w) : (isset($w[$m['kennung']]) ? (int) $w[$m['kennung']] : 0); };
    return array('abrufe' => isset($z['abrufe']) ? (int) $z['abrufe'] : 0, 'anmeldungen' => isset($z['anmeldungen']) ? (int) $z['anmeldungen'] : 0,
        'verbindungen' => isset($z['verbindungen']) ? (int) $z['verbindungen'] : 0, 'befehle' => $je('befehle'), 'abfragen' => $je('abfragen'),
        'sperre_bis' => isset($d['zaehler']['sperre_bis']) ? (int) $d['zaehler']['sperre_bis'] : 0);
}

function ld_landroid_werte()
{
    return array('regen', 'regenrest', 'regenverz', 'party', 'partyrest', 'zone', 'sperre', 'mehrzeit', 'naechster',
                 'akkutemp', 'akkuvolt', 'akkuzyk', 'messerh', 'strecke', 'neigung', 'roll', 'lcode', 'lfehler', 'alter', 'online');
}

function ld_state($dev = 1, $stand = null)
{
    $dev = max(1, (int) $dev);
    $m = ld_mower($dev);
    $st = ld_state_leer($m);
    if ($m === null) { $st['text'] = $st['grundtext'] = ld_grund_text('nicht_konfiguriert'); return $st; }
    $cfg = ld_config();
    $d = is_array($stand) ? $stand : ld_dienst_stand();
    $grund = ld_verbindung($d, $m, $cfg);
    $r = isset($d['maeher'][$m['kennung']]) && is_array($d['maeher'][$m['kennung']]) ? $d['maeher'][$m['kennung']] : array();
    $voll = $st;
    if ($r) {
        $ts = (int) (isset($r['ts']) ? $r['ts'] : 0);
        $st['ts'] = $ts;
        $st['alter'] = $ts > 0 ? min(100000, max(0, intdiv(time() - $ts, 60))) : -1;
        $st['online'] = isset($r['online']) ? (int) $r['online'] : -1;
        $r['cloud'] = isset($d['cloud']) ? (string) $d['cloud'] : '';
        $voll = ld_state_lesen($st, $r, $m);
        $voll['ok'] = 1;
        $voll['grund'] = $voll['fehlt'] ? 'feld_fehlt' : '';
        $voll['grundtext'] = $voll['fehlt'] ? 'Der Mäher liefert keine Angabe für: ' . implode(', ', $voll['fehlt']) : '';
        $voll['modell'] = isset($r['modell']) ? (string) $r['modell'] : '';
        $voll['firmware'] = isset($r['firmware']) ? (string) $r['firmware'] : '';
        $voll['protokoll'] = isset($r['protokoll']) ? (int) $r['protokoll'] : 0;
    }
    if ($grund === '') { return $voll; }
    $st['grund'] = $grund;
    $st['grundtext'] = ld_grund_text($grund);
    $st['text'] = $st['grundtext'];
    if (!empty($r['dat'])) { $st['letzt'] = $voll; }
    return $st;
}

define('LD_GLEICHWERT_S', 60);

function ld_gleichwert_datei($dev)
{
    return ld_tmpdir() . '/gleichwert_' . max(1, (int) $dev) . '.json';
}

function ld_gleichwert_oeffnen($dev)
{
    $fh = @fopen(ld_gleichwert_datei($dev), 'c+');
    if ($fh === false) { return false; }
    if (!@flock($fh, LOCK_EX)) {
        @fclose($fh);
        return false;
    }
    return $fh;
}

function ld_gleichwert_seit($fh, $soll, $dev)
{
    @rewind($fh);
    $d = json_decode((string) @stream_get_contents($fh), true);
    if (!is_array($d) || !isset($d['w'], $d['t']) || !is_scalar($d['w']) || !is_numeric($d['t'])) {
        return -1;
    }
    $seit = time() - (int) $d['t'];

    if ($seit < 0 || $seit >= LD_GLEICHWERT_S) { return -1; }
    $f = ld_auftrag_datei($dev);
    clearstatcache(true, $f);
    if (is_file($f) && filemtime($f) >= (int) $d['t'] && filemtime($f) <= time() + 1) { return -1; }
    return ((string) $d['w'] === (string) $soll) ? $seit : -1;
}

function ld_gleichwert_merken($fh, $soll, $ab)
{
    $js = json_encode(array('w' => (string) $soll, 't' => (int) $ab));
    return $js !== false && @ftruncate($fh, 0) && @rewind($fh)
        && @fwrite($fh, $js) === strlen($js) && @fflush($fh);
}

function ld_auftrag_datei($dev) { return ld_tmpdir() . '/auftrag_' . max(1, (int) $dev); }

function ld_gleichwert_schliessen($fh)
{
    if (is_resource($fh)) {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
}

function ld_gleichwert_lesen($dev, $soll)
{
    $f = ld_gleichwert_datei($dev);
    if (!is_file($f)) { return -1; }
    $fh = @fopen($f, 'r');
    if ($fh === false) { return -1; }
    $s = ld_gleichwert_seit($fh, $soll, $dev);
    @fclose($fh);
    return $s;
}

function ld_command($cmd, $dev = 1, $param = '', $probe = false, $quelle = 'http') {
    $m = ld_mower($dev);
    if ($m === null) { return array(0, 'Mäher nicht konfiguriert', 'anlage', array('GRUND' => 'nicht_konfiguriert')); }
    $cmd = strtolower(trim((string) $cmd));
    $tafel = ld_befehle_tafel();
    if (!isset($tafel[$cmd])) { return array(0, 'unbekannter Befehl', 'anfrage'); }
    $b = $tafel[$cmd];
    list($wert, $kante, $mangel) = ld_param_lesen($cmd, $b, $param);
    if ($mangel !== '') { return array(0, $mangel, 'anfrage'); }
    $cfg = ld_config();
    $lesend = $b['dienst'] === 'aktualisieren';
    if (!$probe && !$lesend && empty($cfg['steuern_ein'])) {
        return array(0, 'Das Steuern ist im Plugin ausgeschaltet', 'gesperrt', array('GRUND' => 'steuern_aus'));
    }
    $auftrag = array('kennung' => $m['kennung'], 'befehl' => $b['dienst'], 'wert' => $wert, 'kante' => $kante, 'quelle' => (string) $quelle, 'probe' => $probe ? 1 : 0);
    $zeile = '"' . $cmd . (isset($b['von']) ? ' ' . $wert . ($kante ? ' mit Kante' : '') : '') . '" an ' . $m['name'] . ($quelle === 'mqtt' ? ' (ueber MQTT)' : '');
    $soll = in_array($b['dienst'], array('start', 'stop', 'aktualisieren'), true) ? null : $b['dienst'] . (isset($b['von']) ? '=' . $wert . '/' . $kante : '');
    if ($probe) {
        $seit = $soll !== null ? ld_gleichwert_lesen($dev, $soll) : -1;
        if ($seit >= 0) {
            return array(2, 'Trockenlauf - wuerde NICHT senden: derselbe Befehl ging vor ' . $seit . ' s an ' . $m['name']
                . ' (Gleichwert-Sperre ' . LD_GLEICHWERT_S . ' s)', 'probe', array('UNVERAENDERT' => 1, 'SEIT_S' => $seit));
        }
        $r = ld_dienst_auftrag($auftrag);
        if ((int) $r['ok'] !== 2) { return array(0, (string) $r['text'], 'geraet', array('GRUND' => (string) $r['grund'])); }
        $r += array('grund' => '', 'sperre' => '');
        if (!$lesend && empty($cfg['steuern_ein'])) { $r['grund'] = 'steuern_aus'; $r['sperre'] = 'Das Steuern ist im Plugin ausgeschaltet'; }
        return array(2, 'Trockenlauf - wuerde ' . ($r['grund'] === '' ? 'senden: ' : 'NICHT senden (' . $r['sperre'] . '): ') . $r['text'] . ' an ' . $m['name'],
            'probe', $r['grund'] === '' ? array() : array('GRUND' => (string) $r['grund']));
    }
    $fh = null;
    if ($soll !== null) {
        $fh = ld_gleichwert_oeffnen($dev);
        if ($fh === false) {
            ld_log_if_changed('gleichwert_' . (int) $dev, 'Befehl ' . $zeile . ' NICHT gesendet: der Merker '
                . 'der Gleichwert-Sperre (' . ld_gleichwert_datei($dev) . ') laesst sich nicht oeffnen oder sperren.');
            return array(0, 'nicht gesendet - der Merker der Gleichwert-Sperre ist nicht nutzbar', 'merker', array('GRUND' => 'bremse_merker'));
        }
        $seit = ld_gleichwert_seit($fh, $soll, $dev);
        if ($seit >= 0) {
            ld_gleichwert_schliessen($fh);
            ld_log('Befehl ' . $zeile . ' nicht erneut gesendet - derselbe Befehl ging vor ' . $seit . ' s hinaus (Gleichwert-Sperre ' . LD_GLEICHWERT_S . ' s).');
            return array(1, 'derselbe Befehl ging vor ' . $seit . ' s hinaus - nicht erneut gesendet', '', array('UNVERAENDERT' => 1, 'SEIT_S' => $seit));
        }
    }
    if ($soll === null && !$lesend) { @touch(ld_auftrag_datei($dev)); }
    $ab = time();
    $r = ld_dienst_auftrag($auftrag);
    if ($soll === null && !$lesend) { @touch(ld_auftrag_datei($dev)); }
    $ok = (int) $r['ok'] === 1;
    $grund = $ok ? '' : (string) $r['grund'];
    if ($fh !== null) {
        if ($ok && !ld_gleichwert_merken($fh, $soll, $ab)) {
            ld_log('Befehl ' . $zeile . ': gesendet, aber der Merker der Gleichwert-Sperre liess sich nicht schreiben - ein gleicher Befehl ginge erneut hinaus.');
        }
        if (in_array($grund, array('keine_antwort', 'keine_quittung', 'dienst'), true)) { @ftruncate($fh, 0); }
        ld_gleichwert_schliessen($fh);
    }
    ld_log('Befehl ' . $zeile . ' -> ' . ($ok ? 'OK (' . $r['text'] . ')' : 'FEHLER (' . $grund . ': ' . $r['text'] . ')'));
    if ($ok) { return array(1, (string) $r['text'], '', array('BESTAETIGT' => empty($r['bestaetigt']) ? 0 : 1)); }
    return array(0, (string) $r['text'], 'geraet', array('GRUND' => $grund));
}

function ld_blade_reset($dev = 1, &$grund = null, &$text = null, $quelle = 'http', $probe = false) {
    $grund = '';
    $text = '';
    $p = ld_paths();
    $m = ld_mower($dev);
    if ($m === null) { $grund = 'nicht_eingerichtet'; return 0; }
    $st = ld_state($dev);
    if (empty($st['ok']) && !(isset($st['letzt']) && in_array($st['grund'], array('offline', 'veraltet'), true))) {
        $grund = 'nicht_erreichbar';
        $text = (string) $st['grundtext'];
        return 0;
    }
    $minuten = (int) (empty($st['ok']) ? $st['letzt']['messer_min'] : $st['messer_min']);
    if ($minuten < 0) {
        $grund = 'stunden_fehlt';
        $text = 'Der Mäher meldet keine Messerlaufzeit';
        return 0;
    }
    $raw = json_decode((string) @file_get_contents($p['config']), true);
    if (!is_array($raw)) { $grund = 'schreibfehler'; return 0; }
    $pos = ld_mower_pos($raw, $dev);
    if ($pos === null) { $grund = 'nicht_eingerichtet'; return 0; }
    if ($probe) { return 2; }
    $raw['mowers'][$pos] = (array) $raw['mowers'][$pos];
    $raw['mowers'][$pos]['blade_base'] = (int) round($minuten / 60);
    if (!ld_config_speichern($raw)) { $grund = 'schreibfehler'; return 0; }
    ld_log('Messerwechsel quittiert fuer ' . $st['name'] . ' - neuer Nullpunkt: ' . (int) round($minuten / 60) . ' Messerstunden' . ($quelle === 'mqtt' ? ' (ueber MQTT)' : ''));
    if (!empty(ld_config()['messer_cloud'])) {
        $r = ld_dienst_auftrag(array('kennung' => $m['kennung'], 'befehl' => 'messer_cloud', 'quelle' => (string) $quelle), 25.0);
        $text = (string) $r['text'];
        ld_log('Messerzaehler in der Cloud fuer ' . $st['name'] . ': ' . ($r['ok'] ? 'zurueckgesetzt' : 'nicht zurueckgesetzt (' . $r['grund'] . ': ' . $r['text'] . ')'));
    }
    return 1;
}

function ld_mqtt_wert_saeubern($v)
{
    return ld_zeile_saeubern($v);
}

function ld_zeile_saeubern($v)
{
    $wert = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v);
    $wert = preg_replace('/[\x00-\x1F\x7F]/', ' ', $wert);
    return trim(preg_replace('/ {2,}/', ' ', (string) $wert));
}

function ld_mqtt_praefix($roh)
{
    $s = preg_replace('#[^\w/\-]#', '', (string) $roh);
    $s = trim((string) $s, '/');
    return $s !== '' ? $s : 'landroid';
}

function ld_mqtt_senden($port, array $zeilen)
{
    if (!$zeilen) { return 0; }
    $fp = @fsockopen('udp://127.0.0.1', (int) $port, $eno, $etxt, 2);
    if (!$fp) {
        ld_log('MQTT: der UDP-Eingang des Gateways ist nicht erreichbar (Port '
             . (int) $port . '): ' . (string) $etxt);
        return 0;
    }
    stream_set_timeout($fp, 2);
    $n = 0;
    $ld_i = 0;
    foreach ($zeilen as $z) {

        if ($ld_i++ > 0) { usleep(5000); }

        $z .= "\n";
        if (@fwrite($fp, $z) === strlen($z)) { $n++; }
    }
    fclose($fp);
    return $n;
}

function ld_mqtt_zustaende()
{
    return array('code', 'maeherstatus', 'modus', 'maeht', 'laedt', 'fehler', 'messer_warn', 'timer', 'audio', 'push',
                 'regen', 'regenverz', 'party', 'zone', 'sperre', 'mehrzeit', 'lcode', 'lfehler');
}

function ld_mqtt_dienst()
{
    return array('ok', 'status', 'ann', 'ptest', 'online');
}

function ld_mqtt_bei_ausfall()
{
    return array('ok', 'code', 'status', 'ann', 'audio', 'push', 'ptest', 'online', 'alter',
                 'ts', 'zaehler', 'fehleralter', 'einsheute', 'minheute', 'einswoche', 'minwoche');
}

function ld_mqtt_messwerte()
{
    return array('batterie', 'stunden', 'dauer', 'messer_rest', 'temperatur', 'feuchte', 'wlan', 'fehleralter',
                 'einsheute', 'minheute', 'einswoche', 'minwoche',
                 'regenrest', 'partyrest', 'naechster', 'akkutemp', 'akkuvolt', 'akkuzyk', 'messerh', 'strecke', 'neigung', 'roll', 'alter');
}

function ld_mqtt_entschieden($schluessel)
{
    $s = (string) $schluessel;
    return in_array($s, ld_mqtt_zustaende(), true)
        || in_array($s, ld_mqtt_messwerte(), true)
        || in_array($s, ld_mqtt_dienst(), true)
        || $s === 'ts' || $s === 'zaehler'
        || strpos($s, 'status/') === 0;
}

function ld_mqtt_retain($schluessel)
{

    if (strpos((string) $schluessel, 'status/') === 0
        || $schluessel === 'ts' || $schluessel === 'zaehler') {
        return false;
    }
    return in_array((string) $schluessel, ld_mqtt_zustaende(), true);
}

function ld_mqtt_zeile($thema, $schluessel, $wert)
{
    $w = ld_zeile_saeubern($wert);
    $befehl = (ld_mqtt_retain($schluessel) && $w !== '') ? 'retain' : 'publish';
    return $befehl . ' ' . $thema . ' ' . $w;
}

function ld_mqtt_satz($st, $dev = 1)
{
    $m = array('ok' => (int) $st['ok'], 'code' => $st['code'], 'status' => ld_mqtt_status($st), 'maeherstatus' => $st['text'],
               'modus' => $st['modus'], 'batterie' => $st['batterie'], 'maeht' => $st['maeht'], 'laedt' => $st['laedt'],
               'fehler' => $st['fehler'], 'stunden' => $st['stunden'], 'dauer' => $st['dauer'],
               'messer_rest' => $st['messer_rest'], 'messer_warn' => $st['messer_warn'],
               'temperatur' => $st['temperatur'], 'feuchte' => $st['feuchte'], 'wlan' => $st['wlan'], 'timer' => $st['timer']);
    foreach (ld_landroid_werte() as $k) { $m[$k] = $st[$k]; }
    $m = array_merge($m, ld_meldeflags($dev), ld_zusatzwerte($dev));
    if (!empty($st['ok']) && in_array('code', (array) $st['fehlt'], true)) { $m['maeherstatus'] = '-'; }
    return $m;
}

function ld_mqtt_probe_zustand()
{
    return array('ok' => 1, 'code' => 1, 'text' => ld_lstatus_text(1), 'modus' => 0, 'modus_text' => ld_mode_text(0), 'batterie' => 80, 'laedt' => 0,
                 'stunden' => 100, 'dauer' => 0, 'messer_rest' => 100, 'messer_warn' => 0, 'wlan' => -60, 'timer' => 1, 'maeht' => 0,
                 'lcode' => 1, 'lfehler' => 0, 'online' => 1, 'alter' => 0, 'ts' => time(), 'grund' => '') + ld_state_leer();
}

function ld_mqtt_status($st)
{
    if (!is_array($st)) { return ''; }
    if (empty($st['ok']) && isset($st['grund']) && $st['grund'] !== '') { return ld_grund_text($st['grund']); }
    return isset($st['text']) ? (string) $st['text'] : '';
}

function ld_mqtt_signatur_quelle($dev = 1, $st = null)
{
    if ($st === null) { $st = ld_state($dev); }
    $w = ld_werte($dev, $st);
    unset($w['TS'], $w['ZAEHLER']);
    $w['STATUSTEXT'] = ld_mqtt_status($st);

    $ld_c = ld_config();
    $w['PRAEFIX'] = ld_mqtt_praefix(isset($ld_c['mqtt_topic']) ? $ld_c['mqtt_topic'] : '');
    $w['FEHLT'] = (isset($st['fehlt']) && is_array($st['fehlt'])) ? implode(',', $st['fehlt']) : '';
    return $w;
}

function ld_mqtt_signatur($dev = 1, $st = null)
{
    $j = json_encode(ld_mqtt_signatur_quelle($dev, $st));
    return ($j === false) ? 'unlesbar' : sha1($j);
}

function ld_mqtt_publish($st = null, $dev = 1, $art = 'voll') {
    $cfg = ld_config();
    if (empty($cfg['mqtt_enabled'])) { return false; }
    $p = ld_paths();
    if ($p['lbhome'] === '') { return false; }
    if ($st === null) { $st = ld_state($dev); }
    $udp = ld_mqtt_udpport();
    if (!$udp) { return false; }
    $wurzel = ld_mqtt_praefix($cfg['mqtt_topic']);
    ld_praefix_haus_melden($cfg);
    $prefix = $wurzel;
    if ((int) $dev > 1) { $prefix .= '/' . (int) $dev; }
    $m = ld_mqtt_satz($st, $dev);

    unset($m['ts'], $m['zaehler']);

    $ausfall = empty($st['ok']);
    if ($ausfall) {
        $m = array_intersect_key($m, array_flip(ld_mqtt_bei_ausfall()));
    }

    $merkf = ld_tmpdir() . '/mqtt_gesendet_' . max(1, (int) $dev) . '.json';
    $alt = ld_json_lesen($merkf);
    $neu = $alt;
    $zeilen = array();
    foreach ($m as $k => $v) {
        $z = ($ausfall && $k === 'code')
            ? 'publish ' . $prefix . '/code -1'
            : ld_mqtt_zeile($prefix . '/' . $k, $k, $v);
        if ($art !== 'voll' && isset($alt[$k]) && $alt[$k] === $z) { continue; }
        $zeilen[] = $z;
        $neu[$k] = $z;
    }
    if (!$zeilen) { return true; }
    if (ld_mqtt_senden($udp, $zeilen) !== count($zeilen)) { return false; }
    ld_write_json($merkf, $neu);
    return true;
}

function ld_mqtt_lebenszeichen($stand = null)
{
    $cfg = ld_config();
    if (empty($cfg['mqtt_enabled'])) { return 0; }
    $p = ld_paths();
    if ($p['lbhome'] === '') { return 0; }
    $udp = ld_mqtt_udpport();
    if (!$udp) { return 0; }
    $w = ld_mqtt_praefix($cfg['mqtt_topic']);
    $lauf = ld_lauf_lesen();
    $ld_d = ld_dienst_stand();
    $zeilen = array(
        'publish ' . $w . '/status/ts ' . (int) $lauf['ts'],
        'publish ' . $w . '/status/zaehler ' . (int) $lauf['zaehler'],
        'publish ' . $w . '/status/ok ' . (int) $lauf['ok'],
        'publish ' . $w . '/status/cloud ' . (ld_dienst_lebt($ld_d) && !empty($ld_d['verbunden']) ? 1 : 0),
        'publish ' . $w . '/status/abrufe ' . ld_zaehler()['abrufe'],
    );
    foreach (array_keys(ld_mowers()) as $ld_n) {
        $ld_pre = $w . ((int) $ld_n > 1 ? '/' . (int) $ld_n : '');
        $zeilen[] = 'publish ' . $ld_pre . '/ts ' . (int) $lauf['ts'];
        $zeilen[] = 'publish ' . $ld_pre . '/zaehler ' . (int) $lauf['zaehler'];
        $ld_st = (is_array($stand) && isset($stand[$ld_n])) ? $stand[$ld_n] : ld_state($ld_n);
        $zeilen[] = 'publish ' . $ld_pre . '/ok ' . (empty($ld_st['ok']) ? 0 : 1);
    }
    return ld_mqtt_senden($udp, $zeilen);
}

function ld_mqtt_vollversand_anstossen()
{
    foreach (array('mqtt_sig_*.txt', 'mqtt_beat_*', 'mqtt_gesendet_*.json') as $ld_g) {
        foreach (glob(ld_tmpdir() . '/' . $ld_g) ?: array() as $ld_f) { @unlink($ld_f); }
    }
}

function ld_mqtt_stand_lesen()
{
    $d = ld_json_lesen(ld_paths()['mqtt_stand']);
    $d += array('praefix_alt' => array(), 'maeher' => array());
    if (!is_array($d['praefix_alt'])) { $d['praefix_alt'] = array(); }
    if (!is_array($d['maeher'])) { $d['maeher'] = array(); }
    return $d;
}

function ld_mqtt_stand_schreiben(array $d)
{
    $p = ld_paths();
    if (ld_nur_lesen() || $p['lbhome'] === '') { return false; }
    $js = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $js !== false && ld_write_atomic($p['mqtt_stand'], $js . "\n", 0644);
}

function ld_mqtt_vorgemerkt()
{
    $aus = array();
    foreach (ld_mqtt_stand_lesen()['praefix_alt'] as $v) {
        if (is_string($v) && preg_match('#^[\w\-]+(/[\w\-]+)*$#', $v) === 1 && !in_array($v, $aus, true)) {
            $aus[] = $v;
        }
    }
    return $aus;
}

function ld_mqtt_vormerken($praefix, $weg = false)
{
    $praefix = (string) $praefix;
    $d = ld_mqtt_stand_lesen();
    $l = array();
    foreach ($d['praefix_alt'] as $v) {
        if (is_string($v) && $v !== $praefix) { $l[] = $v; }
    }
    if (!$weg) { $l[] = $praefix; }
    $d['praefix_alt'] = array_values(array_slice($l, -10));
    return ld_mqtt_stand_schreiben($d);
}

function ld_mqtt_nach_aenderung(array $alt, array $neu)
{
    $aus = array('ok' => array(), 'fehler' => array());
    $pa = ld_mqtt_praefix(isset($alt['mqtt_topic']) ? $alt['mqtt_topic'] : '');
    $pn = ld_mqtt_praefix(isset($neu['mqtt_topic']) ? $neu['mqtt_topic'] : '');
    $an_alt = !empty($alt['mqtt_enabled']);
    $an_neu = !empty($neu['mqtt_enabled']);
    if ($pa !== $pn) {
        ld_mqtt_vormerken($pn, true);
        ld_mqtt_vormerken($pa);
    }
    if ($an_alt && ($pa !== $pn || !$an_neu)) {
        $e = ld_mqtt_raeumen($pa, 3, 1000000);
        foreach ($e['zeilen'] as $z) {
            ld_log('MQTT nach Aenderung: ' . preg_replace('/^<[A-Z]+> /', '', $z));
        }
        if (!$e['eingang']) {
            $aus['fehler'][] = sprintf(ld_t('TEXT.MQTT_RAEUMEN_KEIN_EINGANG'), ld_e($pa));
        } elseif ($e['nachgelesen'] && !$e['offen']) {
            $aus['ok'][] = sprintf(ld_t('TEXT.MQTT_RAEUMEN_OK'), ld_e($pa));
            if ($pa !== $pn) { ld_mqtt_vormerken($pa, true); }
        } elseif ($e['nachgelesen']) {
            $aus['fehler'][] = sprintf(ld_t('TEXT.MQTT_RAEUMEN_OFFEN'), count($e['offen']), ld_e($pa),
                ld_e(implode(', ', array_slice($e['offen'], 0, 5))));
        } else {
            $aus['fehler'][] = sprintf(ld_t('TEXT.MQTT_RAEUMEN_UNGEPRUEFT'), ld_e($pa));
        }
    }
    if ($pa !== $pn || $an_alt !== $an_neu) {
        ld_mqtt_vollversand_anstossen();
    }
    ld_abo_datei($pn, true);
    return $aus;
}

function ld_abo_datei($praefix, $schreiben = false)
{
    $p = ld_paths();
    $pfad = dirname($p['config']) . '/mqtt_subscriptions.cfg';
    $soll = ld_mqtt_praefix($praefix) . '/#';
    $roh = is_readable($pfad) ? (string) @file_get_contents($pfad) : '';
    $da = in_array($soll, array_map('trim', preg_split('/\r?\n/', $roh)), true);
    if ($schreiben && !ld_nur_lesen() && $p['lbhome'] !== '' && $roh !== $soll . "\n"
        && is_dir(dirname($pfad))) {
        if (ld_write_atomic($pfad, $soll . "\n", 0644)) {
            ld_log('MQTT: Abodatei des Gateways gesetzt: ' . $soll . ' (' . $pfad . ').');
            $da = true;
        } else {
            ld_log_if_changed('abo_datei', 'MQTT: die Abodatei ' . $pfad . ' liess sich nicht '
                . 'schreiben - unter Gateway V1 muss das Abo ' . $soll . ' von Hand eingetragen werden.');
        }
    }
    return array($pfad, $da);
}

function ld_mqtt_ausgetragen()
{
    $cfg = ld_config();
    if (empty($cfg['mqtt_enabled'])) { return; }
    $udp = ld_mqtt_udpport();
    if (!$udp) { return; }
    $w = ld_mqtt_praefix($cfg['mqtt_topic']);
    $zahl = count(ld_mowers());
    $d = ld_mqtt_stand_lesen();
    $mh = $d['maeher'] + array('praefix' => '', 'zahl' => -1, 'versuch' => 0, 'unbekannt' => 0);
    $vorher = (int) $mh['zahl'];
    if ((string) $mh['praefix'] !== $w || $vorher < 0 || $zahl >= $vorher) {
        if ((string) $mh['praefix'] !== $w || $vorher !== $zahl) {
            $d['maeher'] = array('praefix' => $w, 'zahl' => $zahl, 'versuch' => 0, 'unbekannt' => 0);
            ld_mqtt_stand_schreiben($d);
        }
        return;
    }
    if (!empty($mh['unbekannt']) && time() - (int) $mh['versuch'] < 3600 && time() >= (int) $mh['versuch']) {
        return;
    }
    $themen = array();
    $zeilen = array();
    for ($n = $zahl + 1; $n <= min(ld_max_maeher(), $vorher); $n++) {
        $pre = $w . ($n > 1 ? '/' . $n : '');
        foreach (ld_mqtt_zustaende() as $t) {
            $themen[] = $pre . '/' . $t;
            $zeilen[] = 'retain ' . $pre . '/' . $t . ' -';
        }
    }
    ld_mqtt_senden($udp, $zeilen);
    usleep(300000);
    $f = ld_mqtt_behalten_liste($themen);
    $ok = ($f['lage'] === 'ok');
    foreach ($themen as $t) {
        if (!$ok) { break; }
        if (!isset($f['werte'][$t]) || $f['werte'][$t] !== '-') { $ok = false; }
    }
    if ($ok) {
        $d['maeher'] = array('praefix' => $w, 'zahl' => $zahl, 'versuch' => 0, 'unbekannt' => 0);
        ld_mqtt_stand_schreiben($d);
        ld_log('MQTT: ' . ($vorher - $zahl) . ' ausgetragene(r) Maeher - ' . count($themen)
            . ' Zustandsthemen stehen jetzt auf "-" (vom Broker bestaetigt).');
        return;
    }
    $d['maeher']['versuch'] = time();
    $d['maeher']['unbekannt'] = ($f['lage'] === 'ok') ? 0 : 1;
    ld_mqtt_stand_schreiben($d);
    ld_log_if_changed('mqtt_ausgetragen', 'MQTT: fuer ' . ($vorher - $zahl) . ' ausgetragene(n) Maeher '
        . 'ging "-" auf die Zustandsthemen hinaus, der Broker bestaetigt es noch nicht'
        . ($f['lage'] === 'ok' ? ' - der naechste Lauf versucht es wieder.'
                               : ' (nicht zu befragen) - wiederholt wird hoechstens stuendlich.'),
        '', 86400);
}

function ld_mqtt_udpport()
{
    $p = ld_paths();
    if ($p['lbhome'] === '') { return 0; }
    $gen = @json_decode((string) @file_get_contents($p['lbhome'] . '/config/system/general.json'), true);
    $udp = 0;
    if (isset($gen['Mqtt']['Udpinport'])) { $udp = (int) $gen['Mqtt']['Udpinport']; }
    if (!$udp && isset($gen['mqtt']['udpinport'])) { $udp = (int) $gen['mqtt']['udpinport']; }
    return $udp;
}

function ld_mqtt_behalten_liste(array $themen)
{
    $aus = array('lage' => 'unbekannt', 'belegt' => array(), 'werte' => array());
    $soll = array();
    foreach ($themen as $t) {
        if ((string) $t !== '') { $soll[(string) $t] = true; }
    }
    if (!$soll) {
        $aus['lage'] = 'ok';
        return $aus;
    }
    $p = ld_paths();
    if ($p['lbhome'] === '') { return $aus; }
    $d = @json_decode((string) @file_get_contents(
             $p['lbhome'] . '/config/system/general.json'), true);
    if (!is_array($d) || !isset($d['Mqtt']) || !is_array($d['Mqtt'])) { return $aus; }
    $m = $d['Mqtt'];
    $hol = function ($k) use ($m) {
        return (isset($m[$k]) && is_scalar($m[$k])) ? (string) $m[$k] : '';
    };
    $host = trim($hol('Brokerhost'));
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $hol('Brokerport');
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = $hol('Brokeruser');
    $kennwort = $hol('Brokerpass');

    $errno = 0;
    $errstr = '';
    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);

    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };

    $lies = function ($n) use ($s) {
        $d = '';

        $lies_bis = microtime(true) + 5.0;
        while (strlen($d) < $n) {
            if (microtime(true) >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };

    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0;
        $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };

    $flags = 0x02;
    $nutz = $zk('morueck' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;

        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 10);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    if (@fwrite($s, chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz) !== false) {
        $ack = $paket();
        if ($ack !== null && ($ack[0] >> 4) === 2 && strlen($ack[1]) >= 2 && ord($ack[1][1]) === 0) {
            $sub = pack('n', 1);
            foreach (array_keys($soll) as $t) { $sub .= $zk($t) . chr(0); }
            @fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub);
            $bestaetigt = false;
            $abgelehnt = false;
            $ende = microtime(true) + 3.0;
            while (microtime(true) < $ende) {
                $pk = $paket();
                if ($pk === null) { break; }
                $art = $pk[0] >> 4;
                if ($art === 9) {

                    $rc = (string) substr($pk[1], 2);
                    if (strlen($rc) !== count($soll)) { $abgelehnt = true; }
                    for ($i = 0; $i < strlen($rc); $i++) {
                        if (ord($rc[$i]) >= 0x80) { $abgelehnt = true; }
                    }
                    if ($abgelehnt) { break; }
                    $bestaetigt = true;

                    $ende = min($ende, microtime(true) + 1.0);
                } elseif ($art === 3 && strlen($pk[1]) >= 2) {
                    $tl = unpack('n', substr($pk[1], 0, 2));
                    $t = substr($pk[1], 2, $tl[1]);
                    $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
                    $wert = (string) substr($pk[1], $versatz);

                    if (isset($soll[$t]) && ($pk[0] & 1) && $wert !== '') {
                        $aus['belegt'][$t] = true;
                        $aus['werte'][$t] = $wert;
                        if (count($aus['belegt']) === count($soll)) { break; }
                    }
                }
            }
            if ($bestaetigt && !$abgelehnt) {
                $aus['lage'] = 'ok';
            } else {
                $aus['belegt'] = array();
                $aus['werte'] = array();
            }
        }
        @fwrite($s, chr(0xE0) . chr(0));
    }
    fclose($s);
    return $aus;
}

function ld_mqtt_leer_themen() { return ld_mqtt_zustaende(); }

function ld_mqtt_raeumen($w, $runden = 3, $pause_us = 1000000)
{
    $aus = array('zeilen' => array(), 'rc' => 0, 'eingang' => false, 'nachgelesen' => false, 'offen' => array());
    $udp = ld_mqtt_udpport();
    if (!$udp) {
        $aus['zeilen'][] = '<INFO> MQTT: in der general.json steht kein UDP-Eingangsport des Gateways - '
           . 'zurueckbehaltene Themen unter ' . $w . '/ wurden nicht geleert.';
        $aus['rc'] = 2;
        return $aus;
    }
    $aus['eingang'] = true;
    $alle = array();
    for ($n = 1; $n <= ld_max_maeher(); $n++) {
        $pre = $w . ($n > 1 ? '/' . $n : '');
        foreach (ld_mqtt_leer_themen() as $t) { $alle[] = $pre . '/' . $t; }
    }
    $zahl = count($alle);
    $f = ld_mqtt_behalten_liste($alle);
    $nachgelesen = ($f['lage'] === 'ok');
    $offen = $nachgelesen ? array_keys($f['belegt']) : $alle;
    if ($nachgelesen && !$offen) {
        $aus['zeilen'][] = '<OK> MQTT: der Broker bestaetigt: keines der ' . $zahl . ' Themen unter ' . $w
           . '/ steht zurueckbehalten - nichts zu leeren.';
        $aus['nachgelesen'] = true;
        return $aus;
    }
    $eno = 0;
    $etxt = '';
    $fp = @stream_socket_client('udp://127.0.0.1:' . (int) $udp, $eno, $etxt, 2);
    if (!$fp) {
        $aus['zeilen'][] = '<WARNING> MQTT: der UDP-Eingang des Gateways ist nicht erreichbar (Port '
           . (int) $udp . ') - zurueckbehaltene Themen unter ' . $w . '/ wurden nicht geleert.';
        $aus['rc'] = 1;
        $aus['eingang'] = false;
        $aus['offen'] = $offen;
        return $aus;
    }
    $zu_leeren = count($offen);
    $datagramme = 0;
    $gelaufen = 0;
    for ($r = 1; $r <= max(1, (int) $runden) && $offen; $r++) {
        if ($r > 1) { usleep((int) $pause_us); }
        $gelaufen = $r;
        foreach ($offen as $t) {

            if (@fwrite($fp, 'retain ' . $t . ' ') !== false) { $datagramme++; }
        }
        usleep(300000);
        $f = ld_mqtt_behalten_liste($offen);
        if ($f['lage'] === 'ok') {
            $nachgelesen = true;
            $offen = array_keys($f['belegt']);
        } else {
            $nachgelesen = false;
        }
    }
    fclose($fp);
    $aus['nachgelesen'] = $nachgelesen;
    $aus['offen'] = $offen;
    $aus['zeilen'][] = '<INFO> MQTT: ' . $zu_leeren . ' von ' . $zahl . ' Themen unter ' . $w . '/ mit leerer Nutzlast '
       . 'an den UDP-Eingang ' . (int) $udp . ' des Gateways gesendet (' . $gelaufen
       . ' Runde(n), ' . $datagramme . ' Datagramme).';
    if ($nachgelesen && !$offen) {
        $aus['zeilen'][] = '<OK> MQTT: der Broker bestaetigt: keines der ' . $zahl . ' Themen steht mehr '
           . 'zurueckbehalten.';
        return $aus;
    }
    if ($nachgelesen) {
        $aus['zeilen'][] = '<WARNING> MQTT: ' . count($offen) . ' Themen stehen noch zurueckbehalten im Broker ('
           . implode(', ', array_slice($offen, 0, 5)) . (count($offen) > 5 ? ', ...' : '')
           . '). Von Hand: mosquitto_pub -r -n -t <thema> (mit den Broker-Zugangsdaten).';
        $aus['rc'] = 1;
        return $aus;
    }
    $aus['zeilen'][] = '<INFO> MQTT: der Broker liess sich nicht befragen - nicht nachgelesen. Der UDP-Eingang '
       . 'verwirft unter Last Datagramme; was stehen bleibt, laesst sich mit '
       . 'mosquitto_pub -r -n -t <thema> von Hand loeschen.';
    return $aus;
}

function ld_mqtt_leeren($runden = 3, $pause_us = 1000000)
{
    $z = null;
    $c = ld_config($z, false);
    $liste = array(ld_mqtt_praefix(isset($c['mqtt_topic']) ? $c['mqtt_topic'] : ''));
    foreach (ld_mqtt_vorgemerkt() as $v) {
        if (!in_array($v, $liste, true)) { $liste[] = $v; }
    }
    $rc = 0;
    foreach ($liste as $nr => $w) {
        if ($nr > 0) {
            echo '<INFO> MQTT: dazu das vorgemerkte fruehere Praefix ' . $w . '/ (Praefixwechsel).' . "\n";
        }
        $e = ld_mqtt_raeumen($w, $runden, $pause_us);
        foreach ($e['zeilen'] as $zl) { echo $zl . "\n"; }
        if ($e['rc'] === 1) {
            $rc = 1;
        } elseif ($e['rc'] === 2 && $rc === 0) {
            $rc = 2;
        }
        if ($e['rc'] === 2) { break; }
    }
    return $rc;
}

function ld_json_lesen($pfad)
{
    if (!is_file($pfad)) { return array(); }
    $d = json_decode((string) @file_get_contents($pfad), true);
    return is_array($d) ? $d : array();
}

function ld_lauf_datei() { return ld_paths()['datadir'] . '/lauf.json'; }

function ld_lauf_lesen()
{
    $ersatz = meld_merker_ersatz(ld_lauf_datei());
    $d = ld_json_lesen(is_file($ersatz) ? $ersatz : ld_lauf_datei());
    $d += array('ts' => 0, 'zaehler' => 0, 'ok' => 0, 'gut' => array());
    return array('ts' => (int) $d['ts'], 'zaehler' => (int) $d['zaehler'], 'ok' => (int) $d['ok'],
                 'gut' => is_array($d['gut']) ? array_map('intval', $d['gut']) : array());
}

function ld_lauf_vermerken($ok, array $gut = array())
{
    $a = ld_lauf_lesen();
    $neu = array('ts' => time(), 'zaehler' => ((int) $a['zaehler'] + 1) % 1000,
                 'ok' => $ok ? 1 : 0, 'gut' => array_fill_keys($gut, time()) + $a['gut']);
    meld_merker_schreiben(ld_lauf_datei(), (string) json_encode($neu));
    return $neu;
}

function ld_lauf_alter()
{
    $a = ld_lauf_lesen();
    return $a['ts'] > 0 ? max(0, time() - (int) $a['ts']) : -1;
}

function ld_fehler_datei() { return ld_paths()['datadir'] . '/fehler.json'; }

function ld_fehler_liste()
{
    return ld_json_lesen(ld_fehler_datei());
}

function ld_fehler_vermerken($name, $code, $text, $kennung = '')
{
    $l = ld_fehler_liste();
    $l[] = array('ts' => time(), 'name' => (string) $name, 'kennung' => (string) $kennung,
                 'code' => (int) $code, 'text' => (string) $text);

    $alle = array_column(ld_mowers(), 'kennung');
    $wer = array_map(function ($x) use ($alle) {
        return is_array($x) && isset($x['kennung']) && is_string($x['kennung']) && in_array($x['kennung'], $alle, true) ? $x['kennung'] : '';
    }, $l);
    while (count($wer) > 40) {
        $zahl = array_count_values($wer);
        unset($wer[array_search(isset($zahl['']) ? '' : (string) array_search(max($zahl), $zahl, true), $wer, true)]);
    }
    ld_write_json(ld_fehler_datei(), array_values(array_intersect_key($l, $wer)));
}

function ld_fehler_von($dev)
{
    $l = array_values(array_filter(ld_fehler_liste(), 'is_array'));
    $m = ld_mowers();
    if (count($m) < 2 || !isset($m[$dev])) { return $l; }
    $m = $m[$dev];
    return array_values(array_filter($l, function ($e) use ($m) {
        return !empty($e['kennung']) ? $e['kennung'] === $m['kennung'] : isset($e['name']) && $e['name'] === $m['name'];
    }));
}

function ld_fehler_alter_h($dev = 1)
{
    $l = ld_fehler_von($dev);
    if (!$l) { return -1; }
    $letzt = end($l);
    if (empty($letzt['ts'])) { return -1; }
    return (int) floor(max(0, time() - (int) $letzt['ts']) / 3600);
}

function ld_stat_datei() { return ld_paths()['datadir'] . '/statistik.json'; }

function ld_stat_teil($d)
{
    $d = (is_array($d) ? $d : array()) + array('tag' => '', 'woche' => '', 'eins_heute' => 0, 'min_heute' => 0,
                'eins_woche' => 0, 'min_woche' => 0, 'tage' => array());

    if (!is_array($d['tage'])) { $d['tage'] = array(); }
    if ($d['tag'] !== date('Ymd'))   { $d['eins_heute'] = 0; $d['min_heute'] = 0; }
    if ($d['woche'] !== date('oW'))  { $d['eins_woche'] = 0; $d['min_woche'] = 0; }
    return $d;
}

function ld_stat_lesen($dev = null)
{
    $d = ld_json_lesen(ld_stat_datei());
    $je = isset($d['je']) && is_array($d['je']) ? $d['je'] : array();
    $m = $dev === null ? array() : ld_mowers();
    if (isset($m[$dev]) && (count($m) > 1 || array_diff_key($je, array($m[$dev]['kennung'] => 1)))) {
        return ld_stat_teil(isset($je[$m[$dev]['kennung']]) ? $je[$m[$dev]['kennung']] : null);
    }
    unset($d['je']);
    return ld_stat_teil($d);
}

function ld_stat_einsatz($minuten, $dev = 1)
{
    $cfg = ld_config();
    if (empty($cfg['stat_ein'])) { return; }
    $m = max(0, (int) $minuten);
    $dazu = function ($d) use ($m) {
        $d = ld_stat_teil($d);
        $heute = date('Ymd');
        $d['tag'] = $heute;
        $d['woche'] = date('oW');
        foreach (array('eins_heute' => 1, 'eins_woche' => 1, 'min_heute' => $m, 'min_woche' => $m) as $k => $p) { $d[$k] = (int) $d[$k] + $p; }
        $t = isset($d['tage'][$heute]) && is_array($d['tage'][$heute]) ? $d['tage'][$heute] + array('eins' => 0, 'min' => 0) : array('eins' => 0, 'min' => 0);
        $d['tage'][$heute] = array('eins' => (int) $t['eins'] + 1, 'min' => (int) $t['min'] + $m);
        ksort($d['tage']);
        $d['tage'] = array_slice($d['tage'], -14, null, true);
        return $d;
    };
    $d = ld_json_lesen(ld_stat_datei());
    $je = isset($d['je']) && is_array($d['je']) ? $d['je'] : array();
    unset($d['je']);
    $mw = ld_mowers();
    if (isset($mw[$dev])) { $je[$mw[$dev]['kennung']] = $dazu(isset($je[$mw[$dev]['kennung']]) ? $je[$mw[$dev]['kennung']] : null); }
    $ips = array_column($mw, 'kennung');
    $alt = date('Ymd', time() - 14 * 86400);
    foreach ($je as $ip => $t) {
        if (!in_array((string) $ip, $ips, true) && (!is_array($t) || !isset($t['tag']) || (string) $t['tag'] < $alt)) { unset($je[$ip]); }
    }
    ld_write_json(ld_stat_datei(), $dazu($d) + array('je' => $je));
}

function ld_zusatzwerte($dev = 1)
{
    $cfg = ld_config();
    $lauf = ld_lauf_lesen();
    $out = array(
        'ts'          => (int) $lauf['ts'],
        'zaehler'     => (int) $lauf['zaehler'],
        'fehleralter' => ld_fehler_alter_h($dev),
    );

    $ld_stat = !empty($cfg['stat_ein']);
    $s = $ld_stat ? ld_stat_lesen($dev) : array();
    $out['einsheute'] = $ld_stat ? (int) $s['eins_heute'] : -1;
    $out['minheute']  = $ld_stat ? (int) $s['min_heute'] : -1;
    $out['einswoche'] = $ld_stat ? (int) $s['eins_woche'] : -1;
    $out['minwoche']  = $ld_stat ? (int) $s['min_woche'] : -1;
    return $out;
}

function ld_webport()
{
    $p = ld_paths();
    return ansage_webport($p['lbhome'] !== '' ? $p['lbhome'] . '/config/system/general.json' : '');
}

function ld_ansage_modi()
{
    $m = array('aus', 'musicserver', 'ms4h', 'audioserver', 'custom', 'alexang', 'cc4lox', 'sonos4lox');
    if (version_compare(ANSAGE_FASSUNG, '1.1.4', '>=')) { $m[] = 'sonox'; }
    return $m;
}

function ld_mit_zielen() {
    return version_compare(ANSAGE_FASSUNG, '1.2.0', '>=') && function_exists('ansage_ziele_html')
        && function_exists('ansage_ziele_pruefen') && function_exists('ansage_testknoepfe_html');
}

function ld_ziele_x2_werte(array $post)
{
    $w = array();
    if (!ld_mit_zielen()) { return $w; }
    foreach (array('tts_ziel_art', 'tts_ziel_wo', 'tts_ziel_laut', 'tts_ziel_sprache', 'tts_ziel_ein', 'tts_ziel_loeschen') as $n) {
        if (!isset($post[$n]) || !is_array($post[$n])) { continue; }
        foreach ($post[$n] as $i => $v) {
            if (is_string($v) && preg_match('/^[2-9]\z/', (string) $i)) { $w[$n . '[' . $i . ']'] = substr($v, 0, 600); }
        }
    }
    return $w;
}

function ld_ziele_x2_post(array $werte)
{
    $p = array();
    foreach ($werte as $k => $v) {
        if (is_string($v) && preg_match('/^(tts_ziel_[a-z]+)\[([2-9])\]\z/', (string) $k, $m)) { $p[$m[1]][(int) $m[2]] = $v; }
    }
    return isset($p['tts_ziel_art']) ? $p : null;
}

function ld_ansage_opt()
{
    return array('modi' => ld_ansage_modi(),
                 'namen' => array('alexa_token_loeschen' => 'tts_alexa_loeschen',
                                  'google_token_loeschen' => 'tts_google_loeschen'));
}

if (!defined('LD_ANSAGE_HOECHSTALTER')) { define('LD_ANSAGE_HOECHSTALTER', 600); }

function ld_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    $g = '';
    if (isset($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

function ld_ansage_warte($fn)
{
    $d = ld_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = meld_auf($d . '/ansage_warte.json');
    if ($h === null) { return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    meld_fuellen($h, $neu);
    fclose($h);
    return $erg;
}

function ld_ansage_legen(array $l, $jetzt = null)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    ld_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; ld_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

function ld_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    if (ld_tts($cfg)['mode'] === 'aus') { return false; }
    list($neu, $her2, $g) = ansage_token_abgleich(ld_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), ld_ansage_k());
    if (!$g) { return false; }
    $cfg = ld_config();
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    if (!ld_config_speichern($cfg)) { return false; }
    ld_log('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

function ld_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    return ansage_tafel_einreihen(ansage_token_fuer_lauf(ld_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), ld_ansage_k()), ld_ansage_regeln($cfg), ld_ansage_k(), true);
}

function ld_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    $t = ld_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(ld_ansage_vor_ort($cfg), ld_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

function ld_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    $k = ld_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(ld_tts($cfg), ld_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

function ld_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

function ld_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = ld_config();
    $k = ld_ansage_k();
    $t = $tts === null ? ld_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, ld_ansage_regeln($conf), $k);
    if ($a['r'] !== null) { return $a['r']; }
    if ($a['regel'] === 'SCHALTER') {
        return array('stand' => -1, 'kennung' => 'SCHALTER', 'art' => isset($t['mode']) ? (string) $t['mode'] : '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    }
    return ansage_sprechen((string) $text, $t, $k);
}

function ld_ansage_senden($jetzt = null, $noch = 20)
{
    $d = ld_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen(meld_ort($d . '/ansage_senden.lock'), 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = ld_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && $jetzt - (int) $e['zeit'] <= LD_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    $frisch = meld_ueberholt($frisch);
    if ($frisch) {
        $conf = ld_config();
        ld_ansage_token_pflegen($conf);
        $conf = ld_config();
        ld_meld_senden($frisch, $conf);
        $frisch = ld_meld_nur_ansage($frisch, $conf);
        $a = ansage_regel_sprechen($frisch, ld_tts($conf), ld_ansage_regeln($conf), ld_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { ld_log('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif (!in_array($a['regel'], array('AUS', 'KEIN_ZIEL', 'KEIN_TEXT'), true)) {
            ld_log('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);

    if ($noch > 0 && ld_ansage_warte(function ($alt) { return array($alt, count($alt)); })) { ld_ansage_senden($jetzt, $noch - 1); }
    return $erg;
}

function ld_ansage_k()
{
    $d = ld_paths()['datadir'];
    return array(
        'port'   => ld_webport(),
        'kopf'   => array('User-Agent: LoxBerry Landroid'),
        'ordner' => @is_dir($d) ? $d : ld_tmpdir(),
        't'      => function ($s) { return ld_t($s === 'ANSAGE.R_HINWEIS' ? 'TEXT.ANSAGE_AB_WERK' : $s); },
        'werk'   => 'aus',
    );
}

function ld_tts($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    list($t) = ansage_unbekannte_verwerfen(isset($cfg['tts']) && is_array($cfg['tts']) ? $cfg['tts'] : array());
    $t += array('mode' => 'aus');
    $b = ansage_block_oder_aus($t, ld_ansage_modi());
    $l = ansage_block_mangel();
    if ($l && $l['block'] === null) {
        foreach ($t as $s => $w) { if ($s !== 'mode' && !isset($l['ungueltig']['tts.' . $s])) { $b[$s] = $w; } }
    }
    return $b;
}

function ld_pruef_ansage(array $cfg, $offen)
{
    list($st, $html) = ansage_pruefzeile(ld_ansage_pruefblock($cfg), (bool) $offen, ld_ansage_k());
    if (empty($cfg['notify']['audio'])) {
        return array(2, ld_e(ld_t('TEXT.PRUEF_ANSAGE_AUS')) . ' ' . $html);
    }
    return array($st === 1 ? 1 : ($st === 0 ? 0 : 2), $html);
}

function ld_ann_active($dev = 1) {
    $f = ld_paths()['tmp'] . '/ann_' . (int) $dev;
    return (is_file($f) && time() - filemtime($f) < 600) ? 1 : 0;
}
function ld_ptest_active() {
    $f = ld_paths()['tmp'] . '/ptest';
    return (is_file($f) && time() - filemtime($f) < 300) ? 1 : 0;
}

function ld_meldeflags($dev = 1)
{
    $cfg = ld_config();
    return array(
        'ann'   => ld_ann_active($dev),
        'audio' => empty($cfg['notify']['audio']) ? 0 : 1,
        'push'  => empty($cfg['notify']['push']) ? 0 : 1,
        'ptest' => ld_ptest_active(),
    );
}

function ld_gemeldet_datei($n) { return ld_paths()['datadir'] . '/gemeldet_' . (int) $n . '.json'; }

function ld_gemeldet_lesen($n)
{
    $n = (int) $n;
    $d = json_decode(meld_merker_lesen(ld_gemeldet_datei($n)), true);
    if (!$d || !is_array($d)) {
        $ev = ld_json_lesen(ld_tmpdir() . '/ev_' . $n . '.json');
        $d = array('fehler' => isset($ev['code']) ? $ev['code'] : 0);
        foreach (array('akku', 'messer', 'regen', 'verbindung') as $k) {
            $d[$k] = is_file(ld_tmpdir() . '/' . $k . '_' . $n . '_' . date('Ymd')) ? date('Ymd') : '';
        }
    }
    $fehler = isset($d['fehler']) && in_array((int) $d['fehler'], array(7, 8), true) ? (int) $d['fehler'] : 0;
    $gesagt = isset($d['gesagt']) ? (int) $d['gesagt'] : $fehler;
    $tag = function ($k, $q) { return isset($q[$k]) && is_string($q[$k]) ? $q[$k] : ''; };
    $lox = isset($d['lox']) && is_array($d['lox']) ? $d['lox'] : array('fehler' => $gesagt) + $d;
    return array('fehler' => $fehler, 'gesagt' => $gesagt, 'seit' => isset($d['seit']) ? (int) $d['seit'] : 0,
                 'still' => isset($d['still']) && is_array($d['still']) ? array_values(array_filter($d['still'], 'is_string')) : array(),
                 'akku' => $tag('akku', $d), 'messer' => $tag('messer', $d), 'regen' => $tag('regen', $d), 'verbindung' => $tag('verbindung', $d),
                 'lox' => array('fehler' => isset($lox['fehler']) ? (int) $lox['fehler'] : 0, 'akku' => $tag('akku', $lox), 'messer' => $tag('messer', $lox),
                                'regen' => $tag('regen', $lox), 'verbindung' => $tag('verbindung', $lox)));
}

function ld_gemeldet_schreiben($n, array $neu, array $alt)
{
    $n = (int) $n;
    $f = ld_gemeldet_datei($n);
    if ($neu === $alt && is_file($f)) { return; }
    if (meld_merker_schreiben($f, (string) json_encode($neu)) !== 'daten') {
        ld_log_if_changed('gemeldet_' . $n, 'Merker der Meldungen nicht geschrieben: Rechte und Platz im Datenordner pruefen.');
        return;
    }
}

function ld_events_check($stand = null) {
    $cfg = ld_config();
    foreach (ld_mowers() as $n => $mw) {
        $st = is_array($stand) && isset($stand[$n]) ? $stand[$n] : ld_state($n);
        $unterbrochen = $st['code'] === 5 || $st['lcode'] === 34;
        $f = ld_tmpdir() . '/ev_' . $n . '.json';
        $prev = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: array()) : array();
        $pcode = isset($prev['code']) ? (int) $prev['code'] : -99;
        $maeh_start = isset($prev['maeh_start']) ? (int) $prev['maeh_start'] : 0;
        $maeh_ts = isset($prev['maeh_ts']) ? (int) $prev['maeh_ts'] : 0;
        $gewollt = function ($a) use ($cfg) { return !empty($cfg['notify'][$a]) || meld_anlass_an(ld_meld_block($cfg), $a); };
        $gem_alt = ld_gemeldet_lesen($n);
        $gem = $gem_alt;
        $gem['seit'] = min($gem['seit'], time());
        if ($st['code'] > 0) {
            $gem['fehler'] = in_array($st['code'], array(7, 8), true) ? $st['code'] : 0;
            $gem['gesagt'] = $gewollt('fehler') || $gem_alt['gesagt'] === $gem['fehler'] ? $gem['fehler'] : 0;
            $gem['lox']['fehler'] = !empty($cfg['notify']['fehler']) || $gem_alt['lox']['fehler'] === $gem['fehler'] ? $gem['fehler'] : 0;
        }
        $meldungen = array();
        $ld_legen = array();

        $nachtrag = function ($a, $stand, $seit) use (&$gem, $gem_alt, $cfg, $n) {
            $will = ld_meld_will($a, $cfg);
            $war = in_array($a, $gem_alt['still'], true);
            $gem['still'] = array_values(array_diff($gem['still'], array($a)));
            $raus = strpos(meld_seither($a . '|' . $n, $seit, ld_paths()['datadir']), 'm') !== false
                || !empty($cfg['notify']['audio']) && ansage_gesprochen($a . '|' . $n, $seit, ld_tts(), ld_ansage_k());
            if ($stand > 0 && !$will && ($war || !$raus)) { $gem['still'][] = $a; }
            $offen = $stand === 1 && $will && $war;
            $weg = ld_meld_nachholen($a . '|' . $n, in_array($a, $gem['still'], true) ? 0 : ($offen ? 2 : $stand), time());
            return $offen ? array() : ($weg !== '' ? array('weg' => $weg) : null);
        };

        $melden = function ($a, $satz, $neu, $lox, $nach) use (&$meldungen, &$ld_legen) {
            if ($neu) { $ld_legen[$a] = array('text' => $satz); } elseif ($nach !== null) { $ld_legen[$a] = array('text' => $satz) + $nach; }
            if (!$lox) { return; }
            $meldungen[$a] = $satz;
            if (!isset($ld_legen[$a])) { $ld_legen[$a] = array('text' => $satz, 'weg' => 'a'); }
            elseif (isset($ld_legen[$a]['weg']) && strpos($ld_legen[$a]['weg'], 'a') === false) { $ld_legen[$a]['weg'] .= 'a'; }
        };

        $neu = $gem['fehler'] !== 0 && $gem['fehler'] !== $gem_alt['fehler'];
        $stoertext = 'Achtung: ' . $st['name'] . ' meldet '
                   . ($st['code'] === 8 ? 'Schleifensignal verloren' : 'einen Fehler')
                   . ($st['fehlertext'] !== '' ? ': ' . $st['fehlertext'] : '.');

        $jetzt = $gem['gesagt'] !== 0 && $gem['gesagt'] !== $gem_alt['gesagt'];
        $lox = $gem['lox']['fehler'] !== 0 && $gem['lox']['fehler'] !== $gem_alt['lox']['fehler'];
        if ($jetzt) { $gem['seit'] = time(); }
        $nach = $st['code'] > 0 ? $nachtrag('fehler', $gem['gesagt'] === 0 ? 0 : ($jetzt ? 2 : 1), $gem['seit']) : null;
        $melden('fehler', $stoertext, $jetzt, $lox, $nach);
        if ($neu) {

            ld_fehler_vermerken($st['name'], $st['code'],
                $st['fehlertext'] !== '' ? $st['fehlertext']
                                         : ($st['code'] === 8 ? 'Schleifensignal verloren' : 'Fehler'), $mw['kennung']);
        }

        if ($st['code'] === 2 && $maeh_start === 0) { $maeh_start = time(); }
        if ($st['code'] === 2 || ($unterbrochen && $pcode === 2)) { $maeh_ts = time(); }

        if ($maeh_start > 0 && max($maeh_ts, $maeh_ts > 0 ? 0 : time()) - $maeh_start > 86400) { $maeh_start = 0; }
        if ($pcode === 2 && $st['code'] !== 2 && !$unterbrochen && $st['code'] >= 0) {
            $ende = $maeh_ts > 0 && time() - $maeh_ts > 180 ? $maeh_ts : time();
            $min = ($maeh_start > 0) ? max(0, (int) round(($ende - $maeh_start) / 60)) : 0;

            if (in_array($st['code'], array(1, 3, 4, 6, 17), true)) {
                ld_stat_einsatz($min, $n);
                if ($gewollt('fertig')) {
                    $melden('fertig', $st['name'] . ' ist mit dem Maehen fertig.' . ($min > 0 ? ' Laufzeit ' . $min . ' Minuten.' : ''),
                        true, !empty($cfg['notify']['fertig']), null);
                }
            }
            $maeh_start = 0;
        }

        $weg_seit = !empty($st['ok']) ? 0 : (!empty($prev['weg_seit']) && $prev['weg_seit'] <= time() ? (int) $prev['weg_seit'] : time());
        $heute = date('Ymd');
        $taeglich = array(
            'akku' => array(($st['batterie'] > 0 || ($st['batterie'] === 0 && $st['code'] > 0)) && $st['batterie'] < 20 && !in_array($st['code'], array(4, 3), true),
                $st['name'] . ': Akku nur noch ' . (int) $st['batterie'] . ' Prozent.'),
            'messer' => array((int) $st['messer_warn'] === 1,
                $st['name'] . ': Messerwechsel faellig - seit dem letzten Wechsel sind '
                    . (int) $st['messerh'] . ' Messerstunden vergangen.'),
            'regen' => array($st['lfehler'] === (int) ld_schnittstelle()['fehler_regen'] || $st['regen'] === 1,
                $st['name'] . ': Der Regensensor hat ausgeloest, der Maeher wartet.'),
            'verbindung' => array($weg_seit > 0 && time() - $weg_seit >= 3600 && $st['grund'] !== 'nicht_konfiguriert',
                $st['name'] . ': seit mehr als einer Stunde keine Daten - ' . ld_grund_text($st['grund']) . '.'));
        foreach ($taeglich as $a => $t) {
            if (!$t[0] || !$gewollt($a)) { continue; }
            $jetzt = $gem[$a] !== $heute;
            $lox = !empty($cfg['notify'][$a]) && $gem['lox'][$a] !== $heute;
            $melden($a, $t[1], $jetzt, $lox, $nachtrag($a, $jetzt ? 2 : 1, strtotime(date('Y-m-d'))));
            $gem[$a] = $heute;
            if ($lox) { $gem['lox'][$a] = $heute; }
        }
        ld_gemeldet_schreiben($n, $gem, $gem_alt);

        if ($meldungen) {
            $meldung = implode(' ', $meldungen);
            @touch(ld_tmpdir() . '/ann_' . $n);
            @file_put_contents(ld_tmpdir() . '/anntext_' . $n, $meldung);

            ld_log('Meldung: ' . implode(', ', array_keys($meldungen)) . ' (' . ansage_zeichen($meldung) . ' Zeichen)');
        }
        if ($ld_legen && (!empty($cfg['notify']['audio']) || ld_meld_aktiv($cfg))) {
            $l = array();
            foreach ($ld_legen as $ld_ma => $e) { $l[] = array('schluessel' => $ld_ma . '|' . $n, 'text' => ($l ? '' : 'Hallo! ') . $e['text']) + $e; }
            ld_ansage_token_pflegen($cfg);
            ld_ansage_legen($l);
        }

        ld_write_json($f, array('code' => (($st['code'] >= 0 && !($unterbrochen && $pcode === 2)) ? $st['code'] : $pcode),
                                'ts' => time(), 'maeh_start' => $maeh_start, 'maeh_ts' => $maeh_ts, 'weg_seit' => $weg_seit));
    }
}

function ld_sprache()
{
    $sprache = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $sprache = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $sprache = getenv('LBLANG');
    }
    $sprache = strtolower(substr((string) $sprache, 0, 2));
    return in_array($sprache, array('de', 'en'), true) ? $sprache : 'en';
}

function ld_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {

        $p = ld_paths();
        $pfad = '';
        if ($p['lbhome'] !== '' && is_dir($p['lbhome'] . '/templates/plugins/' . $p['plugin'] . '/lang')) {
            $pfad = $p['lbhome'] . '/templates/plugins/' . $p['plugin'] . '/lang';
        }
        if ($pfad === '') {

            $pfad = dirname(dirname(dirname(__FILE__))) . '/templates/lang';
        }
        $texte = @parse_ini_file($pfad . '/language_' . ld_sprache() . '.ini',
                                 true, INI_SCANNER_RAW);
        if (!is_array($texte)) { $texte = array(); }
        $rueck = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
        if (is_array($rueck)) { $texte = array_replace_recursive($rueck, $texte); }

        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) { continue; }
            foreach ($paare as $s => $w) {
                $texte[$ab][$s] = trim((string) $w, '"');
            }
        }
    }
    list($a, $s) = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$a][$s]) ? $texte[$a][$s] : $schluessel;
}

function ld_feld_text($name)
{
    $f = ld_felder();
    if (!isset($f[$name])) { return ''; }
    return $f[$name][4] . ($f[$name][5] !== '' ? ' (' . $f[$name][5] . ')' : '');
}

function ld_check($feld) { return '\i;' . $feld . '=\i\v'; }

function ld_felder() {
    $f = array(
        'OK'         => array(0, 0, 1,    '',    'FELD.OK', ''),
        'CODE'       => array(1, -1, 99,  '',    'FELD.CODE', 'FELD.CODE_Z'),
        'MODUS'      => array(1, -1, 99,  '',    'FELD.MODUS', 'FELD.MODUS_Z'),
        'BATT'       => array(1, -1, 100, '%',   'FELD.BATT', 'FELD.UNBEKANNT_1'),
        'MAEHT'      => array(0, -1, 1,   '',    'FELD.MAEHT', 'FELD.UNBEKANNT_1'),
        'LAEDT'      => array(0, -1, 1,   '',    'FELD.LAEDT', 'FELD.UNBEKANNT_1'),
        'FEHLER'     => array(1, -1, 10000, '',  'FELD.FEHLER', 'FELD.FEHLER_Z'),
        'STUNDEN'    => array(1, -1, 100000, 'h', 'FELD.STUNDEN', 'FELD.UNBEKANNT_1'),
        'DAUER'      => array(1, -1, 10000, 'min', 'FELD.DAUER', 'FELD.DAUER_Z'),
        'MESSER'     => array(1, -1, 10000, 'h', 'FELD.MESSER', 'FELD.UNBEKANNT_1'),
        'MESSERWARN' => array(0, -1, 1,   '',    'FELD.MESSERWARN', 'FELD.UNBEKANNT_1'),
        'TEMP'       => array(1, -999, 80, '°C', 'FELD.TEMP', 'FELD.TEMP_Z'),
        'FEUCHTE'    => array(1, -1, 100, '%',   'FELD.FEUCHTE', 'FELD.FEUCHTE_Z'),
        'WLAN'       => array(1, -999, 0, 'dBm', 'FELD.WLAN', 'FELD.UNBEKANNT_999'),
        'TIMER'      => array(0, -1, 1,   '',    'FELD.TIMER', 'FELD.UNBEKANNT_1'),
        'ANN'        => array(0, 0, 1,    '',    'FELD.ANN', ''),
        'AUDIO'      => array(0, 0, 1,    '',    'FELD.AUDIO', ''),
        'PUSH'       => array(0, 0, 1,    '',    'FELD.PUSH', ''),
        'PTEST'      => array(0, 0, 1,    '',    'FELD.PTEST', ''),
        'TS'          => array(1, 0, 2000000000, 's', 'FELD.TS', 'FELD.TS_Z'),
        'ZAEHLER'     => array(1, 0, 999, '',    'FELD.ZAEHLER', 'FELD.ZAEHLER_Z'),
        'FEHLERALTER' => array(1, -1, 100000, 'h', 'FELD.FEHLERALTER', 'FELD.FEHLERALTER_Z'),
        'EINSHEUTE'  => array(1, -1, 99,  '',    'FELD.EINSHEUTE', 'FELD.STAT_Z'),
        'MINHEUTE'   => array(1, -1, 10000, 'min', 'FELD.MINHEUTE', 'FELD.STAT_Z'),
        'EINSWOCHE'  => array(1, -1, 999, '',    'FELD.EINSWOCHE', 'FELD.STAT_Z'),
        'MINWOCHE'   => array(1, -1, 100000, 'min', 'FELD.MINWOCHE', 'FELD.STAT_Z'),
        'REGEN'      => array(0, -1, 1,   '',    'FELD.REGEN', 'FELD.UNBEKANNT_1'),
        'REGENREST'  => array(1, -1, 1440, 'min', 'FELD.REGENREST', 'FELD.UNBEKANNT_1'),
        'REGENVERZ'  => array(1, -1, 1440, 'min', 'FELD.REGENVERZ', 'FELD.UNBEKANNT_1'),
        'PARTY'      => array(0, -1, 1,   '',    'FELD.PARTY', 'FELD.UNBEKANNT_1'),
        'PARTYREST'  => array(1, -1, 10000, 'min', 'FELD.PARTYREST', 'FELD.UNBEKANNT_1'),
        'ZONE'       => array(1, -1, 1000, '',   'FELD.ZONE', 'FELD.ZONE_Z'),
        'SPERRE'     => array(0, -1, 1,   '',    'FELD.SPERRE', 'FELD.UNBEKANNT_1'),
        'MEHRZEIT'   => array(1, -999, 100, '%', 'FELD.MEHRZEIT', 'FELD.UNBEKANNT_999'),
        'NAECHSTER'  => array(1, -1, 10080, 'min', 'FELD.NAECHSTER', 'FELD.NAECHSTER_Z'),
        'AKKUTEMP'   => array(1, -999, 100, '°C', 'FELD.AKKUTEMP', 'FELD.UNBEKANNT_999'),
        'AKKUVOLT'   => array(1, -1, 100, 'V',   'FELD.AKKUVOLT', 'FELD.UNBEKANNT_1'),
        'AKKUZYK'    => array(1, -1, 100000, '', 'FELD.AKKUZYK', 'FELD.UNBEKANNT_1'),
        'MESSERH'    => array(1, -1, 100000, 'h', 'FELD.MESSERH', 'FELD.UNBEKANNT_1'),
        'STRECKE'    => array(1, -1, 100000, 'km', 'FELD.STRECKE', 'FELD.UNBEKANNT_1'),
        'NEIGUNG'    => array(1, -999, 180, '°', 'FELD.NEIGUNG', 'FELD.UNBEKANNT_999'),
        'ROLL'       => array(1, -999, 180, '°', 'FELD.ROLL', 'FELD.UNBEKANNT_999'),
        'LCODE'      => array(1, -1, 1000, '',   'FELD.LCODE', 'FELD.UNBEKANNT_1'),
        'LFEHLER'    => array(1, -1, 1000, '',   'FELD.LFEHLER', 'FELD.UNBEKANNT_1'),
        'ALTER'      => array(1, -1, 100000, 'min', 'FELD.ALTER', 'FELD.UNBEKANNT_1'),
        'ONLINE'     => array(0, -1, 1,   '',    'FELD.ONLINE', 'FELD.UNBEKANNT_1'),
    );
    foreach ($f as $k => $z) {
        $f[$k][4] = ld_t($z[4]);
        $f[$k][5] = $z[5] !== '' ? ld_t($z[5]) : '';
    }
    return $f;
}

function ld_xml_virtual_in_http($kopf, $cmds) {
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInHttp HintText="" ';
    $o .= 'Title="' . ld_x($kopf['title']) . '" ';
    $o .= 'Comment="' . ld_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . ld_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . ld_x(isset($kopf['polling']) ? $kopf['polling'] : '60') . '"';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . ld_x($c['title']) . '" ';
        $o .= 'Comment="' . ld_x($c['comment']) . '" ';
        $o .= 'Check="' . ld_x($c['check']) . '" ';
        $o .= 'Signed="' . ($c['min'] < 0 ? 'true' : 'false') . '" ';

        if ($c['analog']) { $o .= 'Analog="true" '; }
        $o .= 'SourceValLow="0" DestValLow="0" SourceValHigh="1" DestValHigh="1" DefVal="0" ';
        $o .= 'MinVal="' . (int) $c['min'] . '" ';
        $o .= 'MaxVal="' . (int) $c['max'] . '" ';
        $o .= 'Unit="' . ld_x(isset($c['unit']) ? $c['unit'] : '<v>') . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

function ld_x($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function ld_mqtt_gateway_info() {
    $p = ld_paths();

    $home = isset($p['lbhome']) && $p['lbhome'] !== '' ? $p['lbhome'] : '';
    if ($home === '') { return null; }
    $gj = $home . '/config/system/general.json';
    if (!is_file($gj)) { return null; }
    $d = json_decode((string) @file_get_contents($gj), true);
    if (!is_array($d) || !isset($d['Mqtt']) || !is_array($d['Mqtt'])) { return null; }
    return array(
        'autostart' => gesund_autostart(isset($d['Mqtt']['Gatewayautostart']) ? $d['Mqtt']['Gatewayautostart'] : null),
        'fassung'   => isset($d['Mqtt']['Gatewayversion']) ? (int) $d['Mqtt']['Gatewayversion'] : 0,
    );
}

function ld_mqtt_gateway_autostart() {
    $m = ld_mqtt_gateway_info();
    return $m === null ? null : $m['autostart'];
}

function ld_abo_text() {
    $g = ld_mqtt_gateway_info();
    $f = ($g === null) ? 0 : (int) $g['fassung'];
    if ($f <= 0) { return ld_t('TEXT.ABO_UNBEKANNT'); }
    return ld_t($f >= 2 ? 'TEXT.ABO_V2' : 'TEXT.ABO_PFLICHT')
         . ' <span class="sm-mono">'
         . sprintf(ld_t('TEXT.ABO_GEMESSEN'), $f) . '</span>';
}

function ld_polling() { return 60; }

function ld_vi_titel($feld, $dev = 1) {
    return 'LANDROID_' . $feld . ((int) $dev > 1 ? '_' . (int) $dev : '');
}

function ld_vorlage($dev = 1) {
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
    $ordner = ld_paths()['plugin'];
    $dev = max(1, min(ld_max_maeher(), (int) $dev));
    $cmds = array();
    foreach (ld_felder() as $name => $f) {
        list($analog, $min, $max, $einheit) = $f;
        $cmds[] = array(
            'title' => ld_vi_titel($name, $dev),
            'comment' => ld_feld_text($name) . ($einheit !== '' ? ' [' . $einheit . ']' : ''),
            'check' => ld_check($name),
            'unit' => ($einheit !== '' ? '<v.1> ' . $einheit : '<v.1>'),
            'analog' => $analog, 'min' => $min, 'max' => $max,
        );
    }
    return array('VI_landroid' . ($dev > 1 ? '_' . $dev : '') . '.xml', ld_xml_virtual_in_http(array(

        'title' => 'Landroid' . ($dev > 1 ? ' ' . $dev : ''),
        'address' => 'http://' . $host . '/plugins/' . $ordner . '/mower.php' . ($dev > 1 ? '?dev=' . $dev : ''),
        'polling' => (string) ld_polling(),
        'comment' => 'Erzeugt vom LoxBerry-Plugin Landroid (' . date('d.m.Y') . '). '
                   . 'Loxone Config legt beim Import neu an und überschreibt nichts - '
                   . 'zweimal eingelesen ergibt doppelte Bausteine.',
    ), $cmds));
}

function ld_vo_vorlage($dev = 1) {
    $dev = max(1, min(ld_max_maeher(), (int) $dev));
    $ld_nr = ($dev > 1) ? ' ' . $dev : '';
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
    $ordner = ld_paths()['plugin'];
    $cfg = ld_config();
    $tok = isset($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut HintText="" Title="Landroid' . $ld_nr . ' steuern (LoxBerry-Plugin)" Comment="Steuerbefehle über das Plugin ' . ld_x($ordner) . ' - enthält das Aktionstoken. Loxone Config legt beim Import neu an und überschreibt nichts." Address="http://' . ld_x($host) . '" CmdInit="" CloseAfterSend="true" CmdSep="">' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;

    foreach (array(
        array('Maeher starten', '/mower.php?cmd=start', false, 'Mäher: starten'),
        array('Maeher stoppen', '/mower.php?cmd=stop', false, 'Mäher: stoppen'),
        array('Automatik', '/mower.php?cmd=auto', false, 'Mäher: Automatik'),
        array('Zur Ladestation', '/mower.php?cmd=home', false, 'Mäher: zur Ladestation'),
        array('Ende des Tages', '/mower.php?cmd=eod', false, 'Mäher: Ende des Tages'),
        array('Messerwechsel quittieren', '/mower.php?cmd=blade_reset', false, 'Mäher: Messerwechsel quittieren'),

        array('Handbetrieb', '/mower.php?cmd=man', false, 'Mäher: Handbetrieb (Zeitplan aus)'),
        array('Maehauftrag Minuten', '/mower.php?cmd=job&p=<v>', true, 'Mäher: Mähauftrag, 30 bis 480 min in Schritten von 30'),
        array('Kante schneiden', '/mower.php?cmd=kante', false, 'Mäher: Kante schneiden'),
        array('Partymodus', '/mower.php?cmd=party&p=1', false, 'Mäher: Partymodus ein und aus', '/mower.php?cmd=party&p=0'),
        array('Pause Minuten', '/mower.php?cmd=pause&p=<v>', true, 'Mäher: Zeitplan aussetzen, 1 bis 1440 min'),
        array('Regenverzoegerung Minuten', '/mower.php?cmd=regenverz&p=<v>', true, 'Mäher: Regenverzögerung, 0 bis 720 min in Schritten von 30'),
        array('Tastensperre', '/mower.php?cmd=sperre&p=1', false, 'Mäher: Bedienfeld sperren und freigeben', '/mower.php?cmd=sperre&p=0'),
        array('Zone', '/mower.php?cmd=zone&p=<v>', true, 'Mäher: Startzone 1 bis 4 (nur mit Begrenzungsdraht)'),
        array('Mehrzeit Prozent', '/mower.php?cmd=mehrzeit&p=<v>', true, 'Mäher: Zeitplan strecken, -100 bis 100 % (nur mit Begrenzungsdraht)'),
    ) as $c) {
        $ld_kommentar = ($dev > 1) ? str_replace('Mäher:', 'Mäher' . $ld_nr . ':', $c[3]) : $c[3];
        $o .= "\t" . '<VirtualOutCmd Title="' . ld_x($c[0]) . '" Comment="' . ld_x($ld_kommentar) . '" CmdOnMethod="GET" CmdOffMethod="GET" ';
        $o .= 'CmdOn="' . ld_x('/plugins/' . $ordner . $c[1] . ($dev > 1 ? '&dev=' . $dev : '') . '&token=' . $tok) . '" ';
        $ld_aus = isset($c[4]) ? '/plugins/' . $ordner . $c[4] . ($dev > 1 ? '&dev=' . $dev : '') . '&token=' . $tok : '';
        $o .= 'CmdOnHTTP="" CmdOnPost="" CmdOff="' . ld_x($ld_aus) . '" CmdOffHTTP="" CmdOffPost="" CmdAnswer="" ';
        $o .= 'Analog="' . (!empty($c[2]) ? 'true' : 'false') . '" Repeat="0" RepeatRate="0" HintText=""/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return array('VQ_landroid_steuern' . ($dev > 1 ? '_' . $dev : '') . '.xml', $o);
}

function ld_flash_schreiben(array $d)
{
    $f = ld_paths()['flash'];
    $d['zeit'] = time();
    $js = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($js === false) { return false; }
    return ld_write_atomic($f, $js, 0600);
}

function ld_flash_lesen()
{
    $f = ld_paths()['flash'];
    if (!is_file($f)) { return null; }
    $roh = (string) @file_get_contents($f);
    @unlink($f);
    $d = json_decode($roh, true);
    if (!is_array($d) || !isset($d['zeit']) || !is_numeric($d['zeit'])
        || abs(time() - (int) $d['zeit']) > 120) {
        return null;
    }
    return $d;
}

function ld_config_speichern($cfg, $lade_behalten = true)
{
    $p = ld_paths();
    if ($lade_behalten && is_array($cfg)) { $cfg = ld_lade_behalten($cfg); }
    $js = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                            | JSON_UNESCAPED_SLASHES);
    if ($js === false) {
        return false;
    }

    if (!is_dir(dirname($p['config']))) { @mkdir(dirname($p['config']), 0775, true); }
    $vorher = ld_mowers();
    if (!ld_write_atomic($p['config'], $js, 0600)) { return false; }
    $nachher = ld_mowers();
    $stand = array();
    $lauf = array();
    foreach ($vorher as $n => $m) {
        $stand[$m['kennung']] = json_encode(ld_gemeldet_lesen($n));
        $lauf[$m['kennung']] = ld_json_lesen(ld_tmpdir() . '/ev_' . $n . '.json');
    }
    foreach ($vorher + $nachher as $n => $m) {
        if (isset($vorher[$n], $nachher[$n]) && $nachher[$n]['kennung'] === $vorher[$n]['kennung']) { continue; }
        meld_merker_schreiben(ld_gemeldet_datei($n), isset($nachher[$n], $stand[$nachher[$n]['kennung']]) ? $stand[$nachher[$n]['kennung']] : '');
        foreach (array('ev_' . $n . '.json', 'gleichwert_' . $n . '.json', 'ann_' . $n, 'anntext_' . $n) as $f) {
            if (is_file(ld_tmpdir() . '/' . $f)) { @unlink(ld_tmpdir() . '/' . $f); }
        }
        if (isset($nachher[$n]) && !empty($lauf[$nachher[$n]['kennung']])) { ld_write_json(ld_tmpdir() . '/ev_' . $n . '.json', $lauf[$nachher[$n]['kennung']]); }
    }
    $adr = function ($m) { return $m['kennung']; };
    $von = array_map($adr, $vorher);
    $nach = array_map($adr, $nachher);
    meld_umziehen($von, $nach, ld_ansage_k());
    if ($von !== $nach) {
        $lauf = ld_lauf_lesen();
        $gut = array();
        foreach ($nach as $n => $ip) {
            $a = array_search($ip, $von, true);
            if ($a !== false && isset($lauf['gut'][$a])) { $gut[$n] = $lauf['gut'][$a]; }
        }
        meld_merker_schreiben(ld_lauf_datei(), (string) json_encode(array('gut' => $gut) + $lauf));
    }

    ld_zweitschrift_schreiben($cfg);
    return true;
}

function ld_lade_roh()
{
    $f = ld_paths()['config'];
    clearstatcache(true, $f);
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}

function ld_lade_b($maskiert = true)
{
    $b = ld_sicherung_beschreibung();
    $b['geheim'] = array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim());
    $b['e'] = $maskiert ? 'ld_e' : function ($s) { return (string) $s; };
    $b['pruefen'] = function ($k, $w) { return ld_sicherung_wert($k, $w, false)[1]; };
    $d = ld_lade_roh();
    if (isset($d['tts']) && !is_array($d['tts'])) { $b['geheim'][] = 'tts'; }
    foreach (isset($d['mowers']) ? (array) $d['mowers'] : array() as $i => $m) {
        if (!is_int($i) || !is_array($m) || array_filter($m, 'is_array') || array_diff_key($m, array_flip(array('name', 'kennung', 'blade_hours', 'blade_base')))) { $b['geheim'][] = 'mowers'; break; }
    }
    return $b;
}

function ld_lade_verwendet($cfg = null)
{
    $z = null;
    if (!is_array($cfg)) { $cfg = ld_config($z, false); }
    $cfg['tts'] = ld_tts($cfg);
    $cfg['meldung'] = ld_meld_block($cfg);
    $cfg['ansage_regeln'] = ld_ansage_regeln($cfg);
    list($cfg['schaubild']) = schaubild_block($cfg['schaubild']);
    $gr = ld_grenzen();
    foreach ($cfg['mowers'] as $i => $m) {
        foreach (array('blade_hours', 'blade_base') as $k) {
            if (is_array($m) && isset($m[$k]) && $m[$k] !== '') { $cfg['mowers'][$i][$k] = ld_zahl_sicher($m[$k], $gr[$k], $cfg[$k]); }
        }
    }
    return $cfg;
}

function ld_lade_beanstandungen($cfg = null, $maskiert = true)
{
    $d = ld_lade_roh();
    return $d === null ? array() : sicherung_lade_beanstandungen(ld_lade_b($maskiert), $d, ld_lade_verwendet($cfg));
}

function ld_lade_behalten(array $cfg)
{
    $d = ld_lade_roh();
    if ($d === null) { return $cfg; }
    $v = ld_lade_verwendet();
    $tts = isset($cfg['tts']) ? $cfg['tts'] : null;
    list($cfg, ) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(ld_lade_b(false), $d, $v));
    if (empty($d['tts'])) { $cfg['tts'] = $tts; }
    elseif (isset($cfg['tts']) && is_array($cfg['tts'])) { list($cfg['tts']) = ansage_vervollstaendigen($cfg['tts'], 'aus'); }
    return $cfg;
}

function ld_lade_uebernehmen(array $d)
{
    $v = ld_lade_verwendet();
    $l = sicherung_lade_beanstandungen(ld_lade_b(false), $d, $v);
    $gleich = array_filter($l, function ($x) use ($d, $v) {
        return is_array($x['pfad']) && sicherung_lade_gleich_tief(sicherung_pfad_holen($d, $x['pfad'])[1], sicherung_pfad_holen($v, $x['pfad'])[1]);
    });
    list($neu, $namen) = sicherung_lade_uebernehmen_stand($d, $v, array_diff_key($l, $gleich));
    return array($neu, $namen, array_values(array_column($gleich, 'feld')));
}

function ld_lade_melden(array $beanst)
{
    $d = ld_paths()['datadir'];
    if (!is_dir($d)) { return; }
    if (sicherung_lade_melden_faellig($beanst, $d . '/lade_beanstandungen.merk')) { ld_log(sicherung_lade_protokollzeile($beanst)); }
}

function ld_dienst_pflege()
{
    $cfg = ld_config();
    $fehlten = ld_cfg_vervollstaendigen($cfg);
    if ($fehlten && ld_config_speichern($cfg)) { ld_log('Konfiguration ergaenzt (Cron): ' . implode(', ', $fehlten)); }
    ld_lade_melden(ld_lade_beanstandungen());
    return $cfg;
}

function ld_sicherung_erzeugen()
{
    $js = sicherung_json(ld_sicherung_daten());
    return $js !== '' ? $js : false;
}

function ld_sicherung_daten($cfg = null)
{
    if (!is_array($cfg)) { $cfg = ld_config(); }
    $z = ld_zugang_lesen();
    return sicherung_bauen(ld_sicherung_beschreibung(), $cfg, $z['email'] !== '' ? array('zugang' => $z) : array());
}

function ld_sicherung_name()
{
    return 'landroid_einstellungen_' . date('Ymd_His') . '.json';
}

function ld_nennform($setzen = null)
{
    static $form = 'datei';
    if ($setzen !== null) { $form = ($setzen === 'formular') ? 'formular' : 'datei'; }
    return $form;
}

function ld_nennen($k)
{
    $karte = array(
        'abruf_min' => 'ZUGANG.ABRUF_MIN', 'abfrage_min' => 'ZUGANG.ABFRAGE_MIN', 'grenze_abrufe' => 'ZUGANG.GRENZE_ABRUFE', 'grenze_befehle' => 'ZUGANG.GRENZE_BEFEHLE',
        'messer_cloud' => 'TEXT.MESSER_CLOUD', 'steuern_ein' => 'TEXT.STEUERN_EIN', 'zugang' => 'ZUGANG.TITEL', 'blade_hours' => 'TEXT.MESSERWECHSEL_INTERVALL_BETRIEBSST',
        'blade_base' => 'TEXT.NULLPUNKT_STUNDEN_BEIM_LETZTEN_WEC', 'mqtt_topic' => 'TEXT.TOPIC_PRFIX',
        'mqtt_enabled' => 'TEXT.ZUSTAND_PER_MQTT_VERFFENTLICHEN', 'stat_ein' => 'TEXT.STAT_EIN',
        'befehle_mqtt_ein' => 'BEFEHL.HAKEN_EIN',
        'aktionstoken' => 'TEXT.H_TOKEN', 'schaubild' => 'SCHAUBILD.REITER', 'mowers' => 'TEXT.NENN_MAEHER', 'notify' => 'TEXT.MELDUNGEN',
        'tts' => 'TEXT.SPRACHAUSGABE', 'tts.mode' => 'TEXT.AUDIO_AUSGABE', 'tts.ip' => 'TEXT.IP_DES_AUDIO_SERVERS',
        'tts.port' => 'TEXT.PORT', 'tts.zones' => 'TEXT.ZONEN', 'tts.volume' => 'TEXT.LAUTSTRKE',
        'tts.lang' => 'TEXT.SPRACHE', 'tts.template' => 'TEXT.URL_VORLAGE_FR_AUDIOSERVER4HOME_MS',
        'tts.alexa_geraet' => 'TEXT.ALEXA_GERAET', 'tts.alexa_laut' => 'TEXT.ALEXA_LAUT',
        'tts.alexa_token' => 'TEXT.ALEXA_TOKEN',
        'tts.google_geraet' => 'TEXT.GOOGLE_GERAET', 'tts.google_laut' => 'TEXT.GOOGLE_LAUT',
        'tts.google_token' => 'TEXT.GOOGLE_TOKEN',
        'm.name' => 'TEXT.NAME_FREI', 'm.kennung' => 'TEXT.KENNUNG', 'm.blade_hours' => 'TEXT.MESSER_IV_KURZ', 'm.blade_base' => 'TEXT.MESSER_NP_KURZ',
    );
    $t = isset($karte[$k]) ? ld_t($karte[$k]) : (string) $k;
    if (strpos($k, 'tts.') === 0) { $t = ld_t('TEXT.SPRACHAUSGABE') . ': ' . $t; }
    if (ld_nennform() === 'datei' && isset($karte[$k])) {
        $t .= ' (' . (strpos($k, 'm.') === 0 ? substr($k, 2) : $k) . ')';
    }
    return $t;
}

function ld_nennen_e($k)
{
    return htmlspecialchars(ld_nennen($k), ENT_QUOTES, 'UTF-8');
}

function ld_mangel($feld, $name, $text)
{
    return array('feld' => (string) $feld, 'name' => (string) $name, 'text' => (string) $text);
}

function ld_wert_taugt($v)
{
    if (is_array($v) || is_object($v) || is_bool($v) || is_null($v)) { return false; }
    $s = (string) $v;
    if (strlen($s) > 4096) { return false; }

    return preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $s) !== 1;
}

function ld_maeher_pruefen($m, $nr)
{
    $i = (is_array($m) && isset($m['_zeile']) && is_int($m['_zeile'])) ? $m['_zeile'] : $nr - 1;
    $zn = $i + 1;
    $liste = array();
    $fehler = function ($feld, $name, $text) use (&$liste, $i, $nr) {
        $liste[] = ld_mangel($feld !== '' ? $feld . '[' . $i . ']' : '',
                             'mowers.' . $nr . ($name !== '' ? '.' . $name : ''), $text);
    };
    if (!is_array($m)) {
        $fehler('', '', sprintf(ld_t('TEXT.SICH_MAEHER_FORM'), $zn));
        return array(null, $liste);
    }
    unset($m['_zeile']);
    $m += array('name' => '', 'kennung' => '');
    foreach (array('name' => 'm_name', 'kennung' => 'm_kennung') as $k => $f) {
        if (!ld_wert_taugt($m[$k])) {
            $fehler($f, $k, sprintf(ld_t('TEXT.SICH_MAEHER_FELD'), $zn, ld_nennen_e('m.' . $k)));
        }
    }
    if ($liste) { return array(null, $liste); }

    $blade = array();
    foreach (array('blade_hours' => array(1, 2000, 'm_bhours'), 'blade_base' => array(0, 100000, 'm_bbase')) as $bk => $gr) {
        if (!array_key_exists($bk, $m)) { continue; }
        if (!ld_wert_taugt($m[$bk])) {
            $fehler($gr[2], $bk, sprintf(ld_t('TEXT.SICH_MAEHER_FELD'), $zn, ld_nennen_e('m.' . $bk)));
            continue;
        }
        $bv = trim((string) $m[$bk]);
        if ($bv === '') { continue; }
        if (preg_match('/^[0-9]{1,7}\z/', $bv) !== 1
            || (int) $bv < $gr[0] || (int) $bv > $gr[1]) {
            $fehler($gr[2], $bk, sprintf(ld_t('TEXT.SICH_MAEHER_BLADE'), $zn, ld_nennen_e('m.' . $bk), $gr[0], $gr[1],
                htmlspecialchars(ld_kuerzen($bv, 20), ENT_QUOTES, 'UTF-8')));
            continue;
        }
        $blade[$bk] = (int) $bv;
    }
    $kennung = trim((string) $m['kennung']);
    if ($kennung === '' && !$liste) { return array(null, array()); }
    if ($kennung !== '' && preg_match('/^[A-Za-z0-9\-]{4,60}\z/', $kennung) !== 1) {
        $fehler('m_kennung', 'kennung', sprintf(ld_t('TEXT.SICH_MAEHER_KENNUNG'), $zn, htmlspecialchars(ld_kuerzen($kennung, 60), ENT_QUOTES, 'UTF-8')));
    }
    if ($liste) { return array(null, $liste); }
    return array(array('name' => trim((string) $m['name']), 'kennung' => $kennung) + $blade, array());
}

function ld_wert_pruefen($k, $v)
{
    if ($k === 'meldung') {
        $f = meld_block_pruefen($v, ld_meld_anlaesse());
        if (!$f) { return array($v, array()); }
        $m = array();
        foreach ($f as $x) { $m[] = ld_mangel('', $k, htmlspecialchars(meld_beanstandung_text($x, ld_meld_k()), ENT_QUOTES, 'UTF-8')); }
        return array(null, $m);
    }
    if ($k === 'schaubild') { return schaubild_block_ok($v) ? array($v, array()) : array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k))))); }
    switch ($k) {
        case 'mowers':
            if (!is_array($v)) { return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k))))); }
            $out = array(); $liste = array(); $nr = 0;
            foreach ($v as $m) {
                $nr++;
                if ($nr > ld_max_maeher()) {
                    $liste[] = ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_ZU_VIELE'), ld_max_maeher()));
                    break;
                }
                list($z, $l) = ld_maeher_pruefen($m, $nr);
                if ($l) { $liste = array_merge($liste, $l); continue; }
                if ($z !== null) { $out[] = $z; }
            }
            $doppelt = array_diff_assoc(array_column($out, 'kennung'), array_unique(array_column($out, 'kennung')));
            foreach ($doppelt as $d) { $liste[] = ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_DOPPELT'), ld_e(ld_kennung_kurz($d)))); }
            return array($liste ? null : $out, $liste);

        case 'notify':
            if (!is_array($v)) { return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k))))); }
            $out = array();
            foreach (array_merge(array('audio', 'push'), ld_anlass_namen()) as $n) {
                $out[$n] = (isset($v[$n]) && !empty($v[$n])) ? 1 : 0;
            }
            $fremd = array_diff(array_keys($v), array_keys($out));

            if ($fremd) {
                return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_FREMD'),
                    htmlspecialchars($k . '.' . implode(', ' . $k . '.', $fremd), ENT_QUOTES, 'UTF-8')))));
            }
            return array($out, array());

        case 'tts':

            if (!is_array($v)) { return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k))))); }
            $liste = array();
            foreach (ansage_sicherung_mangel($v) as $n) {
                $liste[] = ld_mangel('', $n, ld_t($n === 'tts.google_token' ? 'TEXT.SICH_GOOGLE_TOKEN_DATEI' : 'TEXT.SICH_ALEXA_TOKEN_DATEI'));
            }
            if ($liste) { return array(null, $liste); }
            $g = '';
            $p = ansage_wert_pruefen($v, $g, ld_ansage_modi());
            if ($p === null) {
                $namen = ansage_sicherung_x3($v, ld_ansage_modi());
                return array(null, array(ld_mangel('', $namen ? implode(', ', $namen) : $k,
                    sprintf(ld_t('TEXT.SICH_TTS'), htmlspecialchars(ansage_kennung_text($g, ld_ansage_k()), ENT_QUOTES, 'UTF-8')))));
            }

            if (array_key_exists('zones', $p) && trim((string) $p['zones']) === '') {
                return array(null, array(ld_mangel('', 'tts.zones', sprintf(ld_t('TEXT.SICH_LEER_FELD'), ld_nennen_e('tts.zones')))));
            }
            list($p) = ansage_vervollstaendigen($p, 'aus');
            return array($p, array());

        case 'mqtt_topic':
            if (!ld_wert_taugt($v)) {
                return array(null, array(ld_mangel('mqtt_topic', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k)))));
            }

            $s = trim((string) $v);
            if ($s === '') {
                return array(null, array(ld_mangel('mqtt_topic', $k, sprintf(ld_t('TEXT.SICH_LEER_FELD'), ld_nennen_e($k)))));
            }
            if ($s[0] === '/' || substr($s, -1) === '/') {
                return array(null, array(ld_mangel('mqtt_topic', $k, sprintf(ld_t('TEXT.SICH_THEMA_RAND'), ld_nennen_e($k)))));
            }
            if (!preg_match('#^[\w/\-]+\z#', $s)) {
                return array(null, array(ld_mangel('mqtt_topic', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k)))));
            }
            return array($s, array());

        case 'aktionstoken':
            if (!ld_wert_taugt($v)) { return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k))))); }
            $s = trim((string) $v);

            if ($s !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,128}\z/', $s)) {
                return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k)))));
            }
            return array($s, array());

        case 'abruf_min':
        case 'abfrage_min':
        case 'grenze_abrufe':
        case 'grenze_befehle':
        case 'messer_cloud':
        case 'blade_hours':
        case 'blade_base':
        case 'mqtt_enabled':
        case 'befehle_mqtt_ein':
        case 'steuern_ein':
        case 'stat_ein':
            $gr = ld_grenzen();
            return ld_zahl_pruefen($k, $v, $gr[$k][0], $gr[$k][1]);
        case 'ansage_regeln':
            $g = '';
            $r = ansage_regeln_wert($v, $g);
            return $r !== null ? array($r, array())
                : array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k)))));
        case 'ansage_token_herkunft':
            if (!is_array($v)) { return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k))))); }
            foreach ($v as $hk => $hv) {
                if (!in_array((string) $hk, array_values(ansage_token_felder()), true) || $hv !== 'nachbar') {
                    return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k)))));
                }
            }
            return array($v, array());
    }
    return array(null, array(ld_mangel('', $k, sprintf(ld_t('TEXT.SICH_FREMD'),
        htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8')))));
}

function ld_zahl_pruefen($k, $v, $min, $max)
{
    if (!ld_wert_taugt($v)) { return array(null, array(ld_mangel($k, $k, sprintf(ld_t('TEXT.SICH_WERT'), ld_nennen_e($k))))); }
    $s = trim((string) $v);
    if ($s === '' || !preg_match('/^-?[0-9]+\z/', $s)) {
        return array(null, array(ld_mangel($k, $k, sprintf(ld_t('TEXT.SICH_GANZZAHL'), ld_nennen_e($k), $min, $max))));
    }
    $n = (int) $s;
    if ($n < $min || $n > $max) {
        return array(null, array(ld_mangel($k, $k, sprintf(ld_t('TEXT.SICH_BEREICH'), ld_nennen_e($k), $min, $max))));
    }
    return array($n, array());
}

function ld_formtoken()
{
    $cfg = ld_config();
    $t = trim((string) (isset($cfg['aktionstoken']) ? $cfg['aktionstoken'] : ''));
    if ($t === '') { return ''; }
    return hash_hmac('sha256', 'formular-v1', $t);
}

function ld_fmt_feld()
{
    return '<input data-role="none" type="hidden" name="fmt" value="'
         . htmlspecialchars(ld_formtoken(), ENT_QUOTES, 'UTF-8') . '">';
}

function ld_sicherung_beschreibung()
{
    $p = ld_paths();
    $tts_s = array_merge(array_keys(ansage_vorgaben()), ansage_geheim());
    $tts_knoten = array();
    if (ld_mit_zielen()) {
        $tts_s[] = 'ziele';
        $tts_knoten['ziele'] = sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein')) + array('fehlt' => 'behalten');
    }
    $schluessel = array(
        'mowers' => sicherung_liste(array('name', 'kennung', 'blade_hours', 'blade_base')),
        'notify' => sicherung_block(array_merge(array('audio', 'push'), ld_anlass_namen())),
        'meldung' => meld_sicherung_knoten(ld_meld_anlaesse(), ld_meld_k()),
        'schaubild' => schaubild_sicherung_knoten(array('t' => 'ld_t')),
        'tts' => sicherung_block($tts_s, $tts_knoten) + array(
            'sichern' => 'ansage_sicherung_bereinigen',
            'pruefen' => function ($w, $k = '', $neu = null, $roh = null) {

                $aus = array();
                foreach (ansage_sicherung_mangel($roh) as $n) {
                    $aus[] = ld_t($n === 'tts.google_token' ? 'TEXT.SICH_GOOGLE_TOKEN_DATEI' : 'TEXT.SICH_ALEXA_TOKEN_DATEI');
                }
                if ($aus) { return $aus; }
                list(, $l) = ld_sicherung_wert('tts', is_array($w) ? ansage_sicherung_bereinigen($w) : $w);
                return $l;
            },
            'wandeln' => function ($w) {
                list($v) = ld_sicherung_wert('tts', ansage_sicherung_bereinigen($w));
                return $v;
            }),
        'ansage_regeln' => sicherung_block(array_keys(ansage_regeln_vorgaben())),
        'zugang' => sicherung_block(array('cloud', 'email', 'passwort')),
    );

    foreach (array_keys(ld_vorgaben()) as $k) {
        if ($k === 'ansage_token_herkunft') { continue; }
        if (!isset($schluessel[$k])) { $schluessel[$k] = array(); }
        if (!isset($schluessel[$k]['wandeln'])) {
            $schluessel[$k]['wandeln'] = function ($w) use ($k) {
                list($v) = ld_sicherung_wert($k, $w);
                return $v;
            };
        }
    }
    foreach (ld_spaet_schluessel() as $s) { $schluessel[$s]['fehlt'] = 'behalten'; }
    return array(
        'kennzeichen' => 'LoxBerry-Plugin-Landroid',
        'hinweis' => 'Einstellungen des LoxBerry-Plugins Landroid. Enthaelt die Zugangsdaten der Hersteller-Cloud und das '
                   . 'Aktionstoken - wie ein Passwort behandeln. Die Sprechtoken fuer Alexa-NG und fuer Chromecast 4 Lox NG '
                   . '(Google-Lautsprecher) sind nicht enthalten.',
        'home' => (string) $p['lbhome'], 'ordner' => (string) $p['plugin'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => ld_vorgaben(),
        'schluessel' => $schluessel,
        'nie_aus_datei' => array('ansage_token_herkunft'),
        'teile' => array('zugang' => 'ld_sicherung_zugang'),
        'teile_jetzt' => array('zugang' => 'ld_zugang_lesen'),
        'pruefen' => function ($k, $w) {
            list(, $l) = ld_sicherung_wert($k, $w);
            return $l;
        },
        'warnung' => function ($cfg) {
            $n = array();
            $d = ld_lade_roh();
            foreach (ld_lade_beanstandungen() as $x) {
                if (!is_array($x['pfad'])) { continue; }
                $s = sicherung_pfad_holen($cfg, $x['pfad']);
                if ($s[0] && !sicherung_lade_gleich_tief(sicherung_pfad_holen($d, $x['pfad'])[1], $s[1])) { $n[] = $x['feld']; }
            }
            return $n ? array(sprintf(ld_t('TEXT.SICH_ERSETZT'), implode(', ', $n))) : array();
        },
        'vorbereiten' => 'ld_sicherung_vorbereiten',
        'jetzt' => function () { return ld_config(); },
        't' => 'ld_t',
        'e' => 'ld_e',
    );
}

function ld_sicherung_wert($k, $w, $neu = true)
{
    $vorher = ld_nennform();
    ld_nennform('datei');
    list($v, $l) = ld_wert_pruefen($k, $w);

    if ($neu && !$l && $k === 'mqtt_topic' && is_string($v) && hb_bereich($v) !== '') {
        $l = array(ld_mangel('mqtt_topic', $k, ld_e(sprintf(ld_t('HAUSBEREICH.SICH_W'), hb_bereich($v)))));
    }
    ld_nennform($vorher);
    $texte = array();
    foreach ($l as $e) { $texte[] = $e['text']; }
    return array($v, $texte);
}

function ld_sicherung_vorbereiten($neu, $jetzt, $r)
{
    if (isset($neu['tts']) && is_array($neu['tts'])) {
        $neu['tts'] = ansage_sicherung_tokens_behalten($neu['tts'],
            (is_array($jetzt) && isset($jetzt['tts'])) ? $jetzt['tts'] : null);
    }
    return $neu;
}

function ld_sicherung_nachziehen($jetzt, $neu_cfg, $r)
{
    $aus = array('ok' => array(), 'warn' => array(), 'fehler' => array());
    if (in_array('aktionstoken', $r['leer_behalten'], true)) { $aus['ok'][] = ld_t('TEXT.SICH_TOKEN_BLIEB'); }
    $m = ld_mqtt_nach_aenderung(is_array($jetzt) ? $jetzt : array(), is_array($neu_cfg) ? $neu_cfg : array());
    foreach ($m['ok'] as $x) { $aus['ok'][] = $x; }
    foreach ($m['fehler'] as $x) { $aus['fehler'][] = $x; }
    list($bs, $bt) = ld_bruecke_schalten();
    if ($bs === 'ein') { $aus['ok'][] = ld_t('BEFEHL.M_EIN'); }
    elseif ($bs === 'aus') { $aus['ok'][] = ld_t('BEFEHL.M_AUS'); }
    elseif ($bs === 'start_fehl') { $aus['warn'][] = sprintf(ld_t('BEFEHL.M_START_FEHL'), ld_e(ld_kuerzen($bt, 200))); }
    elseif ($bs === 'stop_fehl') { $aus['fehler'][] = sprintf(ld_t('BEFEHL.M_STOP_FEHL'), ld_e(ld_kuerzen($bt, 200))); }
    if (!empty($r['teile']['zugang']) && is_array($r['teile']['zugang'])) {
        if (ld_zugang_speichern($r['teile']['zugang'])) { $aus['ok'][] = ld_t('ZUGANG.M_ZURUECK'); }
        else { $aus['fehler'][] = ld_t('ZUGANG.M_FEHL'); }
    }
    $aus['ok'][] = ld_t(ld_dienst_soll() ? 'TEXT.SICH_DIENST_LAEUFT' : 'TEXT.SICH_DIENST_AUS');
    return $aus;
}

function ld_sicherung_mangel()
{
    $cfg = ld_config();
    $daten = ld_sicherung_daten($cfg);
    unset($daten['_warnung']);
    return sicherung_selbstpruefung(ld_sicherung_beschreibung(), $daten, $cfg);
}

function ld_endpunkt_probe($frisch = false)
{
    $cache = ld_paths()['datadir'] . '/endpunkt.json';
    if (!$frisch && is_file($cache) && time() - filemtime($cache) < 300) {
        $c = ld_json_lesen($cache);
        if (isset($c['ok'])) { return $c; }
    }
    $cfg = ld_config();
    $tok = (string) $cfg['aktionstoken'];
    $ordner = ld_paths()['plugin'];
    if ($tok === '') {
        $r = array('ok' => 0, 'text' => ld_t('TEXT.PRUEF_EP_KEIN_TOKEN'));
        ld_write_json($cache, $r);
        return $r;
    }
    $port = (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] > 0)
        ? (int) $_SERVER['SERVER_PORT'] : 80;
    $url = 'http://127.0.0.1:' . $port . '/plugins/' . rawurlencode($ordner)
         . '/mower.php?selftest=1&token=' . rawurlencode($tok);
    $antwort = false; $code = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        $antwort = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    } else {

        $alt = ini_get('default_socket_timeout');
        @ini_set('default_socket_timeout', '2');

        list($antwort, $code) = ld_http_abruf($url, stream_context_create(
            array('http' => array('timeout' => 5, 'ignore_errors' => true))));
        @ini_set('default_socket_timeout', (string) $alt);
    }
    if ($antwort === false) {
        $r = array('ok' => 2, 'text' => ld_t('TEXT.PRUEF_EP_UNKLAR'));
    } elseif (strpos((string) $antwort, 'SELFTEST;OK=1') !== false) {
        $r = array('ok' => 1, 'text' => sprintf(ld_t('TEXT.PRUEF_EP_JA'), $code));
    } else {

        $r = array('ok' => 0, 'text' => sprintf(ld_t('TEXT.PRUEF_EP_NEIN'), $code,
            htmlspecialchars(ld_kuerzen(trim((string) $antwort), 80), ENT_QUOTES, 'UTF-8')));
    }
    ld_write_json($cache, $r);
    return $r;
}

function ld_werte($dev = 1, $st = null)
{
    if ($st === null) { $st = ld_state($dev); }
    $aus = array();
    $alle = $st + ld_meldeflags($dev) + ld_zusatzwerte($dev);
    $alle['ts'] = ld_zusatzwerte($dev)['ts'];
    $karte = array_flip(array_filter(ld_thema_feld()));
    foreach (array_keys(ld_felder()) as $k) {
        $q = isset($karte[$k]) ? $karte[$k] : strtolower($k);
        $w = isset($alle[$q]) ? $alle[$q] : -1;
        $aus[$k] = in_array($k, array('TEMP', 'FEUCHTE'), true) ? number_format((float) $w, 1, '.', '') : (is_float($w) ? rtrim(rtrim(number_format($w, 2, '.', ''), '0'), '.') : (string) (int) $w);
    }
    return $aus;
}

function ld_zeile($dev = 1, $st = null)
{
    $teile = array('MOWER');
    foreach (ld_werte($dev, $st) as $k => $v) { $teile[] = $k . '=' . $v; }
    return implode(';', $teile);
}

function ld_kuerzen($s, $n)
{
    $s = (string) $s;
    if ($s === '') { return '-'; }
    if (strlen($s) <= $n) { return $s; }
    $teil = substr($s, 0, $n);

    $ohne = preg_replace('/(?:[\xC0-\xFF][\x80-\xBF]*)$/', '', $teil);
    if (is_string($ohne)) { $teil = $ohne; }
    return $teil . '...';
}

function ld_reiterprobe(array $reiter, $datei)
{
    $s = (string) @file_get_contents($datei);
    if ($s === '') {
        return array(2, sprintf(ld_t('TEXT.PRUEF_DATEI_LEER'), basename($datei)));
    }
    $soll = array_keys($reiter);

    $leiste = array();
    if (preg_match_all('/data-ziel="(tab-[a-z0-9]+)"/', $s, $y)) { $leiste = $y[1]; }
    $bereiche = array();
    if (preg_match_all('/class="sm-seite[^"]*"[^>]*id="(tab-[a-z0-9]+)"/', $s, $y)) { $bereiche = $y[1]; }

    if (!$leiste)   { return array(0, ld_t('TEXT.PRUEF_REITER_LEER')); }
    $fehlt = array_values(array_diff($soll, $bereiche));
    $ueber = array_values(array_diff($bereiche, $soll));
    if ($fehlt) { return array(0, sprintf(ld_t('TEXT.PRUEF_REITER_FEHLT'), implode(', ', $fehlt))); }
    if ($ueber) { return array(0, sprintf(ld_t('TEXT.PRUEF_REITER_UEBER'), implode(', ', $ueber))); }
    $fehlt2 = array_values(array_diff($soll, $leiste));
    if ($fehlt2) { return array(0, sprintf(ld_t('TEXT.PRUEF_REITER_LEISTE'), implode(', ', $fehlt2))); }
    return array(1, sprintf(ld_t('TEXT.PRUEF_REITER_JA'), count($soll)));
}

function ld_formularprobe($datei)
{
    $s = (string) @file_get_contents($datei);
    if ($s === '') {
        return array(2, sprintf(ld_t('TEXT.PRUEF_DATEI_LEER'), basename($datei)));
    }
    $gesamt = 0; $ohne = 0;
    if (preg_match_all('/<form\s/', $s, $y, PREG_OFFSET_CAPTURE)) {
        foreach ($y[0] as $f) {
            $gesamt++;
            $ende = strpos($s, '</form>', $f[1]);
            $blk = substr($s, $f[1], ($ende === false ? 400 : $ende - $f[1]));
            if (strpos($blk, 'name="fmt"') === false && strpos($blk, 'ld_fmt_feld') === false) { $ohne++; }
        }
    }

    if ($gesamt === 0) { return array(0, ld_t('TEXT.PRUEF_FORM_LEER')); }
    if ($ohne > 0)     { return array(0, sprintf(ld_t('TEXT.PRUEF_FORM_NEIN'), $ohne, $gesamt)); }
    return array(1, sprintf(ld_t('TEXT.PRUEF_FORM_JA'), $gesamt));
}

function ld_downloadprobe($datei)
{
    $s = (string) @file_get_contents($datei);
    if ($s === '') {
        return array(2, sprintf(ld_t('TEXT.PRUEF_DATEI_LEER'), basename($datei)));
    }

    $dl = strpos($s, "\$_POST['ld_sichern']");
    $kopf = strpos($s, '{ LBWeb::lbheader(');
    if ($dl === false || $kopf === false) { return array(2, ld_t('TEXT.PRUEF_DL_UNKLAR')); }
    return ($dl < $kopf)
        ? array(1, ld_t('TEXT.PRUEF_DL_JA'))
        : array(0, ld_t('TEXT.PRUEF_DL_NEIN'));
}

function ld_vorlagenprobe()
{
    $n = 0;
    foreach (array(ld_vorlage(1), ld_vo_vorlage()) as $v) {
        $n++;
        $alt = libxml_use_internal_errors(true);
        $x = simplexml_load_string($v[1]);
        libxml_clear_errors();
        libxml_use_internal_errors($alt);
        if ($x === false) { return array(0, sprintf(ld_t('TEXT.PRUEF_XML_NEIN'), $v[0])); }
    }
    return array(1, sprintf(ld_t('TEXT.PRUEF_XML_JA'), $n));
}

function ld_themen()
{
    $je = array_merge(array_keys(ld_thema_feld()), ld_landroid_werte(), array_keys(ld_meldeflags(1)), array_keys(ld_zusatzwerte(1)));
    return array('maeher' => $je, 'anlage' => array('status/ts', 'status/zaehler', 'status/ok', 'status/befehle', 'status/cloud', 'status/abrufe'));
}

function ld_smactive_probe($datei)
{
    $s = (string) @file_get_contents($datei);
    if ($s === '') {
        return array(2, sprintf(ld_t('TEXT.PRUEF_DATEI_LEER'), basename($datei)));
    }
    $anzahl   = preg_match_all('/data-ziel="tab-[a-z0-9]+"/', $s);
    $leiste   = preg_match_all('/class="sm-tab<\?[^>]*sm-active/', $s);
    $bereiche = preg_match_all('/class="sm-seite<\?[^>]*sm-active/', $s);
    if ($anzahl > 0 && $leiste >= $anzahl && $bereiche >= $anzahl) {
        return array(1, sprintf(ld_t('TEXT.PRUEF_SMACTIVE_JA'), $anzahl));
    }
    return array(0, sprintf(ld_t('TEXT.PRUEF_SMACTIVE_NEIN'), $leiste, $bereiche, $anzahl));
}

function ld_retainprobe()
{
    $th = ld_themen();
    $alle = array_merge($th['maeher'], $th['anlage']);
    if (!$alle) { return array(0, ld_t('TEXT.PRUEF_RETAIN_LEER')); }
    $ohne = array();
    $ret = 0;
    foreach ($alle as $t) {
        if (!ld_mqtt_entschieden($t)) { $ohne[] = $t; continue; }
        if (ld_mqtt_retain($t)) { $ret++; }
    }
    if ($ohne) {
        return array(0, sprintf(ld_t('TEXT.PRUEF_RETAIN_NEIN'), implode(', ', $ohne)));
    }
    return array(1, sprintf(ld_t('TEXT.PRUEF_RETAIN_JA'), count($alle), $ret));
}

function ld_signaturprobe()
{
    $a = array('grund' => 'nicht_verbunden', 'text' => 'Connection timed out after 3003 milliseconds') + ld_state_leer();
    $b = array('grund' => 'nicht_verbunden', 'text' => 'Connection timed out after 3017 milliseconds') + ld_state_leer();
    $d = array('grund' => 'anmeldung', 'text' => 'HTTP 401') + ld_state_leer();
    $qa = ld_mqtt_signatur_quelle(1, $a);
    $qb = ld_mqtt_signatur_quelle(1, $b);
    if (!$qa || !$qb) { return array(2, ld_t('TEXT.PRUEF_SIGNATUR_LEER')); }
    $unterschied = array_keys(array_diff_assoc($qa, $qb));
    if ($unterschied) { return array(0, sprintf(ld_t('TEXT.PRUEF_SIGNATUR_LAUT'), implode(', ', $unterschied))); }
    if (ld_mqtt_signatur(1, $d) === ld_mqtt_signatur(1, $a)) { return array(0, ld_t('TEXT.PRUEF_SIGNATUR_STUMPF')); }
    return array(1, sprintf(ld_t('TEXT.PRUEF_SIGNATUR_JA'), count($qa)));
}

function ld_programmprobe()
{
    $f = ld_tmpdir() . '/programmprobe.json';
    if (is_file($f) && abs(time() - (int) filemtime($f)) < 3600) {
        $c = ld_json_lesen($f);
        if (isset($c['zeile'])) { return (string) $c['zeile']; }
    }
    $aus = array();
    $rc = 1;
    @exec('python3 -B ' . escapeshellarg(ld_bin() . '/landroid.py') . ' --pruefen </dev/null 2>&1', $aus, $rc);
    $z = trim((string) end($aus));
    if ($rc === 0) { ld_write_json($f, array('zeile' => $z)); }
    return $z !== '' ? $z : 'python3: ' . (int) $rc;
}

function ld_cloud_zeile(array $d)
{
    if (!ld_zugang_da()) { return array(2, ld_t('TEXT.PRUEF_CLOUD_OHNE')); }
    if (!ld_dienst_lebt($d)) { return array(2, ld_t('TEXT.PRUEF_CLOUD_STEHT')); }
    $grund = isset($d['grund']) ? (string) $d['grund'] : '';
    $satz = isset($d['grundtext']) ? (string) $d['grundtext'] : '';
    if (!empty($d['verbunden'])) {
        return array($grund === '' ? 1 : 2, sprintf(ld_t('TEXT.PRUEF_CLOUD_JA'), date('d.m.Y H:i', (int) $d['verbunden_seit'])) . ($satz !== '' ? ' ' . ld_e($satz) : ''));
    }
    return array(in_array($grund, array('anmeldung', 'gesperrt'), true) ? 0 : 2,
        sprintf(ld_t('TEXT.PRUEF_CLOUD_NEIN'), ld_e($satz !== '' ? $satz : (string) (isset($d['phase']) ? $d['phase'] : ''))));
}

function ld_dienst_zeilen(array $cfg)
{
    $z = array();
    $p = ld_paths();
    $d = ld_dienst_stand();
    $rechte = is_file($p['zugang']) ? substr(sprintf('%o', (int) fileperms($p['zugang'])), -4) : '';
    if (!ld_zugang_da()) { $z[] = array('PRUEF.ZUGANG', 0, ld_t('TEXT.PRUEF_ZUGANG_LEER')); }
    else { $z[] = array('PRUEF.ZUGANG', $rechte === '0600' ? 1 : 0, sprintf(ld_t($rechte === '0600' ? 'TEXT.PRUEF_ZUGANG_JA' : 'TEXT.PRUEF_ZUGANG_RECHTE'), ld_e($rechte))); }
    $zeile = ld_programmprobe();
    $z[] = array('PRUEF.PROGRAMM', strpos($zeile, 'PRUEFUNG;OK=1') === 0 ? 1 : 0, ld_e($zeile));
    $lebt = ld_dienst_lebt($d);
    if ($lebt) {
        $eigene = ld_fassung();
        $gleich = $eigene === '' || (string) $d['fassung'] === $eigene;
        $z[] = array('PRUEF.DIENST', $gleich ? 1 : 0, sprintf(ld_t($gleich ? 'TEXT.PRUEF_DIENST_JA' : 'TEXT.PRUEF_DIENST_FASSUNG'), ld_e((string) $d['fassung']), date('d.m.Y H:i', (int) $d['start']), max(0, time() - (int) $d['ts'])));
    } else {
        $z[] = array('PRUEF.DIENST', ld_dienst_soll() ? 0 : 2, ld_t(ld_dienst_soll() ? 'TEXT.PRUEF_DIENST_STEHT' : 'TEXT.PRUEF_DIENST_AUS'));
    }
    list($s, $x) = ld_cloud_zeile($d);
    $z[] = array('PRUEF.CLOUD', $s, $x);
    $n = ld_zaehler();
    $knapp = $n['abrufe'] >= 0.8 * $cfg['grenze_abrufe'] || $n['sperre_bis'] > time();
    $z[] = array('PRUEF.GRENZEN', $knapp ? 2 : 1, sprintf(ld_t('TEXT.PRUEF_GRENZEN'), $n['abrufe'], $cfg['grenze_abrufe'], $n['anmeldungen'], $n['befehle'], $cfg['grenze_befehle'], $n['verbindungen'])
        . ($n['sperre_bis'] > time() ? ' ' . sprintf(ld_t('TEXT.PRUEF_GESPERRT'), date('d.m.Y H:i', $n['sperre_bis'])) : ''));
    list($s, $x) = uhr_pruefzeile(array('ordner' => $p['datadir'], 'dienst' => ld_t('ZUGANG.CLOUD_KURZ'), 't' => 'ld_t'));
    $z[] = array('UHR.F_UHR', $s === 1 ? 1 : 2, ld_e($x), uhr_zeichen($s));
    return $z;
}

function ld_selbsttest($datei, array $reiter, $test_offen = false)
{
    $cfg = ld_config($zustand);
    $z = array();
    $add = function ($schluessel, $ok, $text) use (&$z) { $z[] = array($schluessel, $ok, $text); };

    $texte = array('ok' => 'PRUEF_CFG_OK', 'leer' => 'PRUEF_CFG_LEER',
                   'zweitschrift' => 'PRUEF_CFG_ZWEIT', 'kaputt' => 'PRUEF_CFG_KAPUTT',
                   'kaputt_ohne_zweitschrift' => 'PRUEF_CFG_KAPUTT_OHNE');
    $schl = isset($texte[$zustand]) ? $texte[$zustand] : 'PRUEF_CFG_LEER';
    $add('PRUEF.CFG_HEIL', ($zustand === 'ok' ? 1 : ($zustand === 'zweitschrift' ? 2 : 0)),
         ld_t('TEXT.' . $schl));

    $lage = ld_cfg_lage();
    if ($lage['fehlend']) {
        $add('PRUEF.CFG_VOLL', 0, sprintf(ld_t('TEXT.PRUEF_CFG_FEHLT'),
            count($lage['fehlend']), $lage['anzahl'], implode(', ', $lage['fehlend'])));
    } elseif ($lage['fremd']) {

        $add('PRUEF.CFG_VOLL', 0, sprintf(ld_t('TEXT.PRUEF_CFG_FREMD'), ld_e(implode(', ', $lage['fremd']))));
    } else {
        $add('PRUEF.CFG_VOLL', 1, sprintf(ld_t('TEXT.PRUEF_CFG_VOLL'), $lage['anzahl']));
    }

    $ld_lb = ld_lade_b(true);
    $ld_la = ld_lade_beanstandungen($cfg);
    $add('SICHERUNG.K_LADE_FRAGE', $ld_la ? 0 : 1, $ld_la ? implode(' ', sicherung_lade_saetze($ld_lb, $ld_la)) : ld_e(sicherung_t('K_LADE_KEINE', $ld_lb)));

    foreach (ld_dienst_zeilen($cfg) as $ld_x) { $add($ld_x[0], $ld_x[1], $ld_x[2]); }

    $liste = ld_mowers();
    if (!$liste) {
        $add('PRUEF.MAEHER', 0, ld_t('TEXT.PRUEF_MAEHER_KEINER'));
    } else {
        $gut = 0; $namen = array();
        foreach ($liste as $n => $mw) {
            $st = ld_state($n);
            if ($st['ok']) { $gut++; }

            else { $namen[] = ld_e($mw['name']) . ' (' . ld_e($st['grundtext'] !== '' ? $st['grundtext'] : $st['text']) . ')'; }
        }
        $add('PRUEF.MAEHER', ($gut === count($liste) ? 1 : ($gut > 0 ? 2 : 0)),
             $gut === count($liste)
                ? sprintf(ld_t('TEXT.PRUEF_MAEHER_JA'), $gut)
                : sprintf(ld_t('TEXT.PRUEF_MAEHER_NEIN'), $gut, count($liste), implode('; ', $namen)));
    }

    $alter = ld_lauf_alter();
    $lauf = ld_lauf_lesen();
    if ($alter < 0) {
        $add('PRUEF.CRON', 0, ld_t('TEXT.PRUEF_CRON_NIE'));
    } elseif ($alter > 300) {
        $add('PRUEF.CRON', 0, sprintf(ld_t('TEXT.PRUEF_CRON_ALT'), $alter));
    } else {
        $add('PRUEF.CRON', 1, sprintf(ld_t('TEXT.PRUEF_CRON_JA'), $alter, (int) $lauf['zaehler']));
    }

    $add('PRUEF.TOKEN', trim((string) $cfg['aktionstoken']) !== '' ? 1 : 0,
         trim((string) $cfg['aktionstoken']) !== ''
            ? ld_t('TEXT.PRUEF_TOKEN_JA') : ld_t('TEXT.PRUEF_TOKEN_NEIN'));

    $ep = ld_endpunkt_probe();
    $add('PRUEF.ENDPUNKT', (int) $ep['ok'], (string) $ep['text']);

    list($ld_as, $ld_at) = ld_pruef_ansage($cfg, $test_offen);
    $add('PRUEF.ANSAGE', $ld_as, $ld_at);
    list($ld_ms, $ld_mt) = meld_pruefzeile(ld_meld_block($cfg), ld_meld_bean($cfg), ld_meld_k());
    $add('SIGNALMELDUNG.F_TEST', $ld_ms === -1 ? 2 : $ld_ms, ld_e($ld_mt));

    $ld_hb = ld_pruef_praefix_haus($cfg);
    $add('HAUSBEREICH.F_TEST', $ld_hb[0] === -1 ? 2 : $ld_hb[0], $ld_hb[1]);
    $ld_mqtt_an = !empty($cfg['mqtt_enabled']);
    $add('PRUEF.MQTT_EIN', $ld_mqtt_an ? 1 : 2,
         ld_t($ld_mqtt_an ? 'TEXT.PRUEF_MQTT_EIN_JA' : 'TEXT.PRUEF_MQTT_EIN_AUS'));
    $gw = ld_mqtt_gateway_info();
    if ($gw === null) {
        $add('PRUEF.GATEWAY', 2, ld_t('TEXT.PRUEF_GW_UNKLAR'));
    } elseif (!$ld_mqtt_an) {
        $add('PRUEF.GATEWAY', 2, sprintf(ld_t('TEXT.PRUEF_GW_AUS'),
             ld_t($gw['autostart'] ? 'TEXT.AN' : 'TEXT.AUS'),
             $gw['fassung'] > 0 ? (string) $gw['fassung'] : ld_t('TEXT.PRUEF_GW_UNBEKANNT')));
    } else {
        $add('PRUEF.GATEWAY', $gw['autostart'] ? 1 : 0,
             sprintf(ld_t($gw['autostart'] ? 'TEXT.PRUEF_GW_JA' : 'TEXT.PRUEF_GW_NEIN'),
                     $gw['fassung'] > 0 ? (string) $gw['fassung'] : ld_t('TEXT.PRUEF_GW_UNBEKANNT')));
    }

    $th = ld_themen();
    $felder = ld_felder();
    $karte = ld_thema_feld();
    $ohne = array();
    foreach ($th['maeher'] as $ld_t_th) {
        $ld_t_f = isset($karte[$ld_t_th]) ? $karte[$ld_t_th] : strtoupper($ld_t_th);
        if ($ld_t_f === '') { continue; }
        if (!isset($felder[$ld_t_f])) { $ohne[] = $ld_t_th; }
    }

    $ld_satz = array_keys(ld_mqtt_satz(ld_mqtt_probe_zustand(), 1));
    $ld_nur_gesendet = array_values(array_diff($ld_satz, $th['maeher']));
    $ld_nur_liste = array_values(array_diff($th['maeher'], $ld_satz));
    if ($ld_nur_gesendet || $ld_nur_liste) {
        $add('PRUEF.THEMEN', 0, sprintf(ld_t('TEXT.PRUEF_THEMEN_SENDECODE'),
            $ld_nur_gesendet ? ld_e(implode(', ', $ld_nur_gesendet)) : '-',
            $ld_nur_liste ? ld_e(implode(', ', $ld_nur_liste)) : '-'));
    } else {
        $add('PRUEF.THEMEN', $ohne ? 0 : 1, $ohne
            ? sprintf(ld_t('TEXT.PRUEF_THEMEN_NEIN'), implode(', ', $ohne))
            : sprintf(ld_t('TEXT.PRUEF_THEMEN'),
                      count($th['maeher']), count($th['anlage']), count($felder)));
    }

    list($ok, $txt) = ld_mqtt_namen_probe();             $add('PRUEF.NAMEN', $ok, $txt);
    list($ok, $txt) = ld_mqtt_v2_haken_lage();           $add('PRUEF.V2_HAKEN', $ok, $txt);
    list($ok, $txt) = ld_pruef_bruecke();                $add('PRUEF.BRUECKE', $ok, $txt);

    list($ok, $txt) = schaubild_pruefzeile(require dirname($datei) . '/schaubild_linie.php');
    $add('SCHAUBILD.PRUEFUNG', $ok ? 1 : 0, ld_e($txt));

    list($ok, $txt) = ld_reiterprobe($reiter, $datei);   $add('PRUEF.REITER', $ok, $txt);
    list($ok, $txt) = ld_formularprobe($datei);          $add('PRUEF.FORMULARE', $ok, $txt);
    list($ok, $txt) = ld_downloadprobe($datei);          $add('PRUEF.DOWNLOAD', $ok, $txt);
    list($ok, $txt) = ld_vorlagenprobe();                $add('PRUEF.VORLAGEN', $ok, $txt);
    list($ok, $txt) = ld_smactive_probe($datei);         $add('PRUEF.SMACTIVE', $ok, $txt);
    list($ok, $txt) = ld_retainprobe();                  $add('PRUEF.RETAIN', $ok, $txt);
    list($ok, $txt) = ld_signaturprobe();                $add('PRUEF.SIGNATUR', $ok, $txt);

    return $z;
}

function ld_mqtt_gateway_name($thema, $dev = 1)
{
    $c = ld_config();
    $p = ld_mqtt_praefix(isset($c['mqtt_topic']) ? $c['mqtt_topic'] : '');
    if ((int) $dev > 1) { $p .= '/' . (int) $dev; }
    return str_replace(array('/', '%', ' '), '_', $p . '/' . (string) $thema);
}

function ld_mqtt_noncached()
{
    return array('ok', 'status/befehle');
}

function ld_mqtt_nicht_im_muster()
{
    return array('maeherstatus', 'ts', 'zaehler', 'status/ts', 'status/ok', 'status/abrufe', 'neigung', 'roll', 'alter');
}

function ld_mqtt_nur_landroid()
{
    return array('regen', 'regenrest', 'regenverz', 'party', 'partyrest', 'zone', 'sperre', 'mehrzeit', 'naechster', 'akkutemp', 'akkuvolt', 'akkuzyk',
                 'messerh', 'strecke', 'lcode', 'lfehler', 'online', 'status/cloud');
}
function ld_mqtt_namen($dev = 1)
{
    $dev = max(1, (int) $dev);
    $th = ld_themen();
    $felder = ld_felder();
    $karte = ld_thema_feld();
    $nc = ld_mqtt_noncached();
    $ohne = ld_mqtt_nicht_im_muster();
    $eigen = ld_mqtt_nur_landroid();
    $texte = array('status' => 'TEXT.TH_STATUS', 'maeherstatus' => 'TEXT.TH_MAEHERSTATUS',
                   'status/ts' => 'TEXT.TH_TS', 'status/zaehler' => 'TEXT.TH_ZAEHLER',
                   'status/ok' => 'TEXT.TH_OK', 'status/befehle' => 'TEXT.TH_BEFEHLE',
                   'status/cloud' => 'TEXT.TH_CLOUD', 'status/abrufe' => 'TEXT.TH_ABRUFE');
    $bereich = array('status/ts' => array(0, 2000000000, 's'), 'status/zaehler' => array(0, 999, ''),
                     'status/ok' => array(0, 1, ''), 'status/befehle' => array(-1, 1, ''),
                     'status/cloud' => array(0, 1, ''), 'status/abrufe' => array(0, 1000, ''));
    $alle = ($dev > 1) ? $th['maeher'] : array_merge($th['maeher'], $th['anlage']);
    $aus = array();
    foreach ($alle as $t) {
        $f = isset($karte[$t]) ? $karte[$t] : strtoupper($t);
        $text = ($t === 'status' || $t === 'maeherstatus');
        if (isset($texte[$t])) {
            $bed = ld_t($texte[$t]);
        } elseif ($f !== '' && isset($felder[$f])) {
            $bed = ld_feld_text($f);
        } else {
            $bed = sprintf(ld_t('TEXT.TH_OHNE'), $t);
        }
        $b = '';
        if (!$text) {
            if (isset($bereich[$t])) {
                list($mi, $ma, $ei) = $bereich[$t];
            } elseif ($f !== '' && isset($felder[$f])) {
                list(, $mi, $ma, $ei) = $felder[$f];
            } else {
                $mi = ''; $ma = ''; $ei = '';
            }
            $b = $mi . ' … ' . $ma . ($ei !== '' ? ' ' . $ei : '');
        }
        $aus[] = array('thema' => $t, 'name' => ld_mqtt_gateway_name($t, $dev), 'bedeutung' => $bed,
                       'art' => $text ? 'text' : 'zahl', 'bereich' => $b,
                       'noncached' => in_array($t, $nc, true), 'haken' => !in_array($t, $ohne, true),
                       'im_muster' => !in_array($t, $ohne, true) && !in_array($t, $eigen, true));
    }
    return $aus;
}

function ld_mqtt_hakenliste($dev = 1)
{
    $c = ld_config();
    $p = ld_mqtt_praefix(isset($c['mqtt_topic']) ? $c['mqtt_topic'] : '') . ((int) $dev > 1 ? '/' . (int) $dev : '');
    $aus = array();
    foreach (ld_mqtt_namen($dev) as $z) {
        if (!$z['haken']) { continue; }
        $aus[] = array($p . '/' . $z['thema'], $z['name'], $z['bedeutung'], $z['art'], $z['noncached']);
    }
    return $aus;
}

function ld_v2_haken_soll()
{
    $soll = array();
    foreach (array_unique(array_merge(array(1), array_keys(ld_mowers()))) as $n) {
        foreach (ld_mqtt_hakenliste($n) as $z) {
            $soll[] = array('thema' => $z[0], 'name' => $z[1], 'noncached' => (bool) $z[4]);
        }
    }
    return $soll;
}

function ld_gesund_lage()
{
    $p = ld_paths();
    $cfg = ld_config($zustand, false);
    $liste = ld_mowers();
    $lauf = ld_lauf_lesen();
    $alter = ld_lauf_alter();
    $start = gesund_laufzeit();
    $zugang = ld_json_lesen($p['zugang']);
    $da_zugang = !empty($zugang['email']) && !empty($zugang['passwort']);
    $soll = ld_dienst_soll();
    $d = ld_dienst_stand();
    $lebt = ld_dienst_lebt($d);
    $b = array();
    if (!$da_zugang) { $b[] = gesund_b_einrichten(ld_t('GESUND.KEIN_ZUGANG')); }
    elseif (!$liste) { $b[] = gesund_b_einrichten(ld_t('GESUND.KEIN_MAEHER')); }
    $b[] = $da_zugang || $soll ? gesund_b_dienst($soll, $lebt) : null;
    $b[] = gesund_b_rechte($p['zugang']);
    $b[] = $liste ? gesund_b_alter('LAUF', $alter, 900, 300) : null;
    $grund = $lebt && isset($d['grund']) ? (string) $d['grund'] : '';
    $getrennt = $lebt && empty($d['verbunden']) ? time() - (int) (isset($d['getrennt_seit']) ? $d['getrennt_seit'] : time()) : 0;
    if ($grund === 'anmeldung') { $b[] = array(4, ld_t('GESUND.ANMELDUNG')); }
    elseif ($grund === 'gesperrt') { $b[] = array(4, sprintf(ld_t('GESUND.GESPERRT'), date('d.m.Y H:i', ld_zaehler()['sperre_bis']))); }
    elseif ($liste && $da_zugang && $getrennt > 3600) { $b[] = array(4, sprintf(ld_t('GESUND.GETRENNT'), gesund_dauer($getrennt))); }
    $da = 0;
    $stumm = array();
    $stoerung = array();
    foreach ($lebt && !empty($d['verbunden']) ? $liste : array() as $n => $m) {
        $st = ld_state($n, $d);
        if (!empty($st['ok'])) {
            $da++;
            if (in_array((int) $st['code'], array(7, 8), true)) { $stoerung[] = $m['name']; }
            continue;
        }
        if ($st['grund'] === 'nicht_im_konto') { $b[] = array(4, sprintf(ld_t('GESUND.NICHT_IM_KONTO'), $m['name'])); continue; }
        $seit = isset($lauf['gut'][$n]) ? time() - $lauf['gut'][$n] : PHP_INT_MAX;
        if (($start >= 0 ? min($seit, $start) : $seit) > 3600) { $stumm[] = $m['name']; }
    }
    $winter = in_array((int) date('n'), array(11, 12, 1, 2, 3), true);
    $b[] = $winter && $stumm ? array(6, sprintf(ld_t('GESUND.WINTER'), gesund_aufzaehlung($stumm))) : gesund_b_stumm($stumm);
    $b[] = $stoerung ? array(6, sprintf(ld_t('GESUND.STOERUNG'), gesund_aufzaehlung($stoerung))) : null;
    $mqtt = !empty($cfg['mqtt_enabled']);
    return array('bereit' => $da_zugang && $liste, 'befunde' => $b,
        'gut' => gesund_gut('LAUF', $alter, sprintf(ld_t('GESUND.ERREICHBAR'), $da, count($liste))),
        'mqtt' => $mqtt ? 'udp' : '', 'haken' => $mqtt ? ld_v2_haken_soll() : null);
}

function ld_mqtt_v2_haken_lage()
{
    $gw = ld_mqtt_gateway_info();
    if ($gw === null || (int) $gw['fassung'] === 0) { return array(2, ld_t('TEXT.PRUEF_V2_UNKLAR')); }
    if ((int) $gw['fassung'] < 2) { return array(2, ld_t('TEXT.PRUEF_V2_V1')); }
    $p = ld_paths();
    $abo = gesund_abos(gesund_json($p['lbhome'] . '/config/system/subscriptions.json'));
    if ($abo === null) { return array(2, ld_t('TEXT.PRUEF_V2_UNKLAR')); }
    $soll = ld_v2_haken_soll();
    $fehlt = array();
    $ohne = array();
    $n_nc = 0;
    foreach ($soll as $z) {
        if ($z['noncached']) { $n_nc++; }
        if (!array_key_exists($z['thema'], $abo)) {
            $fehlt[] = $z['thema'];
        } elseif ($z['noncached'] && !$abo[$z['thema']]) {
            $ohne[] = $z['thema'];
        }
    }
    if (!$fehlt && !$ohne) { return array(1, sprintf(ld_t('TEXT.PRUEF_V2_OK'), count($soll), $n_nc)); }
    $kurz = function ($l) {
        return $l ? ld_e(implode(', ', array_slice($l, 0, 8)) . (count($l) > 8 ? ' ...' : '')) : '-';
    };
    return array(0, sprintf(ld_t('TEXT.PRUEF_V2_FEHLT'), $kurz($fehlt), $kurz($ohne)));
}

function ld_mqtt_namen_probe()
{
    $c = ld_config();
    $w = ld_mqtt_praefix(isset($c['mqtt_topic']) ? $c['mqtt_topic'] : '');
    $gesendet = array();
    foreach (array_keys(ld_mqtt_satz(ld_mqtt_probe_zustand(), 1)) as $k) { $gesendet[] = $w . '/' . $k; }
    foreach (array('ts', 'zaehler', 'ok') as $k) { $gesendet[] = $w . '/' . $k; }
    foreach (array('status/ts', 'status/zaehler', 'status/ok', 'status/cloud', 'status/abrufe') as $k) { $gesendet[] = $w . '/' . $k; }
    $gesendet[] = $w . '/status/befehle';
    $soll = array();
    foreach (array_unique($gesendet) as $t) { $soll[] = str_replace(array('/', '%', ' '), '_', $t); }
    $ist = array();
    foreach (ld_mqtt_namen(1) as $z) { $ist[] = $z['name']; }
    $nur_tabelle = array_values(array_diff($ist, $soll));
    $nur_gesendet = array_values(array_diff($soll, $ist));
    if ($nur_tabelle || $nur_gesendet) {
        return array(0, sprintf(ld_t('TEXT.PRUEF_NAMEN_NEIN'),
            $nur_tabelle ? ld_e(implode(', ', $nur_tabelle)) : '-', $nur_gesendet ? ld_e(implode(', ', $nur_gesendet)) : '-'));
    }
    return array(1, sprintf(ld_t('TEXT.PRUEF_NAMEN_JA'), count($ist)));
}

function ld_befehle_einstellungen()
{
    $c = ld_config();
    $mqtt = !empty($c['mqtt_enabled']);
    return array('praefix' => ld_mqtt_praefix(isset($c['mqtt_topic']) ? $c['mqtt_topic'] : ''),
                 'annehmen' => !empty($c['befehle_mqtt_ein']) && $mqtt,
                 'eingreifend' => !empty($c['steuern_ein']), 'mqtt_ein' => $mqtt);
}

function ld_befehl_ergebnis($r)
{
    if (is_array($r) && isset($r[0]) && (int) $r[0] === 1) { return array(true, ''); }
    $g = (is_array($r) && isset($r[3]['GRUND']) && $r[3]['GRUND'] !== '') ? (string) $r[3]['GRUND']
        : ((is_array($r) && isset($r[2]) && $r[2] !== '') ? (string) $r[2] : 'fehlgeschlagen');
    return array(false, strtoupper(preg_replace('/[^a-z0-9_]/i', '', $g)));
}

function ld_befehl_messer($dev)
{
    $g = '';
    $t = '';
    $ok = ld_blade_reset((int) $dev, $g, $t, 'mqtt');
    return array($ok === 1, $ok === 1 ? '' : strtoupper((string) $g));
}

function ld_bruecke_datei()
{
    $p = ld_paths();
    $kand = array();
    if ($p['lbhome'] !== '') { $kand[] = $p['lbhome'] . '/bin/plugins/' . $p['plugin'] . '/befehlsbruecke.php'; }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) { return $k; }
    }
    return '';
}

function ld_bruecke_laden()
{
    if (function_exists('bb_waechter')) { return true; }
    $f = ld_bruecke_datei();
    if ($f === '') { return false; }
    if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
    require_once $f;
    return function_exists('bb_waechter');
}

function ld_bruecke_waechter()
{
    if (!ld_bruecke_laden()) { return array(null, 'keine Befehlsbruecke'); }
    return bb_waechter();
}

function ld_bruecke_schalten()
{
    if (!ld_bruecke_laden()) { return array('', ''); }
    $p = bb_pfade();
    if (!$p) { return array('', ''); }
    $e = ld_befehle_einstellungen();
    $laeuft = (bool) bb_dienste();
    if ($e['annehmen']) {
        if ($laeuft) { return array('', ''); }
        list($rc, $aus) = bb_sh($p, 'start');
        if ($rc === 0 && bb_dienste()) {
            ld_log('Befehlsbruecke beim Speichern gestartet.');
            return array('ein', $aus);
        }
        ld_log('Befehlsbruecke: Start beim Speichern gescheitert (Rueckgabe ' . (int) $rc . '): ' . ld_kuerzen($aus, 200));
        return array('start_fehl', $aus);
    }
    if (!$laeuft) { return array('', ''); }
    list($rc, $aus) = bb_sh($p, 'stop');
    if ($rc === 0 && !bb_dienste()) {
        ld_log('Befehlsbruecke beim Speichern angehalten.');
        return array('aus', $aus);
    }
    return array('stop_fehl', $aus);
}

function ld_befehle_liste()
{
    if (!ld_bruecke_laden()) { return null; }
    list($z) = bb_zuordnung_laden();
    if ($z === null) { return null; }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return null; }
    return bb_liste($z, bb_einstellungen($z));
}

function ld_befehle_vorlage()
{
    $l = ld_befehle_liste();
    if ($l === null) { return null; }
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-]/', '', preg_replace('/:\d+\z/', '', (string) $_SERVER['HTTP_HOST']))
        : (gethostname() ?: 'loxberry');
    $port = ld_mqtt_udpport();
    return array('VQ_landroid_mqtt.xml', bb_vorlage($l, $host !== '' ? $host : 'loxberry', $port > 0 ? $port : 11884));
}

function ld_pruef_bruecke()
{
    if (!ld_bruecke_laden()) { return array(0, ld_t('BEFEHL.P_FEHLT')); }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) { return array(0, sprintf(ld_t('BEFEHL.P_DEFEKT'), ld_e($fehler))); }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return array(0, sprintf(ld_t('BEFEHL.P_DEFEKT'), ld_e($f[0]))); }
    $c = ld_config();
    if (empty($c['befehle_mqtt_ein'])) { return array(2, ld_t('BEFEHL.P_AUS')); }
    if (empty($c['mqtt_enabled'])) { return array(2, ld_t('BEFEHL.P_MQTT_AUS')); }
    $zu = bb_zustand_lesen();
    $alter = ($zu && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if (!bb_dienste()) { return array(0, ld_t('BEFEHL.P_STEHT')); }
    if ($alter === null || $alter > BB_WACHE_GRENZE) { return array(0, sprintf(ld_t('BEFEHL.P_HAENGT'), (int) $alter)); }
    if (empty($zu['abo'])) {
        return array(0, sprintf(ld_t('BEFEHL.P_OHNE_ABO'), ld_e(isset($zu['fehler']) ? (string) $zu['fehler'] : '')));
    }
    $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
    $t = sprintf(ld_t('BEFEHL.P_LAEUFT'), date('d.m.Y H:i', isset($zu['start']) ? (int) $zu['start'] : time()),
                 isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0,
                 isset($zl['verworfen']) ? (int) $zl['verworfen'] : 0);
    if (!empty($zu['letzter']) && is_array($zu['letzter'])) {
        $t .= ' ' . sprintf(ld_t('BEFEHL.P_LETZTER'), ld_e((string) $zu['letzter']['name']),
                            ld_e((string) $zu['letzter']['ergebnis']), max(0, time() - (int) $zu['letzter']['zeit']));
    }
    if (!empty($zl['verworfen'])) { $t .= ' ' . ld_t('BEFEHL.P_VERWORFEN'); }
    return array(1, $t);
}

function ld_bruecke_pruefzeilen()
{
    if (!ld_bruecke_laden()) { return array(); }
    ob_start();
    bb_pruefen();
    $aus = (string) ob_get_clean();
    return array_values(array_filter(explode("\n", $aus), 'strlen'));
}

function ld_spaet_schluessel() { return array(); }

function ld_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function ld_pruef_praefix_haus($cfg)
{
    $p = ld_mqtt_praefix(isset($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : '');
    $b = hb_bereich($p);
    if ($b !== '') {
        if (!(!empty($cfg['mqtt_enabled']))) {
            return array(-1, sprintf(ld_t('HAUSBEREICH.A_AUS'), ld_e($p), ld_e($b)));
        }
        return array(0, sprintf(ld_t('HAUSBEREICH.A_NEIN'), ld_e($p), ld_e($b)));
    }
    return array(1, sprintf(ld_t('HAUSBEREICH.A_JA'), ld_e($p)));
}

function ld_praefix_haus_melden($cfg, $merk = null)
{
    $p = ld_mqtt_praefix(isset($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : '');
    if ($merk === null) {
        $merk = ld_paths()['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        ld_log(hb_logtext($p, $b));
    }
    return $b;
}

if (!function_exists('ld_meld_block')) {

function ld_meld_anlaesse()
{
    return array('fehler' => ld_t('TEXT.STRUNG_SCHLEIFENSIGNAL_VERLOREN'), 'fertig' => ld_t('TEXT.MHEN_BEENDET'), 'messer' => ld_t('TEXT.MESSERWECHSEL_FLLIG'), 'akku' => ld_t('TEXT.AKKU_UNTER_20_AUERHALB_DER_STATION'),
        'regen' => ld_t('TEXT.ANLASS_REGEN'), 'verbindung' => ld_t('TEXT.ANLASS_VERBINDUNG'));
}

function ld_meld_haken_vorgabe()
{
    return array('fehler' => 1, 'fertig' => 1, 'messer' => 1, 'akku' => 0, 'regen' => 0, 'verbindung' => 0);
}

function ld_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    return in_array((string) $a, ld_anlass_namen(), true) && is_array($cfg)
        && isset($cfg['notify']) && is_array($cfg['notify']) && !empty($cfg['notify']['audio']) && !empty($cfg['notify'][(string) $a])
        && ansage_hoerbar(ld_tts($cfg), ld_ansage_regeln($cfg), ld_ansage_k());
}

function ld_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    list($b) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, ld_meld_anlaesse(), ld_meld_haken_vorgabe());
    return $b;
}

function ld_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    list(, $f) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, ld_meld_anlaesse(), ld_meld_haken_vorgabe());
    return $f;
}

function ld_meld_aktiv($cfg = null)
{
    return meld_irgendein_an(ld_meld_block($cfg));
}

function ld_meld_will($a, $cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    return ld_ansage_anlass_sprache($a, $cfg) || meld_anlass_an(ld_meld_block($cfg), (string) $a);
}

function ld_meld_k()
{
    return (function () { $p = ld_paths(); $d = isset($p['datadir']) ? (string) $p['datadir'] : ''; return array('plugin' => basename($d), 'ordner' => ($d !== '' && @is_dir($d)) ? $d : ld_tmpdir()) + ld_ansage_k(); })();
}

function ld_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    $anl = ld_meld_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !ld_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

function ld_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = ld_paths()['datadir'];
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d, $s) {
        $c = ld_config();
        $a = strtok($s, '|');
        return array('block' => ld_meld_block($c), 'm' => ld_meld_block($c)['sperre_min'], 'a' => ld_ansage_regeln($c)['sperre_min'], 'ordner' => $d,
            'ansage' => ld_ansage_anlass_sprache($a, $c));
    });
}

function ld_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = ld_config(); }
    $b = ld_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, ld_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        ld_log(meld_regel_kurz($a));
    }
    return $a;
}

function ld_meld_test()
{
    $r = meld_testmeldung(ld_meld_k());
    ld_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}

function ld_meld_form_html($cfg = null, array $h = array())
{
    if ($cfg === null) { $cfg = ld_config(); }
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $k = ld_meld_k();
    $o = array();

    $o[] = '<button data-role="none" type="submit" tabindex="-1" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"></button>';
    $o[] = '<h3>' . $e(meld_t('TITEL', $k)) . '</h3>';
    $o[] = meld_formular_html(ld_meld_block($cfg), ld_meld_anlaesse(), $h, $k);
    list(, $lage) = meld_pruefzeile(ld_meld_block($cfg), ld_meld_bean($cfg), $k);
    $o[] = '<div class="sm-hilfe">' . $e(meld_t('F_TEST', $k) . ' ' . $lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">'
         . $e(meld_t('K_TEST', $k)) . '</button></div>';
    return implode("\n", $o) . "\n";
}
}
