<?php

/**
 * Plain PHP tests for the WordPress-free classes.
 * Run: php Tests/run.php
 */

define('ABSPATH', __DIR__);
error_reporting(E_ALL);
ini_set('display_errors', '1');
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$includes = __DIR__ . '/../umysly-omsi/includes/';
require $includes . 'class-umysly-validator.php';
require $includes . 'class-umysly-schedule.php';
require $includes . 'class-umysly-csv.php';
require $includes . 'class-umysly-general-csv.php';
require $includes . 'class-umysly-stats.php';
require $includes . 'class-umysly-import.php';

$GLOBALS['passed'] = 0;
$GLOBALS['failed'] = 0;

function check($condition, $label)
{
    if ($condition) {
        $GLOBALS['passed']++;
        return;
    }
    $GLOBALS['failed']++;
    echo "FAIL: $label\n";
}

function same($expected, $actual, $label)
{
    if ($expected === $actual) {
        $GLOBALS['passed']++;
        return;
    }
    $GLOBALS['failed']++;
    echo "FAIL: $label\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
}

function day($date, $type, $celebration, array $masses)
{
    return array('date' => $date, 'type' => $type, 'name' => $celebration, 'masses' => $masses);
}

function mass($time, $intention = '', $donation = null, $priest = '', $note = '')
{
    return array('time' => $time, 'intention' => $intention, 'donation' => $donation, 'priest' => $priest, 'note' => $note);
}

// --- Validator -------------------------------------------------------------
same('17:30', Umysly_Validator::normalize_time('17:30'), 'time HH:MM');
same('07:05', Umysly_Validator::normalize_time('7:05'), 'time H:MM');
same('17:30', Umysly_Validator::normalize_time('17:30:00'), 'time with seconds');
same(null, Umysly_Validator::normalize_time('24:00'), 'time hour too large');
same(null, Umysly_Validator::normalize_time('12:60'), 'time minute too large');
same(null, Umysly_Validator::normalize_time('abc'), 'time garbage');

same('2027-01-03', Umysly_Validator::normalize_date('2027-01-03'), 'date ISO');
same('2027-01-03', Umysly_Validator::normalize_date('3.1.2027'), 'date Slovak');
same('2027-01-03', Umysly_Validator::normalize_date('03. 01. 2027'), 'date Slovak with spaces');
same(null, Umysly_Validator::normalize_date('2027-02-29'), 'date non-existent');
same(null, Umysly_Validator::normalize_date('31.4.2027'), 'date non-existent April 31');
same(null, Umysly_Validator::normalize_date(''), 'date empty');

same(array(true, null), Umysly_Validator::normalize_donation(''), 'donation empty');
same(array(true, '10.00'), Umysly_Validator::normalize_donation('10'), 'donation integer');
same(array(true, '12.50'), Umysly_Validator::normalize_donation('12,5 €'), 'donation comma + euro');
same(array(true, '0.00'), Umysly_Validator::normalize_donation('0'), 'donation zero');
same(array(false, null), Umysly_Validator::normalize_donation('-5'), 'donation negative');
same(array(false, null), Umysly_Validator::normalize_donation('abc'), 'donation text');
same(array(false, null), Umysly_Validator::normalize_donation('100000'), 'donation too large');
same(array(false, null), Umysly_Validator::normalize_donation('1.000,50'), 'donation thousand separators');

same('Za † rodičov a deti', Umysly_Validator::clean_text("  Za \u{2020}\t rodičov\n a\u{00A0}deti  "), 'clean_text collapses whitespace');
same('<b>x</b>', Umysly_Validator::clean_text('<b>x</b>'), 'clean_text keeps markup (escaped on output)');
same('', Umysly_Validator::clean_text("\xff\xfe"), 'clean_text invalid UTF-8');
same('piatok', Umysly_Validator::weekday_name('2027-01-01'), '2027-01-01 is Friday');
same('nedeľa', Umysly_Validator::weekday_name('2027-03-28'), 'Easter 2027 is Sunday');
same('stvrtok', Umysly_Validator::fold('Štvrtok'), 'fold diacritics');

same('', Umysly_Validator::normalize_type(''), 'empty type is an ordinary day');
same('', Umysly_Validator::normalize_type('bežný deň'), '"bežný deň" is an ordinary day');
same('', Umysly_Validator::normalize_type('Bezny Den'), 'ordinary day without diacritics');
same('slávnosť', Umysly_Validator::normalize_type('SLAVNOST'), 'type is case and diacritics insensitive');
same('sviatok', Umysly_Validator::normalize_type(' sviatok '), 'type is trimmed');
same('spomienka', Umysly_Validator::normalize_type('spomienka'), 'spomienka');
same(null, Umysly_Validator::normalize_type('vlastné slávenie'), 'other types are refused');
same(array('slávnosť', 'sviatok', 'spomienka'), Umysly_Validator::TYPES, 'the shown types are fixed');

