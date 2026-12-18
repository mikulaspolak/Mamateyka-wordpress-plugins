<?php

/**
 * Import planning: compares incoming days with the stored ones. Free of WordPress dependencies.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Import')) {
    return;
}

class Umysly_Import
{
    const MODE_REPLACE = 'replace';
    const MODE_MERGE = 'merge';
    const MODE_ALL = 'all';
    const MAX_SAMPLES = 10;

    /**
     * @param string $mode
     * @return bool
     */
    public static function is_valid_mode($mode)
    {
        return in_array($mode, array(self::MODE_REPLACE, self::MODE_MERGE), true);
    }

    /**
     * @param array<string, array> $incoming Parsed days keyed by date.
     * @return int[] Years present in the incoming data.
     */
    public static function years(array $incoming)
    {
        $years = array();
        foreach (array_keys($incoming) as $date) {
            $years[(int) substr($date, 0, 4)] = true;
        }
        ksort($years);

        return array_keys($years);
    }

    /**
     * Describe what an import would change without touching anything.
     *
     * @param array<string, array> $incoming
     * @param array<string, array> $current Stored days keyed by date.
     * @param string $mode replace (years in the file are replaced), merge (nothing is removed) or all (everything is replaced).
     * @return array<string, mixed>
     */
    public static function plan(array $incoming, array $current, $mode)
    {
        $years = self::years($incoming);
        $plan = array(
            'mode' => $mode,
            'years' => $years,
            'days' => array('new' => 0, 'changed' => 0, 'removed' => 0, 'unchanged' => 0),
            'masses' => array('new' => 0, 'changed' => 0, 'removed' => 0, 'unchanged' => 0),
            'removed_with_intention' => 0,
            'samples' => array(),
        );

        foreach ($incoming as $date => $day) {
            if (! isset($current[$date])) {
                $plan['days']['new']++;
                foreach ($day['masses'] as $mass) {
                    $plan['masses']['new']++;
                    self::sample($plan, 'new', $date, $mass);
                }
                continue;
            }

            $stored = $current[$date];
            if (self::day_attributes($day) === self::day_attributes($stored)) {
                $plan['days']['unchanged']++;
            } else {
                $plan['days']['changed']++;
            }

            $stored_masses = self::index_masses($stored['masses']);
            $seen = array();
            foreach ($day['masses'] as $mass) {
                $seen[$mass['time']] = true;
                if (! isset($stored_masses[$mass['time']])) {
                    $plan['masses']['new']++;
                    self::sample($plan, 'new', $date, $mass);
                } else {
                    $incoming_values = self::mass_values($mass);
                    // A merge from a file without the note column leaves the stored note untouched.
                    if (self::MODE_MERGE === $mode && ! array_key_exists('note', $mass)) {
                        $incoming_values['note'] = (string) ($stored_masses[$mass['time']]['note'] ?? '');
                    }

                    if ($incoming_values === self::mass_values($stored_masses[$mass['time']])) {
                        $plan['masses']['unchanged']++;
                    } else {
                        $plan['masses']['changed']++;
                        self::sample($plan, 'changed', $date, $mass);
                    }
                }
            }

            if (self::MODE_MERGE !== $mode) {
                foreach ($stored_masses as $time => $mass) {
                    if (! isset($seen[$time])) {
                        self::count_removed_mass($plan, $date, $mass);
                    }
                }
            }
        }

        if (self::MODE_MERGE !== $mode) {
            foreach ($current as $date => $stored) {
                if (isset($incoming[$date])) {
                    continue;
                }
                if (self::MODE_REPLACE === $mode && ! in_array((int) substr($date, 0, 4), $years, true)) {
                    continue;
                }
                $plan['days']['removed']++;
                foreach ($stored['masses'] as $mass) {
                    self::count_removed_mass($plan, $date, $mass);
                }
            }
        }

        return $plan;
    }

    /**
     * @param array $day
     * @return array<string, string>
     */
    public static function day_attributes(array $day)
    {
        return array(
            'type' => (string) ($day['type'] ?? ''),
            'name' => (string) ($day['name'] ?? ''),
        );
    }

    /**
     * @param array $mass
     * @return array<string, mixed>
     */
    public static function mass_values(array $mass)
    {
        $donation = isset($mass['donation']) && '' !== $mass['donation'] && null !== $mass['donation']
            ? number_format((float) $mass['donation'], 2, '.', '')
            : null;

        return array(
            'time' => (string) $mass['time'],
            'intention' => (string) $mass['intention'],
            'donation' => $donation,
            'priest' => (string) ($mass['priest'] ?? ''),
            'note' => (string) ($mass['note'] ?? ''),
        );
    }

    /**
     * @param array<int, array> $masses
     * @return array<string, array> Masses keyed by time.
     */
    private static function index_masses(array $masses)
    {
        $indexed = array();
        foreach ($masses as $mass) {
            $indexed[$mass['time']] = $mass;
        }

        return $indexed;
    }

    private static function count_removed_mass(array &$plan, $date, array $mass)
    {
        $plan['masses']['removed']++;
        if ('' !== trim((string) $mass['intention'])) {
            $plan['removed_with_intention']++;
        }
        self::sample($plan, 'removed', $date, $mass);
    }

    private static function sample(array &$plan, $kind, $date, array $mass)
    {
        $per_kind = 0;
        foreach ($plan['samples'] as $sample) {
            if ($sample['kind'] === $kind) {
                $per_kind++;
            }
        }
        if ($per_kind >= self::MAX_SAMPLES) {
            return;
        }

        $plan['samples'][] = array(
            'kind' => $kind,
            'date' => $date,
            'time' => $mass['time'],
            'intention' => (string) $mass['intention'],
        );
    }
}
