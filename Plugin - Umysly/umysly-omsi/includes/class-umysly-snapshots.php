<?php

/**
 * Snapshots: complete copies of the database in the export CSV format.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Snapshots')) {
    return;
}

class Umysly_Snapshots
{
    const KIND_DAILY = 'daily';
    const KIND_MANUAL = 'manual';
    const KIND_PRE_IMPORT = 'pre_import';
    const KIND_PRE_RESTORE = 'pre_restore';
    const SCOPE_ALL = 'all';
    const SCOPE_CALENDAR = 'calendar';
    const SCOPE_GENERAL = 'general';
    const LAST_DAILY_OPTION = 'umysly_last_daily_snapshot';

    /**
     * @param string $kind
     * @return string
     */
    public static function kind_label($kind)
    {
        $labels = array(
            self::KIND_DAILY => 'Denná záloha',
            self::KIND_MANUAL => 'Ručná záloha',
            self::KIND_PRE_IMPORT => 'Pred importom',
            self::KIND_PRE_RESTORE => 'Pred obnovením',
        );

        return $labels[$kind] ?? $kind;
    }

    /**
     * Store the current database as a snapshot.
     *
     * @param string $kind
     * @param string $note
     * @param bool $skip_if_unchanged Do nothing when the newest snapshot has identical content.
     * @return int Snapshot id, or 0 when nothing was stored.
     */
    public static function create($kind, $note = '', $skip_if_unchanged = false)
    {
        global $wpdb;

        $days = Umysly_DB::get_days();
        if (empty($days)) {
            return 0;
        }

        $csv = Umysly_Csv::serialize($days);
        $general = Umysly_General::all();
        $general_csv = Umysly_General_Csv::serialize($general);
        $hash = sha1($csv . (empty($general) ? '' : "\n--general--\n" . $general_csv));

        if ($skip_if_unchanged) {
            $latest = $wpdb->get_var('SELECT content_hash FROM ' . Umysly_DB::snapshots_table() . ' ORDER BY id DESC LIMIT 1');
            if ($latest === $hash) {
                return 0;
            }
        }

        $masses = 0;
        foreach ($days as $day) {
            $masses += count($day['masses']);
        }

        $inserted = $wpdb->insert(
            Umysly_DB::snapshots_table(),
            array(
                'created_at' => Umysly_DB::now(),
                'kind' => $kind,
                'note' => function_exists('mb_substr') ? mb_substr($note, 0, 255) : substr($note, 0, 255),
                'days_count' => count($days),
                'masses_count' => $masses,
                'general_count' => count($general),
                'content_hash' => $hash,
                'payload' => self::pack($csv),
                'general_payload' => self::pack($general_csv),
            ),
            array('%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s')
        );

        return $inserted ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Take the first snapshot of the day right before the first change of that day.
     *
     * @return void
     */
    public static function ensure_daily()
    {
        $today = wp_date('Y-m-d');
        if (get_option(self::LAST_DAILY_OPTION) === $today) {
            return;
        }

        self::create(self::KIND_DAILY, 'Stav pred prvou zmenou dňa', true);
        update_option(self::LAST_DAILY_OPTION, $today, false);
    }

    /**
     * @return array<int, array<string, mixed>> Newest first, without the stored content.
     */
    public static function all()
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            'SELECT id, created_at, kind, note, days_count, masses_count, general_count, content_hash FROM ' . Umysly_DB::snapshots_table() . ' ORDER BY id DESC',
            ARRAY_A
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * @param int $id
     * @return array<string, mixed>|null
     */
    public static function get($id)
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, created_at, kind, note, days_count, masses_count, general_count, content_hash FROM ' . Umysly_DB::snapshots_table() . ' WHERE id = %d',
                $id
            ),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * @param int $id
     * @return string|null
     */
    public static function get_csv($id)
    {
        global $wpdb;

        $payload = $wpdb->get_var($wpdb->prepare('SELECT payload FROM ' . Umysly_DB::snapshots_table() . ' WHERE id = %d', $id));

        return is_string($payload) ? self::unpack($payload) : null;
    }

    /**
     * @param int $id
     * @return string|null The general intentions of the snapshot; null for snapshots made before they were backed up.
     */
    public static function get_general_csv($id)
    {
        global $wpdb;

        $payload = $wpdb->get_var($wpdb->prepare('SELECT general_payload FROM ' . Umysly_DB::snapshots_table() . ' WHERE id = %d', $id));

        return is_string($payload) && '' !== $payload ? self::unpack($payload) : null;
    }

    /**
     * @param int $id
     * @return bool
     */
    public static function delete($id)
    {
        global $wpdb;

        return (bool) $wpdb->delete(Umysly_DB::snapshots_table(), array('id' => (int) $id), array('%d'));
    }

    /**
     * Replace the calendar and / or the general intentions with a snapshot. A safety snapshot of the current
     * state is taken first.
     *
     * @param int $id
     * @param string $scope all, calendar or general
     * @return array{days:int,masses:int}|WP_Error
     */
    public static function restore($id, $scope = self::SCOPE_ALL)
    {
        $snapshot = self::get($id);
        $csv = self::get_csv($id);
        if (null === $snapshot || null === $csv) {
            return new WP_Error('missing', 'Záloha sa nenašla alebo ju nemožno prečítať.');
        }
        if (! in_array($scope, array(self::SCOPE_ALL, self::SCOPE_CALENDAR, self::SCOPE_GENERAL), true)) {
            return new WP_Error('invalid', 'Neplatná voľba obnovy.');
        }

        $parsed = null;
        if (self::SCOPE_GENERAL !== $scope) {
            $parsed = Umysly_Csv::parse($csv, true);
            if ($parsed['error_count'] > 0 || empty($parsed['days'])) {
                return new WP_Error('invalid', 'Zálohu nemožno obnoviť, jej obsah je neplatný.');
            }
        }

        // Snapshots made before general intentions were backed up leave the current ones untouched.
        $general = null;
        if (self::SCOPE_CALENDAR !== $scope) {
            $general_csv = self::get_general_csv($id);
            if (null === $general_csv && self::SCOPE_GENERAL === $scope) {
                return new WP_Error('invalid', 'Táto záloha neobsahuje všeobecné úmysly.');
            }
            if (null !== $general_csv) {
                $general = Umysly_General_Csv::parse($general_csv, wp_date('Y-m-d'));
                if ($general['error_count'] > 0) {
                    return new WP_Error('invalid', 'Zálohu nemožno obnoviť, jej všeobecné úmysly sú neplatné.');
                }
            }
        }

        self::create(self::KIND_PRE_RESTORE, sprintf('Pred obnovením zálohy č. %d', $id));

        Umysly_DB::begin();
        $result = true;
        if (null !== $parsed) {
            $result = Umysly_DB::apply_import($parsed['days'], Umysly_Import::MODE_ALL);
        }
        if (! is_wp_error($result) && null !== $general) {
            $result = Umysly_General::import($general['items'], true);
        }
        if (is_wp_error($result)) {
            Umysly_DB::rollback();

            return $result;
        }
        Umysly_DB::commit();

        return array('days' => (int) $snapshot['days_count'], 'masses' => (int) $snapshot['masses_count']);
    }

    /**
     * Delete automatic snapshots older than the retention period. Manual snapshots and the newest one stay.
     *
     * @return void
     */
    public static function prune()
    {
        global $wpdb;

        $table = Umysly_DB::snapshots_table();
        $limit = gmdate('Y-m-d H:i:s', time() - Umysly_Settings::retention_days() * DAY_IN_SECONDS);
        $newest = (int) $wpdb->get_var("SELECT MAX(id) FROM {$table}");

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE kind <> %s AND created_at < %s AND id <> %d",
                self::KIND_MANUAL,
                $limit,
                $newest
            )
        );
    }

    /**
     * @param string $csv
     * @return string
     */
    private static function pack($csv)
    {
        if (function_exists('gzencode')) {
            $compressed = gzencode($csv, 9);
            if (is_string($compressed)) {
                return 'gz:' . base64_encode($compressed);
            }
        }

        return 'raw:' . base64_encode($csv);
    }

    /**
     * @param string $payload
     * @return string|null
     */
    private static function unpack($payload)
    {
        if (0 === strpos($payload, 'gz:') && function_exists('gzdecode')) {
            $decoded = base64_decode(substr($payload, 3), true);
            $csv = false === $decoded ? false : gzdecode($decoded);

            return is_string($csv) ? $csv : null;
        }
        if (0 === strpos($payload, 'raw:')) {
            $csv = base64_decode(substr($payload, 4), true);

            return false === $csv ? null : $csv;
        }

        return null;
    }
}
