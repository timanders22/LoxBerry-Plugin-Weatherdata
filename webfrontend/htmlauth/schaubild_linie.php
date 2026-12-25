<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('wd_config')) {
    foreach (array(dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/wd_lib.php', dirname(__DIR__) . '/html/wd_lib.php') as $wd_k) {
        if (is_file($wd_k)) { require_once $wd_k; break; }
    }
    unset($wd_k);
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('wd_schaubild')) {

/** Aufeinanderfolgende Stunden gleicher Art zu Strecken; $stunden = Liste array(ts, wert, art), art '' = keine Strecke. */
function wd_schaubild_strecken(array $stunden, $text)
{
    $aus = array();
    $a = null;
    foreach ($stunden as $z) {
        if ($a !== null && ($a['art'] !== $z[2] || $z[0] !== $a['bis'])) { $aus[] = $a; $a = null; }
        if ($z[2] === '') { continue; }
        if ($a === null) { $a = array('von' => $z[0], 'bis' => $z[0], 'art' => $z[2], 'w' => array()); }
        $a['bis'] = $z[0] + 3600;
        $a['w'][] = $z[1];
    }
    if ($a !== null) { $aus[] = $a; }
    return array_map(function ($x) use ($text) { return array('von' => $x['von'], 'bis' => $x['bis'], 'art' => $x['art'], 'text' => $text($x)); }, $aus);
}

function wd_schaubild_zeit($von, $bis, array $L)
{
    return sprintf(wd_t('BILD.ZEITRAUM'), schaubild_wochentag($von, $L) . ' ' . date('H:i', $von), (date('Y-m-d', $von) === date('Y-m-d', $bis) ? '' : schaubild_wochentag($bis, $L) . ' ') . date('H:i', $bis));
}

function wd_schaubild_leiste(array $c, array $st, array $std, $von, $bis, $jetzt)
{
    $L = array('t' => 'wd_t');
    $spuren = array();
    $lagen = isset($st['lagen']) && is_array($st['lagen']) ? $st['lagen'] : array();
    foreach ($lagen as $l) {
        $a = max($von, (int) $l['beginn']);
        $e = (int) ($l['ende'] ?? 0) > 0 ? min($bis, (int) $l['ende']) : $bis;
        if ($e <= $a) { continue; }
        $stufe = max(1, min(4, (int) $l['stufe']));
        $name = !empty($l['art']) && ($st['warn_quelle'] ?? '') === 'meteoalarm' ? (string) $l['art'] : wd_warn_name($l, wd_sprache());
        $spuren[] = array('name' => $name, 'unter' => sprintf(wd_t('BILD.STUFE'), $stufe), 'strecken' => array(array('von' => $a, 'bis' => $e, 'art' => $stufe >= 3 ? 'schlecht' : ($stufe === 2 ? 'ernst' : 'warn'),
            'text' => $name . ', ' . sprintf(wd_t('BILD.STUFE'), $stufe) . ', ' . wd_schaubild_zeit((int) $l['beginn'], (int) ($l['ende'] ?? 0) > 0 ? (int) $l['ende'] : $bis, $L))));
    }
    if (!$spuren) { $spuren[] = array('name' => wd_t('BILD.WARNUNGEN'), 'unter' => wd_t(!empty($st['warn_ok']) ? 'BILD.WARN_KEINE' : 'BILD.WARN_OFFEN'), 'strecken' => array()); }
    $boe = array();
    $max = null;
    foreach ($std as $z) {
        $w = isset($z['b']) && is_numeric($z['b']) ? (float) $z['b'] : null;
        if ($w !== null) { $max = $max === null ? $w : max($max, $w); }
        $boe[] = array((int) $z['ts'], $w, $w === null ? '' : ($w >= (float) $c['sturm_kmh'] ? 'schlecht' : ($w >= 50 ? 'warn' : '')));
    }
    $spuren[] = array('name' => wd_t('BILD.BOEEN'), 'unter' => $max === null ? wd_t('BILD.OHNE') : sprintf(wd_t('BILD.BIS'), schaubild_zahl($max, 0, $L) . ' km/h'),
        'strecken' => wd_schaubild_strecken($boe, function ($x) use ($L) { return sprintf(wd_t('BILD.BOE_TEXT'), schaubild_zahl(max($x['w']), 0, $L), wd_schaubild_zeit($x['von'], $x['bis'], $L)); }));
    $legende = array('warn' => wd_t('BILD.L_WARN'), 'ernst' => wd_t('BILD.L_ERNST'), 'schlecht' => wd_t('BILD.L_SCHLECHT'));
    if (!empty($c['haus_pv_ein'])) {
        $pv = wd_pv_ergebnis($c, $jetzt);
        $s = array();
        foreach ($pv['stunden'] as $ts => $w) { if ($ts > $von && $ts <= $bis) { $s[] = array($ts - 3600, $w, $w > 0 ? 'gut' : ''); } }
        $kwh = function ($t) use ($L) { return $t === null ? '–' : schaubild_zahl($t['kwh'], 1, $L) . ' kWh'; };
        $spuren[] = array('name' => wd_t('BILD.PV'), 'unter' => sprintf(wd_t('BILD.PV_TAGE'), $kwh($pv['heute']), $kwh($pv['morgen'])),
            'strecken' => wd_schaubild_strecken($s, function ($x) use ($L) { return sprintf(wd_t('BILD.PV_TEXT'), schaubild_zahl(array_sum($x['w']) / 1000, 1, $L), schaubild_zahl(max($x['w']), 0, $L), wd_schaubild_zeit($x['von'], $x['bis'], $L)); }));
        $legende['gut'] = wd_t('BILD.L_PV');
    }
    return array('spuren' => $spuren, 'legende' => $legende);
}

function wd_schaubild()
{
    $c = wd_config();
    $st = wd_json_lesen(wd_tmpdir(false) . '/zustand.json');
    $st = is_array($st) ? $st : array();
    $L = array('t' => 'wd_t');
    $jetzt = time();
    $von = $jetzt - $jetzt % 3600;
    $bis = $von + 48 * 3600;
    $std = array();
    foreach (isset($st['seite']['std']) && is_array($st['seite']['std']) ? $st['seite']['std'] : array() as $z) { if (is_array($z) && isset($z['ts']) && (int) $z['ts'] >= $von && (int) $z['ts'] < $bis) { $std[] = $z; } }
    $zahl = function ($z, $k) { return isset($z[$k]) && is_numeric($z[$k]) ? (float) $z[$k] : null; };
    $her = isset($st['herkunft']) && is_array($st['herkunft']) ? $st['herkunft'] : array();
    $ist = function ($k, $einheit, $nk) use ($st, $her, $L, $zahl) {
        $w = $zahl(isset($st['jetzt']) && is_array($st['jetzt']) ? $st['jetzt'] : array(), $k);
        return $w === null ? '' : sprintf(wd_t('BILD.JETZT_' . strtoupper($k)), schaubild_zahl($w, $nk, $L) . ' ' . $einheit, wd_herkunft_name($her[$k] ?? '')) . ' ';
    };
    $quelle = $std ? sprintf(wd_t('BILD.QUELLE'), wd_herkunft_name($her['prog'] ?? '')) : '';
    $t = array();
    $regen = array();
    $nass = 0.0;
    foreach ($std as $z) {
        $ts = (int) $z['ts'];
        $t[] = array($ts, $zahl($z, 't'));
        $r = $zahl($z, 'r');
        $nass = max($nass, (float) $r);
        $text = schaubild_wochentag($ts, $L) . ' ' . date('H:i', $ts);
        if ($zahl($z, 'rw') !== null) { $text .= ', ' . sprintf(wd_t('BILD.WAHRSCHEINLICH'), schaubild_zahl($zahl($z, 'rw'), 0, $L)); }
        if ($zahl($z, 's') > 0) { $text .= ', ' . sprintf(wd_t('BILD.SCHNEE'), schaubild_zahl($zahl($z, 's'), 1, $L)); }
        $regen[] = array('name' => date('G', $ts) === '0' ? schaubild_wochentag($ts, $L) : date('G', $ts), 'text' => $text, 'wert' => $r, 'art' => $r !== null && $r >= (float) $c['regen1h_mm'] ? 'schlecht' : '', 'jetzt' => $ts === $von);
    }
    $grad = array_filter(array_column($t, 1), 'is_float');
    $linien = array();
    if ($grad && max($grad) > (float) $c['hitze1_c'] - 8) { $linien[] = array('name' => wd_t('BILD.B_HITZE1_C'), 'wert' => (float) $c['hitze1_c'], 'art' => 'schlecht', 'regler' => 'hitze1_c'); }
    if ($grad && min($grad) < (float) $c['frost_c'] + 8) { $linien[] = array('name' => wd_t('BILD.B_FROST_C'), 'wert' => (float) $c['frost_c'], 'art' => 'plan', 'regler' => 'frost_c'); }
    $grenze = (float) $c['regen1h_mm'];
    $stark = $nass < $grenze / 3 ? array() : array('min' => 0, 'max' => 1.2 * max($nass, $grenze), 'linien' => array(array('name' => wd_t('BILD.B_REGEN1H_MM'), 'wert' => $grenze, 'art' => 'schlecht', 'regler' => 'regen1h_mm')));
    $leer = wd_t(wd_position($c) === null ? 'BILD.LEER_ORT' : 'BILD.LEER');
    $regler = array();
    foreach (array('hitze1_c' => array('°C', 1, 0.5), 'frost_c' => array('°C', 1, 0.5), 'regen1h_mm' => array('mm', 0, 1), 'sturm_kmh' => array('km/h', 0, 5)) as $k => $x) {
        $f = wd_felder()[$k];
        $regler[] = array('id' => $k, 'einstellung' => true, 'art' => 'zahl', 'name' => wd_t('BILD.B_' . strtoupper($k)), 'hilfe' => wd_t('BILD.H_' . strtoupper($k)), 'min' => $f[3], 'max' => $f[4], 'schritt' => $x[2], 'stellen' => $x[1], 'einheit' => $x[0], 'wert' => (float) $c[$k]);
    }
    $leiste = $std ? wd_schaubild_leiste($c, $st, $std, $von, $bis, $jetzt) : array('spuren' => array(), 'legende' => array());
    return array('stand' => !empty($st['ts']) ? (int) $st['ts'] : null, 'alt_ab' => 900,
        'teile' => array(
            array('art' => 'verlauf', 'id' => 'temperatur', 'titel' => wd_t('BILD.T_TEMP'), 'text' => $ist('temp_c', '°C', 1) . $quelle, 'einheit' => '°C', 'stellen' => 1, 'von' => $von, 'bis' => $bis, 'reihen' => array(array('name' => wd_t('BILD.TEMP'), 'punkte' => $t)),
                'linien' => $linien, 'leer' => $leer),
            array('art' => 'balken', 'id' => 'regen', 'titel' => wd_t('BILD.T_REGEN'), 'text' => $ist('regen_mmh', 'mm/h', 1) . $quelle, 'einheit' => 'mm', 'stellen' => 1, 'balken' => $regen, 'leer' => $leer) + $stark,
            array('art' => 'zeitleiste', 'id' => 'warnungen', 'titel' => wd_t('BILD.T_WARN'), 'text' => $ist('boe_kmh', 'km/h', 0) . ($std ? sprintf(wd_t('BILD.WARNQUELLE'), wd_herkunft_name($her['warnung'] ?? '')) : ''), 'von' => $von, 'bis' => $bis, 'jetzt' => $jetzt, 'leer' => $leer) + $leiste,
        ),
        'regler' => $regler);
}

/** Eine Einstellung aus dem Schaubild: dieselbe Pruefung und derselbe Speicherweg wie im Formular. */
function wd_schaubild_einstellen($id, $wert)
{
    if (!in_array($id, array('hitze1_c', 'frost_c', 'regen1h_mm', 'sturm_kmh'), true)) { return wd_t('MELD.W_AUSWAHL'); }
    list($ok, $v, $grund) = wd_wert_pruefen($id, $wert);
    if (!$ok) { return wd_t('FELD.' . $id) . ': ' . $grund; }
    $c = wd_config();
    $c[$id] = $v;
    if ((float) $c['hitze1_c'] >= (float) $c['hitze2_c']) { return wd_t('MELD.W_HITZE_FOLGE'); }
    if (!wd_config_speichern($c)) { return wd_t('MELD.SPEICHERN_FEHL'); }
    wd_zweitschrift($c);
    @unlink(wd_tmpdir() . '/mqtt_sig.txt');
    return true;
}

function wd_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'wd_t',
        'titel' => 'Weatherdata',
        'bild' => 'wd_schaubild',
        'cfg' => function () { return wd_config(); },
        'speichern' => function ($block) {
            $c = wd_config();
            $c['schaubild'] = $block;
            if (!wd_config_speichern($c)) { return wd_t('MELD.SPEICHERN_FEHL'); }
            wd_zweitschrift($c);
            return true;
        },
        'einstellen' => 'wd_schaubild_einstellen',
    );
    return $L;
}

}
return wd_schaubild_linie();
