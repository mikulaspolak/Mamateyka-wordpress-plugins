<?php

/**
 * General intentions: intentions without a date or time that wait until somebody celebrates them.
 * Writes use optimistic locking with a revision number, like the Masses.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_General')) {
    return;
}

class Umysly_General
{
    const COLUMNS = 'id, intention, donation, note, received_date, served_date, served_by, rev';
    const CONFLICT = 'Úmysel sa medzitým zmenil. Obnovte stránku a skúste to znova.';

    /**
     * Waiting intentions first (oldest first), then the served ones (most recently served first).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all()
    {
        global $wpdb;

        $rows = $wpdb->get_results('SELECT ' . self::COLUMNS . ' FROM ' . Umysly_DB::general_table() . ' ORDER BY id', ARRAY_A);
        $items = array_map(array(__CLASS__, 'map'), (array) $rows);

        usort($items, static function ($a, $b) {
            if (($a['served_date'] === null) !== ($b['served_date'] === null)) {
                return $a['served_date'] === null ? -1 : 1;
            }
            if (null === $a['served_date']) {
                return array($a['received_date'], $a['id']) <=> array($b['received_date'], $b['id']);
            }

            return array($b['served_date'], $b['id']) <=> array($a['served_date'], $a['id']);
        });

        return $items;
    }

    /**
     * For the list in the console: newest first (by the day the intention was received).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function newest_first()
    {
        $items = self::all();
        usort($items, static function ($a, $b) {
            return array($b['received_date'], $b['id']) <=> array($a['received_date'], $a['id']);
        });

        return $items;
    }

    /**
     * @return array{pending:int,served:int,all:int}
     */
    public static function counts()
    {
        global $wpdb;

        $row = $wpdb->get_row(
            'SELECT COUNT(*) AS total, SUM(served_date IS NULL) AS pending FROM ' . Umysly_DB::general_table(),
            ARRAY_A
        );
        $total = (int) ($row['total'] ?? 0);
        $pending = (int) ($row['pending'] ?? 0);

        return array('pending' => $pending, 'served' => $total - $pending, 'all' => $total);
    }

    /**
     * @param int $id
     * @return array<string, mixed>|null
     */
    public static function get($id)
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT ' . self::COLUMNS . ' FROM ' . Umysly_DB::general_table() . ' WHERE id = %d', $id),
            ARRAY_A
        );

        return $row ? self::map($row) : null;
    }

    /**
     * Names that were entered as "who celebrated", most recently used first. Used as suggestions.
     *
     * @param int $limit
     * @return string[]
     */
    public static function served_by_names($limit = 30)
    {
        global $wpdb;

        $names = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT served_by FROM " . Umysly_DB::general_table() . " WHERE served_by <> '' GROUP BY served_by ORDER BY MAX(served_date) DESC, MAX(id) DESC LIMIT %d",
                $limit
            )
        );

        return array_values(array_map('strval', (array) $names));
    }

    /**
     * @param array{intention:string,donation:?string,note:string,received_date:string} $values
     * @return array<string, mixed>|WP_Error The created intention.
     */
    public static function add(array $values)
    {
        global $wpdb;

        $now = Umysly_DB::now();
        $inserted = $wpdb->insert(
            Umysly_DB::general_table(),
            array(
                'intention' => $values['intention'],
                'donation' => $values['donation'],
                'note' => $values['note'],
                'received_date' => $values['received_date'],
                'served_date' => null,
                'served_by' => '',
                'rev' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
        );
        if (! $inserted) {
            return new WP_Error('db', 'Úmysel sa nepodarilo uložiť.');
        }

        return self::get((int) $wpdb->insert_id);
    }

    /**
     * @param int $id
     * @param array{intention:string,donation:?string,note:string,received_date:string} $values
     * @param int|null $expected_rev
     * @return array<string, mixed>|WP_Error
     */
    public static function update($id, array $values, $expected_rev)
    {
        return self::write($id, $expected_rev, array(
            'intention' => $values['intention'],
            'donation' => $values['donation'],
            'note' => $values['note'],
            'received_date' => $values['received_date'],
        ));
    }

    /**
     * @param int $id
     * @param array{served_by:string,served_date:string} $values
     * @param int|null $expected_rev
     * @return array<string, mixed>|WP_Error
     */
    public static function serve($id, array $values, $expected_rev)
    {
        return self::write($id, $expected_rev, array(
            'served_by' => $values['served_by'],
            'served_date' => $values['served_date'],
        ));
    }

    /**
     * Take back the "served" mark.
     *
     * @param int $id
     * @param int|null $expected_rev
     * @return array<string, mixed>|WP_Error
     */
    public static function unserve($id, $expected_rev)
    {
        return self::write($id, $expected_rev, array('served_by' => '', 'served_date' => null));
    }

    /**
     * Replace the intentions of the table, or add to them.
     *
     * @param array<int, array<string, mixed>> $items Rows from Umysly_General_Csv::parse().
     * @param bool $replace Delete all current intentions first.
     * @return true|WP_Error
     */
    public static function import(array $items, $replace)
    {
        global $wpdb;

        if ($replace && false === $wpdb->query('DELETE FROM ' . Umysly_DB::general_table())) {
            return new WP_Error('db', 'Všeobecné úmysly sa nepodarilo nahradiť.');
        }

        $now = Umysly_DB::now();
        foreach ($items as $item) {
            $inserted = $wpdb->insert(
                Umysly_DB::general_table(),
                array(
                    'intention' => $item['intention'],
                    'donation' => $item['donation'],
                    'note' => $item['note'],
                    'received_date' => $item['received_date'],
                    'served_date' => $item['served_date'],
                    'served_by' => $item['served_by'],
                    'rev' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ),
                array('%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
            );
            if (! $inserted) {
                return new WP_Error('db', 'Všeobecný úmysel sa nepodarilo uložiť.');
            }
        }

        return true;
    }

    /**
     * @param int $id
     * @param int|null $expected_rev
     * @return array<string, mixed>|WP_Error The deleted intention.
     */
    public static function delete($id, $expected_rev)
    {
        global $wpdb;

        $current = self::get($id);
        if (null === $current) {
            return new WP_Error('missing', 'Tento úmysel už neexistuje.');
        }
        if (null !== $expected_rev && (int) $current['rev'] !== (int) $expected_rev) {
            return new WP_Error('conflict', self::CONFLICT);
        }

        $deleted = $wpdb->delete(Umysly_DB::general_table(), array('id' => (int) $id, 'rev' => (int) $current['rev']), array('%d', '%d'));
        if (! $deleted) {
            return new WP_Error('conflict', self::CONFLICT);
        }

        return $current;
    }

    /**
     * @param int $id
     * @param int|null $expected_rev
     * @param array<string, mixed> $data Columns to change.
     * @return array<string, mixed>|WP_Error
     */
    private static function write($id, $expected_rev, array $data)
    {
        global $wpdb;

        $current = self::get($id);
        if (null === $current) {
            return new WP_Error('missing', 'Tento úmysel už neexistuje.');
        }
        if (null !== $expected_rev && (int) $current['rev'] !== (int) $expected_rev) {
            return new WP_Error('conflict', self::CONFLICT);
        }

        $data['rev'] = (int) $current['rev'] + 1;
        $data['updated_at'] = Umysly_DB::now();
        $formats = array();
        foreach ($data as $column => $value) {
            $formats[] = 'rev' === $column ? '%d' : '%s';
        }

        $updated = $wpdb->update(
            Umysly_DB::general_table(),
            $data,
            array('id' => (int) $id, 'rev' => (int) $current['rev']),
            $formats,
            array('%d', '%d')
        );
        if (! $updated) {
            return new WP_Error('conflict', self::CONFLICT);
        }

        return self::get($id);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function map(array $row)
    {
        return array(
            'id' => (int) $row['id'],
            'intention' => (string) $row['intention'],
            'donation' => null === $row['donation'] ? null : (string) $row['donation'],
            'note' => (string) $row['note'],
            'received_date' => (string) $row['received_date'],
            'served_date' => empty($row['served_date']) ? null : (string) $row['served_date'],
            'served_by' => (string) $row['served_by'],
            'rev' => (int) $row['rev'],
        );
    }
}
