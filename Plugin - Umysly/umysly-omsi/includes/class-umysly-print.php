<?php

/**
 * Printable month sheet: one calendar month as an A4 PDF in the layout of the former Excel workbook
 * (date, time, intentions, donation, "served by"), split into exactly three pages whose days are
 * balanced by their height. Black and white only.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Print')) {
    return;
}

class Umysly_Print
{
    const PAGE_WIDTH = 595.276;
    const PAGE_HEIGHT = 841.890;
    const MARGIN = 28.346; // 1 cm
    const TITLE_HEIGHT = 28.0;
    const SUBTITLE_HEIGHT = 20.0;
    const HEADER_HEIGHT = 20.0;
    const PAGES = 3;
    const MIN_SCALE = 0.55;
    const MAX_ROW_STRETCH = 40.0;
    const LINE_HEIGHT = 1.28;
    const CAP_HEIGHT = 0.714;

    const TITLE = array(
        array('RKC, ', false),
        array('FARNOSŤ', true),
        array(' BRATISLAVA - ', false),
        array('MAMATEYOVA', true),
        array(' - BLAHOSLAVENÉHO ', false),
        array('TITUSA ZEMANA', true),
    );

    /**
     * @param mixed $month
     * @return bool Whether the value is a month in the form YYYY-MM.
     */
    public static function is_month($month)
    {
        return is_string($month) && 1 === preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month);
    }

    /**
     * @param string $month YYYY-MM
     * @return string First day of the month, YYYY-MM-DD.
     */
    public static function month_start($month)
    {
        return $month . '-01';
    }

    /**
     * @param string $month YYYY-MM
     * @return string Last day of the month, YYYY-MM-DD.
     */
    public static function month_end($month)
    {
        return (new DateTimeImmutable($month . '-01', new DateTimeZone('UTC')))->modify('last day of this month')->format('Y-m-d');
    }

    /**
     * Months offered by the print dialog and the one that is selected first: the month after the current
     * one, moved to the nearest month that exists in the database.
     *
     * @param string[] $dates Dates (YYYY-MM-DD) present in the database.
     * @param string $today YYYY-MM-DD in the site time zone.
     * @return array{months:string[],default:string}
     */
    public static function month_range(array $dates, $today)
    {
        $months = array_values(array_unique(array_map(static function ($date) {
            return substr($date, 0, 7);
        }, $dates)));
        sort($months);

        $next = (new DateTimeImmutable(substr($today, 0, 7) . '-01', new DateTimeZone('UTC')))->modify('+1 month')->format('Y-m');
        $default = empty($months) ? $next : end($months);
        foreach ($months as $month) {
            if ($month >= $next) {
                $default = $month;
                break;
            }
        }

        return array('months' => $months, 'default' => $default);
    }

    /**
     * @param string $month YYYY-MM
     * @return string e.g. "Umysly_január_2027.pdf"
     */
    public static function filename($month)
    {
        return 'Umysly_' . Umysly_Schedule::MONTHS[(int) substr($month, 5, 2)] . '_' . substr($month, 0, 4) . '.pdf';
    }

    /**
     * @param string $month YYYY-MM
     * @return string Content-Disposition value with an ASCII fallback and the exact UTF-8 name.
     */
    public static function content_disposition($month)
    {
        return self::disposition(self::filename($month));
    }

    /**
     * @param string $name File name, e.g. "Umysly_január_2027.pdf".
     * @return string Content-Disposition value with an ASCII fallback and the exact UTF-8 name.
     */
    public static function disposition($name)
    {
        $ascii = preg_replace('/[^A-Za-z0-9_.-]/', '', strtr($name, array(
            'á' => 'a', 'ä' => 'a', 'é' => 'e', 'í' => 'i', 'ú' => 'u', 'ô' => 'o', 'ó' => 'o', 'ý' => 'y',
        )));

        return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /**
     * @param array<string, array> $days Days of the month keyed by date.
     * @param string $month YYYY-MM
     * @return string The PDF file.
     * @throws RuntimeException When a font cannot be loaded.
     */
    public static function month_pdf(array $days, $month)
    {
        ksort($days);

        $pdf = new Umysly_Pdf('Úmysly svätých omší ' . Umysly_Schedule::month_label($month));
        $fonts = dirname(__DIR__) . '/fonts/';
        $pdf->add_font('regular', $fonts . 'NotoSans-Regular.ttf');
        $pdf->add_font('bold', $fonts . 'NotoSans-Bold.ttf');

        $top = self::MARGIN + self::TITLE_HEIGHT + self::SUBTITLE_HEIGHT + self::HEADER_HEIGHT;
        $available = self::PAGE_HEIGHT - self::MARGIN - $top;

        // Shrink the type until the days split into three pages that all fit.
        $scale = 1.0;
        do {
            $blocks = array();
            foreach ($days as $day) {
                $blocks[] = self::block($pdf, $day, $scale);
            }
            $groups = self::balance($blocks, self::PAGES);
            $fits = true;
            foreach ($groups as $group) {
                $fits = $fits && array_sum(array_column($group, 'height')) <= $available;
            }
            if ($fits || $scale <= self::MIN_SCALE) {
                break;
            }
            $scale = max(self::MIN_SCALE, $scale - 0.025);
        } while (true);

        // At the smallest type a page that is still too full continues on an extra page.
        $pages = array();
        foreach ($groups as $group) {
            $page = array();
            $used = 0.0;
            foreach ($group as $block) {
                if (! empty($page) && $used + $block['height'] > $available) {
                    $pages[] = $page;
                    $page = array();
                    $used = 0.0;
                }
                $page[] = $block;
                $used += $block['height'];
            }
            $pages[] = $page;
        }

        foreach ($pages as $index => $page_blocks) {
            $range = Umysly_Schedule::short_date($page_blocks[0]['date']) . ' – ' . Umysly_Schedule::long_date($page_blocks[count($page_blocks) - 1]['date']);
            $pdf->add_page(self::PAGE_WIDTH, self::PAGE_HEIGHT);
            self::draw_page($pdf, $page_blocks, $range, $top, $available, $scale);
        }

        return $pdf->output();
    }

    /**
     * Split consecutive days into the given number of pages so that the fullest page is as empty as
     * possible; among equal splits the one with the most even pages wins.
     *
     * @param array<int, array<string, mixed>> $blocks Measured days in date order.
     * @param int $pages
     * @return array<int, array<int, array<string, mixed>>> Non-empty groups of days.
     */
    private static function balance(array $blocks, $pages)
    {
        $count = count($blocks);
        $pages = max(1, min($pages, $count));
        if (1 === $pages) {
            return array($blocks);
        }

        $sums = array(0.0);
        foreach ($blocks as $block) {
            $sums[] = end($sums) + $block['height'];
        }

        $best = null;
        $cuts_for = static function ($pages, $count) {
            // All ways to choose $pages - 1 cut positions between days.
            $result = array(array());
            for ($c = 0; $c < $pages - 1; $c++) {
                $next = array();
                foreach ($result as $cuts) {
                    $from = empty($cuts) ? 1 : end($cuts) + 1;
                    $to = $count - ($pages - 1 - $c);
                    for ($cut = $from; $cut <= $to; $cut++) {
                        $next[] = array_merge($cuts, array($cut));
                    }
                }
                $result = $next;
            }

            return $result;
        };

        foreach ($cuts_for($pages, $count) as $cuts) {
            $bounds = array_merge(array(0), $cuts, array($count));
            $largest = 0.0;
            $squares = 0.0;
            for ($i = 0; $i < $pages; $i++) {
                $height = $sums[$bounds[$i + 1]] - $sums[$bounds[$i]];
                $largest = max($largest, $height);
                $squares += $height * $height;
            }
            if (null === $best || $largest < $best['largest'] - 0.001 || (abs($largest - $best['largest']) <= 0.001 && $squares < $best['squares'])) {
                $best = array('largest' => $largest, 'squares' => $squares, 'bounds' => $bounds);
            }
        }

        $groups = array();
        for ($i = 0; $i < $pages; $i++) {
            $groups[] = array_slice($blocks, $best['bounds'][$i], $best['bounds'][$i + 1] - $best['bounds'][$i]);
        }

        return $groups;
    }

    /**
     * Column x positions and widths in points: date, time, intention, donation, priest.
     *
     * @return array<string, array{0:float,1:float}>
     */
    private static function columns()
    {
        $width = self::PAGE_WIDTH - 2 * self::MARGIN;
        $fixed = array('date' => 84.0, 'time' => 46.0, 'donation' => 44.0, 'priest' => 82.0);
        $widths = array(
            'date' => $fixed['date'],
            'time' => $fixed['time'],
            'intention' => $width - array_sum($fixed),
            'donation' => $fixed['donation'],
            'priest' => $fixed['priest'],
        );

        $columns = array();
        $x = self::MARGIN;
        foreach ($widths as $name => $w) {
            $columns[$name] = array($x, $w);
            $x += $w;
        }

        return $columns;
    }

    /**
     * Measure one day: the height of every Mass row, the wrapped text and the date cell lines.
     *
     * @param Umysly_Pdf $pdf
     * @param array $day
     * @param float $scale
     * @return array<string, mixed>
     */
    private static function block(Umysly_Pdf $pdf, array $day, $scale)
    {
        $columns = self::columns();
        $pad = 4.5 * $scale;
        $size = 10.5 * $scale;
        $minimum = 22 * $scale;

        $rows = array();
        $masses = array();
        foreach ($day['masses'] as $mass) {
            $lines = self::wrap($pdf, 'regular', $size, (string) $mass['intention'], $columns['intention'][1] - 14 * $scale);
            $rows[] = max($minimum, max(1, count($lines)) * $size * self::LINE_HEIGHT + 2 * $pad);

            $donation = Umysly_Schedule::format_donation($mass['donation']);
            $masses[] = array(
                'time' => str_replace(':', '.', (string) $mass['time']),
                'lines' => $lines,
                'donation' => trim(str_replace('€', '', $donation)),
            );
        }

        $date_lines = self::date_lines($pdf, $day, $columns['date'][1] - 8 * $scale, $scale);
        $date_height = 2 * $pad;
        foreach ($date_lines as $line) {
            $date_height += $line[2] * self::LINE_HEIGHT;
        }

        if (empty($rows)) {
            $rows = array(max($minimum, $date_height));
        } elseif ($date_height > array_sum($rows)) {
            $extra = ($date_height - array_sum($rows)) / count($rows);
            foreach ($rows as $i => $height) {
                $rows[$i] = $height + $extra;
            }
        }

        return array(
            'date' => $day['date'],
            'rows' => $rows,
            'masses' => $masses,
            'date_lines' => $date_lines,
            'height' => array_sum($rows),
            'scale' => $scale,
        );
    }

    /**
     * Lines of the date cell: weekday, celebration type, date and celebration name.
     *
     * @param Umysly_Pdf $pdf
     * @param array $day
     * @param float $width
     * @param float $scale
     * @return array<int, array{0:string,1:string,2:float,3:float}> Font, text, size, gray.
     */
    private static function date_lines(Umysly_Pdf $pdf, array $day, $width, $scale)
    {
        $lines = array();
        $weekday = Umysly_Schedule::day_label($day);
        $lines[] = array('bold', self::upper_first($weekday), 9.5 * $scale, 0.0);

        $type = (string) Umysly_Validator::normalize_type($day['type']);
        if ('' !== $type) {
            $lines[] = array('regular', self::upper($type), 6.8 * $scale, 0.25);
        }

        $lines[] = array('bold', Umysly_Schedule::short_date($day['date']), 13 * $scale, 0.0);

        foreach (self::wrap($pdf, 'regular', 7.6 * $scale, (string) $day['name'], $width) as $name_line) {
            $lines[] = array('regular', $name_line, 7.6 * $scale, 0.15);
        }

        return $lines;
    }

    /**
     * @param Umysly_Pdf $pdf
     * @param array<int, array<string, mixed>> $blocks
     * @param string $range
     * @param float $top Top of the first table row.
     * @param float $available Height available for table rows.
     * @param float $scale
     * @return void
     */
    private static function draw_page(Umysly_Pdf $pdf, array $blocks, $range, $top, $available, $scale)
    {
        $columns = self::columns();
        $left = self::MARGIN;
        $right = self::PAGE_WIDTH - self::MARGIN;
        $width = $right - $left;

        // Title band with the parish name.
        $title_y = self::MARGIN;
        $units = 0.0;
        foreach (self::TITLE as $part) {
            $units += $pdf->text_width($part[1] ? 'bold' : 'regular', 10, $part[0]);
        }
        $title_size = min(14.0, 10 * ($width - 24) / $units);
        $x = $left + ($width - $units * $title_size / 10) / 2;
        $baseline = $title_y + self::TITLE_HEIGHT / 2 + self::CAP_HEIGHT * $title_size / 2;
        foreach (self::TITLE as $part) {
            $font = $part[1] ? 'bold' : 'regular';
            $pdf->text($font, $title_size, $x, $baseline, $part[0]);
            $x += $pdf->text_width($font, $title_size, $part[0]);
        }
        $pdf->line($left, $title_y, $right, $title_y, 1.4);
        $pdf->line($left, $title_y + self::TITLE_HEIGHT, $right, $title_y + self::TITLE_HEIGHT, 1.4);

        // Subtitle with the days on this page.
        $subtitle_label = 'Úmysly svätých omší';
        $subtitle_range = '  ·  ' . $range;
        $subtitle_width = $pdf->text_width('bold', 10.5, $subtitle_label) + $pdf->text_width('regular', 10.5, $subtitle_range);
        $x = $left + ($width - $subtitle_width) / 2;
        $baseline = $title_y + self::TITLE_HEIGHT + self::SUBTITLE_HEIGHT / 2 + self::CAP_HEIGHT * 10.5 / 2;
        $pdf->text('bold', 10.5, $x, $baseline, $subtitle_label);
        $pdf->text('regular', 10.5, $x + $pdf->text_width('bold', 10.5, $subtitle_label), $baseline, $subtitle_range, 0.2);

        // Column header.
        $header_top = $top - self::HEADER_HEIGHT;
        $pdf->rect($left, $header_top, $width, self::HEADER_HEIGHT, 0.82);
        $labels = array('date' => 'Dátum', 'time' => 'Čas', 'intention' => 'Úmysly', 'donation' => '€', 'priest' => 'Odslúžil kňaz');
        foreach ($labels as $name => $label) {
            $size = 9.0;
            $w = $pdf->text_width('bold', $size, $label);
            $pdf->text('bold', $size, $columns[$name][0] + ($columns[$name][1] - $w) / 2, $header_top + self::HEADER_HEIGHT / 2 + self::CAP_HEIGHT * $size / 2, $label);
        }

        // Rows are stretched a little to use the page, but never into oversized rows.
        $row_count = 0;
        foreach ($blocks as $block) {
            $row_count += count($block['rows']);
        }
        $height = array_sum(array_column($blocks, 'height'));
        $stretch = $row_count > 0 ? min(self::MAX_ROW_STRETCH, max(0.0, ($available - $height) / $row_count)) : 0.0;

        $y = $top;
        foreach ($blocks as $index => $block) {
            $block_height = $block['height'] + $stretch * count($block['rows']);
            if (1 === $index % 2) {
                $pdf->rect($left, $y, $width, $block_height, 0.9);
            }

            // Date cell, merged over all Masses of the day.
            self::draw_centered($pdf, $block['date_lines'], $columns['date'][0], $columns['date'][1], $y, $block_height);

            $row_y = $y;
            foreach ($block['rows'] as $i => $row_height) {
                $row_height += $stretch;
                $mass = $block['masses'][$i] ?? null;
                if (null !== $mass) {
                    $size = 11 * $block['scale'];
                    self::draw_centered($pdf, array(array('bold', $mass['time'], $size, 0.0)), $columns['time'][0], $columns['time'][1], $row_y, $row_height);
                    self::draw_intention($pdf, $mass['lines'], $columns['intention'], $row_y, $row_height, $block['scale']);
                    self::draw_centered($pdf, array(array('regular', $mass['donation'], 10 * $block['scale'], 0.0)), $columns['donation'][0], $columns['donation'][1], $row_y, $row_height);
                }
                if ($i > 0) {
                    $pdf->line($columns['time'][0], $row_y, $right, $row_y, 0.4, 0.55);
                }
                $row_y += $row_height;
            }

            $pdf->line($left, $y, $right, $y, 0.8, 0.2);
            $y += $block_height;
        }

        // Grid lines and the frame around the table.
        $bottom = $y;
        foreach (array('time', 'intention', 'donation', 'priest') as $name) {
            $pdf->line($columns[$name][0], $header_top, $columns[$name][0], $bottom, 0.5, 0.45);
        }
        $pdf->line($left, $bottom, $right, $bottom, 1.0, 0.0);
        $pdf->line($left, $header_top, $right, $header_top, 1.0, 0.0);
        $pdf->line($left, $header_top, $left, $bottom, 1.0, 0.0);
        $pdf->line($right, $header_top, $right, $bottom, 1.0, 0.0);
    }

    /**
     * @param Umysly_Pdf $pdf
     * @param array<int, array{0:string,1:string,2:float,3:float}> $lines
     * @param float $x
     * @param float $width
     * @param float $top
     * @param float $height
     * @return void
     */
    private static function draw_centered(Umysly_Pdf $pdf, array $lines, $x, $width, $top, $height)
    {
        $block = 0.0;
        foreach ($lines as $line) {
            $block += $line[2] * self::LINE_HEIGHT;
        }

        $cursor = $top + ($height - $block) / 2;
        foreach ($lines as $line) {
            $line_height = $line[2] * self::LINE_HEIGHT;
            $text_width = $pdf->text_width($line[0], $line[2], $line[1]);
            $pdf->text($line[0], $line[2], $x + ($width - $text_width) / 2, $cursor + $line_height / 2 + self::CAP_HEIGHT * $line[2] / 2, $line[1], $line[3]);
            $cursor += $line_height;
        }
    }

    /**
     * @param Umysly_Pdf $pdf
     * @param string[] $lines
     * @param array{0:float,1:float} $column
     * @param float $top
     * @param float $height
     * @param float $scale
     * @return void
     */
    private static function draw_intention(Umysly_Pdf $pdf, array $lines, array $column, $top, $height, $scale)
    {
        $size = 10.5 * $scale;
        $line_height = $size * self::LINE_HEIGHT;
        $cursor = $top + ($height - count($lines) * $line_height) / 2;
        foreach ($lines as $line) {
            $pdf->text('regular', $size, $column[0] + 7 * $scale, $cursor + $line_height / 2 + self::CAP_HEIGHT * $size / 2, $line);
            $cursor += $line_height;
        }
    }

    /**
     * Break text into lines no wider than the given width.
     *
     * @param Umysly_Pdf $pdf
     * @param string $font
     * @param float $size
     * @param string $text
     * @param float $width
     * @return string[]
     */
    public static function wrap(Umysly_Pdf $pdf, $font, $size, $text, $width)
    {
        $lines = array();
        $paragraphs = preg_split('/\R/u', trim($text));

        foreach (false === $paragraphs ? array() : $paragraphs as $paragraph) {
            $line = '';
            $words = preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY);
            foreach (false === $words ? array() : $words as $word) {
                // A single word wider than the cell is cut into pieces.
                while ($pdf->text_width($font, $size, $word) > $width) {
                    $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY);
                    $take = 1;
                    while ($take < count($chars) && $pdf->text_width($font, $size, implode('', array_slice($chars, 0, $take + 1))) <= $width) {
                        $take++;
                    }
                    if ('' !== $line) {
                        $lines[] = $line;
                        $line = '';
                    }
                    $lines[] = implode('', array_slice($chars, 0, $take));
                    $word = implode('', array_slice($chars, $take));
                }

                $candidate = '' === $line ? $word : $line . ' ' . $word;
                if ('' === $line || $pdf->text_width($font, $size, $candidate) <= $width) {
                    $line = $candidate;
                } else {
                    $lines[] = $line;
                    $line = $word;
                }
            }
            if ('' !== $line) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * @param string $text
     * @return string
     */
    private static function upper($text)
    {
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($text, 'UTF-8');
        }

        // Without mbstring only the accented letters used in Slovak and Czech need a manual mapping.
        return strtr(strtoupper($text), array(
            'á' => 'Á', 'ä' => 'Ä', 'č' => 'Č', 'ď' => 'Ď', 'é' => 'É', 'ě' => 'Ě', 'í' => 'Í', 'ĺ' => 'Ĺ', 'ľ' => 'Ľ',
            'ň' => 'Ň', 'ó' => 'Ó', 'ô' => 'Ô', 'ö' => 'Ö', 'ŕ' => 'Ŕ', 'ř' => 'Ř', 'š' => 'Š', 'ť' => 'Ť', 'ú' => 'Ú',
            'ů' => 'Ů', 'ü' => 'Ü', 'ý' => 'Ý', 'ž' => 'Ž',
        ));
    }

    /**
     * @param string $text
     * @return string
     */
    private static function upper_first($text)
    {
        if ('' === $text) {
            return $text;
        }
        $chars = preg_split('//u', $text, 2, PREG_SPLIT_NO_EMPTY);

        return self::upper($chars[0]) . ($chars[1] ?? '');
    }
}