$validated = Umysly_Validator::validate_mass(array('time' => '25:00', 'intention' => str_repeat('a', 501), 'donation' => 'x', 'priest' => '', 'note' => str_repeat('n', 301)));
same(array('time', 'intention', 'donation', 'note'), array_keys($validated['errors']), 'validate_mass reports each bad field');
$validated = Umysly_Validator::validate_mass(array('time' => '9:30', 'intention' => '', 'donation' => '', 'priest' => '', 'note' => '  Volať\n farára  '));
same('Volať\n farára', $validated['values']['note'], 'validate_mass cleans the note');
$validated = Umysly_Validator::validate_mass(array('time' => '9:30', 'intention' => '', 'donation' => '', 'priest' => ''));
same('', $validated['values']['note'], 'validate_mass note defaults to empty');
$validated = Umysly_Validator::validate_mass(array('time' => '9:30', 'intention' => '', 'donation' => '', 'priest' => ''));
same(array(), $validated['errors'], 'validate_mass allows empty intention');
same('09:30', $validated['values']['time'], 'validate_mass normalises time');
$validated = Umysly_Validator::validate_day(array('type' => 'iný', 'name' => str_repeat('x', 191)));
same(array('type', 'name'), array_keys($validated['errors']), 'validate_day refuses unknown types and long names');
$validated = Umysly_Validator::validate_day(array('type' => '', 'name' => ' Sv. Vojtech '));
same(array('type' => '', 'name' => 'Sv. Vojtech'), $validated['values'], 'validate_day accepts an ordinary day');

$validated = Umysly_Validator::validate_general(array('intention' => '  ', 'donation' => 'x', 'note' => str_repeat('n', 301), 'received_date' => '31.4.2027'));
same(array('intention', 'donation', 'note', 'received_date'), array_keys($validated['errors']), 'validate_general reports each bad field');
$validated = Umysly_Validator::validate_general(array('intention' => ' Za  farnosť ', 'donation' => '12,5', 'note' => '', 'received_date' => '3.1.2027'));
same(array(), $validated['errors'], 'validate_general accepts valid input');
same(array('intention' => 'Za farnosť', 'donation' => '12.50', 'note' => '', 'received_date' => '2027-01-03'), $validated['values'], 'validate_general normalises values');
$validated = Umysly_Validator::validate_general(array('intention' => 'x'));
same(array('received_date'), array_keys($validated['errors']), 'validate_general requires the received date');

$validated = Umysly_Validator::validate_served(array('served_by' => ' P.  Jozef ', 'served_date' => '2027-02-10'));
same(array('served_by' => 'P. Jozef', 'served_date' => '2027-02-10'), $validated['values'], 'validate_served normalises values');
$validated = Umysly_Validator::validate_served(array('served_by' => '', 'served_date' => '2027-02-30'));
same(array('served_by', 'served_date'), array_keys($validated['errors']), 'validate_served requires both fields');

// --- CSV round trip --------------------------------------------------------
$days = array(
    '2027-01-01' => day('2027-01-01', 'slávnosť', 'P. M. Bohorodička', array(mass('12:00', 'Za farníkov', '10.00', 'P. Jozef'), mass('17:30', 'Za † Annu; "Máriu", Jána', '12.50'))),
    '2027-01-04' => day('2027-01-04', '', '', array()),
    '2027-01-05' => day('2027-01-05', '', '', array(mass('12:00', '=HYPERLINK("x")'), mass('17:30', '+1 a -2 @ x'))),
    '2027-01-06' => day('2027-01-06', 'slávnosť', 'Zjavenie Pána', array(mass('12:00', "Viac\nriadkov", null, '', 'Poznámka; s "úvodzovkami"'))),
);
$csv = Umysly_Csv::serialize($days);
check(0 === strncmp($csv, "\xEF\xBB\xBF", 3), 'export starts with BOM');
check(false !== strpos($csv, "datum;typ_slavenia;nazov_slavenia;cas;umysel;milodar;knaz;poznamka\r\n"), 'export header has the note column');
check(false !== strpos($csv, "'=HYPERLINK"), 'export guards formulas');
check(false !== strpos($csv, ";10;"), 'export whole donation without decimals');

$parsed = Umysly_Csv::parse($csv);
same(0, $parsed['error_count'], 'round trip has no errors: ' . json_encode($parsed['errors']));
$expected = $days;
$expected['2027-01-04']['masses'] = array();
$expected['2027-01-06']['masses'][0]['intention'] = 'Viac riadkov';
foreach ($expected as $date => $item) {
    foreach ($item['masses'] as $i => $m) {
        $expected[$date]['masses'][$i]['donation'] = isset($m['donation']) && null !== $m['donation'] ? number_format((float) $m['donation'], 2, '.', '') : null;
    }
}
same($expected, $parsed['days'], 'round trip preserves data');
same(array(), $parsed['warnings'], 'round trip has no warnings: ' . json_encode($parsed['warnings']));

$no_note = Umysly_Csv::parse("datum;cas;umysel\n2027-01-03;07:30;A\n");
check(! array_key_exists('note', $no_note['days']['2027-01-03']['masses'][0]), 'a file without the note column leaves the note unset');
$with_note = Umysly_Csv::parse("datum;cas;umysel;poznamka\n2027-01-03;07:30;A;Pozn\n");
same('Pozn', $with_note['days']['2027-01-03']['masses'][0]['note'], 'note column is read');
$note_only = Umysly_Csv::parse("datum;cas;umysel;poznamka\n2027-01-03;;;Pozn\n");
check($note_only['error_count'] > 0, 'a note without a Mass time is refused');

// --- CSV parsing leniency and errors --------------------------------------
$comma = "datum,cas,umysel,milodar\n3.1.2027,7:30,Za farníkov,\"1,5\"\n";
$parsed = Umysly_Csv::parse($comma);
same(',', $parsed['delimiter'], 'detects comma');
same('1.50', $parsed['days']['2027-01-03']['masses'][0]['donation'], 'comma decimal in quoted field');

$tab = "datum\tcas\tumysel\n2027-01-03\t07:30\tA\n";
same("\t", Umysly_Csv::parse($tab)['delimiter'], 'detects tab');

