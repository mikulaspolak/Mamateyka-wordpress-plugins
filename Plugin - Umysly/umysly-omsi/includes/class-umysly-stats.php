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
     * @param string $today YYYY-MM-DD, the day the waiting time of pending intentions is counted to.
     * @return array{months:array<int,array<string,mixed>>,years:string[],default_year:string,general:array<string,mixed>}
     */
    public static function build(array $days, array $general, $today)
    {
        $months = array();
        $blank = static function ($month) {
            return array(
                'month' => $month,
                'masses' => 0,
                'filled' => 0,
                'donations' => 0.0,
                'donated' => 0,
                'general_served' => 0,
                'general_donations' => 0.0,
                'general_wait_days' => 0,
            );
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
                if (isset($mass['donation']) && (float) $mass['donation'] > 0) {
                    $months[$month]['donations'] += (float) $mass['donation'];
                    $months[$month]['donated']++;
                }
            }
        }

        $pending = 0;
        $pending_days = 0;
        foreach ($general as $item) {
            if (null === $item['served_date']) {
                $pending++;
                $pending_days += self::days_between($item['received_date'], $today);
                continue;
            }
            $month = substr($item['served_date'], 0, 7);
            if (! isset($months[$month])) {
                $months[$month] = $blank($month);
            }
            $months[$month]['general_served']++;
            $months[$month]['general_wait_days'] += self::days_between($item['received_date'], $item['served_date']);
            if (null !== $item['donation']) {
                $months[$month]['general_donations'] += (float) $item['donation'];
            }
        }

        ksort($months);
        $months = array_values(array_map(static function ($row) {
            $row['donations'] = round($row['donations'], 2);
            $row['general_donations'] = round($row['general_donations'], 2);
            $row['complete'] = $row['masses'] > 0 && $row['filled'] === $row['masses'];

            return $row;
        }, $months));

        $years = array();
        foreach ($months as $row) {
            $years[substr($row['month'], 0, 4)] = true;
        }
        $years = array_map('strval', array_keys($years));

        $served = count($general) - $pending;

        return array(
            'months' => $months,
            'years' => $years,
            'default_year' => 'all',
            'general' => array(
                'pending' => $pending,
                'served' => $served,
                'all' => count($general),
                'avg_pending_days' => $pending > 0 ? (int) round($pending_days / $pending) : null,
            ),
        );
    }

    /**
     * @param string $from YYYY-MM-DD
     * @param string $to YYYY-MM-DD
     * @return int Whole days, never negative.
     */
    private static function days_between($from, $to)
    {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from, new DateTimeZone('UTC'));
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to, new DateTimeZone('UTC'));

        return $start && $end ? max(0, (int) $start->diff($end)->format('%r%a')) : 0;
    }
}
