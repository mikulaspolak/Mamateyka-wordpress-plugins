<?php

/**
 * Change log of edits made on the frontend admin, with the ability to undo them.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Changelog')) {
    return;
}

class Umysly_Changelog
{
    const ACTION_MASS_ADD = 'mass_add';
    const ACTION_MASS_EDIT = 'mass_edit';
    const ACTION_MASS_DELETE = 'mass_delete';
    const ACTION_DAY_EDIT = 'day_edit';
    const ACTION_UNDO = 'undo';
    const ACTION_IMPORT = 'import';
    const ACTION_RESTORE = 'restore';

    /**
     * @param string $action
     * @param string $summary
     * @param array|null $before
     * @param array|null $after
     * @return int
     */
    public static function log($action, $summary, $before = null, $after = null)
    {
        global $wpdb;

        $wpdb->insert(
            Umysly_DB::changes_table(),
            array(
                'created_at' => Umysly_DB::now(),
                'action' => $action,
                'summary' => function_exists('mb_substr') ? mb_substr($summary, 0, 500) : substr($summary, 0, 500),
                'before_json' => null === $before ? null : wp_json_encode($before),
                'after_json' => null === $after ? null : wp_json_encode($after),
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * @param int $limit
     * @return array<int, array<string, mixed>> Newest first.
     */
    public static function recent($limit = 20)
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, created_at, action, summary, undone_at FROM ' . Umysly_DB::changes_table() . ' ORDER BY id DESC LIMIT %d',
                $limit
            ),
            ARRAY_A
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * @param string $action
     * @return bool
     */
    public static function is_undoable($action)
    {
        return in_array($action, array(self::ACTION_MASS_ADD, self::ACTION_MASS_EDIT, self::ACTION_MASS_DELETE, self::ACTION_DAY_EDIT), true);
    }

    /**
     * @return void
     */
    public static function prune()
    {
        global $wpdb;

        $limit = gmdate('Y-m-d H:i:s', time() - Umysly_Settings::retention_days() * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Umysly_DB::changes_table() . ' WHERE created_at < %s', $limit));
    }

    /**
     * Human readable one-line description of a Mass.
     *
     * @param array $mass Needs date, time, intention.
     * @return string
     */
    public static function describe_mass(array $mass)
    {
        $text = '' === trim((string) $mass['intention']) ? 'bez úmyslu' : '„' . $mass['intention'] . '“';

        return Umysly_Schedule::long_date($mass['date']) . ' ' . $mass['time'] . ' – ' . $text;
    }

    /**
     * Revert one logged change when the data is still in the state the change left it in.
     *
     * @param int $id
     * @return array{summary:string,date:string}|WP_Error The reverted summary and the affected date.
     */
    public static function undo($id)
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . Umysly_DB::changes_table() . ' WHERE id = %d', $id),
            ARRAY_A
        );
        if (! $row) {
            return new WP_Error('missing', 'Táto zmena sa nenašla.');
        }
        if (! empty($row['undone_at'])) {
            return new WP_Error('done', 'Táto zmena už bola vrátená.');
        }
        if (! self::is_undoable($row['action'])) {
            return new WP_Error('not_undoable', 'Túto zmenu nemožno vrátiť jedným krokom.');
        }

        $before = $row['before_json'] ? json_decode($row['before_json'], true) : null;
        $after = $row['after_json'] ? json_decode($row['after_json'], true) : null;
        $moved = 'Záznam sa medzitým zmenil, preto zmenu nemožno bezpečne vrátiť.';

        Umysly_DB::begin();
        $result = true;

        switch ($row['action']) {
            case self::ACTION_MASS_ADD:
                $current = is_array($after) ? Umysly_DB::get_mass_by_slot($after['date'], $after['time']) : null;
                if (null === $current) {
                    $result = new WP_Error('gone', 'Pridaná omša už neexistuje.');
                } elseif (Umysly_Import::mass_values($current) !== Umysly_Import::mass_values($after)) {
                    $result = new WP_Error('changed', $moved);
                } else {
                    $result = Umysly_DB::delete_mass($current['id'], $current['rev']);
                }
                break;

            case self::ACTION_MASS_DELETE:
                if (! is_array($before)) {
                    $result = new WP_Error('invalid', 'Zmena nemá uložený pôvodný stav.');
                } elseif (Umysly_DB::get_mass_by_slot($before['date'], $before['time'])) {
                    $result = new WP_Error('exists', 'Na tento čas už existuje iná omša, zmazanú omšu nemožno vrátiť.');
                } else {
                    $result = Umysly_DB::add_mass($before['date'], self::mass_fields($before));
                }
                break;

            case self::ACTION_MASS_EDIT:
                $current = is_array($after) ? Umysly_DB::get_mass_by_slot($after['date'], $after['time']) : null;
                if (null === $current || ! is_array($before)) {
                    $result = new WP_Error('gone', 'Upravená omša už neexistuje.');
                } elseif (Umysly_Import::mass_values($current) !== Umysly_Import::mass_values($after)) {
                    $result = new WP_Error('changed', $moved);
                } else {
                    $result = Umysly_DB::update_mass($current['id'], self::mass_fields($before), $current['rev']);
                }
                break;

            case self::ACTION_DAY_EDIT:
                $current = is_array($after) ? Umysly_DB::get_day($after['date']) : null;
                if (null === $current || ! is_array($before)) {
                    $result = new WP_Error('gone', 'Upravený deň už neexistuje.');
                } elseif (Umysly_Import::day_attributes($current) !== Umysly_Import::day_attributes($after)) {
                    $result = new WP_Error('changed', $moved);
                } else {
                    $result = Umysly_DB::update_day($before['date'], array(
                        'day_name' => $before['day_name'],
                        'type' => $before['type'],
                        'name' => $before['name'],
                    ), $current['rev']);
                }
                break;
        }

        if (is_wp_error($result)) {
            Umysly_DB::rollback();

            return $result;
        }

        $wpdb->update(Umysly_DB::changes_table(), array('undone_at' => Umysly_DB::now()), array('id' => (int) $id), array('%s'), array('%d'));
        Umysly_DB::commit();

        $summary = 'Vrátené: ' . $row['summary'];
        self::log(self::ACTION_UNDO, $summary);

        $reference = is_array($after) ? $after : (is_array($before) ? $before : array());

        return array('summary' => $summary, 'date' => (string) ($reference['date'] ?? ''));
    }

    /**
     * @param array $mass
     * @return array{time:string,intention:string,donation:?string,priest:string}
     */
    private static function mass_fields(array $mass)
    {
        $values = Umysly_Import::mass_values($mass);

        return array(
            'time' => $values['time'],
            'intention' => $values['intention'],
            'donation' => $values['donation'],
            'priest' => $values['priest'],
        );
    }
}