$cp1250 = iconv('UTF-8', 'Windows-1250', "datum;cas;umysel\n2027-01-03;07:30;Za farníkov a ľudí\n");
$parsed = Umysly_Csv::parse($cp1250);
same('Za farníkov a ľudí', $parsed['days']['2027-01-03']['masses'][0]['intention'] ?? null, 'Windows-1250 is converted');
check('' !== $parsed['encoding_note'], 'Windows-1250 conversion is reported');

$bad = Umysly_Csv::parse("datum;cas;umysel\n2027-02-30;07:30;x\n2027-01-03;99:00;y\n2027-01-03;07:30;ok\n2027-01-03;07:30;dup\n");
same(3, $bad['error_count'], 'bad rows counted: ' . json_encode($bad['errors']));
same(array(2, 3, 5), array_column($bad['errors'], 'row'), 'bad rows reported with row numbers');

$missing = Umysly_Csv::parse("datum;cas\n2027-01-03;07:30\n");
same(1, $missing['error_count'], 'missing required column');

check(Umysly_Csv::parse('')['error_count'] > 0, 'empty file is an error');
check(Umysly_Csv::parse("datum;cas;umysel\n")['error_count'] > 0, 'header-only file is an error');

$conflict = Umysly_Csv::parse("datum;typ_slavenia;cas;umysel\n2027-01-03;slávnosť;07:30;A\n2027-01-03;spomienka;09:30;B\n");
same(1, $conflict['error_count'], 'conflicting day attributes');

$fill = Umysly_Csv::parse("datum;typ_slavenia;nazov_slavenia;cas;umysel\n2027-01-03;slávnosť;Test;07:30;A\n2027-01-03;;;09:30;B\n");
same(0, $fill['error_count'], 'later rows may leave day attributes empty');
same('slávnosť', $fill['days']['2027-01-03']['type'], 'day attributes survive');

$orphan = Umysly_Csv::parse("datum;cas;umysel\n2027-01-03;;Za farníkov\n");
same(1, $orphan['error_count'], 'intention without time is rejected');

$types = Umysly_Csv::parse("datum;typ_slavenia;cas;umysel\n2027-01-01;Spomienka;07:30;A\n2027-01-02;bežný deň;07:30;B\n2027-01-03;SLAVNOST;07:30;C\n2027-01-04;sviatok;07:30;D\n");
same(0, $types['error_count'], 'allowed types are accepted: ' . json_encode($types['errors']));
same(array('spomienka', '', 'slávnosť', 'sviatok'), array_values(array_map(static function ($d) {
    return $d['type'];
}, $types['days'])), 'types are normalised, ordinary day is empty');

$bad_type = Umysly_Csv::parse("datum;typ_slavenia;cas;umysel\n2027-01-01;vlastné slávenie;07:30;A\n");
same(1, $bad_type['error_count'], 'a type that is not allowed is an error');
same(2, $bad_type['errors'][0]['row'], 'the error names the row');
$lenient = Umysly_Csv::parse("datum;typ_slavenia;cas;umysel\n2027-01-01;vlastné slávenie;07:30;A\n", true);
same(0, $lenient['error_count'], 'old backups are read leniently');
same('', $lenient['days']['2027-01-01']['type'], 'the old type becomes an ordinary day');
same(1, count($lenient['warnings']), 'and is reported');

$legacy = Umysly_Csv::parse("datum;nazov_dna;typ_slavenia;cas;umysel\n2027-01-01;prvý piatok;slávnosť;07:30;A\n");
same(0, $legacy['error_count'], 'the legacy day name column is accepted');
same(0, count($legacy['warnings']), 'and ignored without a warning');
check(! array_key_exists('day_name', $legacy['days']['2027-01-01']), 'no day name is kept');

$unknown = Umysly_Csv::parse("datum;cas;umysel;extra\n2027-01-03;07:30;A;x\n");
same(1, count($unknown['warnings']), 'unknown column warns');

$injected = Umysly_Csv::parse("datum;cas;umysel\n2027-01-03;07:30;<script>alert(1)</script>\n");
same('<script>alert(1)</script>', $injected['days']['2027-01-03']['masses'][0]['intention'], 'markup is kept verbatim (escaped on output)');

$bom = Umysly_Csv::parse("\xEF\xBB\xBFdatum;cas;umysel\r\n2027-01-03;07:30;A\r\n");
same(0, $bom['error_count'], 'BOM and CRLF are handled');

// --- General intentions CSV -------------------------------------------------
$general_items = array(
    array('intention' => 'Za † rodinu; "Novákovú"', 'donation' => '12.50', 'note' => '', 'received_date' => '2026-12-01', 'served_by' => '', 'served_date' => null),
    array('intention' => '=SUM(A1)', 'donation' => null, 'note' => 'Volať', 'received_date' => '2026-12-02', 'served_by' => 'P. Jozef', 'served_date' => '2026-12-10'),
);
$general_csv = Umysly_General_Csv::serialize($general_items);
check(0 === strncmp($general_csv, "\xEF\xBB\xBF", 3), 'general export starts with BOM');
check(false !== strpos($general_csv, "'=SUM(A1)"), 'general export guards formulas');
$parsed = Umysly_General_Csv::parse($general_csv, '2026-12-18');
same(0, $parsed['error_count'], 'general round trip has no errors');
same($general_items, $parsed['items'], 'general round trip keeps every value');

