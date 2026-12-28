<?php
if (!function_exists('ld_config')) {
    $ld_kand = array(dirname(__DIR__, 3) . '/webfrontend/html/plugins/' . basename(__DIR__) . '/ld_lib.php', dirname(__DIR__) . '/webfrontend/html/ld_lib.php');
    foreach ($ld_kand as $ld_k) {
        if (is_file($ld_k)) { require_once $ld_k; break; }
    }
}
$ld_zehn = 'Auftraege: Anhalten und wieder Starten binnen einer Minute muss gehen';
$ld_sechzig = 'wie die Gleichwert-Sperre des Plugins; schont die Tagesgrenze der Cloud';
$ld_neu = function ($cmd, $titel, $kachel, array $art, $sperre, $grund) {
    return $art + array('art' => 'puls', 'eingreifend' => true, 'sperre_s' => $sperre, 'begruendung' => $grund,
        'titel' => $titel . ' (MQTT)', 'kachel' => 'BEFEHL.K_' . $kachel, 'quittung' => 'ausgefuehrt',
        'tun' => function ($w, $t) use ($cmd, $art) {
            return ld_befehl_ergebnis(ld_command($cmd, isset($t['nr']) ? (int) $t['nr'] : 1, $art ? (string) $w : '', false, 'mqtt'));
        });
};
$ld_ganz = function ($von, $bis) { return array('art' => 'ganz', 'min' => $von, 'max' => $bis); };
$ld_schalter = array('art' => 'schalter');
$ld_liste = array(
    'starten' => $ld_neu('start', 'Landroid Mähen starten', 'STARTEN', array(), 10, $ld_zehn),
    'anhalten' => $ld_neu('stop', 'Landroid Mähen anhalten', 'ANHALTEN', array(), 10, $ld_zehn),
    'automatik' => $ld_neu('auto', 'Landroid Automatik', 'AUTOMATIK', array(), 60, $ld_sechzig),
    'heim' => $ld_neu('home', 'Landroid zur Ladestation', 'HEIM', array(), 60, $ld_sechzig),
    'feierabend' => $ld_neu('eod', 'Landroid Ende des Tages', 'FEIERABEND', array(), 60, $ld_sechzig),
    'handbetrieb' => $ld_neu('man', 'Landroid Handbetrieb', 'HANDBETRIEB', array(), 60, $ld_sechzig),
    'auftrag' => $ld_neu('job', 'Landroid Mähauftrag Minuten', 'AUFTRAG', $ld_ganz(30, 480), 60, $ld_sechzig),
    'kante' => $ld_neu('kante', 'Landroid Kante schneiden', 'KANTE', array(), 60, $ld_sechzig),
    'party' => $ld_neu('party', 'Landroid Partymodus', 'PARTY', $ld_schalter, 60, $ld_sechzig),
    'pause' => $ld_neu('pause', 'Landroid Pause Minuten', 'PAUSE', $ld_ganz(1, 1440), 60, $ld_sechzig),
    'regenverzoegerung' => $ld_neu('regenverz', 'Landroid Regenverzögerung Minuten', 'REGENVERZ', $ld_ganz(0, 720), 60, $ld_sechzig),
    'tastensperre' => $ld_neu('sperre', 'Landroid Tastensperre', 'SPERRE', $ld_schalter, 60, $ld_sechzig),
    'zone' => $ld_neu('zone', 'Landroid Startzone', 'ZONE', $ld_ganz(1, 4), 60, $ld_sechzig),
    'mehrzeit' => $ld_neu('mehrzeit', 'Landroid Mehrzeit Prozent', 'MEHRZEIT', $ld_ganz(-100, 100), 60, $ld_sechzig),
    'aktualisieren' => array('eingreifend' => false) + $ld_neu('aktualisieren', 'Landroid Werte anfordern', 'AKTUALISIEREN', array(), 60, $ld_sechzig),
    'messer_gewechselt' => array('art' => 'puls', 'eingreifend' => false, 'titel' => 'Landroid Messerwechsel quittieren (MQTT)',
        'kachel' => 'BEFEHL.K_MESSER', 'quittung' => 'ausgefuehrt',
        'tun' => function ($w, $t) { return ld_befehl_messer(isset($t['nr']) ? (int) $t['nr'] : 1); }),
);
$ld_befehle = $ld_liste;
foreach ($ld_liste as $ld_n => $ld_x) {
    $ld_x['titel'] = preg_replace('/ \(MQTT\)\z/', ' Mäher n (MQTT)', $ld_x['titel']);
    $ld_befehle['{nr}/' . $ld_n] = $ld_x;
}
return array(
    'fassung' => 1,
    'linie' => 'worxlandroid',
    'plugin' => 'Landroid',
    'geladen' => function_exists('ld_config') && function_exists('ld_command') && function_exists('ld_befehl_ergebnis'),
    'zweiter_haken' => 'steuern_ein',
    'einstellungen' => function () { return ld_befehle_einstellungen(); },
    'protokoll' => function ($stufe, $text) { ld_log(($stufe === 'INFO' ? '' : $stufe . ': ') . $text); },
    'teile' => array('nr' => '[2-9]'),
    'befehle' => $ld_befehle,
);
