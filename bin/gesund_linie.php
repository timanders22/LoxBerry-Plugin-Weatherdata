<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Weatherdata',
    'bibliothek' => 'html/wd_lib.php',
    'vorher' => function () { wd_nur_lesen(true); },
    'lage' => 'wd_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('weatherdata.json' => '.backup.json'),
);