$parsed = Umysly_General_Csv::parse("umysel\r\nZa farnosť\r\n", '2026-12-18');
same('2026-12-18', $parsed['items'][0]['received_date'], 'general import defaults the received date');
same(null, $parsed['items'][0]['served_date'], 'general import without served columns is pending');

$parsed = Umysly_General_Csv::parse("umysel;odsluzil;datum_odsluzenia\r\nA;P. Jozef;\r\nB;;5.1.2027\r\n;;\r\nC;x;31.2.2027\r\n", '2026-12-18');
same(3, $parsed['error_count'], 'general import reports half-filled and invalid served data');
$parsed = Umysly_General_Csv::parse("poznamka\r\nx\r\n", '2026-12-18');
check($parsed['error_count'] > 0, 'general import needs the umysel column');
$parsed = Umysly_General_Csv::parse('', '2026-12-18');
check($parsed['error_count'] > 0, 'general import refuses an empty file');

// --- Statistics -------------------------------------------------------------
$stats_days = array(
    '2026-12-31' => day('2026-12-31', '', '', array(mass('17:30', 'A', '10.00'), mass('19:00', ''))),
    '2027-01-01' => day('2027-01-01', 'slávnosť', 'Nový rok', array(mass('12:00', 'B', '5.50'), mass('18:00', 'C', null))),
    '2027-01-02' => day('2027-01-02', '', '', array(mass('08:00', 'D', '0.00'))),
    '2027-01-15' => day('2027-01-15', '', '', array(mass('10:00', 'E', '20.00'), mass('18:00', 'F', '7.00'))),
    '2027-01-20' => day('2027-01-20', '', '', array(mass('18:00', 'G', '1.00'))),
);
$stats_general = array(
    array('received_date' => '2027-01-05', 'donation' => null, 'served_date' => null),
    array('received_date' => '2027-01-01', 'donation' => '20.00', 'served_date' => '2027-01-10'),
    array('received_date' => '2027-01-01', 'donation' => '5.00', 'served_date' => '2027-01-05'),
    array('received_date' => '2027-01-02', 'donation' => '9.00', 'served_date' => '2027-02-01'),
);
$stats = Umysly_Stats::build($stats_days, $stats_general, '2027-01-15 12:00');
same(array('2026-12', '2027-01'), array_column($stats['period']['months'], 'month'), 'stats list months up to today only');
same(array(1, 4), array_column($stats['period']['months'], 'masses'), 'stats count celebrated Masses with an intention');
same(array(1, 3), array_column($stats['period']['months'], 'known'), 'stats count known donations');
same(array(10.0, 25.5), array_column($stats['period']['months'], 'donations'), 'stats sum known donations');
same(array(0, 2), array_column($stats['period']['months'], 'g_served'), 'stats count served general intentions');
same(array(0, 4), array_column($stats['period']['months'], 'g_received'), 'stats count received general intentions up to today');
same(array(0, 2), array_column($stats['period']['months'], 'g_waiting'), 'stats count general intentions waiting at the end of the month');
same(array(true, true), array_column($stats['period']['months'], 'partial'), 'stats mark unfinished months');
same(array(2, 2), array($stats['quality']['future_masses'], $stats['quality']['waiting']), 'stats leave later Masses and a future served date out of the history');
same(1, $stats['quality']['empty_past'], 'stats report past Masses without an intention');
same(
    array('total' => 7, 'calendar' => 5, 'general' => 2, 'received_general' => 4),
    $stats['period']['cards']['intentions'],
    'stats card of completed intentions'
);
same(array('total' => 60.5, 'calendar' => 35.5, 'general' => 25.0), $stats['period']['cards']['donations'], 'stats card of donation totals');
same(
    array('total' => 10.08, 'calendar' => 8.88, 'general' => 12.5, 'known' => 6),
    $stats['period']['cards']['average'],
    'stats average uses known donations only'
);
same(array('calendar' => 1, 'general' => 0, 'total' => 1, 'zero' => 1), $stats['period']['cards']['unknown'], 'stats keep unknown and explicit zero donations apart');

$jan = Umysly_Stats::build($stats_days, $stats_general, '2027-01-15 12:00', '2027-01-01', '2027-03-01');
same(array('2027-01'), array_column($jan['period']['months'], 'month'), 'stats period limits the months');
same('2027-01-15', $jan['meta']['to'], 'stats period never reaches into the future');
same(4, $jan['period']['cards']['intentions']['calendar'], 'stats period limits the counted Masses');
same(10.0, $stats['history']['months'][0]['donations'], 'stats history ignores the period');
$bad = Umysly_Stats::build($stats_days, $stats_general, '2027-01-15 12:00', 'abc', '2027-02-31');
same(array('2026-12-31', '2027-01-15'), array($bad['meta']['from'], $bad['meta']['to']), 'stats fall back to the full range for invalid dates');
$swapped = Umysly_Stats::build($stats_days, $stats_general, '2027-01-15 12:00', '2027-01-10', '2027-01-02');
same('2027-01-02', $swapped['meta']['from'], 'stats never start after the end of the period');
$before = Umysly_Stats::build($stats_days, $stats_general, '2027-01-15 12:00', '2020-01-01', '2020-02-10');
same(array('2020-01-01', '2020-02-10'), array($before['meta']['from'], $before['meta']['to']), 'stats keep a range that lies before the first record');
same(array(0, 0), array($before['period']['cards']['intentions']['total'], count(array_filter(array_column($before['period']['months'], 'masses')))), 'stats find nothing before the first record');

