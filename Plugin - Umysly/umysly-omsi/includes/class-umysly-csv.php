<?php

/**
 * CSV import parsing and export serialisation. Free of WordPress dependencies.
 *
 * One row is one Mass; the attributes of a day repeat on each of its rows and a day
 * without any Mass is a single row with an empty "cas".
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Csv')) {
    return;
}

class Umysly_Csv
{
    const HEADERS = array('datum', 'nazov_dna', 'typ_slavenia', 'nazov_slavenia', 'cas', 'umysel', 'milodar', 'knaz');
    const REQUIRED = array('datum', 'cas', 'umysel');
    const MAX_ROWS = 20000;
    const MAX_ISSUES = 100;

    /**
     * @param array<string, array> $days Days keyed by date (see Umysly_Schedule).
     * @return string UTF-8 CSV with BOM, ";" delimiter and CRLF line endings.
     */
    public static function serialize(array $days)
    {
        ksort($days);
        $output = "\xEF\xBB\xBF" . self::line(self::HEADERS, array());

        foreach ($days as $date => $day) {
            $base = array(
                $date,
                (string) ($day['day_name'] ?? ''),
                (string) ($day['type'] ?? ''),
                (string) ($day['name'] ?? ''),
            );
            $masses = isset($day['masses']) ? array_values($day['masses']) : array();

            if (empty($masses)) {
                $output .= self::line(array_merge($base, array('', '', '', '')), array(1, 2, 3, 5, 7));
                continue;
            }

            foreach ($masses as $mass) {
                $donation = isset($mass['donation']) && null !== $mass['donation']
                    ? self::export_donation($mass['donation'])
                    : '';
                $output .= self::line(
                    array_merge($base, array(
                        (string) $mass['time'],
                        (string) $mass['intention'],
                        $donation,
                        (string) ($mass['priest'] ?? ''),
                    )),
                    array(1, 2, 3, 5, 7)
                );
            }
        }

        return $output;
    }

    /**
     * @param string $content Raw uploaded file.
     * @return array{days:array<string,array>,errors:array<int,array{row:int,message:string}>,warnings:array<int,string>,rows:int,delimiter:string,error_count:int,encoding_note:string}
     */
    public static function parse($content, array $known_types = array())
    {
        $result = array(
            'days' => array(),
            'errors' => array(),
            'warnings' => array(),
            'rows' => 0,
            'delimiter' => ';',
            'error_count' => 0,
            'encoding_note' => '',
        );

        $content = (string) $content;
        if (0 === strncmp($content, "\xEF\xBB\xBF", 3)) {
            $content = substr($content, 3);
        }
        if ('' === trim($content)) {
            return self::fail($result, 0, 'Súbor je prázdny.');
        }

        $content = self::ensure_utf8($content, $result);
        if (null === $content) {
            return self::fail($result, 0, 'Súbor nie je v kódovaní UTF-8 ani Windows-1250. Uložte ho ako „CSV UTF-8“.');
        }

        $delimiter = self::detect_delimiter($content);
        $result['delimiter'] = $delimiter;

        $handle = fopen('php://temp', 'r+');
        if (false === $handle) {
            return self::fail($result, 0, 'Súbor sa nepodarilo otvoriť.');
        }
        fwrite($handle, $content);
        rewind($handle);

        $columns = null;
        $record = 0;
        $folded_types = array();
        foreach ($known_types as $type) {
            $folded_types[Umysly_Validator::fold($type)] = true;
        }
        $unknown_types = array();
        $sources = array();

        while (false !== ($cells = fgetcsv($handle, 0, $delimiter, '"', ''))) {
            $record++;
            if (array(null) === $cells) {
                continue;
            }

            if (null === $columns) {
                $columns = self::map_header($cells, $result);
                if (null === $columns) {
                    fclose($handle);
                    return $result;
                }
                continue;
            }

            if ($record > self::MAX_ROWS) {
                self::fail($result, $record, 'Súbor má príliš veľa riadkov (maximum je ' . self::MAX_ROWS . ').');
                break;
            }

            $row = array();
            foreach ($columns as $index => $name) {
                $row[$name] = isset($cells[$index]) ? (string) $cells[$index] : '';
            }
            if ('' === trim(implode('', $row))) {
                continue;
            }

            $result['rows']++;
            self::process_row($row, $record, $folded_types, $unknown_types, $sources, $result);
        }
        fclose($handle);

        if (empty($result['days']) && 0 === $result['error_count']) {
            self::fail($result, 0, 'Súbor neobsahuje žiadne údaje.');
        }

        ksort($result['days']);
        foreach ($result['days'] as $date => $day) {
            ksort($day['masses']);
            $masses = array();
            foreach ($day['masses'] as $mass) {
                unset($mass['row']);
                $masses[] = $mass;
            }
            $result['days'][$date]['masses'] = $masses;
        }

        return $result;
    }

    /**
     * @param array<string, string> $row
     */
    private static function process_row(array $row, $record, array $folded_types, array &$unknown_types, array &$sources, array &$result)
    {
        $date = Umysly_Validator::normalize_date(self::unprotect($row['datum'] ?? ''));
        if (null === $date) {
            self::fail($result, $record, 'Neplatný dátum „' . self::excerpt($row['datum'] ?? '') . '“ (použite RRRR-MM-DD alebo D.M.RRRR).');
            return;
        }

        $attributes = array(
            'day_name' => array(Umysly_Validator::MAX_DAY_NAME, 'Názov dňa', $row['nazov_dna'] ?? ''),
            'type' => array(Umysly_Validator::MAX_TYPE, 'Typ slávenia', $row['typ_slavenia'] ?? ''),
            'name' => array(Umysly_Validator::MAX_CELEBRATION, 'Názov slávenia', $row['nazov_slavenia'] ?? ''),
        );

        $clean = array();
        $valid = true;
        foreach ($attributes as $key => $spec) {
            $clean[$key] = Umysly_Validator::clean_text(self::unprotect($spec[2]));
            if (Umysly_Validator::length($clean[$key]) > $spec[0]) {
                self::fail($result, $record, sprintf('%s môže mať najviac %d znakov.', $spec[1], $spec[0]));
                $valid = false;
            }
        }

        $time_raw = trim($row['cas'] ?? '');
        $mass = null;
        if ('' !== $time_raw) {
            $validated = Umysly_Validator::validate_mass(array(
                'time' => $time_raw,
                'intention' => self::unprotect($row['umysel'] ?? ''),
                'donation' => $row['milodar'] ?? '',
                'priest' => self::unprotect($row['knaz'] ?? ''),
            ));
            if (! empty($validated['errors'])) {
                foreach ($validated['errors'] as $message) {
                    self::fail($result, $record, $message);
                }
                $valid = false;
            } else {
                $mass = $validated['values'];
            }
        } elseif ('' !== trim(($row['umysel'] ?? '') . ($row['milodar'] ?? '') . ($row['knaz'] ?? ''))) {
            self::fail($result, $record, 'Riadok má úmysel, milodar alebo kňaza, ale nemá čas omše.');
            $valid = false;
        }

        if (! $valid) {
            return;
        }

        if (! isset($result['days'][$date])) {
            $result['days'][$date] = array('date' => $date, 'day_name' => '', 'type' => '', 'name' => '', 'masses' => array());
            $sources[$date] = array();
        }

        foreach ($clean as $key => $value) {
            if ('' === $value) {
                continue;
            }
            $existing = $result['days'][$date][$key];
            if ('' === $existing) {
                $result['days'][$date][$key] = $value;
                $sources[$date][$key] = $record;
            } elseif ($existing !== $value) {
                self::fail(
                    $result,
                    $record,
                    sprintf(
                        'Deň %s má rôzne hodnoty v riadku %d („%s“) a v riadku %d („%s“).',
                        $date,
                        $sources[$date][$key],
                        self::excerpt($existing),
                        $record,
                        self::excerpt($value)
                    )
                );
            }
        }

        if ('' !== $clean['type'] && ! isset($folded_types[Umysly_Validator::fold($clean['type'])]) && ! isset($unknown_types[$clean['type']])) {
            $unknown_types[$clean['type']] = true;
            self::warn($result, sprintf('Typ slávenia „%s“ nie je v zozname typov (riadok %d); bude sa ukladať tak, ako je.', $clean['type'], $record));
        }

        if (null !== $mass) {
            $time = $mass['time'];
            if (isset($result['days'][$date]['masses'][$time])) {
                self::fail($result, $record, sprintf('Deň %s už má omšu o %s (riadok %d).', $date, $time, $result['days'][$date]['masses'][$time]['row']));
                return;
            }
            $mass['row'] = $record;
            $result['days'][$date]['masses'][$time] = $mass;
        }

        if (! isset($sources[$date]['weekday_checked'])) {
            $sources[$date]['weekday_checked'] = true;
            $day_name = $result['days'][$date]['day_name'];
            if ('' !== $day_name && ! Umysly_Validator::weekday_matches($day_name, $date)) {
                self::warn($result, sprintf(
                    'Riadok %d: %s je %s, ale názov dňa je „%s“.',
                    $record,
                    Umysly_Schedule::long_date($date),
                    Umysly_Validator::weekday_name($date),
                    $day_name
                ));
            }
        }
    }

    /**
     * @param array<int, mixed> $cells
     * @return array<int, string>|null Column index => canonical name.
     */
    private static function map_header(array $cells, array &$result)
    {
        $columns = array();
        $seen = array();
        foreach ($cells as $index => $cell) {
            $name = trim((string) preg_replace('/[^a-z0-9]+/', '_', Umysly_Validator::fold((string) $cell)), '_');
            if ('' === $name) {
                continue;
            }
            if (! in_array($name, self::HEADERS, true)) {
                self::warn($result, sprintf('Neznámy stĺpec „%s“ sa preskočil.', self::excerpt((string) $cell)));
                continue;
            }
            if (isset($seen[$name])) {
                self::fail($result, 1, sprintf('Stĺpec „%s“ sa v hlavičke opakuje.', $name));
                return null;
            }
            $seen[$name] = true;
            $columns[$index] = $name;
        }

        foreach (self::REQUIRED as $required) {
            if (! isset($seen[$required])) {
                self::fail($result, 1, sprintf('V hlavičke chýba povinný stĺpec „%s“. Očakávané stĺpce: %s.', $required, implode(';', self::HEADERS)));
                return null;
            }
        }

        return $columns;
    }

    private static function detect_delimiter($content)
    {
        $first = '';
        foreach (preg_split('/\R/', $content) as $line) {
            if ('' !== trim($line)) {
                $first = $line;
                break;
            }
        }

        $best = ';';
        $best_count = substr_count($first, ';');
        foreach (array(',', "\t") as $candidate) {
            $count = substr_count($first, $candidate);
            if ($count > $best_count) {
                $best = $candidate;
                $best_count = $count;
            }
        }

        return $best;
    }

    /**
     * @return string|null
     */
    private static function ensure_utf8($content, array &$result)
    {
        if (1 === preg_match('//u', $content)) {
            return $content;
        }

        $converted = false;
        if (function_exists('iconv')) {
            $converted = @iconv('Windows-1250', 'UTF-8//IGNORE', $content);
        }
        if (false === $converted && function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($content, 'UTF-8', 'Windows-1250');
        }
        if (! is_string($converted) || 1 !== preg_match('//u', $converted)) {
            return null;
        }

        $result['encoding_note'] = 'Súbor nebol v UTF-8, prekódoval sa z Windows-1250.';

        return $converted;
    }

    private static function export_donation($donation)
    {
        $number = (float) $donation;

        return abs($number - round($number)) < 0.005 ? (string) (int) round($number) : number_format($number, 2, '.', '');
    }

    /**
     * Spreadsheet formula guard: text starting with = + - @ is stored with a leading apostrophe.
     */
    private static function protect($value)
    {
        return 1 === preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    private static function unprotect($value)
    {
        $value = (string) $value;

        return 1 === preg_match("/^'[=+\\-@]/", $value) ? substr($value, 1) : $value;
    }

    /**
     * @param array<int, string> $fields
     * @param array<int, int> $protected Indexes of text fields that need the formula guard.
     */
    private static function line(array $fields, array $protected)
    {
        $encoded = array();
        foreach (array_values($fields) as $index => $field) {
            $field = (string) $field;
            if (in_array($index, $protected, true)) {
                $field = self::protect($field);
            }
            if (false !== strpbrk($field, ";,\"\r\n\t")) {
                $field = '"' . str_replace('"', '""', $field) . '"';
            }
            $encoded[] = $field;
        }

        return implode(';', $encoded) . "\r\n";
    }

    private static function excerpt($value)
    {
        $value = Umysly_Validator::clean_text($value);

        return Umysly_Validator::length($value) > 40
            ? (function_exists('mb_substr') ? mb_substr($value, 0, 40, 'UTF-8') : substr($value, 0, 40)) . '…'
            : $value;
    }

    private static function fail(array &$result, $row, $message)
    {
        $result['error_count']++;
        if (count($result['errors']) < self::MAX_ISSUES) {
            $result['errors'][] = array('row' => (int) $row, 'message' => $message);
        }

        return $result;
    }

    private static function warn(array &$result, $message)
    {
        if (count($result['warnings']) < self::MAX_ISSUES) {
            $result['warnings'][] = $message;
        }
    }
}
