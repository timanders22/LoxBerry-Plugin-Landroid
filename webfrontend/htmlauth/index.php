<?php

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('m_bbase' => 1, 'm_bhours' => 1, 'm_del' => 1, 'm_kennung' => 1, 'm_name' => 1,
    'tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1, 'tts_ziel_sprache' => 1,
    'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

$ld_lbhome = getenv('LBHOMEDIR') ?: (function_exists('lb_wurzel_ermitteln') ? lb_wurzel_ermitteln() : '');
$ld_plugin = getenv('LBPPLUGINDIR') ?: basename(__DIR__);
if ($ld_lbhome && is_dir($ld_lbhome . '/config/plugins/' . $ld_plugin) === false) {
    $ld_plugin = basename(dirname(__DIR__));
    if (is_dir($ld_lbhome . '/config/plugins/' . $ld_plugin) === false) { $ld_plugin = 'worxlandroid'; }
}

$ld_kandidaten = array();
if (basename(dirname(__DIR__)) === 'plugins' && basename(dirname(dirname(__DIR__))) === 'htmlauth') {
    $ld_kandidaten[] = dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/ld_lib.php';
} else {
    $ld_kandidaten[] = dirname(__DIR__) . '/html/ld_lib.php';
}
$ld_lib = '';
foreach ($ld_kandidaten as $ld_cand) {
    if (is_file($ld_cand)) { require_once $ld_cand; $ld_lib = $ld_cand; break; }
}
if ($ld_lib === '') {

    header('Content-Type: text/plain; charset=utf-8');
    echo "Die Programmbibliothek ld_lib.php wurde nicht gefunden.\n\nGesucht wurde in:\n";
    foreach ($ld_kandidaten as $ld_cand) { echo '  ' . $ld_cand . "\n"; }
    exit;
}

if ($ld_lbhome) {
    $ld_sdk = $ld_lbhome . '/libs/phplib/loxberry_system.php';
    if (file_exists($ld_sdk)) { require_once $ld_sdk; require_once $ld_lbhome . '/libs/phplib/loxberry_web.php'; }
}

$ld_p       = ld_paths();
$ld_cfgfile = $ld_p['config'];
$ld_logfile = $ld_p['log'];

$ld_ok = array(); $ld_warn = array();
$ld_fehler = array();

$ld_cfg = ld_config($ld_zustand);
if (!is_array($ld_cfg)) { $ld_cfg = array(); }

$ld_fehlten = ld_cfg_vervollstaendigen($ld_cfg);

if (trim((string) $ld_cfg['aktionstoken']) === '') {
    $ld_cfg['aktionstoken'] = ld_token_erzeugen();
    $ld_fehlten[] = 'aktionstoken';
}
if ($ld_fehlten) {
    if (!ld_config_speichern($ld_cfg)) {
        $ld_fehler[] = sprintf(ld_t('TEXT.FEHLER_SCHREIBEN'), ld_e($ld_cfgfile));
    } else {
        ld_log('Konfiguration ergaenzt: ' . implode(', ', $ld_fehlten));
    }
}

$ld_fmt = ld_formtoken();
$ld_ist_post = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');

$ld_war_post = $ld_ist_post;
if ($ld_ist_post) {
    $ld_mit = (isset($_POST['fmt']) && is_string($_POST['fmt'])) ? $_POST['fmt'] : '';
    $ld_csrf_ok = ($ld_fmt !== '' && hash_equals($ld_fmt, $ld_mit));
    if (!$ld_csrf_ok) {
        $ld_fehler[] = ($ld_fmt === '') ? ld_t('TEXT.CSRF_KEIN_TOKEN') : ld_t('TEXT.CSRF');
        ld_log('Ein Formular ohne gueltiges Merkmal wurde abgewiesen.');

        $ld_behalten = isset($_POST['activetab']) ? $_POST['activetab'] : null;
        $_POST = array();
        if ($ld_behalten !== null) { $_POST['activetab'] = $ld_behalten; }
        $ld_ist_post = false;
    }
}

$ld_reiter = array(
    'tab-settings' => ld_t('REITER.EINSTELLUNGEN'),
    'tab-schaubild' => ld_t('SCHAUBILD.REITER'),
    'tab-mqtt'     => ld_t('REITER.MQTT'),
    'tab-loxone'   => ld_t('REITER.LOXONE'),
    'tab-test'     => ld_t('REITER.TEST'),
    'tab-log'      => ld_t('REITER.LOG'),
);
$ld_muster = '/^(' . implode('|', array_map(
    'preg_quote', array_keys($ld_reiter))) . ')\z/';
$ld_wunsch = isset($_POST['activetab']) ? (string) $_POST['activetab']
    : (isset($_GET['form']) ? 'tab-' . (string) $_GET['form'] : '');
$ld_tab = preg_match($ld_muster, $ld_wunsch) ? $ld_wunsch : 'tab-settings';

$ld_eingaben = null;

function ld_eingaben_sammeln($formular, array $falsch)
{
    $listen = array(
        'mqtt' => array('mqtt_enabled', 'mqtt_topic', 'befehle_mqtt_ein'),
        'zugang' => array('cloud', 'email', 'abruf_min', 'abfrage_min', 'grenze_abrufe', 'grenze_befehle'),
        'einst' => array_merge(array('blade_hours', 'blade_base', 'messer_cloud', 'steuern_ein', 'stat_ein', 'notify_audio', 'notify_push'),
            array_map(function ($a) { return 'n_' . $a; }, ld_anlass_namen()), ansage_x2_felder(ld_ansage_opt()),
            meld_feldnamen(ld_meld_anlaesse()), ansage_regeln_x2_felder(), array('ansage_tafel_ein', 'ansage_tafel_namen', 'ansage_homepod_ein', 'ansage_homepod_geraet')),
    );
    $namen = $listen[$formular];
    $werte = array();
    foreach ($namen as $n) {
        if (isset($_POST[$n]) && is_string($_POST[$n])) { $werte[$n] = substr($_POST[$n], 0, 600); }
    }
    if ($formular === 'einst') {
        $werte += ld_ziele_x2_werte($_POST);
        foreach (array('m_name', 'm_kennung', 'm_bhours', 'm_bbase', 'm_del') as $n) {
            if (!isset($_POST[$n]) || !is_array($_POST[$n])) { continue; }
            foreach ($_POST[$n] as $i => $w) {
                if (is_int($i) && $i >= 0 && $i < ld_max_maeher() && is_string($w)) {
                    $werte[$n . '[' . $i . ']'] = substr($w, 0, 600);
                }
            }
        }
    }
    return array('formular' => $formular, 'werte' => $werte, 'falsch' => array_values(array_unique($falsch)));
}

function ld_post_zelle($name, $i)
{
    if (!isset($_POST[$name]) || !is_array($_POST[$name]) || !array_key_exists($i, $_POST[$name])) { return ''; }
    return is_string($_POST[$name][$i]) ? $_POST[$name][$i] : null;
}

function ld_maeher_unveraendert(array $zeilen)
{
    for ($i = 0; $i < ld_max_maeher(); $i++) {
        $z = isset($zeilen[$i]) && is_array($zeilen[$i]) ? $zeilen[$i] : array();
        if (ld_post_zelle('m_del', $i) !== '') { return false; }
        foreach (array('m_name' => 'name', 'm_kennung' => 'kennung', 'm_bhours' => 'blade_hours', 'm_bbase' => 'blade_base') as $f => $k) {
            if (ld_post_zelle($f, $i) !== (isset($z[$k]) && is_scalar($z[$k]) ? (string) $z[$k] : '')) { return false; }
        }
    }
    return true;
}

$ld_sb = require __DIR__ . '/schaubild_linie.php';
$ld_sb_felder = ld_fmt_feld() . '<input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';
if (!$ld_war_post) { schaubild_abruf($ld_sb, $ld_sb_felder); }
if ($ld_ist_post && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($ld_sb_ok, $ld_sb_satz) = schaubild_absenden($ld_sb, $_POST);
    if ($ld_sb_ok) { $ld_ok[] = ld_e($ld_sb_satz); } else { $ld_fehler[] = ld_e($ld_sb_satz); }
    $ld_tab = 'tab-schaubild';
}

if ($ld_ist_post && (isset($_POST['vorlage']) || isset($_POST['vorlage_vo']))) {
    $ld_vd = (isset($_POST['vorlage_dev']) && is_string($_POST['vorlage_dev'])) ? trim($_POST['vorlage_dev']) : '1';
    if (preg_match('/^[1-9]\z/', $ld_vd) === 1 && (int) $ld_vd <= max(1, count(ld_mowers()))) {
        list($ld_vname, $ld_vinhalt) = isset($_POST['vorlage_vo']) ? ld_vo_vorlage((int) $ld_vd) : ld_vorlage((int) $ld_vd);
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/x-download');
        header('Content-Disposition: attachment; filename="' . $ld_vname . '"');
        echo $ld_vinhalt;
        exit;
    }
    $ld_fehler[] = sprintf(ld_t('TEXT.VORLAGE_DEV_FALSCH'), htmlspecialchars(ld_kuerzen($ld_vd, 10), ENT_QUOTES, 'UTF-8'));
    $ld_tab = 'tab-loxone';
}

if ($ld_ist_post && isset($_POST['vorlage_bb'])) {
    $ld_bbv = ld_befehle_vorlage();
    if ($ld_bbv !== null) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/x-download');
        header('Content-Disposition: attachment; filename="' . $ld_bbv[0] . '"');
        echo $ld_bbv[1];
        exit;
    }
    $ld_fehler[] = ld_e(ld_t('TEXT.EB_S5_KEINE'));
    $ld_tab = 'tab-loxone';
}

if ($ld_ist_post && isset($_POST['ld_sichern'])) {
    $ld_js = ld_sicherung_erzeugen();
    if ($ld_js !== false) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . ld_sicherung_name() . '"');
        echo $ld_js;
        exit;
    }
    $ld_fehler[] = ld_t('TEXT.SICH_SCHREIBFEHLER');
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && isset($_POST['ld_zurueck'])) {
    list($ld_roh, $ld_ab) = sicherung_eingang(ld_sicherung_beschreibung(), $_POST, $_FILES, 'ld_sicherung');
    if ($ld_ab !== null) {
        $ld_m = sicherung_meldungen(ld_sicherung_beschreibung(), $ld_ab);
        foreach ($ld_m['fehler'] as $ld_x) { $ld_fehler[] = $ld_x; }
    } else {
        $ld_b = ld_sicherung_beschreibung();
        $ld_b['speichern'] = function ($neu) { return ld_config_speichern($neu, false); };
        $ld_b['zweitschrift'] = function () { $p = ld_paths(); return array($p['config'], $p['backup']); };
        $ld_b['nachziehen'] = function ($neu, $jetzt, $r) use (&$ld_cfg, &$ld_fmt, &$ld_warn, &$ld_fehler) {
            $ld_cfg = ld_config();
            $ld_fmt = ld_formtoken();
            $n = ld_sicherung_nachziehen($jetzt, $ld_cfg, $r);
            foreach ($n['warn'] as $x) { $ld_warn[] = $x; }
            foreach ($n['fehler'] as $x) { $ld_fehler[] = $x; }
            return $n['ok'];
        };
        $ld_b['log'] = 'ld_log';
        $ld_r = sicherung_zurueckspielen($ld_b, $ld_roh);
        $ld_m = sicherung_meldungen($ld_b, $ld_r);
        foreach ($ld_m['fehler'] as $ld_x) { $ld_fehler[] = $ld_x; }
        foreach ($ld_m['hinweise'] as $ld_x) { $ld_ok[] = $ld_x; }
    }
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && sicherung_lade_eingang($_POST) !== '') {
    $ld_lb = ld_lade_b(false);
    if (sicherung_lade_eingang($_POST) !== 'ja') {
        $ld_fehler[] = ld_e(sicherung_t('K_LADE_HAKEN_FEHLT', $ld_lb));
    } else {
        $ld_laded = ld_lade_roh();
        $ld_un = array();
        $ld_lgleich = array();
        if ($ld_laded !== null) {
            list($ld_lneu, $ld_un, $ld_lgleich) = ld_lade_uebernehmen($ld_laded);
            if ($ld_un && !ld_config_speichern($ld_lneu, false)) {
                $ld_fehler[] = ld_e(sicherung_t('K_SCHREIBFEHLER', $ld_lb));
                $ld_un = array();
            }
        }
        if ($ld_lgleich) { $ld_warn[] = sprintf(ld_e(ld_t('TEXT.LADE_GLEICH')), ld_e(implode(', ', $ld_lgleich))); }
        if ($ld_un) {
            $ld_cfg = ld_config();
            $ld_fmt = ld_formtoken();
            ld_log('Lade-Beanstandungen: angezeigte Werte uebernommen: ' . implode(', ', array_map('sicherung_name', $ld_un)));
            $ld_ok[] = sprintf(ld_e(sicherung_t('K_LADE_UEBERNOMMEN', $ld_lb)), ld_e(implode(', ', $ld_un)));
        }
    }
}