$weekday = array_column($stats['period']['compare']['weekday'], null, 'key');
same(array(3, 2), array($weekday['5']['masses'], $weekday['5']['days']), 'stats compare weekdays (Friday)');
same(array(1, 1), array($weekday['4']['masses'], $weekday['6']['masses']), 'stats compare weekdays (Thursday, Saturday)');
same(array(1, 1), array($weekday['2']['g_served'], $weekday['7']['g_served']), 'stats put general intentions on the weekday of the served date');
$level = array_column($stats['period']['compare']['level'], null, 'key');
same(array(2, 5.5, 1), array($level['slávnosť']['masses'], $level['slávnosť']['donations'], $level['slávnosť']['known']), 'stats compare celebration levels');
same(array('Nový rok'), array_column($stats['period']['compare']['feast'], 'label'), 'stats compare feasts by name');
$seasons = array_column($stats['period']['compare']['season'], null, 'key');
same(array(4, 1), array($seasons['christmas']['masses'], $seasons['ordinary']['masses']), 'stats compare seasons');

$ranges = array_column($stats['period']['donations']['ranges'], null, 'label');
same(array(1, 0), array($ranges['0 €']['calendar'], $ranges['0 €']['general']), 'stats histogram keeps a zero donation apart');
same(array(0, 1), array($ranges['do 5 €']['calendar'], $ranges['do 5 €']['general']), 'stats histogram upper bound is inclusive');
same(array(2, 0), array($ranges['5–10 €']['calendar'], $ranges['5–10 €']['general']), 'stats histogram 5-10');
same(array(1, 1), array($ranges['15–20 €']['calendar'], $ranges['15–20 €']['general']), 'stats histogram 15-20');
same(array(7.75, 20.0, 2, 6, 1, 1), array(
    $stats['period']['donations']['median'], $stats['period']['donations']['mode'], $stats['period']['donations']['mode_count'],
    $stats['period']['donations']['known'], $stats['period']['donations']['unknown'], $stats['period']['donations']['zero'],
), 'stats median, most common amount and unknown counts');
same(
    array(3, 1, 1),
    array($stats['period']['heatmap'][4][0]['masses'], $stats['period']['heatmap'][5][0]['masses'], $stats['period']['heatmap'][3][11]['masses']),
    'stats heatmap puts Masses on weekday and month'
);

$waiting = $stats['period']['waiting'];
same(array(1, 1, 0, 0), array_column($waiting['ranges'], 'count'), 'stats waiting ranges');
same(array(2, 7, 7, 9), array($waiting['served'], $waiting['average'], $waiting['median'], $waiting['max']), 'stats waiting time of served intentions in whole days');
same(array(2, 12, 13), array($waiting['now']['count'], $waiting['now']['average'], $waiting['now']['oldest']), 'stats waiting now counts a future served date as waiting');

same(array('2026', '2027'), array_column($stats['history']['years'], 'year'), 'stats history lists years');
same(array(1, 6), array_column($stats['history']['years'], 'intentions'), 'stats year table counts intentions');
same(array(false, true), array_column($stats['history']['years'], 'current'), 'stats mark the running year');
same(array('label' => '2026-12', 'value' => 10.0), $stats['history']['records']['month_donations'], 'stats records ignore the running month');
same(array('label' => '2026', 'value' => 1), $stats['history']['records']['year_intentions'], 'stats records ignore the running year');

$empty = Umysly_Stats::build(array(), array(), '2027-01-15 12:00');
same(array('2027-01'), array_column($empty['period']['months'], 'month'), 'stats work without data');
same(null, $empty['period']['cards']['average']['total'], 'stats have no average without donations');
same(null, $empty['period']['donations']['median'], 'stats have no median without donations');

same(array('ordinary', 'advent', 'advent', 'christmas'), array_map(array('Umysly_Stats', 'season'), array('2026-11-28', '2026-11-29', '2026-12-24', '2026-12-25')), 'season Advent and Christmas start');
same(array('christmas', 'ordinary'), array_map(array('Umysly_Stats', 'season'), array('2027-01-10', '2027-01-11')), 'season Christmas ends with the Baptism of the Lord');
same(array('ordinary', 'lent', 'lent', 'easter', 'easter', 'ordinary'), array_map(array('Umysly_Stats', 'season'), array('2027-02-09', '2027-02-10', '2027-03-27', '2027-03-28', '2027-05-16', '2027-05-17')), 'season Lent, Easter and Pentecost (2027)');
same(array('lent', 'easter'), array_map(array('Umysly_Stats', 'season'), array('2026-04-04', '2026-04-05')), 'season Easter 2026');

// --- Schedule --------------------------------------------------------------
$year = array(
    '2027-01-03' => day('2027-01-03', '', '', array(mass('07:30', 'A'))),
    '2027-01-04' => day('2027-01-04', '', '', array()),
    '2027-02-01' => day('2027-02-01', '', '', array(mass('12:00', 'A'), mass('17:30', 'B'))),
    '2027-03-01' => day('2027-03-01', '', '', array(mass('12:00', 'A'), mass('17:30', ''))),
    '2027-04-01' => day('2027-04-01', '', '', array()),
    '2027-05-01' => day('2027-05-01', '', '', array(mass('12:00', 'A'))),
);
$by_month = Umysly_Schedule::by_month($year);
same(array('2027-01', '2027-02', '2027-03', '2027-04', '2027-05'), array_keys($by_month), 'months are grouped and ordered');
same(array('days' => 2, 'days_with_masses' => 1, 'masses' => 1, 'filled' => 1, 'missing' => 0), Umysly_Schedule::month_stats($by_month['2027-01']), 'month stats');
check(Umysly_Schedule::is_complete(Umysly_Schedule::month_stats($by_month['2027-02'])), 'filled month is complete');
check(! Umysly_Schedule::is_complete(Umysly_Schedule::month_stats($by_month['2027-03'])), 'month with a missing intention is incomplete');
check(! Umysly_Schedule::is_complete(Umysly_Schedule::month_stats($by_month['2027-04'])), 'month without masses is incomplete');

