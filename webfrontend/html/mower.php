<?php

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen();
require_once __DIR__ . '/ld_lib.php';
if (!isset($_GET['probe'])) { schaubild_band_http('cmd', array('dev', 'p')); }

ld_nur_lesen(true);

function ld_cfg_ro() { $ld_z = null; return ld_config($ld_z, false); }

$dev = 1;
if (isset($_GET['dev'])) {
    $ld_dev_roh = is_string($_GET['dev']) ? $_GET['dev'] : '';
    if (preg_match('/^[0-9]{1,2}\z/', $ld_dev_roh) !== 1
        || (int) $ld_dev_roh < 1 || (int) $ld_dev_roh > ld_max_maeher()) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'MOWER;OK=0;ERR=DEV;ERLAUBT=1-' . ld_max_maeher() . "\n";
        exit;
    }
    $dev = (int) $ld_dev_roh;
}

function ld_token_ok() {
    $cfg = ld_cfg_ro();
    $soll = isset($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    if ($soll === '') { return false; }
    $ist = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
    return schaubild_band_frei(hash_equals($soll, $ist));
}

function ld_token_eingerichtet() {
    $cfg = ld_cfg_ro();
    return trim((string) (isset($cfg['aktionstoken']) ? $cfg['aktionstoken'] : '')) !== '';
}

$ld_mehrdeutig = array();
foreach (array('cmd', 'ptest', 'selftest') as $ld_p) {
    if (isset($_GET['json']) && isset($_GET[$ld_p])) { $ld_mehrdeutig[] = $ld_p; }
}
if ($ld_mehrdeutig) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'MOWER;OK=0;ERR=MEHRDEUTIG;MIT=json,' . implode(',', $ld_mehrdeutig) . "\n";
    exit;
}