if ($ld_ist_post && isset($_POST['zugang_save'])) {
    ld_nennform('formular');
    $ld_text = function ($n) { return isset($_POST[$n]) && is_string($_POST[$n]) ? $_POST[$n] : ''; };
    $ld_zalt = ld_zugang_lesen();
    $ld_zneu = array('cloud' => $ld_text('cloud'), 'email' => trim($ld_text('email')), 'passwort' => $ld_text('passwort') !== '' ? $ld_text('passwort') : $ld_zalt['passwort']);
    $ld_falsch = array();
    $ld_bean = array();
    foreach (ld_zugang_pruefen($ld_zneu) as $ld_f => $ld_x) { $ld_falsch[] = $ld_f; $ld_bean[] = ld_e($ld_x); }
    if ($ld_zneu['passwort'] !== '' && $ld_text('passwort') === '' && ($ld_zneu['email'] !== $ld_zalt['email'] || $ld_zneu['cloud'] !== $ld_zalt['cloud'])) {
        $ld_falsch[] = 'passwort';
        $ld_bean[] = ld_e(ld_t('ZUGANG.F_PASSWORT_NEU'));
    }
    $ld_neu = $ld_cfg;
    foreach (array('abruf_min', 'abfrage_min', 'grenze_abrufe', 'grenze_befehle') as $ld_k) {
        list($ld_wert, $ld_l) = ld_wert_pruefen($ld_k, isset($_POST[$ld_k]) ? $_POST[$ld_k] : '');
        foreach ($ld_l as $ld_x) { $ld_falsch[] = $ld_x['feld']; $ld_bean[] = $ld_x['text']; }
        if (!$ld_l) { $ld_neu[$ld_k] = $ld_wert; }
    }
    if ($ld_bean) {
        $ld_fehler = array_merge($ld_fehler, array(ld_t('TEXT.NICHTS_GESPEICHERT')), $ld_bean);
        $ld_eingaben = ld_eingaben_sammeln('zugang', $ld_falsch);
        ld_log('Zugang beanstandet (' . count($ld_bean) . ') - es wurde nichts gespeichert.');
    } elseif (!ld_config_speichern($ld_neu)) {
        $ld_fehler[] = sprintf(ld_t('TEXT.FEHLER_SCHREIBEN'), ld_e($ld_cfgfile));
    } elseif ($ld_zneu !== $ld_zalt && !ld_zugang_speichern($ld_zneu)) {
        $ld_fehler[] = ld_e(ld_t('ZUGANG.M_FEHL'));
    } else {
        $ld_cfg = ld_config();
        $ld_ok[] = ld_e(ld_t($ld_zneu !== $ld_zalt ? 'ZUGANG.M_GESPEICHERT' : 'TEXT.KONFIGURATION_GESPEICHERT'));
        if ($ld_zneu !== $ld_zalt) { ld_log('Zugangsdaten gespeichert (Cloud ' . $ld_zneu['cloud'] . ').'); }
        if (!ld_dienst_soll()) { $ld_warn[] = ld_e(ld_t('ZUGANG.M_DIENST_AUS')); }
        if (1440 / $ld_cfg['abruf_min'] > $ld_cfg['grenze_abrufe']) { $ld_warn[] = ld_e(sprintf(ld_t('ZUGANG.W_ABRUF'), (int) $ld_cfg['abruf_min'], (int) ceil(1440 / $ld_cfg['abruf_min']), (int) $ld_cfg['grenze_abrufe'])); }
        $ld_g = (int) ld_schnittstelle()['grenzen']['abfragen_tag'];
        if ($ld_cfg['abfrage_min'] > 0 && 1440 / $ld_cfg['abfrage_min'] > $ld_g) { $ld_warn[] = ld_e(sprintf(ld_t('ZUGANG.W_ABFRAGE'), (int) $ld_cfg['abfrage_min'], (int) ceil(1440 / $ld_cfg['abfrage_min']), $ld_g)); }
    }
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && isset($_POST['zugang_weg'])) {
    if (!isset($_POST['zugang_weg_ja'])) {
        $ld_fehler[] = ld_e(ld_t('ZUGANG.F_WEG_HAKEN'));
    } else {
        list($ld_rc, $ld_aus) = ld_dienst_sh('stop');
        if (ld_zugang_loeschen()) { $ld_ok[] = ld_e(ld_t('ZUGANG.M_WEG')); ld_log('Zugangsdaten und Sitzung geloescht, Dienst angehalten.'); }
        else { $ld_fehler[] = ld_e(ld_t('ZUGANG.M_FEHL')); }
        if ($ld_rc !== 0) { $ld_fehler[] = sprintf(ld_e(ld_t('ZUGANG.M_STOP_FEHL')), ld_e(ld_kuerzen($ld_aus, 300))); }
    }
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && isset($_POST['dienst'])) {
    $ld_was = is_string($_POST['dienst']) ? $_POST['dienst'] : '';
    if (!in_array($ld_was, array('start', 'stop', 'restart'), true)) {
        $ld_fehler[] = ld_e(ld_t('ZUGANG.F_FORM'));
    } elseif ($ld_was !== 'stop' && !ld_zugang_da()) {
        $ld_fehler[] = ld_e(ld_t('ZUGANG.F_ERST_ZUGANG'));
    } else {
        list($ld_rc, $ld_aus) = ld_dienst_sh($ld_was);
        if ($ld_rc === 0) { $ld_ok[] = ld_e(ld_t($ld_was === 'stop' ? 'ZUGANG.M_ANGEHALTEN' : 'ZUGANG.M_GESTARTET')); }
        else { $ld_fehler[] = sprintf(ld_e(ld_t($ld_was === 'stop' ? 'ZUGANG.M_STOP_FEHL' : 'ZUGANG.M_START_FEHL')), ld_e(ld_kuerzen($ld_aus, 300))); }
        ld_log('Dienst ' . $ld_was . ' ueber die Oberflaeche: Rueckgabe ' . $ld_rc);
    }
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && isset($_POST['liste_neu'])) {
    $ld_r = ld_dienst_auftrag(array('kennung' => '', 'befehl' => 'abruf', 'quelle' => 'web'));
    if ((int) $ld_r['ok'] === 1) { $ld_ok[] = ld_e(ld_t('ZUGANG.M_LISTE')); } else { $ld_fehler[] = ld_e((string) $ld_r['text']); }
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && isset($_POST['maeher_neu'])) {
    $ld_ken = is_string($_POST['maeher_neu']) ? $_POST['maeher_neu'] : '';
    $ld_da = ld_dienst_stand();
    $ld_neu = $ld_cfg;
    $ld_neu['mowers'][] = array('name' => !empty($ld_da['maeher'][$ld_ken]['name']) ? ld_kuerzen((string) $ld_da['maeher'][$ld_ken]['name'], 40) : '', 'kennung' => $ld_ken);
    list($ld_wert, $ld_l) = ld_wert_pruefen('mowers', $ld_neu['mowers']);
    if (!isset($ld_da['maeher'][$ld_ken])) { $ld_l[] = ld_mangel('', 'mowers', ld_e(ld_t('ZUGANG.F_NICHT_IM_KONTO'))); }
    if ($ld_l) {
        foreach ($ld_l as $ld_x) { $ld_fehler[] = $ld_x['text']; }
    } else {
        $ld_neu['mowers'] = $ld_wert;
        if (ld_config_speichern($ld_neu)) { $ld_cfg = ld_config(); $ld_ok[] = ld_e(ld_t('ZUGANG.M_UEBERNOMMEN')); }
        else { $ld_fehler[] = sprintf(ld_t('TEXT.FEHLER_SCHREIBEN'), ld_e($ld_cfgfile)); }
    }
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && isset($_POST['clearlog'])) {
    if (!is_dir(dirname($ld_logfile))) { @mkdir(dirname($ld_logfile), 0775, true); }
    if (@file_put_contents($ld_logfile, '[' . date('Y-m-d H:i:s') . "] Protokoll geleert (Admin-Oberflaeche)\n") === false) {
        $ld_fehler[] = sprintf(ld_t('TEXT.LOG_NICHT_GELEERT'), ld_e($ld_logfile));
    } else {
        $ld_ok[] = ld_t('TEXT.LOG_GELEERT');
    }
    $ld_tab = 'tab-log';
}

if ($ld_ist_post && isset($_POST['bladereset'])) {
    $ld_br = is_string($_POST['bladereset']) ? trim($_POST['bladereset']) : '';
    if (preg_match('/^[1-9]\z/', $ld_br) !== 1) {
        $ld_fehler[] = sprintf(ld_t('TEXT.MESSER_NICHT_EINGERICHTET'), htmlspecialchars(ld_kuerzen($ld_br, 10), ENT_QUOTES, 'UTF-8'));
    } else {
        $ld_bgrund = '';
        $ld_btext = '';
        if (ld_blade_reset((int) $ld_br, $ld_bgrund, $ld_btext)) {
            $ld_ok[] = ld_t('TEXT.MESSER_QUITTIERT');
            $ld_cfg = ld_config();
        } elseif ($ld_bgrund === 'nicht_erreichbar') {
            $ld_fehler[] = sprintf(ld_t('TEXT.MESSER_NICHT_ERREICHBAR'), ld_e($ld_btext));
        } elseif ($ld_bgrund === 'stunden_fehlt') {
            $ld_fehler[] = ld_t('TEXT.MESSER_STUNDEN_FEHLT');
        } elseif ($ld_bgrund === 'nicht_eingerichtet') {
            $ld_fehler[] = sprintf(ld_t('TEXT.MESSER_NICHT_EINGERICHTET'), (int) $ld_br);
        } else {
            $ld_fehler[] = ld_t('TEXT.SICH_SCHREIBFEHLER');
        }
    }
    $ld_tab = 'tab-settings';
}

if ($ld_ist_post && isset($_POST['token_neu'])) {
    $ld_cfg['aktionstoken'] = ld_token_erzeugen();
    if (ld_config_speichern($ld_cfg)) {
        $ld_fmt = ld_formtoken();
        $ld_ok[] = ld_t('TEXT.TOKEN_NEU_OK');
        ld_log('Ein neues Aktionstoken wurde erzeugt.');
    } else {
        $ld_fehler[] = sprintf(ld_t('TEXT.FEHLER_SCHREIBEN'), ld_e($ld_cfgfile));
    }
    $ld_tab = 'tab-loxone';
}

if ($ld_ist_post && isset($_POST['tts_test'])) {
    $ld_ak = ld_ansage_k();
    $ld_ar = ansage_testansage(ld_ansage_vor_ort(), $ld_ak);
    ld_log('Testansage: ' . ansage_kurz($ld_ar));
    if ($ld_ar['stand'] === 1) {
        $ld_ok[] = sprintf(ld_t('TEXT.TESTANSAGE_OK'), ld_e((string) $ld_ar['art']));

        if ($ld_ar['art'] === 'cc4lox' && $ld_ar['zeile'] !== '') {
            $ld_ok[] = sprintf(ld_t('TEXT.TESTANSAGE_ANTWORT'), ld_e($ld_ar['zeile']));
        }
    } elseif ($ld_ar['stand'] === -1) {
        $ld_warn[] = sprintf(ld_t('TEXT.TESTANSAGE_NICHTS'), ld_e(ansage_kennung_text($ld_ar['kennung'], $ld_ak)));
    } else {
        $ld_fehler[] = sprintf(ld_t('TEXT.TESTANSAGE_FEHL'), ld_e(ansage_kennung_text($ld_ar['kennung'], $ld_ak)));
    }
    $ld_tab = 'tab-test';
}

