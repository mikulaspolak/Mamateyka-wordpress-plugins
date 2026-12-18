<?php

/**
 * Figures for the statistics section. Free of WordPress dependencies.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Stats')) {
    return;
}

class Umysly_Stats
{
    /**
     * Monthly figures from the calendar and the general intentions.
     *
     * @param array<string, array> $days Days keyed by date (see Umysly_DB::get_days()).
     * @param array<int, array<string, mixed>> $general From Umysly_General::all().
     * @param string $today YYYY-MM-DD, used to pick the year that is shown first.
     * @return array{months:array<int,array<string,mixed>>,years:string[],default_year:string,general:array{pending:int,served:int,all:int}}
     */
    public static function build(array $days, array $general, $today)
    {
        $months = array();
        $blank = static function ($month) {
            return array('month' => $month, 'masses' => 0, 'filled' => 0, 'donations' => 0.0, 'general_served' => 0);
        };

        foreach ($days as $date => $day) {
            $month = substr($date, 0, 7);
            if (! isset($months[$month])) {
                $months[$month] = $blank($month);
            }
            foreach ($day['masses'] ?? array() as $mass) {
                $months[$month]['masses']++;
                if ('' !== trim((string) $mass['intention'])) {
                    $months[$month]['filled']++;
                }
                if (isset($mass['donation']) && null !== $mass['donation']) {
                    $months[$month]['donations'] += (float) $mass['donation'];
                }
            }
        }

        $pending = 0;
        foreach ($general as $item) {
            if (null === $item['served_date']) {
                $pending++;
                continue;
            }
            $month = substr($item['served_date'], 0, 7);
            if (! isset($months[$month])) {
                $months[$month] = $blank($month);
            }
            $months[$month]['general_served']++;
        }

        ksort($months);
        $months = array_values(array_map(static function ($row) {
            $row['donations'] = round($row['donations'], 2);

            return $row;
        }, $months));

        $years = array();
        foreach ($months as $row) {
            $years[substr($row['month'], 0, 4)] = true;
        }
        $years = array_map('strval', array_keys($years));

        $current_year = substr($today, 0, 4);
        $default_year = in_array($current_year, $years, true) ? $current_year : (string) end($years);

        return array(
            'months' => $months,
            'years' => $years,
            'default_year' => $default_year,
            'general' => array('pending' => $pending, 'served' => count($general) - $pending, 'all' => count($general)),
        );
    }
}
