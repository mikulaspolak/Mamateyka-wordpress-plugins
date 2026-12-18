<?php

/**
 * Database access: tables, reads, single-record writes with optimistic locking and bulk import.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_DB')) {
    return;
}

class Umysly_DB
{
    public static function days_table()
    {
        global $wpdb;

        return $wpdb->prefix . 'umysly_days';
    }

    public static function masses_table()
    {
        global $wpdb;

        return $wpdb->prefix . 'umysly_masses';
    }

    public static function snapshots_table()
    {
        global $wpdb;

        return $wpdb->prefix . 'umysly_snapshots';
    }

    public static function general_table()
    {
        global $wpdb;

        return $wpdb->prefix . 'umysly_general';
    }

    /**
     * Create or upgrade the tables.
     *
     * @return void
     */
    public static function install()
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $days = self::days_table();
        $masses = self::masses_table();
        $snapshots = self::snapshots_table();
        $general = self::general_table();

        dbDelta("CREATE TABLE {$days} (
  day_date date NOT NULL,
  celebration_type varchar(40) NOT NULL DEFAULT '',
  celebration_name varchar(190) NOT NULL DEFAULT '',
  rev int(10) unsigned NOT NULL DEFAULT 1,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (day_date)
) {$charset};");

        dbDelta("CREATE TABLE {$masses} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  mass_date date NOT NULL,
  mass_time time NOT NULL,
  intention varchar(500) NOT NULL DEFAULT '',
  donation decimal(8,2) DEFAULT NULL,
  priest varchar(120) NOT NULL DEFAULT '',
  note varchar(300) NOT NULL DEFAULT '',
  rev int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY mass_slot (mass_date,mass_time)
) {$charset};");

        dbDelta("CREATE TABLE {$snapshots} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  kind varchar(20) NOT NULL DEFAULT 'daily',
  note varchar(255) NOT NULL DEFAULT '',
  days_count int(10) unsigned NOT NULL DEFAULT 0,
  masses_count int(10) unsigned NOT NULL DEFAULT 0,
  general_count int(10) unsigned NOT NULL DEFAULT 0,
  content_hash char(40) NOT NULL DEFAULT '',
  payload longtext NOT NULL,
  general_payload longtext,
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) {$charset};");

        dbDelta("CREATE TABLE {$general} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  intention varchar(500) NOT NULL DEFAULT '',
  donation decimal(8,2) DEFAULT NULL,
  note varchar(300) NOT NULL DEFAULT '',
  received_date date NOT NULL,
  served_date date DEFAULT NULL,
  served_by varchar(120) NOT NULL DEFAULT '',
  rev int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY served_date (served_date)
) {$charset};");

        self::migrate_days_table();
    }

    /**
     * Bring data of earlier versions in line with the current rules. Safe to run repeatedly.
     *
     * @return void
     */
    private static function migrate_days_table()
    {
        global $wpdb;

        $days = self::days_table();
        $suppress = $wpdb->suppress_errors(true);

        // The weekday is always computed from the date, so a stored day name is dropped.
        $column = $wpdb->get_results("SHOW COLUMNS FROM {$days} LIKE 'day_name'");
        if (! empty($column)) {
            $wpdb->query("ALTER TABLE {$days} DROP COLUMN day_name");
        }

        // Celebration types are fixed; anything else (earlier "vlastné slávenie") becomes an ordinary day.
        $placeholders = implode(', ', array_fill(0, count(Umysly_Validator::TYPES), '%s'));
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$days} SET celebration_type = '' WHERE celebration_type <> '' AND celebration_type NOT IN ({$placeholders})",
                Umysly_Validator::TYPES
            )
        );

        // The change log with the "undo" feature was removed; its table is no longer used.
        $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'umysly_changes');

        $wpdb->suppress_errors($suppress);
    }

    /**
     * @return void
     */
    public static function drop_tables()
    {
        global $wpdb;

        foreach (array(self::snapshots_table(), self::general_table(), self::masses_table(), self::days_table()) as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$table}");
        }
    }

    public static function begin()
    {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
    }

    public static function commit()
    {
        global $wpdb;
        $wpdb->query('COMMIT');
    }

    public static function rollback()
    {
        global $wpdb;
        $wpdb->query('ROLLBACK');
    }

    /**
     * @return string UTC timestamp for created_at / updated_at columns.
     */
    public static function now()
    {
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * @return bool
     */
    public static function has_data()
    {
        global $wpdb;

        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::days_table()) > 0;
    }

    /**
     * Load days with their Masses.
     *
     * @param string|null $from YYYY-MM-DD, inclusive.
     * @param string|null $to YYYY-MM-DD, inclusive.
     * @return array<string, array> Days keyed by date.
     */
    public static function get_days($from = null, $to = null)
    {
        global $wpdb;

        $days_table = self::days_table();
        $masses_table = self::masses_table();
        $where_days = '';
        $where_masses = '';
        if (null !== $from && null !== $to) {
            $where_days = $wpdb->prepare(' WHERE day_date BETWEEN %s AND %s', $from, $to);
            $where_masses = $wpdb->prepare(' WHERE mass_date BETWEEN %s AND %s', $from, $to);
        }

        $day_rows = $wpdb->get_results(
            "SELECT day_date, celebration_type, celebration_name, rev FROM {$days_table}{$where_days} ORDER BY day_date",
            ARRAY_A
        );
        $mass_rows = $wpdb->get_results(
            "SELECT id, mass_date, mass_time, intention, donation, priest, note, rev FROM {$masses_table}{$where_masses} ORDER BY mass_date, mass_time",
            ARRAY_A
        );

        $days = array();
        foreach ((array) $day_rows as $row) {
            $days[$row['day_date']] = self::map_day($row);
        }

        foreach ((array) $mass_rows as $row) {
            $date = $row['mass_date'];
            if (! isset($days[$date])) {
                // A Mass without a day row must never silently disappear from exports.
                $days[$date] = self::map_day(array(
                    'day_date' => $date,
                    'celebration_type' => '',
                    'celebration_name' => '',
                    'rev' => 0,
                ));
            }
            $days[$date]['masses'][] = self::map_mass($row);
        }

        ksort($days);

        return $days;
    }

    /**
     * @param string $date
     * @return array|null
     */
    public static function get_day($date)
    {
        $days = self::get_days($date, $date);

        return $days[$date] ?? null;
    }

    /**
     * @param int $id
     * @return array|null
     */
    public static function get_mass($id)
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, mass_date, mass_time, intention, donation, priest, note, rev FROM ' . self::masses_table() . ' WHERE id = %d',
                $id
            ),
            ARRAY_A
        );

        return $row ? array_merge(self::map_mass($row), array('date' => $row['mass_date'])) : null;
    }

    /**
     * @param string $date
     * @param string $time HH:MM
     * @return array|null
     */
    public static function get_mass_by_slot($date, $time)
    {
        global $wpdb;

        $id = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id FROM ' . self::masses_table() . ' WHERE mass_date = %s AND mass_time = %s',
                $date,
                $time . ':00'
            )
        );

        return $id ? self::get_mass((int) $id) : null;
    }

    /**
     * @param string $date
     * @param array{time:string,intention:string,donation:?string,priest:string,note?:string} $values
     * @return array|WP_Error The created Mass.
     */
    public static function add_mass($date, array $values)
    {
        global $wpdb;

        if (null === self::get_day($date)) {
            return new WP_Error('no_day', 'Tento deň v databáze neexistuje.');
        }
        if (self::get_mass_by_slot($date, $values['time'])) {
            return new WP_Error('duplicate', sprintf('Na tento deň už existuje omša o %s.', $values['time']));
        }

        $now = self::now();
        $inserted = $wpdb->insert(
            self::masses_table(),
            array(
                'mass_date' => $date,
                'mass_time' => $values['time'] . ':00',
                'intention' => $values['intention'],
                'donation' => $values['donation'],
                'priest' => $values['priest'],
                'note' => (string) ($values['note'] ?? ''),
                'rev' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
        );
        if (! $inserted) {
            return new WP_Error('db', 'Omšu sa nepodarilo uložiť.');
        }

        return self::get_mass((int) $wpdb->insert_id);
    }

    /**
     * @param int $id
     * @param array{time:string,intention:string,donation:?string,priest:string,note?:string} $values
     * @param int|null $expected_rev Revision the editor saw; a mismatch means somebody else changed it.
     * @return array|WP_Error The updated Mass.
     */
    public static function update_mass($id, array $values, $expected_rev)
    {
        global $wpdb;

        $current = self::get_mass($id);
        if (null === $current) {
            return new WP_Error('missing', 'Táto omša už neexistuje.');
        }
        if (null !== $expected_rev && (int) $current['rev'] !== (int) $expected_rev) {
            return new WP_Error('conflict', 'Omša sa medzitým zmenila. Obnovte stránku a skúste to znova.');
        }

        $other = self::get_mass_by_slot($current['date'], $values['time']);
        if ($other && (int) $other['id'] !== (int) $id) {
            return new WP_Error('duplicate', sprintf('Na tento deň už existuje omša o %s.', $values['time']));
        }

        $updated = $wpdb->update(
            self::masses_table(),
            array(
                'mass_time' => $values['time'] . ':00',
                'intention' => $values['intention'],
                'donation' => $values['donation'],
                'priest' => $values['priest'],
                'note' => (string) ($values['note'] ?? ''),
                'rev' => (int) $current['rev'] + 1,
                'updated_at' => self::now(),
            ),
            array('id' => (int) $id, 'rev' => (int) $current['rev']),
            array('%s', '%s', '%s', '%s', '%s', '%d', '%s'),
            array('%d', '%d')
        );
        if (! $updated) {
            return new WP_Error('conflict', 'Omša sa medzitým zmenila. Obnovte stránku a skúste to znova.');
        }

        return self::get_mass($id);
    }

    /**
     * @param int $id
     * @param int|null $expected_rev
     * @return array|WP_Error The deleted Mass (with its date).
     */
    public static function delete_mass($id, $expected_rev)
    {
        global $wpdb;

        $current = self::get_mass($id);
        if (null === $current) {
            return new WP_Error('missing', 'Táto omša už neexistuje.');
        }
        if (null !== $expected_rev && (int) $current['rev'] !== (int) $expected_rev) {
            return new WP_Error('conflict', 'Omša sa medzitým zmenila. Obnovte stránku a skúste to znova.');
        }

        $deleted = $wpdb->delete(self::masses_table(), array('id' => (int) $id, 'rev' => (int) $current['rev']), array('%d', '%d'));
        if (! $deleted) {
            return new WP_Error('conflict', 'Omša sa medzitým zmenila. Obnovte stránku a skúste to znova.');
        }

        return $current;
    }

    /**
     * @param string $date
     * @param array{type:string,name:string} $values
     * @param int|null $expected_rev
     * @return array|WP_Error The updated day.
     */
    public static function update_day($date, array $values, $expected_rev)
    {
        global $wpdb;

        $current = self::get_day($date);
        if (null === $current) {
            return new WP_Error('missing', 'Tento deň v databáze neexistuje.');
        }
        if (null !== $expected_rev && (int) $current['rev'] !== (int) $expected_rev) {
            return new WP_Error('conflict', 'Deň sa medzitým zmenil. Obnovte stránku a skúste to znova.');
        }

        $updated = $wpdb->update(
            self::days_table(),
            array(
                'celebration_type' => $values['type'],
                'celebration_name' => $values['name'],
                'rev' => (int) $current['rev'] + 1,
                'updated_at' => self::now(),
            ),
            array('day_date' => $date, 'rev' => (int) $current['rev']),
            array('%s', '%s', '%d', '%s'),
            array('%s', '%d')
        );
        if (! $updated) {
            return new WP_Error('conflict', 'Deň sa medzitým zmenil. Obnovte stránku a skúste to znova.');
        }

        return self::get_day($date);
    }

    /**
     * Write parsed CSV data. The caller wraps this in a transaction.
     *
     * @param array<string, array> $days Parsed days keyed by date.
     * @param string $mode Umysly_Import::MODE_*
     * @return true|WP_Error
     */
    public static function apply_import(array $days, $mode)
    {
        global $wpdb;

        $days_table = self::days_table();
        $masses_table = self::masses_table();

        if (Umysly_Import::MODE_ALL === $mode) {
            $wpdb->query("DELETE FROM {$masses_table}");
            $wpdb->query("DELETE FROM {$days_table}");
        } elseif (Umysly_Import::MODE_REPLACE === $mode) {
            foreach (Umysly_Import::years($days) as $year) {
                $from = sprintf('%04d-01-01', $year);
                $to = sprintf('%04d-12-31', $year);
                $wpdb->query($wpdb->prepare("DELETE FROM {$masses_table} WHERE mass_date BETWEEN %s AND %s", $from, $to));
                $wpdb->query($wpdb->prepare("DELETE FROM {$days_table} WHERE day_date BETWEEN %s AND %s", $from, $to));
            }
        }

        $now = self::now();
        $merge = Umysly_Import::MODE_MERGE === $mode;

        foreach ($days as $date => $day) {
            $existing_rev = $merge
                ? $wpdb->get_var($wpdb->prepare("SELECT rev FROM {$days_table} WHERE day_date = %s", $date))
                : null;

            if (null !== $existing_rev) {
                $ok = false !== $wpdb->update(
                    $days_table,
                    array(
                        'celebration_type' => $day['type'],
                        'celebration_name' => $day['name'],
                        'rev' => (int) $existing_rev + 1,
                        'updated_at' => $now,
                    ),
                    array('day_date' => $date),
                    array('%s', '%s', '%d', '%s'),
                    array('%s')
                );
            } else {
                $ok = (bool) $wpdb->insert(
                    $days_table,
                    array(
                        'day_date' => $date,
                        'celebration_type' => $day['type'],
                        'celebration_name' => $day['name'],
                        'rev' => 1,
                        'updated_at' => $now,
                    ),
                    array('%s', '%s', '%s', '%d', '%s')
                );
            }
            if (! $ok) {
                return new WP_Error('db', 'Deň ' . $date . ' sa nepodarilo zapísať: ' . $wpdb->last_error);
            }

            foreach ($day['masses'] as $mass) {
                $existing = $merge ? self::get_mass_by_slot($date, $mass['time']) : null;
                if ($existing) {
                    $columns = array(
                        'intention' => $mass['intention'],
                        'donation' => $mass['donation'],
                        'priest' => $mass['priest'],
                    );
                    // A file without the note column (older exports) must not wipe stored notes.
                    if (array_key_exists('note', $mass)) {
                        $columns['note'] = (string) $mass['note'];
                    }
                    $columns['rev'] = (int) $existing['rev'] + 1;
                    $columns['updated_at'] = $now;

                    $ok = false !== $wpdb->update(
                        $masses_table,
                        $columns,
                        array('id' => (int) $existing['id'])
                    );
                } else {
                    $ok = (bool) $wpdb->insert(
                        $masses_table,
                        array(
                            'mass_date' => $date,
                            'mass_time' => $mass['time'] . ':00',
                            'intention' => $mass['intention'],
                            'donation' => $mass['donation'],
                            'priest' => $mass['priest'],
                            'note' => (string) ($mass['note'] ?? ''),
                            'rev' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ),
                        array('%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
                    );
                }
                if (! $ok) {
                    return new WP_Error('db', 'Omšu ' . $date . ' ' . $mass['time'] . ' sa nepodarilo zapísať: ' . $wpdb->last_error);
                }
            }
        }

        return true;
    }

    /**
     * @param array $row
     * @return array
     */
    private static function map_day(array $row)
    {
        return array(
            'date' => $row['day_date'],
            'type' => (string) $row['celebration_type'],
            'name' => (string) $row['celebration_name'],
            'rev' => (int) $row['rev'],
            'masses' => array(),
        );
    }

    /**
     * @param array $row
     * @return array
     */
    private static function map_mass(array $row)
    {
        return array(
            'id' => (int) $row['id'],
            'time' => substr((string) $row['mass_time'], 0, 5),
            'intention' => (string) $row['intention'],
            'donation' => null === $row['donation'] || '' === $row['donation'] ? null : number_format((float) $row['donation'], 2, '.', ''),
            'priest' => (string) $row['priest'],
            'note' => (string) ($row['note'] ?? ''),
            'rev' => (int) $row['rev'],
        );
    }
}
