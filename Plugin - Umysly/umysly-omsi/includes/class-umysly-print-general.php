<?php

/**
 * Printable A4 list of the general intentions that were celebrated in one month (for the archive):
 * date, intention, donation and the priest, with the totals at the end.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Print_General')) {
    return;
}

class Umysly_Print_General
{
    const ROW_PADDING = 8.0;
    const FOOTER_HEIGHT = 18.0;
    const SUMMARY_GAP = 16.0;

    /**
     * Months that have celebrated general intentions, and the one to select first (the month before the current one when it has some).
     *
     * @param array<int, array<string, mixed>> $items From Umysly_General::all().
     * @param string $today YYYY-MM-DD in the site time zone.
     * @return array{months:string[],default:string}
     */
    public static function months(array $items, $today)
    {
        $months = array();
        foreach ($items as $item) {
            if (null !== $item['served_date']) {
                $months[substr($item['served_date'], 0, 7)] = true;
            }
        }
        $months = array_keys($months);
        rsort($months);

        $previous = (new DateTimeImmutable(substr($today, 0, 7) . '-01', new DateTimeZone('UTC')))->modify('-1 month')->format('Y-m');
        $default = in_array($previous, $months, true) ? $previous : (string) ($months[0] ?? $previous);

        return array('months' => $months, 'default' => $default);
    }

    /**
     * @param array<int, array<string, mixed>> $items From Umysly_General::all().
     * @param string $month YYYY-MM
     * @return array<int, array<string, mixed>> Intentions served in the month, oldest first.
     */
    public static function served_in(array $items, $month)
    {
        $rows = array_values(array_filter($items, static function ($item) use ($month) {
            return null !== $item['served_date'] && 0 === strpos($item['served_date'], $month . '-');
        }));
        usort($rows, static function ($a, $b) {
            return array($a['served_date'], $a['id']) <=> array($b['served_date'], $b['id']);
        });

        return $rows;
    }

    /**
     * @param string $month YYYY-MM
     * @return string e.g. "Umysly_vseobecne_januar_2027.pdf"
     */
    public static function filename($month)
    {
        return 'Umysly_vseobecne_' . Umysly_Schedule::MONTHS[(int) substr($month, 5, 2)] . '_' . substr($month, 0, 4) . '.pdf';
    }

    /**
     * Sums in cents so that floating point errors cannot creep in.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{count:int,cents:int,priests:array<string,array{count:int,cents:int}>}
     */
    public static function totals(array $rows)
    {
        $totals = array('count' => count($rows), 'cents' => 0, 'priests' => array());
        foreach ($rows as $row) {
            $cents = null === $row['donation'] ? 0 : (int) round(((float) $row['donation']) * 100);
            $name = '' === $row['served_by'] ? '–' : $row['served_by'];
            if (! isset($totals['priests'][$name])) {
                $totals['priests'][$name] = array('count' => 0, 'cents' => 0);
            }
            $totals['cents'] += $cents;
            $totals['priests'][$name]['count']++;
            $totals['priests'][$name]['cents'] += $cents;
        }
        ksort($totals['priests']);

        return $totals;
    }

    /**
     * @param int $cents
     * @return string e.g. "123,50 €"
     */
    public static function format_cents($cents)
    {
        return number_format($cents / 100, 2, ',', ' ') . ' €';
    }

    /**
     * @param array<int, array<string, mixed>> $rows Intentions served in the month (see served_in()).
     * @param string $month YYYY-MM
     * @return string The PDF file.
     * @throws RuntimeException When a font cannot be loaded.
     */
    public static function served_pdf(array $rows, $month)
    {
        $label = Umysly_Schedule::month_label($month);
        $pdf = new Umysly_Pdf('Odslúžené všeobecné úmysly ' . $label);
        $fonts = dirname(__DIR__) . '/fonts/';
        $pdf->add_font('regular', $fonts . 'NotoSans-Regular.ttf');
        $pdf->add_font('bold', $fonts . 'NotoSans-Bold.ttf');

        $columns = self::columns();
        $top = Umysly_Print::MARGIN + Umysly_Print::TITLE_HEIGHT + Umysly_Print::SUBTITLE_HEIGHT + Umysly_Print::HEADER_HEIGHT;
        $available = Umysly_Print::PAGE_HEIGHT - Umysly_Print::MARGIN - self::FOOTER_HEIGHT - $top;
        $line = Umysly_Print::LINE_HEIGHT;

        $measured = array();
        foreach ($rows as $row) {
            $intention = Umysly_Print::wrap($pdf, 'regular', 10.5, $row['intention'], $columns['intention'][1] - 14);
            $priest = Umysly_Print::wrap($pdf, 'regular', 10, $row['served_by'], $columns['priest'][1] - 12);
            $height = max(count($intention) * 10.5 * $line, count($priest) * 10 * $line, 12.0) + self::ROW_PADDING * 2;
            $measured[] = array(
                'date' => Umysly_Schedule::long_date($row['served_date']),
                'intention' => $intention,
                'donation' => Umysly_Schedule::format_donation($row['donation']),
                'priest' => $priest,
                'height' => $height,
            );
        }

        $totals = self::totals($rows);
        $summary = array(array('bold', 11.0, sprintf('Spolu: %d %s · milodary %s', $totals['count'], self::plural($totals['count']), self::format_cents($totals['cents']))));
        foreach ($totals['priests'] as $name => $sum) {
            $summary[] = array('regular', 10.0, sprintf('%s: %d %s · %s', $name, $sum['count'], self::plural($sum['count']), self::format_cents($sum['cents'])));
        }
        $summary_height = self::SUMMARY_GAP;
        foreach ($summary as $entry) {
            $summary_height += $entry[1] * $line;
        }

        $pages = array();
        $page = array();
        $used = 0.0;
        foreach ($measured as $row) {
            if (! empty($page) && $used + $row['height'] > $available) {
                $pages[] = $page;
                $page = array();
                $used = 0.0;
            }
            $page[] = $row;
            $used += $row['height'];
        }
        $pages[] = $page;
        if ($used + $summary_height > $available && ! empty($page)) {
            $pages[] = array();
        }

        $page_count = count($pages);
        foreach ($pages as $index => $page_rows) {
            $pdf->add_page(Umysly_Print::PAGE_WIDTH, Umysly_Print::PAGE_HEIGHT);
            self::draw_page($pdf, $page_rows, $label, $top, $columns, $index + 1, $page_count, $index === $page_count - 1 ? $summary : array());
        }

        return $pdf->output();
    }

    /**
     * @return array<string, array{0:float,1:float}> Column => left edge and width.
     */
    private static function columns()
    {
        $left = Umysly_Print::MARGIN;
        $width = Umysly_Print::PAGE_WIDTH - 2 * Umysly_Print::MARGIN;
        $date = 70.0;
        $donation = 62.0;
        $priest = 120.0;

        return array(
            'date' => array($left, $date),
            'intention' => array($left + $date, $width - $date - $donation - $priest),
            'donation' => array($left + $width - $donation - $priest, $donation),
            'priest' => array($left + $width - $priest, $priest),
        );
    }

    /**
     * @param int $count
     * @return string
     */
    private static function plural($count)
    {
        if (1 === $count) {
            return 'úmysel';
        }

        return ($count >= 2 && $count <= 4) ? 'úmysly' : 'úmyslov';
    }

    /**
     * @param Umysly_Pdf $pdf
     * @param array<int, array<string, mixed>> $rows
     * @param string $label
     * @param float $top
     * @param array<string, array{0:float,1:float}> $columns
     * @param int $number
     * @param int $count
     * @param array<int, array{0:string,1:float,2:string}> $summary
     * @return void
     */
    private static function draw_page(Umysly_Pdf $pdf, array $rows, $label, $top, array $columns, $number, $count, array $summary)
    {
        $left = Umysly_Print::MARGIN;
        $right = Umysly_Print::PAGE_WIDTH - Umysly_Print::MARGIN;
        $width = $right - $left;
        $cap = Umysly_Print::CAP_HEIGHT;
        $line = Umysly_Print::LINE_HEIGHT;
        $title_y = Umysly_Print::MARGIN;

        $units = 0.0;
        foreach (Umysly_Print::TITLE as $part) {
            $units += $pdf->text_width($part[1] ? 'bold' : 'regular', 10, $part[0]);
        }
        $title_size = min(14.0, 10 * ($width - 24) / $units);
        $x = $left + ($width - $units * $title_size / 10) / 2;
        $baseline = $title_y + Umysly_Print::TITLE_HEIGHT / 2 + $cap * $title_size / 2;
        foreach (Umysly_Print::TITLE as $part) {
            $font = $part[1] ? 'bold' : 'regular';
            $pdf->text($font, $title_size, $x, $baseline, $part[0]);
            $x += $pdf->text_width($font, $title_size, $part[0]);
        }
        $pdf->line($left, $title_y, $right, $title_y, 1.4);
        $pdf->line($left, $title_y + Umysly_Print::TITLE_HEIGHT, $right, $title_y + Umysly_Print::TITLE_HEIGHT, 1.4);

        $subtitle_label = 'Odslúžené všeobecné úmysly';
        $subtitle_range = '  ·  ' . $label;
        $subtitle_width = $pdf->text_width('bold', 10.5, $subtitle_label) + $pdf->text_width('regular', 10.5, $subtitle_range);
        $x = $left + ($width - $subtitle_width) / 2;
        $baseline = $title_y + Umysly_Print::TITLE_HEIGHT + Umysly_Print::SUBTITLE_HEIGHT / 2 + $cap * 10.5 / 2;
        $pdf->text('bold', 10.5, $x, $baseline, $subtitle_label);
        $pdf->text('regular', 10.5, $x + $pdf->text_width('bold', 10.5, $subtitle_label), $baseline, $subtitle_range, 0.2);

        $header_top = $top - Umysly_Print::HEADER_HEIGHT;
        $pdf->rect($left, $header_top, $width, Umysly_Print::HEADER_HEIGHT, 0.82);
        $labels = array('date' => 'Odslúžené', 'intention' => 'Úmysel', 'donation' => '€', 'priest' => 'Odslúžil kňaz');
        foreach ($labels as $name => $text) {
            $w = $pdf->text_width('bold', 9.0, $text);
            $pdf->text('bold', 9.0, $columns[$name][0] + ($columns[$name][1] - $w) / 2, $header_top + Umysly_Print::HEADER_HEIGHT / 2 + $cap * 9.0 / 2, $text);
        }

        $y = $top;
        foreach ($rows as $index => $row) {
            if (1 === $index % 2) {
                $pdf->rect($left, $y, $width, $row['height'], 0.93);
            }
            $middle = $y + $row['height'] / 2;

            $size = 10.0;
            $w = $pdf->text_width('bold', $size, $row['date']);
            $pdf->text('bold', $size, $columns['date'][0] + ($columns['date'][1] - $w) / 2, $middle + $cap * $size / 2, $row['date']);

            self::draw_lines($pdf, $row['intention'], 10.5, $columns['intention'][0] + 7, $y, $row['height']);
            self::draw_lines($pdf, $row['priest'], 10.0, $columns['priest'][0] + 6, $y, $row['height']);

            $w = $pdf->text_width('regular', 10.0, $row['donation']);
            $pdf->text('regular', 10.0, $columns['donation'][0] + ($columns['donation'][1] - $w) / 2, $middle + $cap * 10.0 / 2, $row['donation']);

            $pdf->line($left, $y, $right, $y, 0.4, 0.55);
            $y += $row['height'];
        }

        $bottom = $y;
        foreach (array('intention', 'donation', 'priest') as $name) {
            $pdf->line($columns[$name][0], $header_top, $columns[$name][0], $bottom, 0.5, 0.45);
        }
        $pdf->line($left, $bottom, $right, $bottom, 1.0, 0.0);
        $pdf->line($left, $header_top, $right, $header_top, 1.0, 0.0);
        $pdf->line($left, $header_top, $left, $bottom, 1.0, 0.0);
        $pdf->line($right, $header_top, $right, $bottom, 1.0, 0.0);

        $cursor = $bottom + self::SUMMARY_GAP;
        foreach ($summary as $entry) {
            $height = $entry[1] * $line;
            $pdf->text($entry[0], $entry[1], $left, $cursor + $height / 2 + $cap * $entry[1] / 2, $entry[2]);
            $cursor += $height;
        }

        $footer = sprintf('Strana %d / %d', $number, $count);
        $w = $pdf->text_width('regular', 8.5, $footer);
        $pdf->text('regular', 8.5, $left + ($width - $w) / 2, Umysly_Print::PAGE_HEIGHT - Umysly_Print::MARGIN + 4, $footer, 0.3);
    }

    /**
     * @param Umysly_Pdf $pdf
     * @param string[] $lines
     * @param float $size
     * @param float $x
     * @param float $top
     * @param float $height
     * @return void
     */
    private static function draw_lines(Umysly_Pdf $pdf, array $lines, $size, $x, $top, $height)
    {
        $line_height = $size * Umysly_Print::LINE_HEIGHT;
        $cursor = $top + ($height - count($lines) * $line_height) / 2;
        foreach ($lines as $text) {
            $pdf->text('regular', $size, $x, $cursor + $line_height / 2 + Umysly_Print::CAP_HEIGHT * $size / 2, $text);
            $cursor += $line_height;
        }
    }
}