same(array('2027-01', '2027-02', '2027-05'), array_keys(Umysly_Schedule::public_months($by_month, '2027-01-15', false)), 'current + complete future months');
same(array('2027-03', '2027-05'), array_keys(Umysly_Schedule::public_months($by_month, '2027-03-31', false)), 'incomplete current month is still shown');
same(array('2027-01', '2027-02', '2027-05'), array_keys(Umysly_Schedule::public_months($by_month, '2026-12-31', false)), 'before the first month only complete months show');
same(array(), array_keys(Umysly_Schedule::public_months($by_month, '2027-06-01', false)), 'past months are hidden');
same(array('2027-01-03'), array_keys(Umysly_Schedule::public_months($by_month, '2027-01-15', false)['2027-01']), 'days without masses are hidden');
same(array('2027-01-03', '2027-01-04'), array_keys(Umysly_Schedule::public_months($by_month, '2027-01-15', true)['2027-01']), 'days without masses can be kept');

same('Január 2027', Umysly_Schedule::month_label('2027-01'), 'month label');
same('Štvrtok', 'Š' . 'tvrtok', 'sanity');
same('3.1.', Umysly_Schedule::short_date('2027-01-03'), 'short date');
same('10 €', Umysly_Schedule::format_donation('10.00'), 'donation format whole');
same('12,50 €', Umysly_Schedule::format_donation('12.50'), 'donation format decimals');
same('', Umysly_Schedule::format_donation(null), 'donation format empty');
$donation_days = array(
    '2027-01-03' => array('masses' => array(array('donation' => '10.10'), array('donation' => null), array('donation' => '0.20'))),
    '2027-01-04' => array('masses' => array(array('donation' => '113.20'))),
);
same('123,50 €', Umysly_Schedule::format_donation_total($donation_days), 'donation total sums cents exactly');
same('0,00 €', Umysly_Schedule::format_donation_total(array('2027-01-03' => array('masses' => array(array('donation' => null))))), 'donation total of month without donations');
same('1 000,00 €', Umysly_Schedule::format_donation_total(array('2027-01-03' => array('masses' => array(array('donation' => '1000.00'))))), 'donation total keeps two decimals');
same('nedeľa', Umysly_Schedule::day_label(array('date' => '2027-01-03')), 'day label is the weekday of the date');

// --- Import plan -----------------------------------------------------------
$current = array(
    '2027-01-01' => day('2027-01-01', '', '', array(mass('12:00', 'Stará'), mass('17:30', 'Zmazaná'))),
    '2027-01-02' => day('2027-01-02', '', '', array(mass('12:00', 'Zostane'))),
    '2028-01-01' => day('2028-01-01', '', '', array(mass('12:00', 'Iný rok'))),
);
$incoming = array(
    '2027-01-01' => day('2027-01-01', 'sviatok', '', array(mass('12:00', 'Nová'))),
    '2027-01-03' => day('2027-01-03', '', '', array(mass('07:30', 'Za farníkov'))),
);

$plan = Umysly_Import::plan($incoming, $current, Umysly_Import::MODE_REPLACE);
same(array('new' => 1, 'changed' => 1, 'removed' => 1, 'unchanged' => 0), $plan['days'], 'replace: days');
same(array('new' => 1, 'changed' => 1, 'removed' => 2, 'unchanged' => 0), $plan['masses'], 'replace: masses (other years are untouched)');
same(2, $plan['removed_with_intention'], 'replace: removed masses with intention are counted');
same(array(2027), $plan['years'], 'replace: years');

$plan = Umysly_Import::plan($incoming, $current, Umysly_Import::MODE_MERGE);
same(array('new' => 1, 'changed' => 1, 'removed' => 0, 'unchanged' => 0), $plan['days'], 'merge: days');
same(0, $plan['masses']['removed'], 'merge never removes');

$plan = Umysly_Import::plan($incoming, $current, Umysly_Import::MODE_ALL);
same(2, $plan['days']['removed'], 'all: other years are removed too');

$plan = Umysly_Import::plan($current, $current, Umysly_Import::MODE_REPLACE);
same(array('new' => 0, 'changed' => 0, 'removed' => 0, 'unchanged' => 4), $plan['masses'], 'identical data is unchanged');

$noted = array('2027-01-03' => day('2027-01-03', '', '', array(mass('07:30', 'Za farníkov', null, '', 'Volať'))));
$legacy_incoming = array('2027-01-03' => day('2027-01-03', '', '', array(array('time' => '07:30', 'intention' => 'Za farníkov', 'donation' => null, 'priest' => ''))));
$plan = Umysly_Import::plan($legacy_incoming, $noted, Umysly_Import::MODE_MERGE);
same(1, $plan['masses']['unchanged'], 'merge of a file without the note column keeps stored notes');
$plan = Umysly_Import::plan($legacy_incoming, $noted, Umysly_Import::MODE_REPLACE);
same(1, $plan['masses']['changed'], 'replace with a file without the note column drops the note');

