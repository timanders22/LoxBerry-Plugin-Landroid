<?php

$ld_bib = dirname(__DIR__, 3) . '/webfrontend/html/plugins/' . basename(__DIR__) . '/ld_lib.php';
if (!is_file($ld_bib)) { $ld_bib = dirname(__DIR__) . '/webfrontend/html/ld_lib.php'; }
if (!is_file($ld_bib)) {
    fwrite(STDERR, 'cron.php: ld_lib.php nicht gefunden: ' . $ld_bib . "\n");
    exit(1);
}
require_once $ld_bib;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "CRON;OK=0;ERR=NUR_CLI\n";
    exit(1);
}

if (isset($argv[1]) && $argv[1] === '--mqtt-leeren') {
    ld_nur_lesen(true);
    if (ld_paths()['lbhome'] === '') {
        echo '<INFO> MQTT: keine LoxBerry-Wurzel - zurueckbehaltene Themen wurden nicht geleert.' . "\n";
        exit(0);
    }
    exit(ld_mqtt_leeren() === 1 ? 1 : 0);
}

$ld_sofort = isset($argv[1]) && $argv[1] === '--sofort';

ld_keine_wurzel_abbruch('cron.php');

if (ld_upgrade_marke_gilt()) {
    ld_log_roh('Cron: eine Aktualisierung laeuft (' . basename(ld_paths()['marke'])
        . ') - dieser Lauf wird ausgesetzt.');
    echo "SKIP;GRUND=AKTUALISIERUNG\n";
    exit(0);
}

$ld_sperre = ld_tmpdir() . '/cron.lock';
$ld_fh = @fopen($ld_sperre, 'c');
if ($ld_fh === false) {
    ld_log('Der Cron-Lauf konnte seine Sperrdatei nicht anlegen: ' . $ld_sperre);
    echo "FEHLER;GRUND=SPERRE\n";
    exit(1);
}
@chmod($ld_sperre, 0644);

$ld_frei = flock($ld_fh, LOCK_EX | LOCK_NB);
for ($i = 0; !$ld_frei && $ld_sofort && $i < 50; $i++) {
    usleep(100000);
    $ld_frei = flock($ld_fh, LOCK_EX | LOCK_NB);
}
if (!$ld_frei) {
    $ld_wer = trim((string) @file_get_contents($ld_sperre));
    $ld_seit = time() - (int) @filemtime($ld_sperre);
    fclose($ld_fh);
    echo 'SKIP;GRUND=LAEUFT_NOCH;SEIT=' . $ld_seit . 's;PID=' . $ld_wer . "\n";
    exit(0);   
}
ftruncate($ld_fh, 0);
fwrite($ld_fh, (string) getmypid());
fflush($ld_fh);

register_shutdown_function(function () use ($ld_fh) {
    if (is_resource($ld_fh)) { @flock($ld_fh, LOCK_UN); @fclose($ld_fh); }
});

$ld_cfg = $ld_sofort ? ld_config() : ld_dienst_pflege();
if (!$ld_sofort) { ld_abo_datei(isset($ld_cfg['mqtt_topic']) ? $ld_cfg['mqtt_topic'] : '', true); }

$ld_dienst = ld_dienst_stand();
$ld_stand = array();
$ld_gut = array();
foreach (ld_mowers() as $n => $m) {
    $ld_stand[$n] = ld_state($n, $ld_dienst);
    ld_state_melden($n, $ld_stand[$n]);
    if (!empty($ld_stand[$n]['ok'])) { $ld_gut[] = $n; }
}

ld_events_check($ld_stand);
ld_verlauf_merken($ld_stand);
$ld_lauf = $ld_sofort ? ld_lauf_lesen() : ld_lauf_vermerken($ld_gut ? 1 : 0, $ld_gut);

foreach ($ld_stand ? $ld_stand : array(1 => ld_state(1, $ld_dienst)) as $n => $st) {
    $sig = ld_mqtt_signatur($n, $st);
    $sigf = ld_tmpdir() . '/mqtt_sig_' . $n . '.txt';
    $beat = ld_tmpdir() . '/mqtt_beat_' . $n;
    $old = is_file($sigf) ? (string) file_get_contents($sigf) : '';
    $ld_voll = !$ld_sofort && (!is_file($beat) || abs(time() - filemtime($beat)) > 1800);
    $ld_art = $ld_voll ? 'voll' : ($sig !== $old ? 'aenderung' : '');
    if ($ld_art !== '' && ld_mqtt_publish($st, $n, $ld_art)) {
        @file_put_contents($sigf, $sig);
        if ($ld_voll) { @touch($beat); }
    }
}

if (!$ld_sofort) {
    ld_mqtt_lebenszeichen($ld_stand);
    ld_mqtt_ausgetragen();
    ld_bruecke_waechter();
}

echo 'OK;GEMESSEN=' . ($ld_gut ? 1 : 0) . ';MAEHER=' . count($ld_stand)
   . ';ZAEHLER=' . (int) $ld_lauf['zaehler'] . "\n";
