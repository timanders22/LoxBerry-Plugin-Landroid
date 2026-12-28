<?php
return array(
    'name' => 'Landroid',
    'bibliothek' => 'html/ld_lib.php',
    'lage' => 'ld_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('landroid.json' => '.backup.json', 'zugang.json' => '.backup.zugang.json'),
    'vorher' => function () { ld_nur_lesen(true); },
);
