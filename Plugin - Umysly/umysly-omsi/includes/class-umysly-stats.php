<?php

/**
 * Figures for the statistics section. Free of WordPress dependencies.
 *
 * Rules: a calendar Mass counts once its date and time have passed and it has an intention; a general
 * intention counts on its served date. An empty donation is unknown (never 0); an explicit 0 is 0 EUR.
 * Money is summed in cents so that totals stay exact.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Stats')) {
    return;
}

class Umysly_Stats
{
    const WEEKDAYS = array(1 => 'Pondelok', 2 => 'Utorok', 3 => 'Streda', 4 => 'Štvrtok', 5 => 'Piatok', 6 => 'Sobota', 7 => 'Nedeľa');

    const SEASONS = array(
        'advent' => 'Advent',
        'christmas' => 'Vianočné obdobie',
        'ordinary' => 'Cezročné obdobie',
        'lent' => 'Pôstne obdobie',
        'easter' => 'Veľkonočné obdobie',
    );

    const LEVELS = array(
        '' => 'Všedný deň',
        'spomienka' => 'Spomienka',
        'sviatok' => 'Sviatok',
        'slávnosť' => 'Slávnosť',
    );

    /** Upper bounds in cents (inclusive) of the donation ranges; the last range is open. */
    const DONATION_RANGES = array(
        array(0, '0 €'),
        array(500, 'do 5 €'),
        array(1000, '5–10 €'),
        array(1500, '10–15 €'),
        array(2000, '15–20 €'),
        array(3000, '20–30 €'),
        array(5000, '30–50 €'),
        array(null, 'nad 50 €'),
    );

    /** Upper bounds in days (inclusive) of the waiting-time ranges; the last range is open. */
    const WAIT_RANGES = array(
        array(7, 'do 7 dní'),
        array(30, '8–30 dní'),
        array(90, '31–90 dní'),
        array(null, 'viac ako 90 dní'),
    );

    /**
     * @param array<string, array> $days Days keyed by date (see Umysly_DB::get_days()).
     * @param array<int, array<string, mixed>> $general From Umysly_General::all().
     * @param string $now YYYY-MM-DD HH:MM in the site's timezone; later Masses are not history yet.
     * @param string|null $from YYYY-MM-DD, null for the first recorded day.
     * @param string|null $to YYYY-MM-DD, null (or a later day) for today.
     * @return array<string, mixed>
     */
    public static function build(array $days, array $general, $now, $from = null, $to = null)
    {
        $today = substr($now, 0, 10);
        $clock = substr($now, 11, 5);
        $quality = array('empty_past' => 0, 'future_masses' => 0);

        // Calendar Masses that have been celebrated.
        $calendar = array();
        foreach ($days as $date => $day) {
            foreach ($day['masses'] ?? array() as $mass) {
                $time = isset($mass['time']) ? substr((string) $mass['time'], 0, 5) : '00:00';
                $passed = $date < $today || ($date === $today && $time <= $clock);
                if (! $passed) {
                    $quality['future_masses']++;
                    continue;
                }
                if ('' === trim((string) ($mass['intention'] ?? ''))) {
                    $quality['empty_past']++;
                    continue;
                }
                $calendar[] = array('date' => $date, 'cents' => self::cents($mass['donation'] ?? null));
            }
        }

        // General intentions: served ones count on their served date, the rest is waiting.
        $served = array();
        $received = array();
        $waiting = array();
        $general_unknown = 0;
        foreach ($general as $item) {
            $served_date = $item['served_date'] ?? null;
            $served_date = null !== $served_date && $served_date <= $today ? $served_date : null;
            if ($item['received_date'] <= $today) {
                $received[] = $item['received_date'];
            }
            $entry = array(
                'received' => $item['received_date'],
                'served' => $served_date,
                'cents' => self::cents($item['donation'] ?? null),
            );
            if (null === $served_date) {
                $waiting[] = $entry;
                continue;
            }
            $served[] = $entry;
            if (null === $entry['cents']) {
                $general_unknown++;
            }
        }
        $all_general = array_merge($served, $waiting);

        $first = $today;
        foreach ($calendar as $fact) {
            $first = min($first, $fact['date']);
        }
        foreach ($served as $entry) {
            $first = min($first, $entry['served'], $entry['received']);
        }

        $range_from = self::valid_date($from) ? $from : $first;
        $range_to = self::valid_date($to) ? min($to, $today) : $today;
        // Days before the first record are left out, unless the whole range lies before it.
        if ($range_from < $first && $range_to >= $first) {
            $range_from = $first;
        }
        if ($range_from > $range_to) {
            $range_from = $range_to;
        }

        $history_months = self::monthly($calendar, $served, $received, $all_general, $first, $today);
        $period_months = self::monthly($calendar, $served, $received, $all_general, $range_from, $range_to);

        $in_range = static function ($date) use ($range_from, $range_to) {
            return $date >= $range_from && $date <= $range_to;
        };
        $period_calendar = array_values(array_filter($calendar, static function ($fact) use ($in_range) {
            return $in_range($fact['date']);
        }));
        $period_served = array_values(array_filter($served, static function ($entry) use ($in_range) {
            return $in_range($entry['served']);
        }));
        $period_received = array_values(array_filter($received, $in_range));

        $years = array();
        for ($year = (int) substr($first, 0, 4); $year <= (int) substr($today, 0, 4); $year++) {
            $years[] = (string) $year;
        }

        return array(
            'meta' => array(
                'today' => $today,
                'from' => $range_from,
                'to' => $range_to,
                'first' => $first,
                'years' => $years,
            ),
            'period' => array(
                'cards' => self::cards($period_months, count($period_received)),
                'months' => $period_months,
                'compare' => self::compare($days, $period_calendar, $period_served),
                'donations' => self::donation_distribution($period_calendar, $period_served),
                'heatmap' => self::heatmap($period_calendar),
                'waiting' => self::waiting($period_served, $waiting, $today),
            ),
            'history' => array(
                'months' => $history_months,
                'years' => self::years($history_months, substr($today, 0, 4)),
                'records' => self::records($history_months, $days, $calendar, $served, substr($today, 0, 7)),
            ),
            'quality' => array(
                'empty_past' => $quality['empty_past'],
                'future_masses' => $quality['future_masses'],
                'unknown_calendar' => count(array_filter($calendar, static function ($fact) {
                    return null === $fact['cents'];
                })),
                'unknown_general' => $general_unknown,
                'waiting' => count($waiting),
            ),
        );
    }

    /**
     * @param string $date YYYY-MM-DD
     * @return string One of the keys of SEASONS.
     */
    public static function season($date)
    {
        $year = (int) substr($date, 0, 4);
        $day = self::date($date);

        $christmas_eve = self::date($year . '-12-24');
        $advent_start = $christmas_eve->modify('-' . ((int) $christmas_eve->format('N') % 7) . ' days')->modify('-21 days');
        if ($day >= $advent_start) {
            return $day <= $christmas_eve ? 'advent' : 'christmas';
        }

        // The Baptism of the Lord ends the Christmas season: the Sunday after 6 January, or 7 January itself.
        $epiphany = self::date($year . '-01-06');
        $baptism = 7 === (int) $epiphany->format('N')
            ? $epiphany->modify('+1 day')
            : $epiphany->modify('+' . (7 - (int) $epiphany->format('N')) . ' days');
        if ($day <= $baptism) {
            return 'christmas';
        }

        $easter = self::easter($year);
        if ($day >= $easter->modify('-46 days') && $day < $easter) {
            return 'lent';
        }
        if ($day >= $easter && $day <= $easter->modify('+49 days')) {
            return 'easter';
        }

        return 'ordinary';
    }

    /**
     * @param int $year
     * @return DateTimeImmutable Easter Sunday of the Gregorian calendar.
     */
    private static function easter($year)
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return self::date(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    /**
     * One row per month between two days (both ends included), with every month figure.
     *
     * @param array<int, array{date:string,cents:?int}> $calendar
     * @param array<int, array{received:string,served:string,cents:?int}> $served
     * @param string[] $received
     * @param array<int, array{received:string,served:?string,cents:?int}> $all_general
     * @param string $from
     * @param string $to
     * @return array<int, array<string, mixed>>
     */
    private static function monthly(array $calendar, array $served, array $received, array $all_general, $from, $to)
    {
        $rows = array();
        $cursor = self::date(substr($from, 0, 7) . '-01');
        $last = substr($to, 0, 7);
        while ($cursor->format('Y-m') <= $last) {
            $month = $cursor->format('Y-m');
            $start = $cursor->format('Y-m-d');
            $end = $cursor->format('Y-m-t');
            $rows[$month] = array(
                'month' => $month,
                'masses' => 0,
                'donations' => 0,
                'known' => 0,
                'zero' => 0,
                'g_served' => 0,
                'g_donations' => 0,
                'g_known' => 0,
                'g_zero' => 0,
                'g_received' => 0,
                'g_waiting' => 0,
                'g_wait_days' => 0,
                'partial' => $from > $start || $to < $end,
            );
            $cut = min($end, $to);
            foreach ($all_general as $entry) {
                if ($entry['received'] <= $cut && (null === $entry['served'] || $entry['served'] > $cut)) {
                    $rows[$month]['g_waiting']++;
                }
            }
            $cursor = $cursor->modify('+1 month');
        }

        foreach ($calendar as $fact) {
            if ($fact['date'] < $from || $fact['date'] > $to) {
                continue;
            }
            $row = &$rows[substr($fact['date'], 0, 7)];
            $row['masses']++;
            if (null !== $fact['cents']) {
                $row['known']++;
                $row['donations'] += $fact['cents'];
                $row['zero'] += 0 === $fact['cents'] ? 1 : 0;
            }
            unset($row);
        }
        foreach ($served as $entry) {
            if ($entry['served'] < $from || $entry['served'] > $to) {
                continue;
            }
            $row = &$rows[substr($entry['served'], 0, 7)];
            $row['g_served']++;
            $row['g_wait_days'] += self::days_between($entry['received'], $entry['served']);
            if (null !== $entry['cents']) {
                $row['g_known']++;
                $row['g_donations'] += $entry['cents'];
                $row['g_zero'] += 0 === $entry['cents'] ? 1 : 0;
            }
            unset($row);
        }
        foreach ($received as $date) {
            if ($date >= $from && $date <= $to) {
                $rows[substr($date, 0, 7)]['g_received']++;
            }
        }

        return array_values(array_map(static function ($row) {
            $row['donations'] = self::euros($row['donations']);
            $row['g_donations'] = self::euros($row['g_donations']);

            return $row;
        }, $rows));
    }

    /**
     * @param array<int, array<string, mixed>> $months
     * @param int $received General intentions received in the period.
     * @return array<string, mixed>
     */
    private static function cards(array $months, $received)
    {
        $sum = static function ($key) use ($months) {
            return array_sum(array_column($months, $key));
        };

        $masses = $sum('masses');
        $served = $sum('g_served');
        $cal_cents = self::cents_of($sum('donations'));
        $gen_cents = self::cents_of($sum('g_donations'));
        $cal_known = $sum('known');
        $gen_known = $sum('g_known');

        return array(
            'intentions' => array('total' => $masses + $served, 'calendar' => $masses, 'general' => $served, 'received_general' => $received),
            'donations' => array(
                'total' => self::euros($cal_cents + $gen_cents),
                'calendar' => self::euros($cal_cents),
                'general' => self::euros($gen_cents),
            ),
            'average' => array(
                'total' => self::average($cal_cents + $gen_cents, $cal_known + $gen_known),
                'calendar' => self::average($cal_cents, $cal_known),
                'general' => self::average($gen_cents, $gen_known),
                'known' => $cal_known + $gen_known,
            ),
            'unknown' => array(
                'calendar' => $masses - $cal_known,
                'general' => $served - $gen_known,
                'total' => $masses + $served - $cal_known - $gen_known,
                'zero' => $sum('zero') + $sum('g_zero'),
            ),
        );
    }

    /**
     * The four comparison dimensions with the figures of every group.
     *
     * @param array<string, array> $days
     * @param array<int, array{date:string,cents:?int}> $calendar
     * @param array<int, array{received:string,served:string,cents:?int}> $served
     * @return array<string, array<int, array<string, mixed>>>
     */
    private static function compare(array $days, array $calendar, array $served)
    {
        $groups = array('weekday' => array(), 'season' => array(), 'level' => array(), 'feast' => array());
        $keys = static function ($date) use ($days) {
            $day = $days[$date] ?? array();
            $type = (string) ($day['type'] ?? '');
            $name = trim((string) ($day['name'] ?? ''));

            return array(
                'weekday' => (string) (int) self::date($date)->format('N'),
                'season' => self::season($date),
                'level' => isset(self::LEVELS[$type]) ? $type : '',
                'feast' => '' !== $type && '' !== $name ? $name : null,
            );
        };
        $blank = static function () {
            return array('masses' => 0, 'cents' => 0, 'known' => 0, 'dates' => array(), 'g_served' => 0, 'g_cents' => 0, 'g_known' => 0);
        };

        foreach ($calendar as $fact) {
            foreach ($keys($fact['date']) as $dimension => $key) {
                if (null === $key) {
                    continue;
                }
                $group = &$groups[$dimension][$key];
                $group = $group ?? $blank();
                $group['masses']++;
                $group['dates'][$fact['date']] = true;
                if (null !== $fact['cents']) {
                    $group['known']++;
                    $group['cents'] += $fact['cents'];
                }
                unset($group);
            }
        }
        foreach ($served as $entry) {
            foreach ($keys($entry['served']) as $dimension => $key) {
                if (null === $key) {
                    continue;
                }
                $group = &$groups[$dimension][$key];
                $group = $group ?? $blank();
                $group['g_served']++;
                if (null !== $entry['cents']) {
                    $group['g_known']++;
                    $group['g_cents'] += $entry['cents'];
                }
                unset($group);
            }
        }

        $labels = array(
            'weekday' => array_combine(array_map('strval', array_keys(self::WEEKDAYS)), array_values(self::WEEKDAYS)),
            'season' => self::SEASONS,
            'level' => self::LEVELS,
        );
        $result = array();
        foreach ($groups as $dimension => $found) {
            if ('feast' === $dimension) {
                $order = array_keys($found);
                sort($order, SORT_STRING);
            } else {
                $order = array_keys($labels[$dimension]);
            }
            $result[$dimension] = array();
            foreach ($order as $key) {
                $group = $found[$key] ?? $blank();
                $result[$dimension][] = array(
                    'key' => (string) $key,
                    'label' => 'feast' === $dimension ? (string) $key : $labels[$dimension][$key],
                    'masses' => $group['masses'],
                    'donations' => self::euros($group['cents']),
                    'known' => $group['known'],
                    'average' => self::average($group['cents'], $group['known']),
                    'days' => count($group['dates']),
                    'g_served' => $group['g_served'],
                    'g_donations' => self::euros($group['g_cents']),
                    'g_known' => $group['g_known'],
                    'g_average' => self::average($group['g_cents'], $group['g_known']),
                );
            }
        }

        return $result;
    }

    /**
     * @param array<int, array{date:string,cents:?int}> $calendar
     * @param array<int, array{received:string,served:string,cents:?int}> $served
     * @return array<string, mixed>
     */
    private static function donation_distribution(array $calendar, array $served)
    {
        $ranges = array();
        foreach (self::DONATION_RANGES as $range) {
            $ranges[] = array('label' => $range[1], 'calendar' => 0, 'general' => 0);
        }

        $known = array();
        $zero = 0;
        $unknown = 0;
        $bucket = static function ($cents) {
            foreach (self::DONATION_RANGES as $index => $range) {
                if (null === $range[0] || $cents <= $range[0]) {
                    return $index;
                }
            }

            return count(self::DONATION_RANGES) - 1;
        };
        foreach (array('calendar' => $calendar, 'general' => $served) as $kind => $facts) {
            foreach ($facts as $fact) {
                if (null === $fact['cents']) {
                    $unknown++;
                    continue;
                }
                $known[] = $fact['cents'];
                $zero += 0 === $fact['cents'] ? 1 : 0;
                $ranges[$bucket($fact['cents'])][$kind]++;
            }
        }

        sort($known);
        $count = count($known);
        $median = null;
        if ($count > 0) {
            $middle = intdiv($count, 2);
            $median = $count % 2 ? $known[$middle] : intdiv($known[$middle - 1] + $known[$middle], 2);
            $median = self::euros($median);
        }

        // The most frequent non-zero amount; ties go to the smaller amount.
        $frequency = array_count_values(array_filter($known, static function ($cents) {
            return $cents > 0;
        }));
        ksort($frequency);
        arsort($frequency);
        $mode = null;
        $mode_count = 0;
        if (! empty($frequency)) {
            $mode_cents = array_search(max($frequency), $frequency, true);
            $mode = self::euros($mode_cents);
            $mode_count = $frequency[$mode_cents];
        }

        return array(
            'ranges' => $ranges,
            'known' => $count,
            'unknown' => $unknown,
            'zero' => $zero,
            'median' => $median,
            'mode' => $mode,
            'mode_count' => $mode_count,
            'max' => $count > 0 ? self::euros(max($known)) : null,
        );
    }

    /**
     * Weekday x calendar month of the year (all years of the period added up).
     *
     * @param array<int, array{date:string,cents:?int}> $calendar
     * @return array<int, array<int, array{masses:int,donations:float,known:int}>> Rows Monday..Sunday, columns January..December.
     */
    private static function heatmap(array $calendar)
    {
        $grid = array();
        for ($weekday = 1; $weekday <= 7; $weekday++) {
            for ($month = 1; $month <= 12; $month++) {
                $grid[$weekday][$month] = array('masses' => 0, 'cents' => 0, 'known' => 0);
            }
        }
        foreach ($calendar as $fact) {
            $cell = &$grid[(int) self::date($fact['date'])->format('N')][(int) substr($fact['date'], 5, 2)];
            $cell['masses']++;
            if (null !== $fact['cents']) {
                $cell['known']++;
                $cell['cents'] += $fact['cents'];
            }
            unset($cell);
        }

        $rows = array();
        foreach ($grid as $cells) {
            $rows[] = array_values(array_map(static function ($cell) {
                return array('masses' => $cell['masses'], 'donations' => self::euros($cell['cents']), 'known' => $cell['known']);
            }, $cells));
        }

        return $rows;
    }

    /**
     * @param array<int, array{received:string,served:string,cents:?int}> $served Served in the period.
     * @param array<int, array{received:string,served:?string,cents:?int}> $waiting All waiting now.
     * @param string $today
     * @return array<string, mixed>
     */
    private static function waiting(array $served, array $waiting, $today)
    {
        $ranges = array();
        foreach (self::WAIT_RANGES as $range) {
            $ranges[] = array('label' => $range[1], 'count' => 0);
        }
        $waits = array();
        foreach ($served as $entry) {
            $wait = self::days_between($entry['received'], $entry['served']);
            $waits[] = $wait;
            foreach (self::WAIT_RANGES as $index => $range) {
                if (null === $range[0] || $wait <= $range[0]) {
                    $ranges[$index]['count']++;
                    break;
                }
            }
        }
        sort($waits);
        $count = count($waits);
        $median = null;
        if ($count > 0) {
            $middle = intdiv($count, 2);
            $median = $count % 2 ? $waits[$middle] : (int) round(($waits[$middle - 1] + $waits[$middle]) / 2);
        }

        $now_days = array_map(static function ($entry) use ($today) {
            return self::days_between($entry['received'], $today);
        }, $waiting);

        return array(
            'ranges' => $ranges,
            'served' => $count,
            'average' => $count > 0 ? (int) round(array_sum($waits) / $count) : null,
            'median' => $median,
            'max' => $count > 0 ? max($waits) : null,
            'now' => array(
                'count' => count($waiting),
                'average' => ! empty($now_days) ? (int) round(array_sum($now_days) / count($now_days)) : null,
                'oldest' => ! empty($now_days) ? max($now_days) : null,
            ),
        );
    }

    /**
     * One row per year of the history.
     *
     * @param array<int, array<string, mixed>> $months
     * @param string $current_year
     * @return array<int, array<string, mixed>>
     */
    private static function years(array $months, $current_year)
    {
        $years = array();
        foreach ($months as $row) {
            $year = substr($row['month'], 0, 4);
            if (! isset($years[$year])) {
                $years[$year] = array(
                    'year' => $year, 'masses' => 0, 'g_served' => 0, 'cents' => 0, 'g_cents' => 0,
                    'known' => 0, 'g_known' => 0, 'g_wait_days' => 0, 'current' => $year === $current_year,
                );
            }
            $years[$year]['masses'] += $row['masses'];
            $years[$year]['g_served'] += $row['g_served'];
            $years[$year]['cents'] += self::cents_of($row['donations']);
            $years[$year]['g_cents'] += self::cents_of($row['g_donations']);
            $years[$year]['known'] += $row['known'];
            $years[$year]['g_known'] += $row['g_known'];
            $years[$year]['g_wait_days'] += $row['g_wait_days'];
        }

        return array_values(array_map(static function ($year) {
            $intentions = $year['masses'] + $year['g_served'];
            $known = $year['known'] + $year['g_known'];

            return array(
                'year' => $year['year'],
                'current' => $year['current'],
                'masses' => $year['masses'],
                'g_served' => $year['g_served'],
                'intentions' => $intentions,
                'donations' => self::euros($year['cents'] + $year['g_cents']),
                'g_donations' => self::euros($year['g_cents']),
                'average' => self::average($year['cents'] + $year['g_cents'], $known),
                'unknown' => $intentions - $known,
                'wait' => $year['g_served'] > 0 ? (int) round($year['g_wait_days'] / $year['g_served']) : null,
            );
        }, $years));
    }

    /**
     * Highs of the whole history. The running month and year are left out, because they are not finished.
     *
     * @param array<int, array<string, mixed>> $months
     * @param array<string, array> $days
     * @param array<int, array{date:string,cents:?int}> $calendar
     * @param array<int, array{received:string,served:string,cents:?int}> $served
     * @param string $current_month YYYY-MM
     * @return array<string, mixed>
     */
    private static function records(array $months, array $days, array $calendar, array $served, $current_month)
    {
        $finished = array_values(array_filter($months, static function ($row) use ($current_month) {
            return $row['month'] < $current_month;
        }));
        $best_month = static function ($value) use ($finished) {
            $best = null;
            foreach ($finished as $row) {
                $score = $value($row);
                if (null === $best || $score > $best['value']) {
                    $best = array('label' => $row['month'], 'value' => $score);
                }
            }

            return $best && $best['value'] > 0 ? $best : null;
        };
        $finished_years = array_values(array_filter(self::years($finished, ''), static function ($year) use ($current_month) {
            return $year['year'] < substr($current_month, 0, 4);
        }));
        $best_year = static function ($key) use ($finished_years) {
            $best = null;
            foreach ($finished_years as $row) {
                if (null === $best || $row[$key] > $best['value']) {
                    $best = array('label' => $row['year'], 'value' => $row[$key]);
                }
            }

            return $best && $best['value'] > 0 ? $best : null;
        };

        $compare = self::compare($days, $calendar, $served);
        $busiest = null;
        $generous = null;
        foreach ($compare['weekday'] as $row) {
            if ($row['days'] > 0) {
                $per_day = $row['masses'] / $row['days'];
                if (null === $busiest || $per_day > $busiest['value']) {
                    $busiest = array('label' => $row['label'], 'value' => round($per_day, 1));
                }
            }
            if (null !== $row['average'] && (null === $generous || $row['average'] > $generous['value'])) {
                $generous = array('label' => $row['label'], 'value' => $row['average']);
            }
        }
        $feast = null;
        foreach ($compare['feast'] as $row) {
            if (null !== $row['average'] && $row['known'] >= 3 && (null === $feast || $row['average'] > $feast['value'])) {
                $feast = array('label' => $row['label'], 'value' => $row['average']);
            }
        }

        return array(
            'month_donations' => $best_month(static function ($row) {
                return $row['donations'] + $row['g_donations'];
            }),
            'month_intentions' => $best_month(static function ($row) {
                return $row['masses'] + $row['g_served'];
            }),
            'year_donations' => $best_year('donations'),
            'year_intentions' => $best_year('intentions'),
            'busiest_weekday' => $busiest,
            'generous_weekday' => $generous,
            'generous_feast' => $feast,
        );
    }

    /**
     * @param mixed $donation
     * @return int|null Cents, null when unknown.
     */
    private static function cents($donation)
    {
        if (null === $donation || '' === $donation) {
            return null;
        }

        return (int) round(((float) $donation) * 100);
    }

    /**
     * @param float|int $euros
     * @return int
     */
    private static function cents_of($euros)
    {
        return (int) round($euros * 100);
    }

    /**
     * @param int $cents
     * @return float|int
     */
    private static function euros($cents)
    {
        return round($cents / 100, 2);
    }

    /**
     * @param int $cents
     * @param int $count Known donations.
     * @return float|null
     */
    private static function average($cents, $count)
    {
        return $count > 0 ? round($cents / $count / 100, 2) : null;
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private static function valid_date($value)
    {
        if (! is_string($value) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date && $date->format('Y-m-d') === $value;
    }

    /**
     * @param string $date YYYY-MM-DD
     * @return DateTimeImmutable
     */
    private static function date($date)
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
    }

    /**
     * @param string $from YYYY-MM-DD
     * @param string $to YYYY-MM-DD
     * @return int Whole days, never negative.
     */
    private static function days_between($from, $to)
    {
        $start = self::date($from);
        $end = self::date($to);

        return $start && $end ? max(0, (int) $start->diff($end)->format('%r%a')) : 0;
    }
}
