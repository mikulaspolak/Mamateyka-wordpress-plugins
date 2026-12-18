<?php

/**
 * Validation and normalisation of Mass and day data. Free of WordPress dependencies.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Validator')) {
    return;
}

class Umysly_Validator
{
    const MAX_INTENTION = 500;
    const MAX_CELEBRATION = 190;
    const MAX_PRIEST = 120;
    const MAX_NOTE = 300;
    const MAX_DONATION = 99999.99;

    /** Celebration types that are shown with a day; an ordinary day ("bežný deň") has an empty type. */
    const TYPES = array('slávnosť', 'sviatok', 'spomienka');
    const ORDINARY_DAY_LABEL = 'bežný deň';

    const WEEKDAYS = array(
        1 => 'pondelok',
        2 => 'utorok',
        3 => 'streda',
        4 => 'štvrtok',
        5 => 'piatok',
        6 => 'sobota',
        7 => 'nedeľa',
    );

    /**
     * Collapse whitespace, drop control characters and trim. Markup is not stripped;
     * every output is escaped instead.
     *
     * @param mixed $value
     * @return string
     */
    public static function clean_text($value)
    {
        $value = is_scalar($value) ? (string) $value : '';
        if ('' === $value) {
            return '';
        }

        if (class_exists('Normalizer')) {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
            if (is_string($normalized)) {
                $value = $normalized;
            }
        }

        $value = str_replace(array("\xe2\x80\x8b", "\xef\xbb\xbf"), '', $value);
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
        if (! is_string($cleaned)) {
            return '';
        }
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned);

        return is_string($cleaned) ? trim($cleaned) : '';
    }

    /**
     * @param string $value
     * @return int
     */
    public static function length($value)
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    /**
     * Lower-case text without diacritics, used for matching only.
     *
     * @param string $value
     * @return string
     */
    public static function fold($value)
    {
        $value = (string) $value;
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);

        return strtr($value, array(
            'á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i',
            'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ŕ' => 'r',
            'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ü' => 'u', 'ý' => 'y',
            'ž' => 'z',
            'Á' => 'a', 'Ä' => 'a', 'Č' => 'c', 'Ď' => 'd', 'É' => 'e', 'Ě' => 'e', 'Í' => 'i',
            'Ĺ' => 'l', 'Ľ' => 'l', 'Ň' => 'n', 'Ó' => 'o', 'Ô' => 'o', 'Ö' => 'o', 'Ŕ' => 'r',
            'Ř' => 'r', 'Š' => 's', 'Ť' => 't', 'Ú' => 'u', 'Ů' => 'u', 'Ü' => 'u', 'Ý' => 'y',
            'Ž' => 'z',
        ));
    }

    /**
     * @param mixed $value
     * @return string|null HH:MM or null when invalid.
     */
    public static function normalize_time($value)
    {
        $value = trim((string) $value);
        if (! preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2}(?:\.\d+)?)?$/', $value, $match)) {
            return null;
        }

        $hour = (int) $match[1];
        $minute = (int) $match[2];
        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    /**
     * @param mixed $value YYYY-MM-DD or D.M.YYYY.
     * @return string|null YYYY-MM-DD or null when invalid.
     */
    public static function normalize_date($value)
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $match)) {
            $year = (int) $match[1];
            $month = (int) $match[2];
            $day = (int) $match[3];
        } elseif (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $value, $match)) {
            $day = (int) $match[1];
            $month = (int) $match[2];
            $year = (int) $match[3];
        } else {
            return null;
        }

        if ($year < 1970 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * @param mixed $value
     * @return array{0:bool,1:?string} Whether it is valid and the canonical value (null = not entered).
     */
    public static function normalize_donation($value)
    {
        $value = trim((string) $value);
        $value = str_replace(array("\xc2\xa0", ' ', '€'), '', $value);
        $value = trim(preg_replace('/eur$/i', '', $value));
        if ('' === $value) {
            return array(true, null);
        }

        $value = str_replace(',', '.', $value);
        if (! preg_match('/^\d{1,5}(\.\d{1,2})?$/', $value)) {
            return array(false, null);
        }

        $number = (float) $value;
        if ($number > self::MAX_DONATION) {
            return array(false, null);
        }

        return array(true, number_format($number, 2, '.', ''));
    }

    /**
     * @param string $date YYYY-MM-DD
     * @return int ISO weekday 1 (Monday) to 7 (Sunday).
     */
    public static function iso_weekday($date)
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        return $parsed ? (int) $parsed->format('N') : 1;
    }

    /**
     * @param string $date YYYY-MM-DD
     * @return string
     */
    public static function weekday_name($date)
    {
        return self::WEEKDAYS[self::iso_weekday($date)];
    }

    /**
     * Map free text to one of the four celebration types.
     *
     * @param mixed $value
     * @return string|null The canonical type, "" for an ordinary day ("bežný deň" or empty), null when not allowed.
     */
    public static function normalize_type($value)
    {
        $folded = self::fold(self::clean_text($value));
        if ('' === $folded || self::fold(self::ORDINARY_DAY_LABEL) === $folded) {
            return '';
        }

        foreach (self::TYPES as $type) {
            if (self::fold($type) === $folded) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Validate the editable fields of a Mass.
     *
     * @param array<string, mixed> $input time, intention, donation, priest, note (optional)
     * @return array{values:array<string,mixed>,errors:array<string,string>}
     */
    public static function validate_mass(array $input)
    {
        $errors = array();

        $time_raw = isset($input['time']) ? trim((string) $input['time']) : '';
        $time = self::normalize_time($time_raw);
        if ('' === $time_raw) {
            $errors['time'] = 'Zadajte čas omše.';
        } elseif (null === $time) {
            $errors['time'] = 'Čas musí byť vo formáte HH:MM (napr. 17:30).';
        }

        $intention = self::clean_text($input['intention'] ?? '');
        if (self::length($intention) > self::MAX_INTENTION) {
            $errors['intention'] = sprintf('Úmysel môže mať najviac %d znakov.', self::MAX_INTENTION);
        }

        list($donation_ok, $donation) = self::normalize_donation($input['donation'] ?? '');
        if (! $donation_ok) {
            $errors['donation'] = 'Milodar musí byť číslo od 0 do 99 999,99 (napr. 10 alebo 12,50).';
        }

        $priest = self::clean_text($input['priest'] ?? '');
        if (self::length($priest) > self::MAX_PRIEST) {
            $errors['priest'] = sprintf('Meno kňaza môže mať najviac %d znakov.', self::MAX_PRIEST);
        }

        $note = self::clean_text($input['note'] ?? '');
        if (self::length($note) > self::MAX_NOTE) {
            $errors['note'] = sprintf('Poznámka môže mať najviac %d znakov.', self::MAX_NOTE);
        }

        return array(
            'values' => array(
                'time' => $time,
                'intention' => $intention,
                'donation' => $donation,
                'priest' => $priest,
                'note' => $note,
            ),
            'errors' => $errors,
        );
    }

    /**
     * Validate the editable fields of a day.
     *
     * @param array<string, mixed> $input type, name
     * @return array{values:array<string,string>,errors:array<string,string>}
     */
    public static function validate_day(array $input)
    {
        $errors = array();

        $type = self::normalize_type($input['type'] ?? '');
        if (null === $type) {
            $errors['type'] = 'Vyberte jeden z typov: slávnosť, sviatok, spomienka alebo bežný deň.';
            $type = '';
        }

        $name = self::clean_text($input['name'] ?? '');
        if (self::length($name) > self::MAX_CELEBRATION) {
            $errors['name'] = sprintf('Názov slávenia môže mať najviac %d znakov.', self::MAX_CELEBRATION);
        }

        return array('values' => array('type' => $type, 'name' => $name), 'errors' => $errors);
    }

    /**
     * Validate the editable fields of a general intention (no date or time of its own, only when it was received).
     *
     * @param array<string, mixed> $input intention, donation, note, received_date
     * @return array{values:array<string,mixed>,errors:array<string,string>}
     */
    public static function validate_general(array $input)
    {
        $errors = array();

        $intention = self::clean_text($input['intention'] ?? '');
        if ('' === $intention) {
            $errors['intention'] = 'Zadajte úmysel.';
        } elseif (self::length($intention) > self::MAX_INTENTION) {
            $errors['intention'] = sprintf('Úmysel môže mať najviac %d znakov.', self::MAX_INTENTION);
        }

        list($donation_ok, $donation) = self::normalize_donation($input['donation'] ?? '');
        if (! $donation_ok) {
            $errors['donation'] = 'Milodar musí byť číslo od 0 do 99 999,99 (napr. 10 alebo 12,50).';
        }

        $note = self::clean_text($input['note'] ?? '');
        if (self::length($note) > self::MAX_NOTE) {
            $errors['note'] = sprintf('Poznámka môže mať najviac %d znakov.', self::MAX_NOTE);
        }

        $received_raw = isset($input['received_date']) ? trim((string) $input['received_date']) : '';
        $received = self::normalize_date($received_raw);
        if ('' === $received_raw) {
            $errors['received_date'] = 'Zadajte dátum, kedy bol úmysel prijatý.';
        } elseif (null === $received) {
            $errors['received_date'] = 'Neplatný dátum.';
        }

        return array(
            'values' => array(
                'intention' => $intention,
                'donation' => $donation,
                'note' => $note,
                'received_date' => $received,
            ),
            'errors' => $errors,
        );
    }

    /**
     * Validate who celebrated a general intention and when.
     *
     * @param array<string, mixed> $input served_by, served_date
     * @return array{values:array<string,mixed>,errors:array<string,string>}
     */
    public static function validate_served(array $input)
    {
        $errors = array();

        $by = self::clean_text($input['served_by'] ?? '');
        if ('' === $by) {
            $errors['served_by'] = 'Zadajte, kto úmysel odslúžil.';
        } elseif (self::length($by) > self::MAX_PRIEST) {
            $errors['served_by'] = sprintf('Meno môže mať najviac %d znakov.', self::MAX_PRIEST);
        }

        $date_raw = isset($input['served_date']) ? trim((string) $input['served_date']) : '';
        $date = self::normalize_date($date_raw);
        if ('' === $date_raw) {
            $errors['served_date'] = 'Zadajte dátum odslúženia.';
        } elseif (null === $date) {
            $errors['served_date'] = 'Neplatný dátum.';
        }

        return array('values' => array('served_by' => $by, 'served_date' => $date), 'errors' => $errors);
    }
}