if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    $st = ld_state($dev);
    unset($st['letzt']);
    $st['ann'] = ld_ann_active($dev);
    $st['ptest'] = ld_ptest_active();
    $st['werte'] = ld_werte($dev, $st);

    if (!ld_token_ok()) {
        $st['name'] = '';
        $st['text'] = ld_status_text($st['code']);
        $st['grundtext'] = '';
        $st['fehlertext'] = '';
        unset($st['firmware'], $st['modell'], $st['plan']);
        $st['gekuerzt'] = 1;
    }
    echo json_encode($st, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');

if (!empty($_GET['selftest'])) {
    if (!ld_token_eingerichtet()) {
        http_response_code(403);
        echo "SELFTEST;OK=0;ERR=KEIN_TOKEN_EINGERICHTET\n";
        exit;
    }
    if (!ld_token_ok()) {
        http_response_code(403);
        echo "SELFTEST;OK=0;ERR=TOKEN\n";
        exit;
    }

    $ld_fv = ld_fassung();
    echo 'SELFTEST;OK=1;TOKEN=OK;DEV=' . $dev
       . ';FASSUNG=' . ($ld_fv !== '' ? $ld_fv : 'unbekannt') . "\n";
    exit;
}

if (isset($_GET['cmd'])) {
    if (!ld_token_eingerichtet()) {
        http_response_code(403);
        echo "CMD;OK=0;ERR=KEIN_TOKEN_EINGERICHTET\n";
        exit;
    }
    if (!ld_token_ok()) {
        http_response_code(403);
        echo "CMD;OK=0;ERR=TOKEN\n";
        exit;
    }
    $cmd = (isset($_GET['cmd']) && is_string($_GET['cmd'])) ? $_GET['cmd'] : '';

    $probe = isset($_GET['probe']);

    if ($cmd === 'blade_reset') {
        $ld_bgrund = '';
        $ld_btext = '';
        $ok = ld_blade_reset($dev, $ld_bgrund, $ld_btext, 'http', $probe);

        if ($ok === 0) {
            if ($ld_bgrund === 'nicht_eingerichtet') {
                http_response_code(409);
                echo "CMD;OK=0;BEFEHL=blade_reset;GRUND=nicht_konfiguriert;INFO=Maeher nicht eingerichtet - Nullpunkt unveraendert\n";
            } elseif ($ld_bgrund === 'stunden_fehlt') {

                http_response_code(502);
                echo "CMD;OK=0;BEFEHL=blade_reset;GRUND=stunden_fehlt;INFO=Der Maeher meldet keine Messerlaufzeit - Nullpunkt unveraendert\n";
            } elseif ($ld_bgrund === 'schreibfehler') {
                http_response_code(500);
                echo "CMD;OK=0;BEFEHL=blade_reset;GRUND=schreibfehler;INFO=Die Konfiguration liess sich nicht schreiben - Nullpunkt unveraendert\n";
            } else {
                http_response_code(502);
                echo 'CMD;OK=0;BEFEHL=blade_reset;GRUND=nicht_erreichbar;INFO=Keine Werte vom Maeher ('
                   . str_replace(';', ',', ld_mqtt_wert_saeubern($ld_btext)) . ') - Nullpunkt unveraendert' . "\n";
            }
            exit;
        }
        echo 'CMD;OK=' . $ok . ';BEFEHL=blade_reset' . ($probe ? ';PROBE=1;INFO=wuerde den Nullpunkt neu setzen' : '') . "\n";
        exit;
    }
    $ld_r = ld_command($cmd, $dev, isset($_GET['p']) && is_string($_GET['p']) ? $_GET['p'] : '', $probe);
    list($ok, $info, $art) = $ld_r;
    $ld_zusatz = (isset($ld_r[3]) && is_array($ld_r[3])) ? $ld_r[3] : array();

    if ($ok === 0) {
        if ($art === 'anfrage') {
            http_response_code(400);
        } elseif ($art === 'anlage') {
            http_response_code(409);
        } elseif ($art === 'gesperrt') {
            http_response_code(403);
        } elseif ($art === 'merker') {

            http_response_code(503);
        } else {
            http_response_code(502);
        }
    }

    $ld_felder = '';
    foreach ($ld_zusatz as $ld_k => $ld_v) {
        if (preg_match('/^[A-Z_]{1,20}\z/', (string) $ld_k) === 1) {
            $ld_felder .= ';' . $ld_k . '=' . preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $ld_v);
        }
    }
    echo 'CMD;OK=' . $ok . ';BEFEHL=' . preg_replace('/[^A-Za-z0-9_\-]/', '', $cmd)
       . ($probe ? ';PROBE=1' : '') . $ld_felder
       . ';INFO=' . str_replace(';', ',', ld_mqtt_wert_saeubern($info)) . "\n";
    exit;
}

if (isset($_GET['ptest'])) {

    if (!ld_token_eingerichtet()) {
        http_response_code(403);
        echo "PTEST;OK=0;ERR=KEIN_TOKEN_EINGERICHTET\n";
        exit;
    }
    if (!ld_token_ok()) {
        http_response_code(403);
        echo "PTEST;OK=0;ERR=TOKEN\n";
        exit;
    }
    if (@file_put_contents(ld_tmpdir() . '/ptest', '1') === false) {
        ld_log('Test-Pushnachricht: der Merker liess sich nicht schreiben (' . ld_tmpdir() . '/ptest)');
        http_response_code(500);
        echo "PTEST;OK=0;ERR=SCHREIBFEHLER\n";
        exit;
    }
    ld_log('Test-Pushnachricht angefordert (PTEST=1 fuer 5 Minuten)');

    foreach (array_keys(ld_mowers()) as $ld_n) {

        ld_mqtt_publish(null, $ld_n, 'aenderung');
    }
    echo "PTEST;OK=1;DAUER=300\n";
    exit;
}

$st = ld_state($dev);

$ld_lauf_cfg = ld_cfg_ro();

if (isset($_GET['debug']) && !ld_token_ok()) {
    http_response_code(403);
    echo "DEBUG;OK=0;ERR=" . (ld_token_eingerichtet() ? 'TOKEN' : 'KEIN_TOKEN_EINGERICHTET') . "\n";
    exit;
}