// --- db2027.csv (initial import) -------------------------------------------
$seed_path = __DIR__ . '/../Databases/db2027.csv';
if (is_file($seed_path)) {
    $seed_raw = file_get_contents($seed_path);
    $seed = Umysly_Csv::parse($seed_raw);
    same(0, $seed['error_count'], 'db2027.csv parses without errors: ' . json_encode($seed['errors'], JSON_UNESCAPED_UNICODE));
    same(array(), $seed['warnings'], 'db2027.csv has no warnings: ' . json_encode($seed['warnings'], JSON_UNESCAPED_UNICODE));
    same(365, count($seed['days']), 'db2027.csv has 365 days');
    $seed_masses = 0;
    $seed_filled = 0;
    foreach ($seed['days'] as $seed_day) {
        $seed_masses += count($seed_day['masses']);
        foreach ($seed_day['masses'] as $seed_mass) {
            if ('' !== $seed_mass['intention']) {
                $seed_filled++;
            }
        }
    }
    same(703, $seed_masses, 'db2027.csv has 703 masses');
    same(52, $seed_filled, 'db2027.csv has 52 filled intentions');
    same($seed_raw, Umysly_Csv::serialize($seed['days']), 'db2027.csv equals the plugin export format byte for byte');
    same('Veľký piatok', $seed['days']['2027-03-26']['name'], 'Good Friday keeps its name');
    same('', $seed['days']['2027-03-26']['type'], 'Good Friday is an ordinary day now');
    same('', $seed['days']['2027-11-02']['type'], 'All Souls is an ordinary day now');
    same('slávnosť', $seed['days']['2027-03-28']['type'], 'Easter Sunday is a solemnity');
    same('Všetci zosnulí', $seed['days']['2027-11-02']['name'], 'All Souls');
    foreach ($seed['days'] as $seed_day_check) {
        if ('' !== $seed_day_check['type'] && ! in_array($seed_day_check['type'], Umysly_Validator::TYPES, true)) {
            check(false, 'unexpected type ' . $seed_day_check['type']);
        }
    }
    same(array(), $seed['days']['2027-01-04']['masses'], 'a day without masses is kept');
    same(12, count(Umysly_Schedule::by_month($seed['days'])), 'twelve months');
}

$december_path = __DIR__ . '/../Databases/db2026-12.csv';
if (is_file($december_path)) {
    $december_raw = file_get_contents($december_path);
    $december = Umysly_Csv::parse($december_raw);
    same(0, $december['error_count'], 'db2026-12.csv parses without errors: ' . json_encode($december['errors'], JSON_UNESCAPED_UNICODE));
    same(array(), $december['warnings'], 'db2026-12.csv has no warnings: ' . json_encode($december['warnings'], JSON_UNESCAPED_UNICODE));
    same(31, count($december['days']), 'db2026-12.csv has 31 days');
    same($december_raw, Umysly_Csv::serialize($december['days']), 'db2026-12.csv equals the plugin export format byte for byte');
    same(array('2026-12'), array_keys(Umysly_Schedule::by_month($december['days'])), 'db2026-12.csv contains only December 2026');
    same('Za † manžela Valentína a za † rodičov Vojtecha a Jolanu', $december['days']['2026-12-01']['masses'][1]['intention'], 'cross sign is normalised');
    same('00:00', $december['days']['2026-12-25']['masses'][0]['time'], 'midnight Mass is on the following day');
    $december_missing = 0;
    foreach ($december['days'] as $december_day) {
        foreach ($december_day['masses'] as $december_mass) {
            if ('' === $december_mass['intention']) {
                $december_missing++;
            }
        }
    }
    same(0, $december_missing, 'every December Mass has an intention');
}

// --- Print ------------------------------------------------------------------
require $includes . 'class-umysly-pdf.php';
require $includes . 'class-umysly-print.php';
require $includes . 'class-umysly-print-general.php';

// Archive list of celebrated general intentions
$served_items = array(
    array('id' => 1, 'intention' => 'Za † Štefana', 'donation' => '12.50', 'note' => '', 'received_date' => '2027-01-01', 'served_by' => 'P. Jozef', 'served_date' => '2027-01-20'),
    array('id' => 2, 'intention' => str_repeat('Dlhý úmysel ', 40), 'donation' => '10.00', 'note' => '', 'received_date' => '2027-01-02', 'served_by' => 'P. Jozef', 'served_date' => '2027-01-05'),
    array('id' => 3, 'intention' => 'Bez milodaru', 'donation' => null, 'note' => '', 'received_date' => '2027-01-03', 'served_by' => 'P. Peter', 'served_date' => '2027-02-01'),
    array('id' => 4, 'intention' => 'Čaká', 'donation' => '5.00', 'note' => '', 'received_date' => '2027-01-04', 'served_by' => '', 'served_date' => null),
);
$served_rows = Umysly_Print_General::served_in($served_items, '2027-01');
same(array(2, 1), array_column($served_rows, 'id'), 'archive list holds the intentions served in the month, oldest first');
$served_totals = Umysly_Print_General::totals($served_rows);
same(2250, $served_totals['cents'], 'archive totals sum donations in cents');
same(array('P. Jozef' => array('count' => 2, 'cents' => 2250)), $served_totals['priests'], 'archive totals are grouped by priest');
same('22,50 €', Umysly_Print_General::format_cents(2250), 'archive total is formatted in euro');
same(array('2027-02', '2027-01'), Umysly_Print_General::months($served_items, '2027-03-05')['months'], 'archive months are listed newest first');
same('2027-02', Umysly_Print_General::months($served_items, '2027-03-05')['default'], 'archive default month is the previous month');
same('2027-02', Umysly_Print_General::months($served_items, '2027-06-05')['default'], 'archive default falls back to the newest month');
same('Umysly_vseobecne_január_2027.pdf', Umysly_Print_General::filename('2027-01'), 'archive file name');
$served_pdf = Umysly_Print_General::served_pdf($served_rows, '2027-01');
check(0 === strpos($served_pdf, '%PDF-1.4') && false !== strpos($served_pdf, '%%EOF'), 'archive PDF is a PDF document');
same(1, preg_match_all('/\/Type \/Page \/Parent/', $served_pdf), 'a short archive list fits on one page');
$many_served = array();
for ($i = 1; $i <= 80; $i++) {
    $many_served[] = array('id' => $i, 'intention' => 'Úmysel číslo ' . $i . str_repeat(' text', 8), 'donation' => '10.00', 'note' => '', 'received_date' => '2027-01-01', 'served_by' => 'P. Jozef', 'served_date' => '2027-01-10');
}
check(preg_match_all('/\/Type \/Page \/Parent/', Umysly_Print_General::served_pdf($many_served, '2027-01')) >= 2, 'a long archive list continues on more pages');