if ($ld_ist_post && isset($_POST['meld_test'])) {
    list($meld_ok, $meld_satz) = ld_meld_test();
    if ($meld_ok) { $ld_ok[] = ld_e($meld_satz); } else { $ld_fehler[] = ld_e($meld_satz); }
    $ld_tab = 'tab-test';
}
if ($ld_ist_post && (isset($_POST['ansage_test']) || isset($_POST['ansage_test_ziel']))) {
    $ld_tk = ld_ansage_k();
    $ld_tnur = (isset($_POST['ansage_test_ziel']) && ld_mit_zielen()) ? ansage_test_ziel($_POST) : 0;
    if (isset($_POST['ansage_test_ziel']) && $ld_tnur === 0) {
        $ld_tr = array('stand' => 0, 'kennung' => 'ZIEL_UNBEKANNT|-', 'art' => '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    } elseif ($ld_tnur >= 1) {
        $ld_tr = ansage_testansage(ld_ansage_vor_ort(), $ld_tk, $ld_tnur);
    } else {
        $ld_tr = ansage_testansage(ld_ansage_vor_ort(), $ld_tk);
    }
    ld_log('Testansage' . ($ld_tnur >= 1 ? ' an Ziel ' . $ld_tnur : '') . ': ' . ansage_kurz($ld_tr));
    if ($ld_tr['stand'] === 1) {
        $ld_ok[] = sprintf(ld_t('TEXT.TESTANSAGE_OK'), ld_e((string) $ld_tr['art']));
        if ($ld_tr['art'] === 'cc4lox' && $ld_tr['zeile'] !== '') {
            $ld_ok[] = sprintf(ld_t('TEXT.TESTANSAGE_ANTWORT'), ld_e($ld_tr['zeile']));
        }
    } elseif ($ld_tr['stand'] === -1) {
        $ld_warn[] = sprintf(ld_t('TEXT.TESTANSAGE_NICHTS'), ld_e(ansage_kennung_text($ld_tr['kennung'], $ld_tk)));
    } else {
        $ld_fehler[] = sprintf(ld_t('TEXT.TESTANSAGE_FEHL'), ld_e(ansage_kennung_text($ld_tr['kennung'], $ld_tk)));
    }
    $ld_tab = 'tab-test';
}

if ($ld_ist_post && isset($_POST['mqtt_save'])) {
    ld_nennform('formular');
    $ld_neu = $ld_cfg;
    $ld_neu['mqtt_enabled'] = isset($_POST['mqtt_enabled']) ? 1 : 0;

    $ld_neu['befehle_mqtt_ein'] = isset($_POST['befehle_mqtt_ein']) ? 1 : 0;

    list($ld_wert, $ld_l) = ld_wert_pruefen('mqtt_topic', isset($_POST['mqtt_topic']) ? $_POST['mqtt_topic'] : '');

    if (!$ld_l && hb_bereich($ld_wert) !== '' && $ld_wert !== (string) $ld_cfg['mqtt_topic']) {

        $ld_l = array(ld_mangel('mqtt_topic', 'mqtt_topic',
            sprintf(ld_e(ld_t('HAUSBEREICH.FEHLER')), ld_e($ld_wert), ld_e(hb_bereich($ld_wert)))));
    }
    if ($ld_l) {
        $ld_fehler[] = ld_t('TEXT.NICHTS_GESPEICHERT');
        $ld_falsch = array();
        foreach ($ld_l as $ld_e) { $ld_fehler[] = $ld_e['text']; $ld_falsch[] = $ld_e['feld']; }
        $ld_eingaben = ld_eingaben_sammeln('mqtt', $ld_falsch);
        ld_log('MQTT-Einstellungen beanstandet - es wurde nichts gespeichert.');
    } else {
        $ld_neu['mqtt_topic'] = $ld_wert;
        $ld_alt_cfg = $ld_cfg;
        if (ld_config_speichern($ld_neu)) {
            $ld_cfg = ld_config();
            $ld_ok[] = ld_t('TEXT.KONFIGURATION_GESPEICHERT');
            $ld_r = ld_mqtt_nach_aenderung($ld_alt_cfg, $ld_cfg);
            foreach ($ld_r['ok'] as $ld_m) { $ld_ok[] = $ld_m; }
            foreach ($ld_r['fehler'] as $ld_m) { $ld_fehler[] = $ld_m; }

            list($ld_bbs, $ld_bbt) = ld_bruecke_schalten();
            if ($ld_bbs === 'ein') { $ld_ok[] = ld_t('BEFEHL.M_EIN'); }
            elseif ($ld_bbs === 'aus') { $ld_ok[] = ld_t('BEFEHL.M_AUS'); }
            elseif ($ld_bbs === 'start_fehl') { $ld_warn[] = sprintf(ld_t('BEFEHL.M_START_FEHL'), ld_e(ld_kuerzen($ld_bbt, 200))); }
            elseif ($ld_bbs === 'stop_fehl') { $ld_fehler[] = sprintf(ld_t('BEFEHL.M_STOP_FEHL'), ld_e(ld_kuerzen($ld_bbt, 200))); }
        } else {
            $ld_fehler[] = sprintf(ld_t('TEXT.FEHLER_SCHREIBEN'), ld_e($ld_cfgfile));
        }
    }
    $ld_tab = 'tab-mqtt';
}

if ($ld_ist_post && isset($_POST['save']) && !isset($_POST['meld_test'])) {
    ld_nennform('formular');

    $ld_neu = $ld_cfg;
    $ld_mangel = array();

    $ld_alt  = is_array($ld_cfg['mowers']) ? array_values($ld_cfg['mowers']) : array();
    $ld_liste = array();
    $ld_zeigt = array_values(ld_lade_verwendet($ld_cfg)['mowers']);
    $ld_bleibt = array();
    $ld_gleich = ld_maeher_unveraendert($ld_zeigt);
    for ($ld_i = 0; $ld_i < ld_max_maeher() && !$ld_gleich; $ld_i++) {
        if (ld_post_zelle('m_del', $ld_i) !== '' && isset($ld_alt[$ld_i])) { continue; }
        $ld_z = array();
        foreach (array('m_name' => 'name', 'm_kennung' => 'kennung', 'm_bhours' => 'blade_hours', 'm_bbase' => 'blade_base') as $ld_f => $ld_k) {
            $ld_v = ld_post_zelle($ld_f, $ld_i);
            $ld_z[$ld_k] = ($ld_v === null) ? array() : $ld_v;
        }
        $ld_ken = is_string($ld_z['kennung']) ? trim($ld_z['kennung']) : 'x';
        if ($ld_ken === '') {
            if (isset($ld_alt[$ld_i]) && is_array($ld_alt[$ld_i])) {

                $ld_mangel[] = ld_mangel('m_kennung[' . $ld_i . ']', 'mowers.' . ($ld_i + 1) . '.kennung',
                                         sprintf(ld_t('TEXT.MAEHER_KENNUNG_LEER'), $ld_i + 1));
            } else {

                foreach (array('name', 'blade_hours', 'blade_base') as $ld_k) {
                    if (!is_string($ld_z[$ld_k]) || trim($ld_z[$ld_k]) !== '') {
                        $ld_mangel[] = ld_mangel('m_kennung[' . $ld_i . ']', 'mowers.' . ($ld_i + 1) . '.kennung',
                                                 ld_t('TEXT.MAEHER_KENNUNG_FEHLT'));
                        break;
                    }
                }
            }
            continue;
        }

        foreach (array('blade_hours', 'blade_base') as $ld_k) {
            if (isset($ld_alt[$ld_i][$ld_k], $ld_zeigt[$ld_i][$ld_k]) && $ld_z[$ld_k] === (string) $ld_zeigt[$ld_i][$ld_k]
                && !sicherung_lade_gleich($ld_alt[$ld_i][$ld_k], $ld_zeigt[$ld_i][$ld_k])) { $ld_bleibt[count($ld_liste)][$ld_k] = $ld_alt[$ld_i][$ld_k]; }
            if (is_string($ld_z[$ld_k]) && trim($ld_z[$ld_k]) === '') { unset($ld_z[$ld_k]); }
        }
        $ld_z['_zeile'] = $ld_i;
        $ld_liste[] = $ld_z;
    }

    list($ld_wert, $ld_l) = $ld_gleich ? array($ld_cfg['mowers'], array()) : ld_wert_pruefen('mowers', $ld_liste);
    if ($ld_l) { $ld_mangel = array_merge($ld_mangel, $ld_l); } else { $ld_neu['mowers'] = $ld_bleibt ? array_replace_recursive($ld_wert, $ld_bleibt) : $ld_wert; }

    foreach (array('blade_hours', 'blade_base') as $ld_k) {
        list($ld_wert, $ld_l) = ld_wert_pruefen($ld_k, isset($_POST[$ld_k]) ? $_POST[$ld_k] : '');
        if ($ld_l) { $ld_mangel = array_merge($ld_mangel, $ld_l); } else { $ld_neu[$ld_k] = $ld_wert; }
    }

    foreach (array('stat_ein', 'steuern_ein', 'messer_cloud') as $ld_k) { $ld_neu[$ld_k] = isset($_POST[$ld_k]) ? 1 : 0; }
    $ld_neu['notify'] = array('audio' => isset($_POST['notify_audio']) ? 1 : 0, 'push' => isset($_POST['notify_push']) ? 1 : 0);
    foreach (ld_anlass_namen() as $ld_k) { $ld_neu['notify'][$ld_k] = isset($_POST['n_' . $ld_k]) ? 1 : 0; }

    $ld_tmangel = array();
    $ld_tbean = array();
    $ld_thinw = array();
    $ld_tts_neu = ansage_formular_lesen($_POST, $ld_cfg['tts'], $ld_tmangel, $ld_tbean,
        ld_ansage_opt() + array('ziele' => ld_mit_zielen(), 'token_vor_ort' => true, 'aus_gewinnt' => true), ld_ansage_k(), $ld_thinw);
    list($ld_neu['ansage_regeln']) = ansage_regeln_formular($_POST, ld_ansage_regeln(), array(), $ld_tmangel, $ld_tbean, ld_ansage_k());

    $ld_mm = array();
    $ld_mb = array();
    $ld_neu['meldung'] = meld_formular_lesen($_POST, isset($ld_cfg['meldung']) ? $ld_cfg['meldung'] : null, ld_meld_anlaesse(), $ld_mm, $ld_mb, ld_meld_k(), ld_meld_haken_vorgabe());
    foreach ($ld_mm as $ld_x) { $ld_mangel[] = ld_mangel('', 'meldung', ld_e($ld_x['text'])); }
    foreach ($ld_mb as $ld_x) { $ld_tbean[] = $ld_x; }

    $ld_neu['ansage_token_herkunft'] = ansage_token_herkunft_formular($_POST, isset($ld_neu['ansage_token_herkunft']) ? $ld_neu['ansage_token_herkunft'] : array(), ld_ansage_opt());

    if (!in_array('tts_zones', $ld_tbean, true) && is_string($ld_tts_neu['zones']) && trim($ld_tts_neu['zones']) === '') {
        $ld_tmangel[] = array('kennung' => 'ZONEN_LEER', 'text' => sprintf(ld_t('TEXT.SICH_LEER_FELD'), ld_t('TEXT.ZONEN')));
        $ld_tbean[] = 'tts_zones';
    }
    foreach ($ld_tmangel as $ld_tm) {
        $ld_mangel[] = ld_mangel('', 'tts', ld_e(ld_t('TEXT.SPRACHAUSGABE') . ': ' . $ld_tm['text']));
    }
    if (!$ld_tmangel) { $ld_neu['tts'] = $ld_tts_neu; }

    if ($ld_mangel) {

        $ld_fehler[] = ld_t('TEXT.NICHTS_GESPEICHERT');
        $ld_falsch = array();
        foreach ($ld_mangel as $ld_e) { $ld_fehler[] = $ld_e['text']; $ld_falsch[] = $ld_e['feld']; }
        foreach ($ld_tbean as $ld_b) { $ld_falsch[] = $ld_b; }
        $ld_eingaben = ld_eingaben_sammeln('einst', $ld_falsch);
        ld_log('Einstellungen beanstandet (' . count($ld_mangel) . ') - es wurde nichts gespeichert.');
    } elseif (ld_config_speichern($ld_neu)) {
        $ld_cfg = ld_config();
        $ld_ok[] = ld_e(ld_t('TEXT.KONFIGURATION_GESPEICHERT'));
        foreach ($ld_thinw as $ld_th) { $ld_warn[] = $ld_th['text']; }
    } else {
        $ld_fehler[] = sprintf(ld_t('TEXT.FEHLER_SCHREIBEN'), ld_e($ld_cfgfile));
    }
    $ld_tab = 'tab-settings';
}
ld_nennform('datei');

if ($ld_war_post) {
    if (ld_flash_schreiben(array('tab' => $ld_tab, 'ok' => $ld_ok, 'warn' => $ld_warn,
                                 'fehler' => $ld_fehler, 'eingaben' => $ld_eingaben))) {
        header('Location: index.php?form=' . substr($ld_tab, 4), true, 303);
        exit;
    }

    ld_log('Die Einmalmeldung liess sich nicht schreiben (' . $ld_p['flash'] . ') - Ergebnis ohne Umleitung gezeigt.');
} else {
    $ld_flash = ld_flash_lesen();
    if (is_array($ld_flash)) {
        foreach (array('ok' => 'ld_ok', 'warn' => 'ld_warn', 'fehler' => 'ld_fehler') as $ld_k => $ld_v) {
            if (isset($ld_flash[$ld_k]) && is_array($ld_flash[$ld_k])) {
                foreach ($ld_flash[$ld_k] as $ld_m) { if (is_string($ld_m)) { ${$ld_v}[] = $ld_m; } }
            }
        }
        if (isset($ld_flash['eingaben']['formular'], $ld_flash['eingaben']['werte'], $ld_flash['eingaben']['falsch'])
            && is_array($ld_flash['eingaben']['werte']) && is_array($ld_flash['eingaben']['falsch'])) {
            $ld_eingaben = $ld_flash['eingaben'];
        }
        if (!isset($_GET['form']) && isset($ld_flash['tab']) && is_string($ld_flash['tab'])
            && preg_match($ld_muster, $ld_flash['tab'])) {
            $ld_tab = $ld_flash['tab'];
        }
    }
}

function ld_x2($formular)
{
    global $ld_eingaben;
    return is_array($ld_eingaben) && isset($ld_eingaben['formular']) && $ld_eingaben['formular'] === $formular;
}
function ld_wert($formular, $feld, $gespeichert)
{
    global $ld_eingaben;
    if (ld_x2($formular)) {
        return isset($ld_eingaben['werte'][$feld]) && is_string($ld_eingaben['werte'][$feld])
            ? $ld_eingaben['werte'][$feld] : '';
    }
    return (string) $gespeichert;
}
function ld_haken($formular, $feld, $gespeichert)
{
    global $ld_eingaben;
    if (ld_x2($formular)) { return isset($ld_eingaben['werte'][$feld]); }
    return !empty($gespeichert);
}

function ld_falsch($feld)
{
    global $ld_eingaben;
    return (is_array($ld_eingaben) && isset($ld_eingaben['falsch']) && is_array($ld_eingaben['falsch'])
            && in_array($feld, $ld_eingaben['falsch'], true)) ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

$ld_notify = is_array($ld_cfg['notify']) ? $ld_cfg['notify'] : array();
list($ld_tts) = ansage_vervollstaendigen(is_array($ld_cfg['tts']) ? $ld_cfg['tts'] : array(), 'musicserver');

$ld_sich_mangel = ld_sicherung_mangel();
$ld_list = ld_mowers();
$ld_states = array();
$ld_dienst = ld_dienst_stand();
$ld_lebt = ld_dienst_lebt($ld_dienst);
foreach ($ld_list as $ld_k => $ld_r) { $ld_states[$ld_k] = ld_state($ld_k, $ld_dienst); }
$ld_loglines = array();
if (is_file($ld_logfile)) {

    $ld_loglines = array_reverse(ld_log_tail($ld_logfile, 300));
}
$ld_lauf   = ld_lauf_lesen();
$ld_stat   = ld_stat_lesen();
$ld_fehlerliste = ld_fehler_liste();
$ld_felder = ld_felder();
$ld_themen = ld_themen();

$ld_frame = class_exists('LBWeb', false);
require_once __DIR__ . '/fassung.php';
if ($ld_frame) { LBWeb::lbheader(plugin_kopftitel('Mähroboter (Worx)', __DIR__), 'https://wiki.loxberry.de/', 'help.html'); }
$ld_host = ld_e(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '<loxberry-ip>');

?>
<style>
/* Hausstandard: eigener Behaelter, kein Schattenwurf, Reiter im Fluss */
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3, .sm-h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-wrap label { display: block; font-weight: 600; font-size: 0.88em; color: #555; margin: 10px 0 4px; }
.sm-wrap input[type=text], .sm-wrap input[type=password], .sm-wrap input[type=number], .sm-wrap select, .sm-wrap textarea {
  width: 100%; padding: 8px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 0.95em; box-sizing: border-box; }
.sm-wrap input[type=checkbox] { width: 17px; height: 17px; margin: 0; vertical-align: middle; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-row { display: flex; gap: 12px; flex-wrap: wrap; }
.sm-row > div { flex: 1; min-width: 150px; }
.sm-row > div > label:not([style]) { min-height: 2.6em; display: flex; align-items: flex-end; }
.sm-alert { border-radius: 8px; padding: 10px 14px; margin: 12px 0; }
.sm-ok { background: #e8f5e9; border: 1px solid #a5d6a7; }
.sm-err { background: #ffebee; border: 1px solid #ef9a9a; }
.sm-warn { background: #fff8e1; border: 1px solid #ffe082; }
.sm-info { background: #e3f2fd; border: 1px solid #90caf9; font-size: 0.9em; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-small { font-size: 0.82em; color: #666; margin-top: 3px; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
.sm-aus { color: #b00000; font-weight: 700; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0; padding: 9px 18px; cursor: pointer; font-size: 0.95em; color: #444 !important; text-decoration: none !important; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-log { background: #1e1e1e; color: #d4d4d4; font-family: Consolas, "Courier New", monospace; font-size: 0.82em; padding: 12px; border-radius: 8px; max-height: 480px; overflow: auto; white-space: pre-wrap; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
.sm-pruef td:first-child { width: 42px; text-align: center; font-size: 1.1em; }
.sm-wrap .sm-beanstandet { border: 2px solid #c62828 !important; background: #fff5f5 !important; }
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
</style>
<div class="sm-wrap">

<?php foreach ($ld_ok as $ld_m) { ?><div class="sm-alert sm-ok"><?php echo $ld_m; ?></div><?php } ?>
<?php foreach ($ld_warn as $ld_m) { ?><div class="sm-alert sm-warn"><?php echo $ld_m; ?></div><?php } ?>
<?php if ($ld_fehler) { ?>
<div class="sm-alert sm-err"><b><?php echo ld_e(ld_t('TEXT.FEHLER_4')); ?></b>
<ul style="margin:6px 0 0 18px;padding:0;">
<?php foreach ($ld_fehler as $ld_f) { ?><li><?php echo $ld_f; ?></li><?php } ?>
</ul></div>
<?php } ?>

<?php
$ld_lade = ld_lade_beanstandungen($ld_cfg);
ld_lade_melden($ld_lade);
echo sicherung_lade_kasten(ld_lade_b(true), $ld_lade, ld_fmt_feld() . '<input data-role="none" type="hidden" name="activetab" value="' . ld_e($ld_tab) . '">'); ?>

<?php if (!$ld_list) { ?>
<div class="sm-alert sm-info"><b><?php echo ld_e(ld_t('TEXT.NOCH_KEIN_MHER_EINGERICHTET')); ?></b> <?php echo ld_e(ld_t('TEXT.EINRICHTEN_HINWEIS')); ?></div>
<?php } ?>

<?php
$ld_kerr = 0;
foreach ($ld_states as $ld_ks) { if (!empty($ld_ks['ok'])) { $ld_kerr++; } }
$ld_kalt = $ld_lauf['ts'] > 0 ? time() - (int) $ld_lauf['ts'] : -1; ?>
<table class="sm-tbl" style="max-width:620px">
<tr><th><?php echo ld_e(ld_t('TEXT.EIGENSCHAFT')); ?></th><th><?php echo ld_e(ld_t('TEXT.WERT')); ?></th></tr>
<tr><td><?php echo ld_e(ld_t('ZUGANG.DIENST')); ?></td>
    <td class="<?php echo $ld_lebt ? 'sm-an' : (ld_dienst_soll() ? 'sm-aus' : ''); ?>"><?php echo ld_e(ld_t($ld_lebt ? 'ZUGANG.LAEUFT' : (ld_dienst_soll() ? 'ZUGANG.STEHT' : 'ZUGANG.AUS'))); ?></td></tr>
<?php list($ld_cs, $ld_ct) = ld_cloud_zeile($ld_dienst); ?>
<tr><td><?php echo ld_e(ld_t('ZUGANG.CLOUD_KURZ')); ?></td>
    <td class="<?php echo $ld_cs === 1 ? 'sm-an' : ($ld_cs === 0 ? 'sm-aus' : ''); ?>"><?php echo $ld_ct; ?></td></tr>
<tr><td><?php echo ld_e(ld_t('TEXT.KOPF_LETZTER_LAUF')); ?></td>
    <td><?php echo $ld_kalt < 0 ? ld_e(ld_t('TEXT.KOPF_NOCH_KEIN_LAUF'))
        : ld_e(date('d.m.Y H:i:s', (int) $ld_lauf['ts'])
               . ($ld_kalt >= 0 && $ld_kalt < 3600 ? ' ' . sprintf(ld_t('TEXT.KOPF_VOR_S'), $ld_kalt) : '')); ?></td></tr>
<tr><td><?php echo ld_e(ld_t('TEXT.NENN_MAEHER')); ?></td>
    <td<?php echo $ld_list ? ' class="' . ($ld_kerr === count($ld_list) ? 'sm-an' : 'sm-aus') . '"' : ''; ?>><?php
        echo ld_e(sprintf(ld_t('TEXT.KOPF_MAEHER_ZAHL'), count($ld_list), $ld_kerr)); ?></td></tr>
<tr><td><?php echo ld_e(ld_t('TEXT.KOPF_MQTT')); ?></td>
    <td><?php echo ld_e(!empty($ld_cfg['mqtt_enabled']) ? ld_t('TEXT.KOPF_EIN') : ld_t('TEXT.AUS')); ?></td></tr>
</table>

<?php foreach ($ld_states as $ld_k => $ld_s) { $ld_v = !empty($ld_s['ok']) ? $ld_s : (isset($ld_s['letzt']) ? $ld_s['letzt'] : null); ?>
<h3 class="sm-h3"><?php echo ld_e($ld_s['name']); ?></h3>
<?php if (empty($ld_s['ok'])) { ?>
<div class="sm-warnung"><b><?php echo ld_e(ld_t('TEXT.KEINE_VERBINDUNG')); ?></b> <?php echo ld_e(ld_state_text($ld_s)); ?><?php
    echo $ld_v !== null ? ' ' . ld_e(sprintf(ld_t('TEXT.K_ALTER_STAND'), date('d.m.Y H:i', (int) $ld_s['ts']))) : ''; ?></div>
<?php } ?>
<?php if ($ld_v !== null) { ?>
<div class="sm-kacheln"<?php echo empty($ld_s['ok']) ? ' style="opacity:.55"' : ''; ?>>
  <div class="sm-kachel"><b><?php echo ld_e(ld_state_text($ld_v)); ?></b><?php echo ld_e(ld_t('TEXT.K_ZUSTAND')); ?></div>
  <div class="sm-kachel"><b><?php echo $ld_v['batterie'] >= 0 ? (int) $ld_v['batterie'] . '&nbsp;%' : '&ndash;'; ?></b><?php echo ld_e(ld_t('TEXT.K_AKKU')); ?></div>
  <div class="sm-kachel"><b><?php echo $ld_v['modus'] >= 0 ? ld_e(ld_t('MODUS.M' . (int) $ld_v['modus'])) : '&ndash;'; ?></b><?php echo ld_e(ld_t('TEXT.K_MODUS')); ?></div>
  <div class="sm-kachel"><b><?php echo $ld_v['stunden'] >= 0 ? (int) $ld_v['stunden'] . '&nbsp;h' : '&ndash;'; ?></b><?php echo ld_e(ld_t('TEXT.K_STUNDEN')); ?></div>
  <div class="sm-kachel"><b><?php echo $ld_v['messer_rest'] >= 0 ? (int) $ld_v['messer_rest'] . '&nbsp;h' : '&ndash;'; ?></b><?php echo ld_e(ld_t('TEXT.K_MESSER')); ?></div>
  <div class="sm-kachel"><b><?php echo $ld_v['akkutemp'] > -999 ? ld_e($ld_v['akkutemp']) . '&nbsp;&deg;C' : '&ndash;'; ?></b><?php echo ld_e(ld_t('BILD.AKKUTEMP')); ?></div>
  <div class="sm-kachel"><b><?php echo $ld_v['wlan'] > -999 ? (int) $ld_v['wlan'] . '&nbsp;dBm' : '&ndash;'; ?></b><?php echo ld_e(ld_t('TEXT.K_WLAN')); ?></div>
<?php if ($ld_v['regen'] >= 0) { ?>
  <div class="sm-kachel"><b><?php echo ld_e(ld_t($ld_v['regen'] === 1 ? 'TEXT.JA' : 'TEXT.NEIN')); ?></b><?php echo ld_e(ld_t('BILD.REGEN')); ?></div>
<?php } ?>
<?php if ($ld_v['zone'] > 0) { ?>
  <div class="sm-kachel"><b><?php echo (int) $ld_v['zone']; ?></b><?php echo ld_e(ld_t('BILD.ZONE')); ?></div>
<?php } ?>
</div>
<?php if ($ld_v['fehler'] > 0) { ?>
<div class="sm-warnung"><b><?php echo sprintf(ld_e(ld_t('TEXT.K_FEHLER')), (int) $ld_v['fehler']); ?></b> <?php echo ld_e($ld_v['lfehler'] > 0 ? ld_lfehler_text($ld_v['lfehler'], ld_sprache()) : ld_lstatus_text($ld_v['lcode'], ld_sprache())); ?></div>
<?php } ?>
<?php if ($ld_v['messer_warn'] === 1) { ?>
<div class="sm-warnung"><?php echo ld_e(ld_t('TEXT.K_MESSER_FAELLIG')); ?></div>
<?php } ?>
<?php if ($ld_v['fehlt']) { ?>
<div class="sm-hilfe"><?php echo ld_e(sprintf(ld_t('TEXT.K_FEHLT'), implode(', ', $ld_v['fehlt']))); ?></div>
<?php } ?>
<?php } ?>
<?php } ?>

<div class="sm-tabs">
	<a class="sm-tab<?php echo $ld_tab === 'tab-settings' ? ' sm-active' : ''; ?>" data-ziel="tab-settings"
	   href="index.php?form=settings"><?php echo ld_e($ld_reiter['tab-settings']); ?></a>
	<a class="sm-tab<?php echo $ld_tab === 'tab-schaubild' ? ' sm-active' : ''; ?>" data-ziel="tab-schaubild"
	   href="index.php?form=schaubild"><?php echo ld_e($ld_reiter['tab-schaubild']); ?></a>
	<a class="sm-tab<?php echo $ld_tab === 'tab-mqtt' ? ' sm-active' : ''; ?>" data-ziel="tab-mqtt"
	   href="index.php?form=mqtt"><?php echo ld_e($ld_reiter['tab-mqtt']); ?></a>
	<a class="sm-tab<?php echo $ld_tab === 'tab-loxone' ? ' sm-active' : ''; ?>" data-ziel="tab-loxone"
	   href="index.php?form=loxone"><?php echo ld_e($ld_reiter['tab-loxone']); ?></a>
	<a class="sm-tab<?php echo $ld_tab === 'tab-test' ? ' sm-active' : ''; ?>" data-ziel="tab-test"
	   href="index.php?form=test"><?php echo ld_e($ld_reiter['tab-test']); ?></a>
	<a class="sm-tab<?php echo $ld_tab === 'tab-log' ? ' sm-active' : ''; ?>" data-ziel="tab-log"
	   href="index.php?form=log"><?php echo ld_e($ld_reiter['tab-log']); ?></a>
</div>

<!-- ================= Einstellungen ================= -->
<div class="sm-seite<?php echo $ld_tab === 'tab-settings' ? ' sm-active' : ''; ?>" id="tab-settings">
<div class="sm-hinweis"><?php echo ld_t('TEXT.WAS_IST_DAS'); ?></div>
<?php
$ld_zug = ld_zugang_lesen();
$ld_zahl = ld_zaehler();
$ld_clouds = ld_schnittstelle()['clouds'];
$ld_cl = ld_wert('zugang', 'cloud', $ld_zug['cloud']); ?>
<h2><?php echo ld_e(ld_t('ZUGANG.TITEL')); ?></h2>
<div class="sm-hinweis"><?php echo ld_t('ZUGANG.HINWEIS'); ?></div>
<form action="index.php" method="post" autocomplete="off">
<?php echo ld_fmt_feld(); ?>
<input data-role="none" type="hidden" name="zugang_save" value="1">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-row">
    <div>
        <label for="ld_cloud"><?php echo ld_e(ld_t('ZUGANG.CLOUD')); ?></label>
        <select data-role="none" id="ld_cloud" name="cloud"<?php echo ld_falsch('cloud'); ?>>
<?php foreach ($ld_clouds as $ld_ck => $ld_cv) { ?>
            <option value="<?php echo ld_e($ld_ck); ?>"<?php echo $ld_ck === $ld_cl ? ' selected' : ''; ?>><?php echo ld_e(ld_t('ZUGANG.C_' . strtoupper($ld_ck))); ?></option>
<?php } ?>
        </select>
    </div>
    <div>
        <label for="ld_email"><?php echo ld_e(ld_t('ZUGANG.EMAIL')); ?></label>
        <input data-role="none" type="text" id="ld_email" name="email" autocomplete="off"<?php echo ld_falsch('email'); ?> value="<?php echo ld_e(ld_wert('zugang', 'email', $ld_zug['email'])); ?>">
    </div>
    <div>
        <label for="ld_passwort"><?php echo ld_e(ld_t('ZUGANG.PASSWORT')); ?></label>
        <input data-role="none" type="password" id="ld_passwort" name="passwort" autocomplete="new-password"<?php echo ld_falsch('passwort'); ?> value="" placeholder="<?php echo $ld_zug['passwort'] !== '' ? ld_e(ld_t('TEXT.PH_GESPEICHERT')) : ''; ?>">
    </div>
</div>
<div class="sm-row">
<?php foreach (array('abruf_min', 'abfrage_min', 'grenze_abrufe', 'grenze_befehle') as $ld_k) { $ld_g = ld_grenzen()[$ld_k]; ?>
    <div>
        <label for="ld_<?php echo $ld_k; ?>"><?php echo ld_e(ld_t('ZUGANG.' . strtoupper($ld_k))); ?></label>
        <input data-role="none" type="number" id="ld_<?php echo $ld_k; ?>" name="<?php echo $ld_k; ?>"<?php echo ld_falsch($ld_k); ?> value="<?php echo ld_e(ld_wert('zugang', $ld_k, (int) $ld_cfg[$ld_k])); ?>" min="<?php echo (int) $ld_g[0]; ?>" max="<?php echo (int) $ld_g[1]; ?>">
        <div class="sm-small"><?php echo ld_e(ld_t('ZUGANG.' . strtoupper($ld_k) . '_H')); ?></div>
    </div>
<?php } ?>
</div>
<div class="sm-hilfe"><?php echo ld_t('ZUGANG.GRENZEN_H'); ?></div>
<table class="sm-tbl" style="max-width:620px">
<tr><th><?php echo ld_e(ld_t('ZUGANG.HEUTE')); ?></th><th><?php echo ld_e(ld_t('TEXT.WERT')); ?></th></tr>
<tr><td><?php echo ld_e(ld_t('ZUGANG.Z_ABRUFE')); ?></td><td><?php echo (int) $ld_zahl['abrufe'] . ' / ' . (int) $ld_cfg['grenze_abrufe']; ?></td></tr>
<tr><td><?php echo ld_e(ld_t('ZUGANG.Z_ANMELDUNGEN')); ?></td><td><?php echo (int) $ld_zahl['anmeldungen']; ?></td></tr>
<tr><td><?php echo ld_e(ld_t('ZUGANG.Z_VERBINDUNGEN')); ?></td><td><?php echo (int) $ld_zahl['verbindungen']; ?></td></tr>
<?php foreach ($ld_list ? $ld_list : array() as $ld_n => $ld_m) { $ld_zm = ld_zaehler($ld_n); ?>
<tr><td><?php echo ld_e(sprintf(ld_t('ZUGANG.Z_BEFEHLE'), $ld_m['name'])); ?></td><td><?php echo (int) $ld_zm['befehle'] . ' / ' . (int) $ld_cfg['grenze_befehle'] . ' &middot; ' . (int) $ld_zm['abfragen'] . ' / ' . (int) ld_schnittstelle()['grenzen']['abfragen_tag']; ?></td></tr>
<?php } ?>
<?php if ($ld_zahl['sperre_bis'] > time()) { ?>
<tr><td><?php echo ld_e(ld_t('ZUGANG.Z_SPERRE')); ?></td><td class="sm-aus"><?php echo ld_e(date('d.m.Y H:i', $ld_zahl['sperre_bis'])); ?></td></tr>
<?php } ?>
</table>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?php echo ld_e(ld_t('ZUGANG.K_SPEICHERN')); ?></button>
</div>
</form>
<div class="sm-knopfreihe">
<form action="index.php" method="post">
    <?php echo ld_fmt_feld(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
<?php if ($ld_lebt || ld_dienst_soll()) { ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="restart"><?php echo ld_e(ld_t('ZUGANG.K_NEUSTART')); ?></button>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="stop"><?php echo ld_e(ld_t('ZUGANG.K_STOP')); ?></button>
<?php } else { ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="start"><?php echo ld_e(ld_t('ZUGANG.K_START')); ?></button>
<?php } ?>
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="liste_neu" value="1"><?php echo ld_e(ld_t('ZUGANG.K_LISTE')); ?></button>
</form>
</div>
<?php if ($ld_zug['email'] !== '') { ?>
<details><summary><?php echo ld_e(ld_t('ZUGANG.K_WEG')); ?></summary>
<div class="sm-hilfe"><?php echo ld_e(ld_t('ZUGANG.WEG_H')); ?></div>
<div class="sm-knopfreihe">
<form action="index.php" method="post">
    <?php echo ld_fmt_feld(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <label style="display:inline-flex;align-items:center;gap:6px;"><input data-role="none" type="checkbox" name="zugang_weg_ja" value="1"> <?php echo ld_e(ld_t('ZUGANG.WEG_JA')); ?></label>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="zugang_weg" value="1"><?php echo ld_e(ld_t('ZUGANG.K_WEG')); ?></button>
</form>
</div>
</details>
<?php } ?>
<?php
$ld_neue = array();
$ld_hab = array_column($ld_list, 'kennung');
foreach (isset($ld_dienst['maeher']) && is_array($ld_dienst['maeher']) ? $ld_dienst['maeher'] : array() as $ld_ken => $ld_m) {
    if (!in_array((string) $ld_ken, $ld_hab, true)) { $ld_neue[(string) $ld_ken] = $ld_m; }
}
if ($ld_neue) { ?>
<h3 class="sm-h3"><?php echo ld_e(ld_t('ZUGANG.GEFUNDEN')); ?></h3>
<div class="sm-hilfe"><?php echo ld_e(ld_t('ZUGANG.GEFUNDEN_H')); ?></div>
<form action="index.php" method="post">
<?php echo ld_fmt_feld(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<table class="sm-tbl">
<tr><th><?php echo ld_e(ld_t('TEXT.NAME')); ?></th><th><?php echo ld_e(ld_t('ZUGANG.MODELL')); ?></th><th><?php echo ld_e(ld_t('TEXT.KENNUNG')); ?></th><th></th></tr>
<?php foreach ($ld_neue as $ld_ken => $ld_m) { ?>
<tr><td><?php echo ld_e(isset($ld_m['name']) ? $ld_m['name'] : ''); ?></td><td><?php echo ld_e(isset($ld_m['modell']) ? $ld_m['modell'] : ''); ?></td><td><span class="sm-mono"><?php echo ld_e(ld_kennung_kurz($ld_ken)); ?></span></td>
<td><button data-role="none" class="sm-btn sm-b-aktion" style="min-width:0 !important" type="submit" name="maeher_neu" value="<?php echo ld_e($ld_ken); ?>"><?php echo ld_e(ld_t('ZUGANG.K_UEBERNEHMEN')); ?></button></td></tr>
<?php } ?>
</table>
</form>
<?php } ?>

<form action="index.php" method="post" autocomplete="off">
<?php echo ld_fmt_feld(); ?>
<input data-role="none" type="hidden" name="save" value="1">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">

<h2><?php echo sprintf(ld_e(ld_t('TEXT.H_MAEHER')), ld_max_maeher()); ?></h2>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:36px;"><?php echo ld_e(ld_t('TEXT.NR')); ?></th><th style="width:26%;"><?php echo ld_e(ld_t('TEXT.NAME_FREI')); ?></th><th style="width:30%;"><?php echo ld_e(ld_t('TEXT.KENNUNG')); ?></th><th style="width:120px;"><?php echo ld_e(ld_t('TEXT.MESSER_IV_KURZ')); ?></th><th style="width:120px;"><?php echo ld_e(ld_t('TEXT.MESSER_NP_KURZ')); ?></th><th style="width:70px;"><?php echo ld_e(ld_t('TEXT.LOESCHEN')); ?></th></tr>
<?php

$ld_zeilen = array_values(ld_lade_verwendet($ld_cfg)['mowers']);
$ld_anz = min(ld_max_maeher(), count($ld_zeilen) + 1);

if (ld_x2('einst')) {
    foreach (array_keys($ld_eingaben['werte']) as $ld_ek) {
        if (preg_match('/^m_[a-z]+\[([0-9])\]\z/', (string) $ld_ek, $ld_em)) {
            $ld_anz = max($ld_anz, min(ld_max_maeher(), (int) $ld_em[1] + 1));
        }
    }
}
for ($ld_i = 0; $ld_i < $ld_anz; $ld_i++) {
    $ld_r = isset($ld_zeilen[$ld_i]) ? (array) $ld_zeilen[$ld_i] : array();
    $ld_r += array('name' => '', 'kennung' => '', 'blade_hours' => '', 'blade_base' => '');
    $ld_leer = ($ld_r['kennung'] === '');
?>
<tr>
<td><?php echo $ld_i + 1; ?></td>
<td><input data-role="none" type="text" name="m_name[<?php echo (int) $ld_i; ?>]"<?php echo ld_falsch('m_name[' . $ld_i . ']'); ?> value="<?php echo ld_e(ld_wert('einst', 'm_name[' . $ld_i . ']', $ld_r['name'])); ?>" placeholder="<?php echo $ld_leer ? ld_e(ld_t('TEXT.PH_NAME')) : ''; ?>"></td>
<td><input data-role="none" type="text" name="m_kennung[<?php echo (int) $ld_i; ?>]"<?php echo ld_falsch('m_kennung[' . $ld_i . ']'); ?> value="<?php echo ld_e(ld_wert('einst', 'm_kennung[' . $ld_i . ']', $ld_r['kennung'])); ?>" placeholder="<?php echo $ld_leer ? ld_e(ld_t('TEXT.PH_KENNUNG')) : ''; ?>"></td>
<td><input data-role="none" type="number" name="m_bhours[<?php echo (int) $ld_i; ?>]"<?php echo ld_falsch('m_bhours[' . $ld_i . ']'); ?> value="<?php echo ld_e(ld_wert('einst', 'm_bhours[' . $ld_i . ']', (string) $ld_r['blade_hours'])); ?>" min="1" max="2000" placeholder="<?php echo (int) $ld_cfg['blade_hours']; ?>"></td>
<td><input data-role="none" type="number" name="m_bbase[<?php echo (int) $ld_i; ?>]"<?php echo ld_falsch('m_bbase[' . $ld_i . ']'); ?> value="<?php echo ld_e(ld_wert('einst', 'm_bbase[' . $ld_i . ']', (string) $ld_r['blade_base'])); ?>" min="0" max="100000" placeholder="<?php echo (int) $ld_cfg['blade_base']; ?>"></td>
<td style="text-align:center;"><?php if (!$ld_leer) { ?><input data-role="none" type="checkbox" name="m_del[<?php echo (int) $ld_i; ?>]" value="1"<?php echo ld_haken('einst', 'm_del[' . $ld_i . ']', false) ? ' checked' : ''; ?> title="<?php echo ld_e(ld_t('TEXT.LOESCHEN_HILFE')); ?>"><?php } ?></td>
</tr>
<?php } ?>
</table>
</div>
<div class="sm-hilfe"><?php echo ld_t('TEXT.LOESCHEN_HILFE'); ?></div>
<div class="sm-hilfe"><?php echo ld_t('TEXT.MESSER_JE_MAEHER'); ?></div>

<div class="sm-row">
    <div>
        <label><?php echo ld_e(ld_t('TEXT.MESSERWECHSEL_INTERVALL_BETRIEBSST')); ?></label>
        <input data-role="none" type="number" name="blade_hours"<?php echo ld_falsch('blade_hours'); ?> value="<?php echo ld_e(ld_wert('einst', 'blade_hours', (int) $ld_cfg['blade_hours'])); ?>" min="1" max="2000">
        <div class="sm-small"><?php echo ld_e(ld_t('TEXT.HERSTELLERANGABE_OFT_150250_H')); ?>
             &mdash; <?php echo ld_e(ld_t('TEXT.MESSER_VORGABE')); ?></div>
    </div>
    <div>
        <label><?php echo ld_e(ld_t('TEXT.NULLPUNKT_STUNDEN_BEIM_LETZTEN_WEC')); ?></label>
        <input data-role="none" type="number" name="blade_base"<?php echo ld_falsch('blade_base'); ?> value="<?php echo ld_e(ld_wert('einst', 'blade_base', (int) $ld_cfg['blade_base'])); ?>" min="0" max="100000">
        <div class="sm-small"><?php echo ld_t('TEXT.WIRD_BEIM_QUITTIEREN_AUTOMATISCH_G'); ?> <span class="sm-mono">?cmd=blade_reset</span>).
             &mdash; <?php echo ld_e(ld_t('TEXT.MESSER_VORGABE')); ?></div>
    </div>
</div>

<h2><?php echo ld_e(ld_t('TEXT.H_STEUERN')); ?></h2>
<label style="display:inline-flex;align-items:center;gap:6px;">
    <input data-role="none" type="checkbox" name="steuern_ein"<?php echo ld_haken('einst', 'steuern_ein', $ld_cfg['steuern_ein']) ? ' checked' : ''; ?>> <?php echo ld_e(ld_t('TEXT.STEUERN_EIN')); ?>
</label>
<div class="sm-hilfe"><?php echo ld_t('TEXT.STEUERN_HILFE'); ?></div>
<label style="display:inline-flex;align-items:center;gap:6px;">
    <input data-role="none" type="checkbox" name="messer_cloud"<?php echo ld_haken('einst', 'messer_cloud', $ld_cfg['messer_cloud']) ? ' checked' : ''; ?>> <?php echo ld_e(ld_t('TEXT.MESSER_CLOUD')); ?>
</label>
<div class="sm-hilfe"><?php echo ld_t('TEXT.MESSER_CLOUD_H'); ?></div>

<h2><?php echo ld_e(ld_t('TEXT.MELDUNGEN')); ?></h2>
<div style="margin-bottom:10px;">
    <label style="display:inline-flex;align-items:center;gap:6px;margin-right:24px;">
        <input data-role="none" type="checkbox" name="notify_audio"<?php echo ld_haken('einst', 'notify_audio', $ld_notify['audio']) ? ' checked' : ''; ?>> <?php echo ld_e(ld_t('TEXT.AUDIOAUSGABE_AKTIV')); ?>
    </label>
    <label style="display:inline-flex;align-items:center;gap:6px;">
        <input data-role="none" type="checkbox" name="notify_push"<?php echo ld_haken('einst', 'notify_push', $ld_notify['push']) ? ' checked' : ''; ?>> <?php echo ld_e(ld_t('TEXT.PUSH_NACHRICHT_AKTIV')); ?>
    </label>
    <div class="sm-small"><?php echo ld_t('TEXT.DIE_ANSAGE_SPRICHT_DAS_PLUGIN_SELB'); ?> <span class="sm-mono">ANN=1</span>.</div>
</div>
<div>
<?php foreach (ld_meld_anlaesse() as $ld_k => $ld_x) { ?>
    <label style="display:inline-flex;align-items:center;gap:6px;margin-right:20px;">
        <input data-role="none" type="checkbox" name="n_<?php echo ld_e($ld_k); ?>"<?php echo ld_haken('einst', 'n_' . $ld_k, $ld_notify[$ld_k]) ? ' checked' : ''; ?>> <?php echo ld_e($ld_x); ?>
    </label>
<?php } ?>
</div>

<h2><?php echo ld_e(ld_t('TEXT.H_STATISTIK')); ?></h2>
<label style="display:inline-flex;align-items:center;gap:6px;">
    <input data-role="none" type="checkbox" name="stat_ein"<?php echo ld_haken('einst', 'stat_ein', $ld_cfg['stat_ein']) ? ' checked' : ''; ?>> <?php echo ld_e(ld_t('TEXT.STAT_EIN')); ?>
</label>
<div class="sm-hilfe"><?php echo ld_t('TEXT.STAT_HILFE'); ?></div>
<?php if (!empty($ld_cfg['stat_ein'])) { ?>
<div class="sm-kacheln">
  <div class="sm-kachel"><b><?php echo (int) $ld_stat['eins_heute']; ?></b><?php echo ld_e(ld_t('TEXT.K_EINS_HEUTE')); ?></div>
  <div class="sm-kachel"><b><?php echo (int) $ld_stat['min_heute']; ?>&nbsp;min</b><?php echo ld_e(ld_t('TEXT.K_MIN_HEUTE')); ?></div>
  <div class="sm-kachel"><b><?php echo (int) $ld_stat['eins_woche']; ?></b><?php echo ld_e(ld_t('TEXT.K_EINS_WOCHE')); ?></div>
  <div class="sm-kachel"><b><?php echo (int) $ld_stat['min_woche']; ?>&nbsp;min</b><?php echo ld_e(ld_t('TEXT.K_MIN_WOCHE')); ?></div>
</div>
<?php } ?>

<h2><?php echo ld_e(ld_t('TEXT.SPRACHAUSGABE')); ?></h2>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.ANSAGE_SCHALTER')); ?></div>
<?php
echo ansage_formular_html($ld_tts, array(
    'w' => function ($n, $g) { return ld_wert('einst', $n, $g); },
    'm' => function ($n) { return ld_falsch($n); },
    'c' => function ($n, $g) { return ld_haken('einst', $n, $g); },
    'modi' => ld_ansage_modi(),
    'namen' => ld_ansage_opt()['namen'],

    'ziele' => ld_mit_zielen(),
    'ziele_post' => (ld_x2('einst') && isset($ld_eingaben['werte']) && is_array($ld_eingaben['werte'])) ? ld_ziele_x2_post($ld_eingaben['werte']) : null), ld_ansage_k());
echo ansage_regeln_html(ld_ansage_regeln(), array(), array(), array(
    'w' => function ($n, $g) { return ld_wert('einst', $n, $g); },
    'm' => function ($n) { return ld_falsch($n); },
    'c' => function ($n, $g) { return ld_haken('einst', $n, $g); },
    'token_vor_ort' => true), ld_ansage_k()); ?>
<?= ld_meld_form_html($ld_cfg, array(
    'w' => function ($n, $g) { return ld_wert('einst', $n, $g); },
    'm' => function ($n) { return ld_falsch($n); },
    'c' => function ($n, $g) { return ld_haken('einst', $n, $g); })) ?>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo ld_e(ld_t('LEGENDE.LESEN')); ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?php echo ld_e(ld_t('LEGENDE.TECHNIK')); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ld_e(ld_t('LEGENDE.AKTION')); ?></span>
</div>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?php echo ld_e(ld_t('TEXT.SPEICHERN')); ?></button>
</div>
</form>

<div class="sm-knopfreihe">
<form action="index.php" method="post">
    <?php echo ld_fmt_feld(); ?>
    <?php $ld_mlist = ld_mowers(); if (count($ld_mlist) > 1) { ?>
    <label style="display:inline-flex;align-items:center;gap:6px;margin-right:10px;">
        <?php echo ld_e(ld_t('TEXT.QUITTIEREN_FUER')); ?>
        <select data-role="none" name="bladereset">
        <?php foreach ($ld_mlist as $ld_mn => $ld_mm) { ?>
            <option value="<?php echo (int) $ld_mn; ?>"><?php echo ld_e($ld_mm['name']); ?></option>
        <?php } ?>
        </select>
    </label>
    <?php } else { ?>
    <input data-role="none" type="hidden" name="bladereset" value="1">
    <?php } ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?php echo ld_e(ld_t('TEXT.MESSERWECHSEL_QUITTIEREN')); ?></button>
</form>
</div>

<h2><?php echo ld_e(ld_t('TEXT.H_SICHERUNG')); ?></h2>
<div class="sm-hinweis"><?php echo ld_t('TEXT.SICH_ERKLAERUNG'); ?></div>
<div class="sm-warnung"><?php echo ld_t('TEXT.SICH_WARNUNG'); ?></div>
<?php if ($ld_sich_mangel) { ?>
<div class="sm-alert sm-warn"><?php echo sprintf(ld_t('TEXT.SICH_X3_WARNUNG'), ld_e(implode(', ', $ld_sich_mangel))); ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo ld_fmt_feld(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="ld_sichern" value="1"><?php echo ld_e(ld_t('TEXT.K_SICHERN')); ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <?php echo ld_fmt_feld(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="file" name="ld_sicherung" accept=".json">
    <?php echo sicherung_haken_zeile(ld_sicherung_beschreibung()); ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ld_zurueck" value="1"><?php echo ld_e(ld_t('TEXT.K_ZURUECK')); ?></button>
  </form>
</div>
</div>

<!-- ================= Schaubild ================= -->
<div class="sm-seite<?php echo $ld_tab === 'tab-schaubild' ? ' sm-active' : ''; ?>" id="tab-schaubild">
<h2><?php echo ld_e(ld_t('SCHAUBILD.REITER')); ?></h2>
<?php echo schaubild_reiter_html($ld_sb, $ld_sb_felder); ?>
</div>

<!-- ================= MQTT ================= -->
<div class="sm-seite<?php echo $ld_tab === 'tab-mqtt' ? ' sm-active' : ''; ?>" id="tab-mqtt">
<form action="index.php" method="post">
<?php echo ld_fmt_feld(); ?>
<input data-role="none" type="hidden" name="mqtt_save" value="1">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<h2><?php echo ld_e(ld_t('TEXT.MQTT_OPTIONAL')); ?></h2>
<?php
if (!empty($ld_cfg['mqtt_enabled']) && ld_mqtt_gateway_autostart() === false) { ?>
<div class="sm-warnung"><b>MQTT:</b> <?php echo ld_t('TEXT.W_AUTOSTART'); ?></div>
<?php } ?>
<label style="display:inline-flex;align-items:center;gap:6px;">
    <input data-role="none" type="checkbox" name="mqtt_enabled"<?php echo ld_haken('mqtt', 'mqtt_enabled', $ld_cfg['mqtt_enabled']) ? ' checked' : ''; ?>> <?php echo ld_e(ld_t('TEXT.ZUSTAND_PER_MQTT_VERFFENTLICHEN')); ?>
</label>
<div class="sm-feld" style="margin-top:6px;max-width:520px;">
    <label><?php echo ld_e(ld_t('TEXT.TOPIC_PRFIX')); ?></label>
    <input data-role="none" type="text" name="mqtt_topic"<?php echo ld_falsch('mqtt_topic'); ?> value="<?php echo ld_e(ld_wert('mqtt', 'mqtt_topic', $ld_cfg['mqtt_topic'])); ?>" placeholder="landroid">
</div>
<div class="sm-hilfe"><?php echo ld_t('TEXT.MQTT_WECHSEL_HILFE'); ?></div>
<h2><?php echo ld_e(ld_t('BEFEHL.H_BEFEHLE')); ?></h2>
<label style="display:inline-flex;align-items:center;gap:6px;">
    <input data-role="none" type="checkbox" name="befehle_mqtt_ein"<?php echo ld_haken('mqtt', 'befehle_mqtt_ein', $ld_cfg['befehle_mqtt_ein']) ? ' checked' : ''; ?>> <?php echo ld_e(ld_t('BEFEHL.HAKEN_EIN')); ?>
</label>
<div class="sm-hilfe"><?php echo ld_e(ld_t('BEFEHL.HAKEN_HILFE')); ?></div>
<?php if (!empty($ld_cfg['befehle_mqtt_ein']) && empty($ld_cfg['mqtt_enabled'])) { ?>
<div class="sm-warnung"><?php echo ld_e(ld_t('BEFEHL.HAKEN_MQTT_AUS')); ?></div>
<?php } ?>
<?php if (!empty($ld_cfg['befehle_mqtt_ein']) && empty($ld_cfg['steuern_ein'])) { ?>
<div class="sm-warnung"><?php echo ld_e(ld_t('BEFEHL.STEUERN_AUS')); ?></div>
<?php } ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ld_e(ld_t('LEGENDE.AKTION')); ?></span>
</div>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?php echo ld_e(ld_t('TEXT.SPEICHERN')); ?></button>
</div>
</form>

<?php

$ld_gw = ld_mqtt_gateway_info();
$ld_gwf = ($ld_gw === null) ? 0 : (int) $ld_gw['fassung'];
$ld_praefix = ld_mqtt_praefix($ld_cfg['mqtt_topic']);

list(, $ld_abo_da) = ld_abo_datei($ld_praefix);
$ld_abo_klasse = ($ld_gwf >= 2 || $ld_abo_da) ? 'sm-hinweis' : 'sm-warnung';
$ld_abo_html = ($ld_abo_da && $ld_gwf < 2) ? ld_t('TEXT.ABO_DATEI') : ld_abo_text();
?>
<h2><?php echo ld_e(ld_t('TEXT.H_ABO')); ?></h2>
<div class="<?php echo $ld_abo_klasse; ?>">
<b><?php echo ld_e(ld_t('TEXT.ABO_TITEL')); ?></b><br>
<span class="sm-mono"><?php echo ld_e($ld_praefix); ?>/#</span><br>
<?php echo $ld_abo_html; ?>
</div>

<h2><?php echo ld_e(ld_t('TEXT.H_THEMEN')); ?></h2>
<div class="sm-hilfe"><?php echo ld_t('TEXT.THEMEN_HILFE'); ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:38%;"><?php echo ld_e(ld_t('TEXT.THEMA')); ?></th><th style="width:90px;"><?php echo ld_e(ld_t('TEXT.RETAINED')); ?></th><th><?php echo ld_e(ld_t('TEXT.BEDEUTUNG')); ?></th></tr>
<?php

foreach ($ld_themen['maeher'] as $ld_th) {

    $ld_karte = ld_thema_feld();
    $ld_gross = isset($ld_karte[$ld_th]) ? $ld_karte[$ld_th] : strtoupper($ld_th);
    if ($ld_th === 'status') {
        $ld_bed = ld_t('TEXT.TH_STATUS');
    } elseif ($ld_th === 'maeherstatus') {
        $ld_bed = ld_t('TEXT.TH_MAEHERSTATUS');
    } elseif ($ld_gross !== '' && isset($ld_felder[$ld_gross])) {
        $ld_bed = ld_feld_text($ld_gross);
    } else {
        $ld_bed = sprintf(ld_t('TEXT.TH_OHNE'), $ld_th);
    }
?>
<tr><td><span class="sm-mono"><?php echo ld_e($ld_praefix); ?>/<?php echo ld_e($ld_th); ?></span></td><td><?php echo ld_e(ld_t(ld_mqtt_retain($ld_th) ? 'TEXT.JA' : 'TEXT.NEIN')); ?></td><td><?php echo ld_e($ld_bed); ?></td></tr>
<?php } ?>
<?php foreach ($ld_themen['anlage'] as $ld_th) { ?>
<tr><td><span class="sm-mono"><?php echo ld_e($ld_praefix); ?>/<?php echo ld_e($ld_th); ?></span></td><td><?php echo ld_e(ld_t(ld_mqtt_retain($ld_th) ? 'TEXT.JA' : 'TEXT.NEIN')); ?></td><td><?php echo ld_e(ld_t('TEXT.TH_' . strtoupper(str_replace('status/', '', $ld_th)))); ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-hilfe"><?php echo sprintf(ld_t('TEXT.THEMEN_MEHRERE'), ld_max_maeher()); ?></div>
</div>

<!-- ================= Einbindung in Loxone ================= -->
<div class="sm-seite<?php echo $ld_tab === 'tab-loxone' ? ' sm-active' : ''; ?>" id="tab-loxone">
<h2><?php echo ld_e(ld_t('TEXT.EINBINDUNG_IN_LOXONE_SCHRITT_FR_SC')); ?></h2>
<?php
$ld_gpraefix = ld_mqtt_praefix($ld_cfg['mqtt_topic']);
$ld_namen = ld_mqtt_namen(1);
$ld_haken = ld_mqtt_hakenliste(1);
$ld_haken_nc = 0;
foreach ($ld_haken as $ld_hz) { if ($ld_hz[4]) { $ld_haken_nc++; } }
$ld_bliste = ld_befehle_liste(); ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?php echo ld_e(ld_t('LEGENDE.TECHNIK')); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ld_e(ld_t('LEGENDE.AKTION')); ?></span>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.EB_S1')); ?></b><br>
<?php echo ld_t('TEXT.EB_S1_TEXT'); ?>
<?php if (!empty($ld_cfg['mqtt_enabled'])) { ?>
<div class="sm-hinweis"><?php echo sprintf(ld_t('TEXT.EB_S1_EIN'), '<span class="sm-mono">' . ld_e($ld_gpraefix) . '/…</span>'); ?></div>
<?php } else { ?>
<div class="sm-warnung"><?php echo ld_t('TEXT.EB_S1_AUS'); ?></div>
<?php } ?>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.EB_S2')); ?></b><br>
<?php if ($ld_gwf < 2) {  ?>
<div class="<?php echo $ld_abo_klasse; ?>">
<span class="sm-mono"><?php echo ld_e($ld_gpraefix); ?>/#</span><br>
<?php echo $ld_abo_html; ?>
</div>
<?php } ?>
<?php if ($ld_gwf !== 1) {  ?>
<div class="sm-hinweis"><?php echo ld_t('TEXT.EB_S2_V2'); ?></div>
<details open><summary><?php echo ld_e(sprintf(ld_t('TEXT.EB_HAKEN_AUF'), count($ld_haken), $ld_haken_nc)); ?></summary>
<div class="sm-breit"><table class="sm-tbl">
<tr><th style="width:34px;">#</th><th><?php echo ld_e(ld_t('TEXT.EB_T_THEMA')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_NAME')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_BEDEUTUNG')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_ART')); ?></th></tr>
<?php foreach ($ld_haken as $ld_hi => $ld_hz) { ?>
<tr><td><?php echo (int) $ld_hi + 1; ?></td><td><span class="sm-mono"><?php echo ld_e($ld_hz[0]); ?></span><?php echo $ld_hz[4] ? ' <b>' . ld_e(ld_t('TEXT.EB_NONCACHED')) . '</b>' : ''; ?></td><td><span class="sm-mono"><?php echo ld_e($ld_hz[1]); ?></span></td><td><?php echo ld_e($ld_hz[2]); ?></td><td><?php echo ld_e(ld_t($ld_hz[3] === 'text' ? 'TEXT.EB_ART_TEXT' : 'TEXT.EB_ART_ZAHL')); ?></td></tr>
<?php } ?>
</table></div>
</details>
<?php } ?>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.EB_NEUSTART')); ?></div>
<?php if (count(ld_mowers()) > 1) { ?>
<div class="sm-hilfe"><?php echo ld_e(sprintf(ld_t('TEXT.EB_WEITERE'), count(ld_mqtt_hakenliste(2)))); ?></div>
<?php } ?>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.EB_S3')); ?></b><br>
<?php echo ld_t('TEXT.EB_S3_TEXT'); ?>
<div class="sm-breit"><table class="sm-tbl">
<tr><th style="width:34px;">#</th><th><?php echo ld_e(ld_t('TEXT.EB_T_NAME')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_THEMA')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_BEDEUTUNG')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_BEREICH')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_ART')); ?></th><th><?php echo ld_e(ld_t('TEXT.EB_T_MUSTER')); ?></th></tr>
<?php foreach ($ld_namen as $ld_ni => $ld_nz) { ?>
<tr><td><?php echo (int) $ld_ni + 1; ?></td><td><span class="sm-mono"><?php echo ld_e($ld_nz['name']); ?></span> <button data-role="none" type="button" class="sm-kopie" data-kopie="<?php echo ld_e($ld_nz['name']); ?>"><?php echo ld_e(ld_t('TEXT.EB_KOPIEREN')); ?></button></td><td><span class="sm-mono"><?php echo ld_e($ld_gpraefix . '/' . $ld_nz['thema']); ?></span></td><td><?php echo ld_e($ld_nz['bedeutung']); ?></td><td><?php echo $ld_nz['art'] === 'text' ? '&ndash;' : ld_e($ld_nz['bereich']); ?></td><td><?php echo ld_e(ld_t($ld_nz['art'] === 'text' ? 'TEXT.EB_ART_TEXT' : 'TEXT.EB_ART_ZAHL')); ?></td><td><?php echo ld_e(ld_t($ld_nz['im_muster'] ? 'TEXT.JA' : 'TEXT.NEIN')); ?></td></tr>
<?php } ?>
</table></div>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.EB_S3_DIGITAL')); ?></div>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.EB_S3_RECHTE')); ?></div>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.EB_S3_MUSTER')); ?></div>
<script>
(function () {
    document.querySelectorAll('.sm-kopie').forEach(function (k) {
        k.addEventListener('click', function () {
            var n = k.getAttribute('data-kopie');
            var fertig = function () { k.textContent = <?php echo json_encode(ld_t('TEXT.EB_KOPIERT')); ?>; };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(n).then(fertig);
            } else {
                var f = document.createElement('textarea');
                f.value = n; document.body.appendChild(f); f.select();
                try { document.execCommand('copy'); fertig(); } catch (e) {}
                document.body.removeChild(f);
            }
        });
    });
})();
</script>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.EB_S4')); ?></b><br>
<?php echo sprintf(ld_t('TEXT.EB_S4_TEXT'), '<span class="sm-mono">' . ld_e(ld_mqtt_gateway_name('status/zaehler')) . '</span>',
                   '<span class="sm-mono">' . ld_e(ld_mqtt_gateway_name('ok')) . '</span>'); ?>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.EB_S5')); ?></b><br>
<?php echo ld_t('TEXT.EB_S5_TEXT'); ?>
<?php if ($ld_bliste === null) { ?>
<div class="sm-warnung"><?php echo ld_e(ld_t('TEXT.EB_S5_KEINE')); ?></div>
<?php } else { ?>
<div class="sm-breit"><table class="sm-tbl">
<tr><th><?php echo ld_e(ld_t('BEFEHL.T_BEDEUTUNG')); ?></th><th><?php echo ld_e(ld_t('BEFEHL.T_TITEL')); ?></th><th><?php echo ld_e(ld_t('BEFEHL.T_THEMA')); ?></th><th><?php echo ld_e(ld_t('BEFEHL.T_LOXONE')); ?></th><th><?php echo ld_e(ld_t('BEFEHL.T_EINGREIFEND')); ?></th><th><?php echo ld_e(ld_t('BEFEHL.T_SPERRE')); ?></th></tr>
<?php foreach ($ld_bliste['befehle'] as $ld_bb) { if ($ld_bb['muster']) { continue; } ?>
<tr><td><?php echo ld_e(ld_t($ld_bb['kachel'])); ?></td><td><?php echo ld_e($ld_bb['titel']); ?></td><td><span class="sm-mono"><?php echo ld_e($ld_bb['thema']); ?></span></td><td><span class="sm-mono"><?php echo ld_e($ld_bb['loxone']['ein']); ?></span></td><td><?php echo ld_e(ld_t($ld_bb['eingreifend'] ? 'TEXT.JA' : 'TEXT.NEIN')); ?></td><td><?php echo (int) $ld_bb['sperre_s']; ?> s</td></tr>
<?php } ?>
</table></div>
<div class="sm-hilfe"><?php echo ld_e(ld_t('BEFEHL.T_QUITTUNG')); ?>: <span class="sm-mono"><?php echo ld_e($ld_gpraefix); ?>/befehl/…/quittung</span> – <?php echo ld_e(ld_t('BEFEHL.Q_AUSGEFUEHRT')); ?></div>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.EB_S5_ANTWORT')); ?></div>
<div class="sm-hilfe"><?php echo sprintf(ld_t('TEXT.EB_S5_MEHR'), '<span class="sm-mono">' . ld_e($ld_gpraefix) . '/befehl/&lt;n&gt;/&lt;…&gt;</span>'); ?></div>
<div class="sm-knopfreihe">
<form action="index.php" method="post">
  <?php echo ld_fmt_feld(); ?>
  <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage_bb" value="1"><?php echo ld_e(ld_t('BEFEHL.K_VORLAGE')); ?></button>
</form>
</div>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.EB_S5_VORLAGE')); ?></div>
<?php } ?>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.SCHRITT_6_BAUSTEINE')); ?></b><br>
<?php
$ld_bs_mono = function ($s) { return '<span class="sm-mono">' . ld_e($s) . '</span>'; };
$ld_bs_seiten = array(
    array(
        'titel'    => ld_t('BAUSTEIN.UE_WERTE'),
        'seite'    => 'Robonect',
        'bild'     => 'einbindung_loxone_werte.png',
        'schritte' => array('A_S1', 'A_S2', 'A_S3', 'A_S4', 'A_S5', 'A_S6', 'A_S7', 'A_S8', 'A_S9', 'A_S10'),
        'hinweise' => array('H_AWV', 'H_ODER', 'H_PUSH', 'H_HEIM', 'H_MESSER', 'H_DOPPELT', 'H_ANZEIGE', 'H_MINUS1', 'H_SCHLEIFE', 'ERLAEUTERUNG'),
        'zeilen'   => array(
            array('B1', 'T_VI_GW', array('N', 'code'), 'B1_PARAM', 'V_KEINE'),
            array('B2', 'T_VI_GW', array('N', 'batterie'), 'B2_PARAM', 'V_KEINE'),
            array('B3', 'T_VI_GW', array('N', 'fehler'), 'B3_PARAM', 'V_KEINE'),
            array('B4', 'T_VI_GW', array('N', 'ann'), 'B4_PARAM', 'V_KEINE'),
            array('B5', 'T_VI_GW', array('N', 'push'), 'B5_PARAM', 'V_KEINE'),
            array('B6', 'T_VI_GW', array('N', 'ok'), 'B6_PARAM', 'V_KEINE'),
            array('B7', 'T_VI_GW', array('N', 'status/zaehler'), 'B7_PARAM', 'V_KEINE'),
            array('B8', 'T_KONST', 'B8_NAME', 'B8_PARAM', 'V_KEINE'),
            array('B9', 'T_STATUS', 'B9_NAME', 'B9_PARAM', 'B9_VERB'),
            array('B10', 'T_UND', 'B10_NAME', 'P_KEINE', 'B10_VERB'),
            array('B11', 'T_BENACH', 'B11_NAME', 'P_FREI', 'B11_VERB'),
            array('B12', 'T_NICHT', 'B12_NAME', 'P_KEINE', 'B12_VERB'),
            array('B13', 'T_AWV', 'B13_NAME', 'B13_PARAM', 'B13_VERB'),
            array('B14', 'T_ODER', 'B14_NAME', 'P_KEINE', 'B14_VERB'),
            array('B15', 'T_ODER', 'B15_NAME', 'P_KEINE', 'B15_VERB'),
            array('B16', 'T_EINVERZ', 'B16_NAME', 'B16_PARAM', 'B16_VERB'),
            array('B17', 'T_BENACH', 'B17_NAME', 'P_FREI', 'B17_VERB'),
            array('B18', 'T_TASTER', 'B18_NAME', 'P_APP', 'V_KEINE'),
            array('B19', 'T_VQ_GW', 'B19_NAME', 'B19_PARAM', 'B19_VERB'),
            array('B20', 'T_VI_GW', array('N', 'maeht'), 'B20_PARAM', 'V_KEINE'),
            array('B21', 'T_VI_GW', array('N', 'stunden'), 'B21_PARAM', 'V_KEINE'),
            array('B22', 'T_VI_GW', array('N', 'messer_rest'), 'B22_PARAM', 'V_KEINE'),
            array('B23', 'T_VI_GW', array('N', 'messer_warn'), 'B23_PARAM', 'V_KEINE'),
            array('B24', 'T_STATUS', 'B24_NAME', 'B24_PARAM', 'B24_VERB'),
            array('B25', 'T_BENACH', 'B25_NAME', 'B25_PARAM', 'B25_VERB'),
            array('B26', 'T_TASTER', 'B26_NAME', 'B26_PARAM', 'V_KEINE'),
            array('B27', 'T_VQ_GW', 'B27_NAME', 'B27_PARAM', 'B27_VERB'),
            array('B28', 'T_VI_GW', array('N', 'temperatur'), 'B28_PARAM', 'V_KEINE'),
            array('B29', 'T_VI_GW', array('N', 'feuchte'), 'B29_PARAM', 'V_KEINE'),
            array('B30', 'T_VI_GW', array('N', 'wlan'), 'B30_PARAM', 'V_KEINE'),
            array('B31', 'T_STATUS', 'B31_NAME', 'B31_PARAM', 'B31_VERB'),
            array('B32', 'T_VI_GW', array('N', 'fehleralter'), 'B32_PARAM', 'V_KEINE'),
            array('B33', 'T_STATUS', 'B33_NAME', 'B33_PARAM', 'B33_VERB'),
            array('B34', 'T_GLEICH', 'B34_NAME', 'B34_PARAM', 'B34_VERB'),
            array('B35', 'T_BENACH', 'B35_NAME', 'B35_PARAM', 'B35_VERB'),
            array('B36', 'T_SCHWELL', 'B36_NAME', 'B36_PARAM', 'B36_VERB'),
            array('B37', 'T_UND', 'B37_NAME', 'B37_PARAM', 'B37_VERB'),
            array('B38', 'T_BENACH', 'B38_NAME', 'B38_PARAM', 'B38_VERB'),
            array('B39', 'T_VI_GW', array('N', 'ptest'), 'B39_PARAM', 'V_KEINE'),
            array('B40', 'T_BENACH', 'B40_NAME', 'B40_PARAM', 'B40_VERB'),
            array('B41', 'T_VI_GW', array('N', 'audio'), 'B41_PARAM', 'V_KEINE'),
            array('B42', 'T_STATUS', 'B42_NAME', 'B42_PARAM', 'B42_VERB'),
            array('B43', 'T_EINVERZ', 'B43_NAME', 'B43_PARAM', 'B43_VERB'),
            array('B44', 'T_TEXTEIN', array('N', 'status'), 'B44_PARAM', 'V_KEINE'),
        ),
    ),
    array(
        'titel'    => ld_t('BAUSTEIN.UE_STEUERUNG'),
        'seite'    => 'Robonect Steuerung',
        'bild'     => 'einbindung_loxone_steuerung.png',
        'schritte' => array('B_S1', 'B_S2', 'B_S3', 'B_S4', 'B_S5', 'B_S6', 'B_S7'),
        'hinweise' => array('H_SPERREN', 'H_MITTERNACHT', 'H_FROST', 'H_WINTER', 'H_ZEITEN', 'H_ANHALTEN', 'H_STATISTIK', 'H_REGENSENSOR', 'H_BEFEHLE'),
        'zeilen'   => array(
            array('S1', 'T_VI_GW', array('N', 'modus'), 'S1_PARAM', 'V_KEINE'),
            array('S2', 'T_VI_GW', array('N', 'timer'), 'S2_PARAM', 'V_KEINE'),
            array('S3', 'T_STATUS', 'S3_NAME', 'S3_PARAM', 'S3_VERB'),
            array('S4', 'T_VI_GW', array('N', 'maeht'), 'S4_PARAM', 'V_KEINE'),
            array('S5', 'T_VI_GW', array('N', 'laedt'), 'S5_PARAM', 'V_KEINE'),
            array('S6', 'T_VI_GW', array('N', 'dauer'), 'S6_PARAM', 'V_KEINE'),
            array('S7', 'T_STATUS', 'S7_NAME', 'S7_PARAM', 'S7_VERB'),
            array('S8', 'T_VI_GW', array('N', 'einsheute'), 'S8_PARAM', 'V_KEINE'),
            array('S9', 'T_VI_GW', array('N', 'minheute'), 'S9_PARAM', 'V_KEINE'),
            array('S10', 'T_VI_GW', array('N', 'einswoche'), 'S10_PARAM', 'V_KEINE'),
            array('S11', 'T_VI_GW', array('N', 'minwoche'), 'S11_PARAM', 'V_KEINE'),
            array('S12', 'T_STATUS', 'S12_NAME', 'S12_PARAM', 'S12_VERB'),
            array('S13', 'T_TASTER', 'S13_NAME', 'P_APP', 'V_KEINE'),
            array('S14', 'T_VQ_GW', 'S14_NAME', 'S14_PARAM', 'S14_VERB'),
            array('S15', 'T_TASTER', 'S15_NAME', 'S15_PARAM', 'V_KEINE'),
            array('S16', 'T_VQ_GW', 'S16_NAME', 'S16_PARAM', 'S16_VERB'),
            array('S17', 'T_TASTER', 'S17_NAME', 'P_APP', 'V_KEINE'),
            array('S18', 'T_VQ_GW', 'S18_NAME', 'S18_PARAM', 'S18_VERB'),
            array('S19', 'T_SCHALTER', 'S19_NAME', 'S19_PARAM', 'V_KEINE'),
            array('S20', 'T_AUSVERZ', 'S20_NAME', 'S20_PARAM', 'S20_VERB'),
            array('S21', 'T_SCHALTUHR', 'S21_NAME', 'S21_PARAM', 'V_KEINE'),
            array('S22', 'T_SCHALTER', 'S22_NAME', 'S22_PARAM', 'V_KEINE'),
            array('S23', 'T_ODER', 'S23_NAME', 'P_KEINE', 'S23_VERB'),
            array('S24', 'T_SCHALTER', 'S24_NAME', 'S24_PARAM', 'V_KEINE'),
            array('S25', 'T_UND', 'S25_NAME', 'P_KEINE', 'S25_VERB'),
            array('S26', 'T_FLANKE', 'S26_NAME', 'S26_PARAM', 'S26_VERB'),
            array('S27', 'T_TASTER', 'S27_NAME', 'S27_PARAM', 'V_KEINE'),
            array('S28', 'T_ODER', 'S28_NAME', 'S28_PARAM', 'S28_VERB'),
            array('S29', 'T_VQ_GW', 'S29_NAME', 'S29_PARAM', 'S29_VERB'),
            array('S30', 'T_TASTER', 'S30_NAME', 'S30_PARAM', 'V_KEINE'),
            array('S31', 'T_ODER', 'S31_NAME', 'S31_PARAM', 'S31_VERB'),
            array('S32', 'T_VQ_GW', 'S32_NAME', 'S32_PARAM', 'S32_VERB'),
            array('S33', 'T_STATUS', 'S33_NAME', 'S33_PARAM', 'S33_VERB'),
            array('S34', 'T_ODER', 'S34_NAME', 'S34_PARAM', 'S34_VERB'),
            array('S35', 'T_VI', 'S35_NAME', 'S35_PARAM', 'V_KEINE'),
            array('S36', 'T_SCHWELL', 'S36_NAME', 'S36_PARAM', 'S36_VERB'),
            array('S37', 'T_SCHALTER', 'S37_NAME', 'S37_PARAM', 'V_KEINE'),
            array('S38', 'T_AUSVERZ', 'S38_NAME', 'S38_PARAM', 'S38_VERB'),
            array('S39', 'T_ODER', 'S39_NAME', 'S39_PARAM', 'S39_VERB'),
            array('S40', 'T_ODER', 'S40_NAME', 'S40_PARAM', 'S40_VERB'),
            array('S41', 'T_REGLER', 'S41_NAME', 'S41_PARAM', 'V_KEINE'),
            array('S42', 'T_FORMEL', 'S42_NAME', 'S42_PARAM', 'S42_VERB'),
            array('S43', 'T_ODER', 'S43_NAME', 'S43_PARAM', 'S43_VERB'),
            array('S44', 'T_RS', 'S44_NAME', 'S44_PARAM', 'S44_VERB'),
            array('S45', 'T_UND', 'S45_NAME', 'S45_PARAM', 'S45_VERB'),
            array('S46', 'T_IMPULS', 'S46_NAME', 'S46_PARAM', 'V_KEINE'),
            array('S47', 'T_UND', 'S47_NAME', 'S47_PARAM', 'S47_VERB'),
            array('S48', 'T_ODER', 'S48_NAME', 'S48_PARAM', 'S48_VERB'),
            array('S49', 'T_VI_GW', array('N', 'status/befehle'), 'S49_PARAM', 'V_KEINE'),
            array('S50', 'T_STATUS', 'S50_NAME', 'S50_PARAM', 'S50_VERB'),
            array('S51', 'T_SCHALTER', 'S51_NAME', 'S51_PARAM', 'V_KEINE'),
            array('S52', 'T_UND', 'S52_NAME', 'S52_PARAM', 'S52_VERB'),
        ),
    ),
);
$ld_bs_nr = array();
foreach ($ld_bs_seiten as $ld_bs_s) {
    foreach ($ld_bs_s['zeilen'] as $ld_bs_i => $ld_bs_z) { $ld_bs_nr[$ld_bs_z[0]] = $ld_bs_i + 1; }
}
$ld_bs_t = function ($schluessel) use ($ld_bs_nr, $ld_bs_mono, $ld_gpraefix) {
    $s = (string) ld_t('BAUSTEIN.' . $schluessel);
    return preg_replace_callback('/\{([BS]\d+|L:[A-Z]+\.[A-Z0-9_]+|N:[a-z0-9_\/]+|P)\}/', function ($m) use ($ld_bs_nr, $ld_bs_mono, $ld_gpraefix) {
        if (isset($ld_bs_nr[$m[1]])) { return '#' . $ld_bs_nr[$m[1]]; }
        if ($m[1] === 'P') { return ld_e($ld_gpraefix); }
        if (strncmp($m[1], 'N:', 2) === 0) { return $ld_bs_mono(ld_mqtt_gateway_name(substr($m[1], 2))); }
        if (strncmp($m[1], 'L:', 2) === 0) { return ld_e(ld_t(substr($m[1], 2))); }
        return $m[0];
    }, $s);
}; ?>
<?php echo $ld_bs_t('TEXT'); ?>
<?php foreach ($ld_bs_seiten as $ld_bs_s) { ?>
<h3><?php echo ld_e($ld_bs_s['titel']); ?></h3>
<div class="sm-hinweis"><b><?php echo ld_e(ld_t('BAUSTEIN.SO_TITEL')); ?></b>
<ol>
<?php foreach ($ld_bs_s['schritte'] as $ld_bs_k) { ?>
<li><?php echo $ld_bs_t($ld_bs_k); ?></li>
<?php } ?>
</ol>
</div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?php echo ld_e(ld_t('BAUSTEIN.T_TYP')); ?></th><th><?php echo ld_e(ld_t('BAUSTEIN.T_NAME')); ?></th><th><?php echo ld_e(ld_t('BAUSTEIN.T_PARAM')); ?></th><th><?php echo ld_e(ld_t('BAUSTEIN.T_VERB')); ?></th></tr>
<?php foreach ($ld_bs_s['zeilen'] as $ld_bs_i => $ld_bs_z) { ?>
<tr><td><?php echo $ld_bs_i + 1; ?></td><td><?php echo $ld_bs_t($ld_bs_z[1]); ?></td><td><span class="sm-mono"><?php echo is_array($ld_bs_z[2]) ? ld_e(ld_mqtt_gateway_name($ld_bs_z[2][1])) : $ld_bs_t($ld_bs_z[2]); ?></span></td><td><?php echo $ld_bs_t($ld_bs_z[3]); ?></td><td><?php echo $ld_bs_t($ld_bs_z[4]); ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><b><?php echo ld_e(ld_t('BAUSTEIN.H_TITEL')); ?></b></p>
<ul class="sm-hilfe">
<?php foreach ($ld_bs_s['hinweise'] as $ld_bs_k) { ?>
<li><?php echo $ld_bs_t($ld_bs_k); ?></li>
<?php } ?>
</ul>
<figure class="sm-bild">
<img src="<?php echo ld_e($ld_bs_s['bild']); ?>" alt="<?php echo ld_e(sprintf(ld_t('TEXT.BILD_ALT'), $ld_bs_s['titel'])); ?>" loading="lazy">
<figcaption><?php echo ld_e(sprintf(ld_t('TEXT.BILD_UNTERSCHRIFT'), $ld_bs_s['seite'])); ?></figcaption>
</figure>
<div class="sm-small"><?php echo ld_t('TEXT.MUSTERPROJEKT'); ?></div>
<?php } ?>
</div>

<details class="sm-step"><summary><b><?php echo ld_e(ld_t('TEXT.EB_HTTP_TITEL')); ?></b></summary>
<div class="sm-hilfe"><?php echo ld_e(ld_t('TEXT.EB_HTTP_TEXT')); ?></div>
<p><?php echo ld_t('TEXT.DER_MINISERVER_FRAGT'); ?> <b><?php echo ld_e(ld_t('TEXT.EINE')); ?></b> <?php echo ld_t('TEXT.ADRESSE_OHNE_ZUGANGSDATEN_AB_UND_B'); ?></p>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.SCHRITT_1_VIRTUELLER_HTTP_EINGANG_')); ?></b> <?php echo ld_e(sprintf(ld_t('TEXT.ABFRAGE_ALLE_S'), ld_polling())); ?>
<table class="sm-tbl">
<tr><th><?php echo ld_e(ld_t('TEXT.EIGENSCHAFT')); ?></th><th><?php echo ld_e(ld_t('TEXT.WERT')); ?></th></tr>
<?php
$ld_ml = ld_mowers();
if (!$ld_ml) { ?>
<tr><td>URL</td><td><span class="sm-mono">http://<?php echo $ld_host; ?>/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php</span></td></tr>
<?php }
foreach ($ld_ml as $ld_mn => $ld_mm) { ?>
<tr><td>URL <?php echo ld_e($ld_mm['name']); ?></td><td><span class="sm-mono">http://<?php echo $ld_host; ?>/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php<?php echo $ld_mn > 1 ? '?dev=' . (int) $ld_mn : ''; ?></span></td></tr>
<?php } ?>
<tr><td><?php echo ld_e(ld_t('TEXT.ABFRAGEZYKLUS')); ?></td><td><?php echo ld_e(sprintf(ld_t('TEXT.SEKUNDEN_N'), ld_polling())); ?></td></tr>
</table>

</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.SCHRITT_3_BEFEHLSERKENNUNGEN')); ?></b>
<div class="sm-hilfe"><?php echo ld_t('TEXT.CHECK_HILFE'); ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:34%;"><?php echo ld_e(ld_t('TEXT.BEFEHLSERKENNUNG')); ?></th><th><?php echo ld_e(ld_t('TEXT.BEDEUTUNG')); ?></th></tr>
<?php

foreach ($ld_felder as $ld_name => $ld_f) { ?>
<tr><td><span class="sm-mono"><?php echo ld_e(ld_check($ld_name)); ?></span></td><td><?php echo ld_e(ld_feld_text($ld_name)); ?></td></tr>
<?php } ?>
</table>
</div>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.SCHRITT_4_STEUERUNG')); ?></b>
<table class="sm-tbl">
<tr><th><?php echo ld_e(ld_t('TEXT.EIGENSCHAFT')); ?></th><th><?php echo ld_e(ld_t('TEXT.WERT')); ?></th></tr>
<tr><td><?php echo ld_e(ld_t('TEXT.ADRESSE_VIRTUELLER_AUSGANG')); ?></td><td><span class="sm-mono">http://<?php echo $ld_host; ?></span> &mdash; <b><?php echo ld_e(ld_t('TEXT.OHNE')); ?></b> <?php echo ld_e(ld_t('TEXT.BENUTZER_UND_PASSWORT')); ?></td></tr>
</table>
<?php

$ld_bml = ld_mowers();
if (!$ld_bml) { $ld_bml = array(1 => array('name' => '')); }
foreach ($ld_bml as $ld_bn => $ld_bm) { ?>
<?php if (count($ld_bml) > 1) { ?><div class="sm-h3"><?php echo ld_e(sprintf(ld_t('TEXT.BEFEHLE_FUER'), (int) $ld_bn, $ld_bm['name'])); ?></div><?php } ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:52%;"><?php echo ld_e(ld_t('TEXT.BEFEHL_BEI_EIN')); ?></th><th><?php echo ld_e(ld_t('TEXT.WIRKUNG')); ?></th></tr>
<?php

$ld_befehle = array(
    'auto' => 'B_AUTO', 'home' => 'B_HOME', 'man' => 'B_MAN', 'eod' => 'B_EOD', 'start' => 'B_START', 'stop' => 'B_STOP',
    'job&amp;p=&lt;v&gt;' => 'B_JOB', 'job&amp;p=duration%3D&lt;v&gt;%26kante%3D1' => 'B_JOB_KANTE', 'kante' => 'B_KANTE',
    'party&amp;p=1' => 'B_PARTY', 'pause&amp;p=&lt;v&gt;' => 'B_PAUSE', 'regenverz&amp;p=&lt;v&gt;' => 'B_REGENVERZ', 'sperre&amp;p=1' => 'B_SPERRE',
    'zone&amp;p=&lt;v&gt;' => 'B_ZONE', 'mehrzeit&amp;p=&lt;v&gt;' => 'B_MEHRZEIT', 'drehmoment&amp;p=&lt;v&gt;' => 'B_DREHMOMENT',
    'sicherheim' => 'B_SICHERHEIM', 'neustart' => 'B_NEUSTART', 'aktualisieren' => 'B_AKTUALISIEREN', 'blade_reset' => 'B_BLADE',
);
$ld_befehle = array_map(function ($k) { return ld_t('TEXT.' . $k); }, $ld_befehle);
foreach ($ld_befehle as $ld_b => $ld_bt) { ?>
<tr><td><span class="sm-mono">/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?cmd=<?php echo $ld_b; ?><?php echo $ld_bn > 1 ? '&amp;dev=' . (int) $ld_bn : ''; ?>&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?></span></td><td><?php echo ld_e($ld_bt); ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>
<div class="sm-hilfe"><?php echo ld_t('TEXT.GLEICHWERT_HILFE'); ?></div>
<div class="sm-warnung"><?php echo ld_t('TEXT.TOKEN_NOETIG'); ?></div>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.H_TOKEN')); ?></b>
<table class="sm-tbl">
<tr><th><?php echo ld_e(ld_t('TEXT.EIGENSCHAFT')); ?></th><th><?php echo ld_e(ld_t('TEXT.WERT')); ?></th></tr>
<tr><td><?php echo ld_e(ld_t('TEXT.AKTUELLES_TOKEN')); ?></td><td><span class="sm-mono"><?php echo ld_e($ld_cfg['aktionstoken']); ?></span></td></tr>
</table>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <?php echo ld_fmt_feld(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="token_neu" value="1"><?php echo ld_e(ld_t('TEXT.K_TOKEN_NEU')); ?></button>
  </form>
</div>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.SCHRITT_5_AUSFALL')); ?></b><br>
<?php echo ld_t('TEXT.AUSFALL_TEXT'); ?>
</div>

<h2><?php echo ld_e(ld_t('TEXT.H_VORLAGE')); ?></h2>
<div class="sm-hinweis"><?php echo ld_t('TEXT.H_VORLAGE_TEXT'); ?></div>
<div class="sm-knopfreihe">
<form action="index.php" method="post">
  <?php echo ld_fmt_feld(); ?>
  <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
  <?php $ld_vml = ld_mowers(); if (count($ld_vml) > 1) { ?>
  <label style="display:inline-flex;align-items:center;gap:6px;margin-right:10px;">
      <?php echo ld_e(ld_t('TEXT.VORLAGE_FUER')); ?>
      <select data-role="none" name="vorlage_dev">
      <?php foreach ($ld_vml as $ld_vn => $ld_vm) { ?>
          <option value="<?php echo (int) $ld_vn; ?>"><?php echo (int) $ld_vn; ?>: <?php echo ld_e($ld_vm['name']); ?></option>
      <?php } ?>
      </select>
  </label>
  <?php } else { ?>
  <input data-role="none" type="hidden" name="vorlage_dev" value="1">
  <?php } ?>
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="1"><?php echo ld_e(ld_t('TEXT.K_VORLAGE')); ?></button>
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage_vo" value="1"><?php echo ld_e(ld_t('TEXT.K_VORLAGE_VO')); ?></button>
</form>
</div>

<div class="sm-step"><b><?php echo ld_e(ld_t('TEXT.SCHRITT_7_GEGENPROBE')); ?></b><br>
<?php echo ld_t('TEXT.GEGENPROBE_TEXT'); ?><br>
<span class="sm-mono">http://<?php echo $ld_host; ?>/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?json=1</span>
</div>
</details>
</div>

<!-- ================= Test ================= -->
<div class="sm-seite<?php echo $ld_tab === 'tab-test' ? ' sm-active' : ''; ?>" id="tab-test">
<h2><?php echo ld_e(ld_t('TEXT.H_SELBSTPRUEFUNG')); ?></h2>
<div class="sm-hilfe"><?php echo ld_t('TEXT.SELBST_HILFE'); ?></div>
<table class="sm-tbl sm-pruef">
<?php

foreach (ld_selbsttest(__FILE__, $ld_reiter, $ld_tab === 'tab-test') as $ld_z) {
    list($ld_schl, $ld_ok, $ld_txt) = $ld_z;
    $ld_zeichen = ($ld_ok === 1) ? '&#10004;' : (($ld_ok === 2) ? '&ndash;' : '&#10008;');
    $ld_farbe = ($ld_ok === 1) ? 'sm-an' : (($ld_ok === 2) ? '' : 'sm-aus');
?>
<tr><td class="<?php echo $ld_farbe; ?>"><?php echo isset($ld_z[3]) ? $ld_z[3] : $ld_zeichen; ?></td><td style="width:34%;"><?php echo ld_e(ld_t($ld_schl)); ?></td><td style="overflow-wrap:anywhere;"><?php echo $ld_txt; ?></td></tr>
<?php } ?>
</table>
<div class="sm-hilfe"><?php echo ld_t('TEXT.SELBST_STRICH'); ?></div>

<?php
$ld_bbz = ld_bruecke_pruefzeilen(); ?>
<h3 class="sm-h3"><?php echo ld_e(ld_t('BEFEHL.H_TEST')); ?></h3>
<details><summary><?php echo ld_e(ld_t('BEFEHL.H_PRUEFEN')); ?></summary>
<div class="sm-log"><?php echo ld_e($ld_bbz ? implode("\n", $ld_bbz) : ld_t('BEFEHL.P_FEHLT')); ?></div>
</details>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo ld_e(ld_t('LEGENDE.LESEN')); ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?php echo ld_e(ld_t('LEGENDE.TECHNIK')); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ld_e(ld_t('LEGENDE.AKTION')); ?></span>
</div>

<h3 class="sm-h3"><?php echo ld_e(ld_t('TEXT.ANSEHEN')); ?></h3>
<div class="sm-knopfreihe">
<a data-role="none" class="sm-btn sm-b-lesen" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php" target="_blank"><?php echo ld_e(ld_t('TEXT.LOXONE_ZEILE_ABRUFEN')); ?></a>
<a data-role="none" class="sm-btn sm-b-lesen" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?json=1" target="_blank"><?php echo ld_e(ld_t('TEXT.JSON_ANSICHT')); ?></a>
</div>

<h3 class="sm-h3"><?php echo ld_e(ld_t('TEXT.TECHNISCHE_AUSKUNFT')); ?></h3>
<div class="sm-knopfreihe">
<a data-role="none" class="sm-btn sm-b-technik" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?debug=1&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?>" target="_blank"><?php echo ld_e(ld_t('TEXT.DEBUG')); ?></a>
<a data-role="none" class="sm-btn sm-b-technik" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?selftest=1&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?>" target="_blank"><?php echo ld_e(ld_t('TEXT.K_SELFTEST')); ?></a>
<a data-role="none" class="sm-btn sm-b-technik" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?cmd=auto&amp;probe=1&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?>" target="_blank"><?php echo ld_e(ld_t('TEXT.K_TROCKEN')); ?></a>
</div>

<h3 class="sm-h3"><?php echo ld_e(ld_t('TEXT.H_ROH')); ?></h3>
<div class="sm-hilfe"><?php echo ld_t('TEXT.ROH_HILFE'); ?></div>
<details><summary><?php echo ld_e(ld_t('TEXT.ROH_ZEIGEN')); ?></summary>
<div class="sm-log"><?php echo ld_e(ld_rohdaten($ld_dienst)); ?></div>
</details>

<h3 class="sm-h3"><?php echo ld_e(ld_t('TEXT.LST_ETWAS_AUS')); ?></h3>
<div class="sm-hilfe"><?php echo ld_t('TEXT.SCHALTEN_HINWEIS'); ?></div>
<div class="sm-knopfreihe">
<a data-role="none" class="sm-btn sm-b-aktion" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?ptest=1&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?>" target="_blank"><?php echo ld_e(ld_t('TEXT.TEST_PUSHNACHRICHT')); ?></a>
<a data-role="none" class="sm-btn sm-b-aktion" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?cmd=auto&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?>" target="_blank"><?php echo ld_e(ld_t('TEXT.AUTOMATIK')); ?></a>
<a data-role="none" class="sm-btn sm-b-aktion" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?cmd=home&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?>" target="_blank"><?php echo ld_e(ld_t('TEXT.NACH_HAUSE')); ?></a>
<a data-role="none" class="sm-btn sm-b-aktion" href="/plugins/<?php echo ld_e($ld_plugin); ?>/mower.php?cmd=stop&amp;token=<?php echo ld_e($ld_cfg['aktionstoken']); ?>" target="_blank"><?php echo ld_e(ld_t('TEXT.STOPP')); ?></a>
<form action="index.php" method="post">
  <?php echo ld_fmt_feld(); ?>
  <input data-role="none" type="hidden" name="activetab" value="tab-test">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="tts_test" value="1"><?php echo ld_e(ld_t('TEXT.K_TESTANSAGE')); ?></button>
<?php
if (ld_mit_zielen()) { echo ansage_testknoepfe_html(ld_tts(), ld_ansage_k(), array('klasse' => 'sm-btn sm-b-aktion')); } ?>
</form>
<?= ld_ansage_lage_html() ?>
</div>
<div class="sm-small"><?php echo ld_t('TEXT.NACH_HAUSE_IST_DER_UNGEFHRLICHSTE_'); ?></div>

<?php if ($ld_fehlerliste) { ?>
<h3 class="sm-h3"><?php echo ld_e(ld_t('TEXT.H_FEHLERHISTORIE')); ?></h3>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:150px;"><?php echo ld_e(ld_t('TEXT.ZEITPUNKT')); ?></th><th style="width:24%;"><?php echo ld_e(ld_t('TEXT.NAME')); ?></th><th style="width:70px;">Code</th><th><?php echo ld_e(ld_t('TEXT.BEDEUTUNG')); ?></th></tr>
<?php foreach (array_reverse($ld_fehlerliste) as $ld_fe) { $ld_fe = array_filter((array) $ld_fe, 'is_scalar') + array('ts' => 0, 'name' => '', 'code' => 0, 'text' => ''); ?>
<tr><td><?php echo ld_e(date('d.m.Y H:i', (int) $ld_fe['ts'])); ?></td><td><?php echo ld_e($ld_fe['name']); ?></td><td><?php echo (int) $ld_fe['code']; ?></td><td><?php echo ld_e($ld_fe['text']); ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>

<h2><?php echo ld_e(ld_t('TEXT.H_CODES')); ?></h2>
<div class="sm-hilfe"><?php echo ld_t('TEXT.CODES_HILFE'); ?></div>
<div class="sm-breit">
<table class="sm-tbl"><tr><th><?php echo ld_e(ld_t('TEXT.C_LANDROID')); ?></th><th><?php echo ld_e(ld_t('TEXT.BEDEUTUNG')); ?></th><th>CODE</th><th><?php echo ld_e(ld_t('TEXT.C_ROBONECT')); ?></th></tr>
<?php foreach (ld_schnittstelle()['status'] as $ld_ls => $ld_x) { ?>
<tr><td><?php echo (int) $ld_ls; ?></td><td><?php echo ld_e(ld_lstatus_text($ld_ls, ld_sprache())); ?></td><td><?php echo (int) $ld_x['code']; ?></td><td><?php echo ld_e(ld_t('CODE.C' . (int) $ld_x['code'])); ?></td></tr>
<?php } ?>
</table>
</div>
<details><summary><?php echo ld_e(ld_t('TEXT.H_FEHLERCODES')); ?></summary>
<div class="sm-breit">
<table class="sm-tbl"><tr><th>FEHLER</th><th><?php echo ld_e(ld_t('TEXT.BEDEUTUNG')); ?></th><th>CODE</th></tr>
<?php foreach (array_keys(ld_schnittstelle()['fehler']) as $ld_le) { ?>
<tr><td><?php echo (int) $ld_le; ?></td><td><?php echo ld_e(ld_lfehler_text($ld_le, ld_sprache())); ?></td><td><?php echo (int) $ld_le === 0 ? '&ndash;' : ((int) $ld_le === (int) ld_schnittstelle()['fehler_regen'] ? ld_e(ld_t('TEXT.C_REGEN')) : ld_code_aus(0, (int) $ld_le, 0)); ?></td></tr>
<?php } ?>
</table>
</div>
</details>
</div>

<!-- ================= Logdateien ================= -->
<div class="sm-seite<?php echo $ld_tab === 'tab-log' ? ' sm-active' : ''; ?>" id="tab-log">
<h2><?php echo ld_e($ld_reiter['tab-log']); ?></h2>
<div class="sm-small" style="margin-bottom:8px;"><?php echo ld_t('TEXT.PROTOKOLLIERT_WERDEN_STATUSNDERUNG'); ?><br><?php echo ld_t('TEXT.LOG_RAMDISK'); ?><br><?php echo ld_e(ld_t('TEXT.DATEI')); ?> <span class="sm-mono"><?php echo ld_e($ld_logfile); ?></span></div>
<?php if ($ld_loglines) { ?>
<div class="sm-log"><?php echo ld_e(implode("\n", $ld_loglines)); ?></div>
<?php } else { ?>
<div class="sm-alert sm-info"><?php echo ld_e(ld_t('TEXT.NOCH_KEINE_PROTOKOLL_EINTRGE_VORHA')); ?>
<br><?php echo ld_e($ld_lauf['ts'] > 0
    ? sprintf(ld_t('TEXT.LOG_LEER_LAUF'), date('d.m.Y H:i:s', (int) $ld_lauf['ts']), (int) $ld_lauf['zaehler'])
    : ld_t('TEXT.PRUEF_CRON_NIE')); ?>
<br><?php echo ld_e(ld_t('TEXT.LOG_LEER_WARTUNG')); ?></div>
<?php } ?>
<h3 class="sm-h3"><?php echo ld_e(ld_t('ZUGANG.DIENSTLOG')); ?></h3>
<div class="sm-small"><?php echo ld_e(ld_t('TEXT.DATEI')); ?> <span class="sm-mono"><?php echo ld_e($ld_p['dienstlog']); ?></span></div>
<?php $ld_dl = is_file($ld_p['dienstlog']) ? array_reverse(ld_log_tail($ld_p['dienstlog'], 200)) : array(); ?>
<?php if ($ld_dl) { ?>
<div class="sm-log"><?php echo ld_e(implode("\n", $ld_dl)); ?></div>
<?php } else { ?>
<div class="sm-alert sm-info"><?php echo ld_e(ld_t('ZUGANG.DIENSTLOG_LEER')); ?></div>
<?php } ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ld_e(ld_t('LEGENDE.AKTION')); ?></span>
</div>
<div class="sm-knopfreihe">
<form action="index.php" method="post">
    <?php echo ld_fmt_feld(); ?>
    <input data-role="none" type="hidden" name="clearlog" value="1">
    <input data-role="none" type="hidden" name="activetab" value="tab-log">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?php echo ld_e(ld_t('TEXT.PROTOKOLL_LEEREN')); ?></button>
</form>
</div>
</div>

</div>
<script>
(function () {
    var tabs = document.querySelectorAll('.sm-tab');
    function activate(id) {
        tabs.forEach(function (t) { t.classList.toggle('sm-active', t.dataset.ziel === id); });
        document.querySelectorAll('.sm-seite').forEach(function (p) { p.classList.toggle('sm-active', p.id === id); });
        document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
        if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
    }
    tabs.forEach(function (t) { t.addEventListener('click', function (e) { e.preventDefault(); activate(t.dataset.ziel); }); });
    activate(<?php echo json_encode($ld_tab); ?>);
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>
<?php
if ($ld_frame) { LBWeb::lbfooter(); }