if (isset($_GET['debug'])) {
    $m = ld_mower($dev);
    $lauf = ld_lauf_lesen();
    $d = ld_dienst_stand();
    $n = ld_zaehler($dev);
    echo 'DEBUG  Maeher ' . $dev . ': ' . ($m ? $m['name'] . ' (' . ld_kennung_kurz($m['kennung']) . ')' : 'nicht konfiguriert') . "\n";
    echo 'Dienst: ' . (ld_dienst_lebt($d) ? 'laeuft, Fassung ' . $d['fassung'] . ', Phase ' . $d['phase'] . ($d['grundtext'] !== '' ? ' (' . $d['grundtext'] . ')' : '') : 'laeuft nicht')
       . '  Cloud: ' . (!empty($d['verbunden']) ? 'verbunden seit ' . date('d.m.Y H:i:s', (int) $d['verbunden_seit']) : 'nicht verbunden') . "\n";
    echo 'Heute: ' . $n['abrufe'] . ' von ' . $ld_lauf_cfg['grenze_abrufe'] . ' Abrufen, ' . $n['anmeldungen'] . ' Anmeldungen, ' . $n['verbindungen'] . ' Verbindungen, '
       . $n['befehle'] . ' von ' . $ld_lauf_cfg['grenze_befehle'] . ' Befehlen, ' . $n['abfragen'] . " Wertabfragen\n";
    echo 'Status: ' . $st['text'] . ' (Code ' . $st['code'] . ', Landroid ' . $st['lcode'] . '/' . $st['lfehler'] . ')  Betriebsart: ' . $st['modus_text']
       . '  Batterie: ' . $st['batterie'] . "%\n";
    if (isset($st['modell'])) { echo 'Modell: ' . $st['modell'] . '  Firmware: ' . $st['firmware'] . '  Protokoll: ' . $st['protokoll'] . "\n"; }
    if ($st['grund'] !== '') { echo 'Grund: ' . $st['grund'] . ' - ' . $st['grundtext'] . "\n"; }
    if ($st['fehler']) { echo 'FEHLER ' . $st['fehler'] . ': ' . $st['fehlertext'] . "\n"; }
    echo 'Letzte Nachricht: ' . ($st['ts'] > 0 ? date('d.m.Y H:i:s', $st['ts']) . ' (vor ' . $st['alter'] . ' min)' : 'keine') . '  online: ' . $st['online'] . "\n";
    echo 'Betriebsstunden: ' . $st['stunden'] . ' h  Dauer des aktuellen Zustands: ' . $st['dauer'] . " min\n";
    echo 'Messer: ' . ($st['messer_rest'] < 0 ? 'nicht bekannt' : 'noch ' . $st['messer_rest'] . ' h bis zum Wechsel, ' . $st['messerh'] . ' h seit dem letzten') . ' (Intervall '
       . ($m ? (int) $m['blade_hours'] : (int) $ld_lauf_cfg['blade_hours'])
       . ' h, Nullpunkt bei ' . ($m ? (int) $m['blade_base'] : (int) $ld_lauf_cfg['blade_base'])
       . ' h' . ($m && empty($m['blade_eigen']) ? ', geerbt aus der Vorgabe' : '') . ")\n";
    echo 'Akku: ' . $st['akkutemp'] . ' C, ' . $st['akkuvolt'] . ' V, ' . $st['akkuzyk'] . ' Ladezyklen  WLAN: ' . $st['wlan'] . " dBm\n";
    echo 'Letzter Cron-Lauf: ' . ($lauf['ts'] > 0 ? date('d.m.Y H:i:s', (int) $lauf['ts'])
        . ' (vor ' . ld_lauf_alter() . ' s), Zaehler ' . (int) $lauf['zaehler']
        . ', gemessen=' . (int) $lauf['ok'] : 'noch keiner') . "\n";
    echo 'Letzter Fehler: ' . (ld_fehler_alter_h($dev) >= 0 ? 'vor ' . ld_fehler_alter_h($dev) . ' h' : 'keiner bekannt') . "\n\n";
}

echo ld_zeile($dev, $st) . "\n";
