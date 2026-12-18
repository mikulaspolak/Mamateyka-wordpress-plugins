<?php

/**
 * CSV export and import of general intentions. One row is one intention. Free of WordPress dependencies.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_General_Csv')) {
    return;
}

class Umysly_General_Csv
{
    const HEADERS = array('umysel', 'milodar', 'poznamka', 'datum_zadania', 'odsluzil', 'datum_odsluzenia');
    const REQUIRED = array('umysel');
    const MAX_ROWS = 5000;
    const MAX_ISSUES = 100;

    // Text columns that need the spreadsheet formula guard: intention, note, who celebrated.
    const TEXT_COLUMNS = array(0, 2, 4);

    /**
     * @param array<int, array<string, mixed>> $items From Umysly_General::all().
     * @return string UTF-8 CSV with BOM, ";" delimiter and CRLF line endings.
     */
    public static function serialize(array $items)
    {
        $output = "\xEF\xBB\xBF" . Umysly_Csv::line(self::HEADERS, array());

        foreach ($items as $item) {
            $output .= Umysly_Csv::line(
                array(
                    (string) $item['intention'],
                    null === $item['donation'] ? '' : Umysly_Csv::export_donation($item['donation']),
                    (string) $item['note'],
                    (string) $item['received_date'],
                    (string) $item['served_by'],
                    (string) ($item['served_date'] ?? ''),
                ),
                self::TEXT_COLUMNS
            );
        }

        return $output;
    }

    /**
     * @param string $content Raw file.
     * @param string $default_date YYYY-MM-DD used when a row has no received date.
     * @return array{items:array<int,array<string,mixed>>,errors:array<int,array{row:int,message:string}>,rows:int,error_count:int,encoding_note:string}
     */
    public static function parse($content, $default_date)
    {
        $result = array('items' => array(), 'errors' => array(), 'rows' => 0, 'error_count' => 0, 'encoding_note' => '');

        $content = (string) $content;
        if (0 === strncmp($content, "\xEF\xBB\xBF", 3)) {
            $content = substr($content, 3);
        }
        if ('' === trim($content)) {
            return self::fail($result, 0, 'Súbor je prázdny.');
        }

        $legacy = array('encoding_note' => '');
        $content = Umysly_Csv::ensure_utf8($content, $legacy);
        if (null === $content) {
            return self::fail($result, 0, 'Súbor nie je v kódovaní UTF-8 ani Windows-1250. Uložte ho ako „CSV UTF-8“.');
        }
        $result['encoding_note'] = $legacy['encoding_note'];

        $delimiter = Umysly_Csv::detect_delimiter($content);
        $handle = fopen('php://temp', 'r+');
        if (false === $handle) {
            return self::fail($result, 0, 'Súbor sa nepodarilo otvoriť.');
        }
        fwrite($handle, $content);
        rewind($handle);

        $columns = null;
        $record = 0;
        while (false !== ($cells = fgetcsv($handle, 0, $delimiter, '"', ''))) {
            $record++;
            if (array(null) === $cells) {
                continue;
            }

            if (null === $columns) {
                $columns = self::map_header($cells, $result);
                if (null === $columns) {
                    break;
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
            self::process_row($row, $record, $default_date, $result);
        }
        fclose($handle);

        if (empty($result['items']) && 0 === $result['error_count']) {
            self::fail($result, 0, 'Súbor neobsahuje žiadne údaje.');
        }

        return $result;
    }

    /**
     * @param array<string, string> $row
     * @param int $record
     * @param string $default_date
     * @param array<string, mixed> $result
     * @return void
     */
    private static function process_row(array $row, $record, $default_date, array &$result)
    {
        $validated = Umysly_Validator::validate_general(array(
            'intention' => Umysly_Csv::unprotect($row['umysel'] ?? ''),
            'donation' => $row['milodar'] ?? '',
            'note' => Umysly_Csv::unprotect($row['poznamka'] ?? ''),
            'received_date' => '' === trim($row['datum_zadania'] ?? '') ? $default_date : $row['datum_zadania'],
        ));
        $errors = $validated['errors'];

        $served_by = Umysly_Validator::clean_text(Umysly_Csv::unprotect($row['odsluzil'] ?? ''));
        $served_date_raw = trim($row['datum_odsluzenia'] ?? '');
        $served = null;
        if ('' !== $served_by || '' !== $served_date_raw) {
            $served_validated = Umysly_Validator::validate_served(array('served_by' => $served_by, 'served_date' => $served_date_raw));
            if (! empty($served_validated['errors'])) {
                $errors = array_merge($errors, $served_validated['errors']);
            } else {
                $served = $served_validated['values'];
            }
        }

        if (! empty($errors)) {
            foreach ($errors as $message) {
                self::fail($result, $record, $message);
            }

            return;
        }

        $result['items'][] = array_merge(
            $validated['values'],
            array(
                'served_by' => null === $served ? '' : $served['served_by'],
                'served_date' => null === $served ? null : $served['served_date'],
            )
        );
    }

    /**
     * @param array<int, mixed> $cells
     * @param array<string, mixed> $result
     * @return array<int, string>|null Column index => canonical name.
     */
    private static function map_header(array $cells, array &$result)
    {
        $columns = array();
        $seen = array();
        foreach ($cells as $index => $cell) {
            $name = trim((string) preg_replace('/[^a-z0-9]+/', '_', Umysly_Validator::fold((string) $cell)), '_');
            if ('' === $name || ! in_array($name, self::HEADERS, true)) {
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

    /**
     * @param array<string, mixed> $result
     * @param int $row
     * @param string $message
     * @return array<string, mixed>
     */
    private static function fail(array &$result, $row, $message)
    {
        $result['error_count']++;
        if (count($result['errors']) < self::MAX_ISSUES) {
            $result['errors'][] = array('row' => (int) $row, 'message' => $message);
        }

        return $result;
    }
}