$pdf_font = new Umysly_Pdf();
$pdf_font->add_font('regular', dirname(__DIR__) . '/umysly-omsi/fonts/NotoSans-Regular.ttf');
check($pdf_font->text_width('regular', 10, '†') !== $pdf_font->text_width('regular', 10, '?'), 'PDF font contains a distinct dagger glyph');

same(true, Umysly_Print::is_month('2027-01'), 'month value is accepted');
same(false, Umysly_Print::is_month('2027-13'), 'month 13 is rejected');
same(false, Umysly_Print::is_month('2027-01-04'), 'a date is not a month');
same('2027-01-01', Umysly_Print::month_start('2027-01'), 'month starts on the first');
same('2028-02-29', Umysly_Print::month_end('2028-02'), 'month ends on the last day, leap year included');
same('Umysly_január_2027.pdf', Umysly_Print::filename('2027-01'), 'print file name has the month and year');
same('attachment; filename="Umysly_januar_2027.pdf"; filename*=UTF-8\'\'Umysly_janu%C3%A1r_2027.pdf', Umysly_Print::content_disposition('2027-01'), 'download header carries an ASCII and a UTF-8 name');

$months = array('2026-12-01', '2026-12-31', '2027-01-05', '2027-03-01');
same(array('2026-12', '2027-01', '2027-03'), Umysly_Print::month_range($months, '2026-11-15')['months'], 'picker lists months from the data');
same('2026-12', Umysly_Print::month_range($months, '2026-11-15')['default'], 'default month is the next one');
same('2027-01', Umysly_Print::month_range($months, '2026-12-30')['default'], 'default month is January in December');
same('2027-03', Umysly_Print::month_range($months, '2027-01-10')['default'], 'default month skips a month missing in the data');
same('2026-12', Umysly_Print::month_range($months, '2026-05-01')['default'], 'default month is clamped to the first month of the data');
same('2027-03', Umysly_Print::month_range($months, '2028-03-01')['default'], 'default month is clamped to the last month of the data');

$print_days = array(
    '2027-01-04' => day('2027-01-04', '', '', array()),
    '2027-01-05' => day('2027-01-05', 'spomienka', 'Sv. Šimon', array(mass('17:30', 'Za † Štefana Žiaka', '12.50'), mass('18:30', str_repeat('Dlhý úmysel ', 40) . str_repeat('x', 400), '10.00'))),
    '2027-01-06' => day('2027-01-06', '', '', array(mass('17:30', ''))),
);
$print_pdf = Umysly_Print::month_pdf($print_days, '2027-01');
check(0 === strpos($print_pdf, '%PDF-1.4') && false !== strpos($print_pdf, '%%EOF'), 'month PDF is a PDF document');
same(3, preg_match_all('/\/Type \/Page \/Parent/', $print_pdf), 'a month is split into three pages');
check(false !== strpos($print_pdf, '/MediaBox [0 0 595.276 841.89]'), 'month PDF is A4');

$print_two = array_slice($print_days, 0, 2, true);
same(2, preg_match_all('/\/Type \/Page \/Parent/', Umysly_Print::month_pdf($print_two, '2027-01')), 'two days cannot fill more than two pages');

if (isset($december['days'])) {
    $december_pdf = Umysly_Print::month_pdf($december['days'], '2026-12');
    same(3, preg_match_all('/\/Type \/Page \/Parent/', $december_pdf), 'December 2026 fits on three pages');
    if (false !== getenv('UMYSLY_PDF_OUT') && '' !== getenv('UMYSLY_PDF_OUT')) {
        file_put_contents(getenv('UMYSLY_PDF_OUT'), $december_pdf);
    }
}

$print_many = array();
for ($i = 0; $i < 31; $i++) {
    $date = (new DateTimeImmutable('2027-01-01'))->modify("+$i days")->format('Y-m-d');
    $print_many[$date] = day($date, '', '', array_fill(0, 6, mass('17:30', str_repeat('Veľmi dlhý úmysel ', 60))));
}
check(preg_match_all('/\/Type \/Page \/Parent/', Umysly_Print::month_pdf($print_many, '2027-01')) > 3, 'an impossible amount of text continues on extra pages');

echo "\nPassed: {$GLOBALS['passed']}, failed: {$GLOBALS['failed']}\n";
exit($GLOBALS['failed'] > 0 ? 1 : 0);
