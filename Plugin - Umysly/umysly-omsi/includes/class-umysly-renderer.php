<?php

/**
 * HTML for the month/day list. The public view and the frontend admin share this renderer,
 * so both look the same; the admin only adds the editing controls.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Renderer')) {
    return;
}

class Umysly_Renderer
{
    /**
     * @param array<string, array<string, array>> $months Months (YYYY-MM) => days keyed by date.
     * @param array{mode?:string,today:string,show_previous_days?:bool} $args mode is "public" (default) or "admin".
     * @return string
     */
    public static function widget(array $months, array $args)
    {
        $admin = self::is_admin_mode($args);
        $month_keys = array_keys($months);
        $current_month = substr($args['today'], 0, 7);
        $selected = isset($months[$current_month]) ? $current_month : (string) reset($month_keys);
        $picker_id = wp_unique_id('umysly-intentions-month-');
        $no_results = $admin
            ? 'Pre tento text sa nenašli žiadne úmysly.'
            : 'Pre tento text sa nenašli žiadne úmysly v aktuálnom ani v budúcich mesiacoch.';

        $output = '<div class="umysly-intentions" data-umysly-intentions data-today-label="Dnes"'
            . ' data-search-no-results-label="' . esc_attr($no_results) . '">';

        $output .= '<div class="umysly-intentions__controls">';
        if (count($months) > 1) {
            $picker = self::month_picker($months, $selected, $picker_id);
            $output .= $admin
                ? '<div class="umysly-admin__month-nav">'
                    . '<button type="button" class="umysly-admin__nav-arrow" data-umysly-action="month-prev" aria-label="Predchádzajúci mesiac">‹</button>'
                    . $picker
                    . '<button type="button" class="umysly-admin__nav-arrow" data-umysly-action="month-next" aria-label="Nasledujúci mesiac">›</button>'
                    . '</div>'
                : $picker;
        } else {
            $output .= '<h2 class="umysly-intentions__month-heading" data-umysly-intentions-current-heading>'
                . '<span>' . esc_html(Umysly_Schedule::month_label((string) reset($month_keys))) . '</span></h2>';
        }
        $output .= self::search($picker_id);
        if ($admin) {
            $output .= '<button type="button" class="umysly-admin__button is-primary umysly-admin__add" data-umysly-action="add-mass">+ Pridať omšu</button>';
        }
        $output .= '</div>';

        $output .= '<p class="umysly-intentions__search-no-results" data-umysly-intentions-search-no-results hidden></p>'
            . '<p class="umysly-intentions__screen-reader-text" data-umysly-intentions-search-status'
            . ' role="status" aria-live="polite" aria-atomic="true"'
            . ' data-results-label="' . esc_attr('Počet nájdených dní:') . '" hidden></p>';

        $output .= '<div class="umysly-intentions__months" id="' . esc_attr($picker_id) . '-days">';
        foreach ($months as $month => $days) {
            $output .= self::month_panel($month, $days, $args, $month === $selected);
        }

        return $output . '</div></div>';
    }

    /**
     * One month section; the admin AJAX also uses it to refresh a single month.
     *
     * @param string $month YYYY-MM
     * @param array<string, array> $days
     * @param array{mode?:string,today:string,show_previous_days?:bool} $args
     * @param bool $active
     * @return string
     */
    public static function month_panel($month, array $days, array $args, $active)
    {
        $label = Umysly_Schedule::month_label($month);
        $admin = self::is_admin_mode($args);
        $current_month = substr($args['today'], 0, 7);
        $show_previous_days = ! isset($args['show_previous_days']) || ! empty($args['show_previous_days']);
        $show_previous_button = ! $admin
            && $month === $current_month
            && $show_previous_days;
        $previous_id = wp_unique_id('umysly-intentions-previous-');
        $previous_open = false;
        $output = '<section class="umysly-intentions__month' . ($active ? ' is-active' : '') . '"'
            . ' data-umysly-intentions-panel="' . esc_attr($month) . '" aria-label="' . esc_attr($label) . '"'
            . ($active ? '' : ' hidden') . '>'
            . '<h2 class="umysly-intentions__month-results-heading" data-umysly-intentions-month-heading hidden>'
            . esc_html($label) . '</h2>';

        if ($admin) {
            $output .= self::month_status($month, $days, $args['today']);
        }

        foreach ($days as $day) {
            if (! $admin && $month === $current_month && ! $show_previous_days && $day['date'] < $args['today']) {
                continue;
            }

            if ($show_previous_button && $day['date'] < $args['today']) {
                if (! $previous_open) {
                    $output .= '<div id="' . esc_attr($previous_id) . '" class="umysly-intentions__previous-days"'
                        . ' data-umysly-intentions-previous-days hidden>';
                    $previous_open = true;
                }
                $output .= self::day($day, $args);
                continue;
            }

            if ($show_previous_button && $day['date'] === $args['today']) {
                if ($previous_open) {
                    $output .= '</div>';
                    $previous_open = false;
                    $output .= '<button type="button" class="umysly-intentions__show-previous"'
                        . ' data-umysly-intentions-show-previous'
                        . ' aria-expanded="false" aria-controls="' . esc_attr($previous_id) . '">'
                        . 'Zobraziť predchádzajúce</button>';
                }
            }
            $output .= self::day($day, $args);
        }

        if ($previous_open) {
            $output .= '</div>';
        }

        if ($admin) {
            $output .= '<p class="umysly-admin__donation-total">Súčet milodarov: <span>'
                . esc_html(Umysly_Schedule::format_donation_total($days)) . '</span></p>';
        }

        return $output . '</section>';
    }

    /**
     * @param array $day
     * @param array{mode?:string,today:string} $args
     * @return string
     */
    public static function day(array $day, array $args)
    {
        $admin = self::is_admin_mode($args);
        $date = $day['date'];
        $is_today = $date === $args['today'];
        $is_sunday = 7 === Umysly_Validator::iso_weekday($date);

        $classes = 'umysly-intentions__day';
        if ($is_sunday) {
            $classes .= ' is-sunday';
        }
        if ($is_today) {
            $classes .= ' is-today';
        }
        if ($admin) {
            foreach ($day['masses'] as $mass) {
                if ('' === trim($mass['intention'])) {
                    $classes .= ' has-missing';
                    break;
                }
            }
        }

        $type = (string) Umysly_Validator::normalize_type($day['type']);

        $attributes = ' data-date="' . esc_attr($date) . '"';
        if ($admin) {
            $attributes .= ' data-rev="' . (int) $day['rev'] . '"'
                . ' data-type="' . esc_attr($type) . '"'
                . ' data-celebration="' . esc_attr($day['name']) . '"'
                . ' data-date-label="' . esc_attr(Umysly_Schedule::long_date($date)) . '"';
        }

        $output = '<article class="' . esc_attr($classes) . '"' . $attributes . '>'
            . '<div class="umysly-intentions__date">'
            . '<div class="umysly-intentions__date-main">'
            . '<span class="umysly-intentions__day-number">' . esc_html(Umysly_Schedule::short_date($date)) . '</span>'
            . '<span class="umysly-intentions__weekday">' . esc_html(Umysly_Schedule::day_label($day)) . '</span>';
        if ($admin) {
            $output .= '<button type="button" class="umysly-admin__icon-button is-small" data-umysly-action="edit-day"'
                . ' aria-label="' . esc_attr('Upraviť deň ' . Umysly_Schedule::short_date($date)) . '" title="Upraviť deň">'
                . self::pencil_icon() . '</button>';
        }
        $output .= '</div>';

        // An ordinary day has no type to show.
        if ('' !== $type || '' !== $day['name']) {
            $output .= '<span class="umysly-intentions__celebration">';
            if ('' !== $type) {
                $output .= '<span class="umysly-intentions__celebration-type">' . esc_html($type) . '</span>';
            }
            if ('' !== $type && '' !== $day['name']) {
                $output .= '<span class="umysly-intentions__celebration-separator" aria-hidden="true"> · </span>';
            }
            if ('' !== $day['name']) {
                $output .= '<span class="umysly-intentions__celebration-name">' . esc_html($day['name']) . '</span>';
            }
            $output .= '</span>';
        }
        if ($is_today) {
            $output .= '<span class="umysly-intentions__today-label">Dnes</span>';
        }
        $output .= '</div>';

        if (! $admin) {
            return $output . (empty($day['masses']) ? '' : self::mass_list($day, $args)) . '</article>';
        }

        $body = empty($day['masses'])
            ? '<p class="umysly-admin__no-masses">Bez svätých omší</p>'
            : self::mass_list($day, $args);

        return $output . '<div class="umysly-admin__day-body">' . $body . '</div></article>';
    }

    /**
     * @return string
     */
    private static function pencil_icon()
    {
        return '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M3 14.5V17h2.5L15 7.5 12.5 5 3 14.5zM16.7 5.8a.9.9 0 0 0 0-1.3l-1.2-1.2a.9.9 0 0 0-1.3 0l-1 1 2.5 2.5 1-1z" fill="currentColor"/></svg>';
    }

    /**
     * @return string
     */
    private static function note_icon()
    {
        return '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M4.5 2.5h8l3 3v12h-11zM12 3v3.5h3.5M7 9.5h6M7 12.5h6M7 15.5h3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/></svg>';
    }

    /**
     * @param array $day
     * @param array{mode?:string,today:string} $args
     * @return string
     */
    private static function mass_list(array $day, array $args)
    {
        $admin = self::is_admin_mode($args);
        $output = '<ul class="umysly-intentions__list">';

        foreach ($day['masses'] as $mass) {
            $empty = '' === trim($mass['intention']);
            $time = esc_html($mass['time']);

            if (! $admin) {
                $output .= '<li><time class="umysly-intentions__time" datetime="' . esc_attr($mass['time']) . '">' . $time . '</time>'
                    . ($empty
                        ? '<span class="umysly-intentions__placeholder"><span aria-hidden="true">–</span>'
                            . '<span class="umysly-intentions__screen-reader-text">Úmysel nie je zadaný</span></span>'
                        : '<span class="umysly-intentions__text">' . esc_html($mass['intention']) . '</span>')
                    . '</li>';
                continue;
            }

            $note = (string) ($mass['note'] ?? '');
            $note_cell = '<span class="umysly-admin__note-cell">';
            if ('' !== $note) {
                $note_id = wp_unique_id('umysly-note-');
                $note_cell .= '<button type="button" class="umysly-admin__note-button" aria-label="Poznámka"'
                    . ' aria-describedby="' . esc_attr($note_id) . '">' . self::note_icon() . '</button>'
                    . '<span id="' . esc_attr($note_id) . '" class="umysly-admin__note-tip" role="tooltip">'
                    . esc_html($note) . '</span>';
            }
            $note_cell .= '</span>';

            $output .= '<li class="umysly-admin__mass' . ($empty ? ' is-empty' : '') . '"'
                . ' data-mass-id="' . (int) $mass['id'] . '" data-rev="' . (int) $mass['rev'] . '"'
                . ' data-time="' . esc_attr($mass['time']) . '"'
                . ' data-intention="' . esc_attr($mass['intention']) . '"'
                . ' data-donation="' . esc_attr((string) $mass['donation']) . '"'
                . ' data-note="' . esc_attr($note) . '">'
                . '<time class="umysly-intentions__time" datetime="' . esc_attr($mass['time']) . '">' . $time . '</time>'
                . '<span class="umysly-intentions__text">' . esc_html($mass['intention']) . '</span>'
                . '<span class="umysly-admin__donation">' . esc_html(Umysly_Schedule::format_donation($mass['donation'])) . '</span>'
                . $note_cell
                . '<button type="button" class="umysly-admin__icon-button" data-umysly-action="edit-mass"'
                . ' aria-label="' . esc_attr('Upraviť omšu o ' . $mass['time']) . '" title="Upraviť">'
                . self::pencil_icon() . '</button>'
                . '</li>';
        }

        return $output . '</ul>';
    }

    /**
     * @param string $month
     * @param array<string, array> $days
     * @param string $today
     * @return string
     */
    private static function month_status($month, array $days, $today)
    {
        $stats = Umysly_Schedule::month_stats($days);
        $current = substr($today, 0, 7);
        $complete = Umysly_Schedule::is_complete($stats);

        if ($month < $current) {
            $class = 'is-hidden';
            $text = 'Minulý mesiac – verejne sa nezobrazuje.';
        } elseif ($month === $current) {
            $class = 'is-public';
            $text = 'Aktuálny mesiac – zobrazuje sa verejne.';
            if ($stats['missing'] > 0) {
                $text .= sprintf(' Chýba %d z %d úmyslov (verejne sa zobrazia pomlčkou).', $stats['missing'], $stats['masses']);
            }
        } elseif ($complete) {
            $class = 'is-public';
            $text = 'Všetky úmysly sú zadané – mesiac sa zobrazuje verejne.';
        } else {
            $class = 'is-hidden';
            $text = 0 === $stats['masses']
                ? 'Zatiaľ sa verejne nezobrazuje – mesiac nemá žiadne omše.'
                : sprintf('Zatiaľ sa verejne nezobrazuje – chýba %d z %d úmyslov.', $stats['missing'], $stats['masses']);
        }

        return '<p class="umysly-admin__month-status ' . esc_attr($class) . '" data-missing="' . (int) $stats['missing'] . '">'
            . '<span>' . esc_html($text) . '</span>'
            . ($stats['missing'] > 0
                ? '<button type="button" class="umysly-admin__link-button" data-umysly-action="toggle-missing" aria-pressed="false">'
                    . 'Zobraziť len neobsadené</button>'
                : '')
            . '</p>';
    }

    /**
     * @param array<string, array> $months
     * @param string $selected
     * @param string $picker_id
     * @return string
     */
    private static function month_picker(array $months, $selected, $picker_id)
    {
        $calendar_icon = '<svg class="umysly-intentions__calendar-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
            . '<rect x="3.5" y="5" width="17" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/>'
            . '<path d="M7.5 3.5v3M16.5 3.5v3M4 9h16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'
            . '</svg>';

        $output = '<div class="umysly-intentions__month-picker" data-umysly-intentions-month-picker>'
            . '<button type="button" id="' . esc_attr($picker_id) . '-trigger"'
            . ' class="umysly-intentions__month-trigger" data-umysly-intentions-month-trigger'
            . ' aria-haspopup="listbox" aria-expanded="false" aria-controls="' . esc_attr($picker_id) . '-options"'
            . ' aria-label="' . esc_attr('Vyberte mesiac úmyslov omší') . '">'
            . $calendar_icon
            . '<span class="umysly-intentions__month-label">' . esc_html(Umysly_Schedule::month_label($selected)) . '</span>'
            . '<span class="umysly-intentions__chevron" aria-hidden="true"></span></button>'
            . '<ul id="' . esc_attr($picker_id) . '-options" class="umysly-intentions__month-options" role="listbox" hidden'
            . ' aria-label="' . esc_attr('Dostupné mesiace úmyslov omší') . '">';

        foreach (array_keys($months) as $month) {
            $output .= '<li class="umysly-intentions__month-option" role="option" tabindex="-1"'
                . ' data-umysly-intentions-month-option data-month="' . esc_attr($month) . '"'
                . ' aria-selected="' . ($month === $selected ? 'true' : 'false') . '">'
                . '<span class="umysly-intentions__month-option-label">' . esc_html(Umysly_Schedule::month_label($month)) . '</span>'
                . '<span class="umysly-intentions__month-option-check" aria-hidden="true"></span></li>';
        }

        return $output . '</ul></div>';
    }

    /**
     * @param string $picker_id
     * @return string
     */
    private static function search($picker_id)
    {
        $search_id = $picker_id . '-search';

        return '<div class="umysly-intentions__search">'
            . '<label class="umysly-intentions__screen-reader-text" for="' . esc_attr($search_id) . '">Vyhľadať úmysel</label>'
            . '<div class="umysly-intentions__search-field">'
            . '<input class="umysly-intentions__search-input" type="search" id="' . esc_attr($search_id) . '"'
            . ' data-umysly-intentions-search enterkeyhint="search" placeholder="Hľadať úmysel" autocomplete="off">'
            . '<button class="umysly-intentions__search-reset" type="button" data-umysly-intentions-search-reset'
            . ' aria-label="Vymazať hľadaný text" title="Vymazať hľadaný text" hidden>'
            . '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false">'
            . '<path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'
            . '</svg></button></div></div>';
    }

    /**
     * @param array $args
     * @return bool
     */
    private static function is_admin_mode(array $args)
    {
        return isset($args['mode']) && 'admin' === $args['mode'];
    }
}
