<?php

/**
 * Pure schedule helpers: grouping by month, completeness and formatting.
 *
 * A day has the shape:
 *   array(
 *     'date' => 'YYYY-MM-DD', 'type' => string, 'name' => string,
 *     'masses' => array(array('time' => 'HH:MM', 'intention' => string, 'donation' => ?string, 'priest' => string), ...),
 *   )
 * Database rows additionally carry 'rev' and mass 'id'.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Schedule')) {
    return;
}

class Umysly_Schedule
{
    const MONTHS = array(
        1 => 'január',
        2 => 'február',
        3 => 'marec',
        4 => 'apríl',
        5 => 'máj',
        6 => 'jún',
        7 => 'júl',
        8 => 'august',
        9 => 'september',
        10 => 'október',
        11 => 'november',
        12 => 'december',
    );

    /**
     * @param array<string, array> $days Days keyed by date.
     * @return array<string, array<string, array>> Months (YYYY-MM) in chronological order.
     */
    public static function by_month(array $days)
    {
        ksort($days);
        $months = array();
        foreach ($days as $date => $day) {
            $months[substr($date, 0, 7)][$date] = $day;
        }

        return $months;
    }

    /**
     * @param array<string, array> $days Days of one month.
     * @return array{days:int,days_with_masses:int,masses:int,filled:int,missing:int}
     */
    public static function month_stats(array $days)
    {
        $stats = array('days' => count($days), 'days_with_masses' => 0, 'masses' => 0, 'filled' => 0, 'missing' => 0);
        foreach ($days as $day) {
            $count = count($day['masses']);
            if ($count > 0) {
                $stats['days_with_masses']++;
            }
            foreach ($day['masses'] as $mass) {
                $stats['masses']++;
                if ('' === trim((string) $mass['intention'])) {
                    $stats['missing']++;
                } else {
                    $stats['filled']++;
                }
            }
        }

        return $stats;
    }

    /**
     * Sum of all donations of one month, always with two decimals (e.g. "123,50 €").
     * Summed in cents so floating point errors cannot creep in.
     *
     * @param array<string, array> $days Days of one month.
     * @return string
     */
    public static function format_donation_total(array $days)
    {
        $cents = 0;
        foreach ($days as $day) {
            foreach ($day['masses'] as $mass) {
                if (null !== $mass['donation'] && '' !== $mass['donation']) {
                    $cents += (int) round(((float) $mass['donation']) * 100);
                }
            }
        }

        return number_format($cents / 100, 2, ',', ' ') . ' €';
    }

    /**
     * A month is complete once it has at least one Mass and every Mass has an intention.
     *
     * @param array{masses:int,missing:int} $stats
     * @return bool
     */
    public static function is_complete(array $stats)
    {
        return $stats['masses'] > 0 && 0 === $stats['missing'];
    }

    /**
     * Months shown to visitors: the current month always, later months only when complete.
     *
     * @param array<string, array<string, array>> $by_month
     * @param string $today YYYY-MM-DD in the site time zone.
     * @param bool $show_empty_days Keep days without any Mass.
     * @return array<string, array<string, array>>
     */
    public static function public_months(array $by_month, $today, $show_empty_days)
    {
        $current = substr($today, 0, 7);
        $visible = array();

        foreach ($by_month as $month => $days) {
            if ($month < $current) {
                continue;
            }
            if ($month > $current && ! self::is_complete(self::month_stats($days))) {
                continue;
            }

            if (! $show_empty_days) {
                $days = array_filter($days, static function ($day) {
                    return ! empty($day['masses']);
                });
            }
            if (! empty($days)) {
                $visible[$month] = $days;
            }
        }

        return $visible;
    }

    /**
     * @param string $month YYYY-MM
     * @return string e.g. "Január 2027"
     */
    public static function month_label($month)
    {
        $number = (int) substr($month, 5, 2);
        $name = self::MONTHS[$number] ?? $month;
        $first = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($name, 0, 1));
        $rest = function_exists('mb_substr') ? mb_substr($name, 1, null, 'UTF-8') : substr($name, 1);

        return $first . $rest . ' ' . substr($month, 0, 4);
    }

    /**
     * @param string $date YYYY-MM-DD
     * @return string e.g. "3.1."
     */
    public static function short_date($date)
    {
        return (int) substr($date, 8, 2) . '.' . (int) substr($date, 5, 2) . '.';
    }

    /**
     * @param string $date YYYY-MM-DD
     * @return string e.g. "3.1.2027"
     */
    public static function long_date($date)
    {
        return self::short_date($date) . substr($date, 0, 4);
    }

    /**
     * @param string|null $donation Canonical value such as "10.00".
     * @return string e.g. "10 €" or "12,50 €"; empty when not entered.
     */
    public static function format_donation($donation)
    {
        if (null === $donation || '' === $donation) {
            return '';
        }

        $number = (float) $donation;
        $text = abs($number - round($number)) < 0.005
            ? number_format($number, 0, ',', ' ')
            : number_format($number, 2, ',', ' ');

        return $text . ' €';
    }

    /**
     * Name of the weekday, always taken from the calendar.
     *
     * @param array $day
     * @return string
     */
    public static function day_label(array $day)
    {
        return Umysly_Validator::weekday_name($day['date']);
    }
}
