<?php

/**
 * Markup of the admin console: the side navigation and the sections that are switched without reloading.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Admin_Views')) {
    return;
}

class Umysly_Admin_Views
{
    /**
     * Section key (also the URL hash) => navigation label. The first one is shown when the hash is empty.
     */
    const SECTIONS = array(
        'kalendar' => 'Kalendár omší',
        'vseobecne' => 'Všeobecné úmysly',
        'statistiky' => 'Štatistiky',
        'tlac' => 'Tlač',
    );

    /**
     * @param array<string, string> $contents Section key => section HTML (every key of SECTIONS).
     * @param array<string, string> $badges Section key => short text shown next to the label.
     * @return string
     */
    public static function app(array $contents, array $badges = array())
    {
        $keys = array_keys(self::SECTIONS);
        $output = '<div class="umysly-app" data-umysly-app data-default-section="' . esc_attr($keys[0]) . '">'
            . self::nav($badges)
            . '<div class="umysly-app__main" data-umysly-scroll>';

        foreach (self::SECTIONS as $key => $label) {
            $output .= '<section class="umysly-app__section" id="umysly-section-' . esc_attr($key) . '"'
                . ' data-umysly-section="' . esc_attr($key) . '" aria-label="' . esc_attr($label) . '" tabindex="-1"'
                . ($key === $keys[0] ? '' : ' hidden') . '>'
                . ($contents[$key] ?? '')
                . '</section>';
        }

        return $output . '</div></div>';
    }

    /**
     * @param array<string, string> $badges
     * @return string
     */
    private static function nav(array $badges)
    {
        $output = '<nav class="umysly-app__nav" aria-label="Sekcie správy úmyslov">'
            . '<div class="umysly-app__brand">'
            . '<span class="umysly-app__brand-icon" aria-hidden="true" style="--umysly-logo:url(' . esc_url(UMYSLY_PLUGIN_URL . 'assets/logo.png') . ')"></span>'
            . '<strong>Mamateyka</strong><span>SPRÁVA INTENCIÍ</span></div><ul>';
        foreach (self::SECTIONS as $key => $label) {
            $badge = isset($badges[$key]) && '' !== $badges[$key]
                ? '<span class="umysly-app__badge" data-umysly-badge="' . esc_attr($key) . '">' . esc_html($badges[$key]) . '</span>'
                : '<span class="umysly-app__badge" data-umysly-badge="' . esc_attr($key) . '" hidden></span>';
            $output .= '<li><a class="umysly-app__link" href="#' . esc_attr($key) . '" data-umysly-nav="' . esc_attr($key) . '">'
                . self::icon($key)
                . '<span class="umysly-app__label">' . esc_html($label) . '</span>'
                . $badge
                . '</a></li>';
        }

        return $output . '</ul>'
            . '<a class="umysly-app__link umysly-app__back" href="' . esc_url(home_url('/')) . '">'
            . '<svg class="umysly-app__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor"'
            . ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 6H5.5v13H10M15 8l4 4-4 4M19 12H9"/></svg>'
            . '<span class="umysly-app__label">Späť na web</span></a></nav>';
    }

    /**
     * @param string $title
     * @param string $lead
     * @return string
     */
    public static function header($title, $lead = '')
    {
        return '<header class="umysly-app__header"><p class="umysly-app__eyebrow">ÚMYSLY SVÄTÝCH OMŠÍ</p><h2>' . esc_html($title) . '</h2>'
            . ('' !== $lead ? '<p>' . esc_html($lead) . '</p>' : '')
            . '</header>';
    }

    /**
     * Statistics. The server sends the figures as JSON (Umysly_Stats::build()); this markup is the frame that
     * assets/stats.js fills with cards, charts and tables, and refills whenever the period changes.
     *
     * @param array<string, mixed> $stats Figures of the first period shown.
     * @param string $chart_src URL of the bundled Chart.js, loaded only when the section is opened.
     * @return string
     */
    public static function stats_section(array $stats, $chart_src)
    {
        $segments = array('365' => 'Posledných 365 dní', 'year' => 'Konkrétny rok', 'all' => 'Všetky roky', 'custom' => 'Vlastný rozsah');
        $toolbar = '<div class="umysly-stats__toolbar" role="group" aria-label="Obdobie štatistík"><div class="umysly-stats__segments">';
        foreach ($segments as $key => $label) {
            $toolbar .= '<button type="button" class="umysly-stats__segment" data-stats-period="' . esc_attr($key) . '"'
                . ' aria-pressed="' . ('365' === $key ? 'true' : 'false') . '">' . esc_html($label) . '</button>';
        }
        $toolbar .= '</div>'
            . '<label class="umysly-stats__field" data-stats-year-field hidden><span>Rok</span><select data-stats-year></select></label>'
            . '<div class="umysly-stats__field-row" data-stats-custom hidden>'
            . '<label class="umysly-stats__field"><span>Od</span><input type="date" data-stats-from></label>'
            . '<label class="umysly-stats__field"><span>Do</span><input type="date" data-stats-to></label></div>'
            . '<p class="umysly-stats__range" data-stats-range aria-live="polite"></p></div>'
            . '<p class="umysly-stats__error" data-stats-error role="alert" hidden></p>';

        $cards = array(
            'intentions' => array('Odslúžené úmysly', 'is-blue', 'M5 4h14v16H5zM9 9h6M9 13h6M9 17h3', 'Kalendárne omše', 'Všeobecné úmysly'),
            'donations' => array('Súčet milodarov', 'is-gold', 'M12 3v18M16.5 7.5C15.5 6.3 14 5.8 12 5.8c-2.5 0-4 1.1-4 2.9s1.5 2.5 4 3.1 4 1.3 4 3.2-1.5 3-4 3c-2 0-3.6-.6-4.7-1.9', 'Kalendárne omše', 'Všeobecné úmysly'),
            'average' => array('Priemerný milodar', 'is-green', 'M4 19V5M4 19h16M7 14l3-3 3 2 5-6', 'Kalendárne omše', 'Všeobecné úmysly'),
        );
        $cards_html = '<div class="umysly-stats__cards">';
        foreach ($cards as $key => $card) {
            $cards_html .= '<article class="umysly-stats__card ' . esc_attr($card[1]) . '" data-card="' . esc_attr($key) . '">'
                . '<div class="umysly-stats__card-head"><span class="umysly-stats__icon">' . self::stat_icon($card[2]) . '</span>'
                . '<span class="umysly-stats__label">' . esc_html($card[0]) . '</span></div>'
                . '<strong class="umysly-stats__value" data-v="total">–</strong>'
                . '<span class="umysly-stats__note" data-v="note"></span>'
                . '<dl class="umysly-stats__split">'
                . '<div><dt><i class="umysly-stats__dot is-calendar"></i>' . esc_html($card[3]) . '</dt><dd data-v="calendar">–</dd></div>'
                . '<div><dt><i class="umysly-stats__dot is-general"></i>' . esc_html($card[4]) . '</dt><dd data-v="general">–</dd></div></dl>'
                . '<div class="umysly-stats__tags" data-v="tags"></div></article>';
        }
        $cards_html .= '</div>';

        $canvas = static function ($name, $label, $class = '') {
            return '<div class="umysly-stats__canvas ' . esc_attr($class) . '" data-canvas="' . esc_attr($name) . '">'
                . '<canvas data-chart="' . esc_attr($name) . '" role="img" aria-label="' . esc_attr($label) . '"></canvas></div>';
        };
        $select = static function ($attribute, $label, array $options) {
            $html = '<label class="umysly-stats__field"><span>' . esc_html($label) . '</span><select ' . $attribute . '>';
            foreach ($options as $value => $text) {
                $html .= '<option value="' . esc_attr($value) . '">' . esc_html($text) . '</option>';
            }

            return $html . '</select></label>';
        };
        $toggle = static function ($attribute, array $options) {
            $html = '<div class="umysly-stats__toggle" role="group">';
            foreach (array_values($options) as $index => $text) {
                $html .= '<button type="button" ' . $attribute . '="' . esc_attr(array_keys($options)[$index]) . '"'
                    . ' aria-pressed="' . (0 === $index ? 'true' : 'false') . '">' . esc_html($text) . '</button>';
            }

            return $html . '</div>';
        };
        $panel = static function ($title, $lead, $body, $controls = '', $class = '') {
            return '<section class="umysly-stats__panel ' . esc_attr($class) . '"><header class="umysly-stats__panel-head"><div>'
                . '<h3>' . esc_html($title) . '</h3>' . ('' !== $lead ? '<p>' . esc_html($lead) . '</p>' : '') . '</div>'
                . ('' !== $controls ? '<div class="umysly-stats__controls">' . $controls . '</div>' : '') . '</header>' . $body . '</section>';
        };
        $divider = static function ($title, $lead) {
            return '<div class="umysly-stats__divider"><h3>' . esc_html($title) . '</h3><p>' . esc_html($lead) . '</p></div>';
        };

        $period_panels = $panel('Milodary po mesiacoch', 'Známe milodary z kalendárnych omší a všeobecných úmyslov.', $canvas('donations', 'Milodary po mesiacoch'), '', 'is-wide')
            . $panel('Odslúžené úmysly po mesiacoch', 'Kalendárne omše a všeobecné úmysly spolu.', $canvas('intentions', 'Odslúžené úmysly po mesiacoch'))
            . $panel('Všeobecné úmysly', 'Prijaté a odslúžené v mesiaci; čiara ukazuje, koľko ich na konci mesiaca čakalo.', $canvas('general', 'Všeobecné úmysly po mesiacoch'))
            . $panel(
                'Porovnanie',
                'Zvoľte, čo porovnať a podľa čoho. Výsledok sa prepočíta hneď.',
                '<div class="umysly-stats__callout" data-compare-summary></div>'
                . '<div class="umysly-stats__compare"><div class="umysly-stats__canvas" data-canvas="compare"><canvas data-chart="compare" role="img" aria-label="Porovnanie skupín"></canvas></div>'
                . '<div class="umysly-stats__table-wrap"><table class="umysly-stats__table" data-compare-table><thead></thead><tbody></tbody></table></div></div>',
                $select('data-compare-dimension', 'Porovnať podľa', array(
                    'weekday' => 'Dni v týždni',
                    'season' => 'Liturgické obdobia',
                    'level' => 'Úroveň slávenia',
                    'feast' => 'Konkrétne sviatky',
                )) . $select('data-compare-metric', 'Metrika', array(
                    'masses' => 'Počet odslúžených omší',
                    'donations' => 'Súčet milodarov',
                    'average' => 'Priemerný známy milodar',
                    'general' => 'Odslúžené všeobecné úmysly',
                )),
                'is-wide'
            )
            . $panel('Výška milodarov', 'Koľko milodarov bolo v ktorom rozpätí.', $canvas('amounts', 'Rozdelenie výšky milodarov') . '<ul class="umysly-stats__facts" data-amount-facts></ul>')
            . $panel('Kedy sa slúži najviac', 'Deň v týždni a mesiac v roku; súčet za všetky roky obdobia.', '<div class="umysly-stats__heatmap" data-heatmap></div>', $toggle('data-heatmap-metric', array(
                'masses' => 'Omše',
                'donations' => 'Milodary',
                'average' => 'Priemer',
            )))
            . $panel('Čakanie na všeobecný úmysel', 'Od prijatia po odslúženie v zvolenom období.', '<div class="umysly-stats__waiting" data-waiting></div>', '', 'is-wide')
            . $panel(
                'Mesačný prehľad',
                'Presné čísla za každý mesiac zvoleného obdobia.',
                '<div class="umysly-stats__table-wrap"><table class="umysly-stats__table" data-month-table><thead><tr>'
                . '<th scope="col">Mesiac</th><th scope="col">Omše</th><th scope="col">Milodary z omší</th>'
                . '<th scope="col">Všeobecné</th><th scope="col">Milodary všeobecných</th>'
                . '<th scope="col">Priemer</th><th scope="col">Bez milodaru</th><th scope="col">Stav</th>'
                . '</tr></thead><tbody></tbody><tfoot></tfoot></table></div>',
                '',
                'is-wide'
            );

        $history_panels = $panel('Vývoj po rokoch', 'Každý rok je jedna čiara; mesiace od januára po december.', $canvas('years', 'Vývoj po rokoch', 'is-tall'), $toggle('data-years-metric', array(
            'donations' => 'Milodary',
            'intentions' => 'Úmysly',
        )), 'is-wide')
            . $panel(
                'Roky v číslach',
                'Každý rok zvlášť, vedľa seba.',
                '<div class="umysly-stats__table-wrap"><table class="umysly-stats__table" data-year-table><thead><tr>'
                . '<th scope="col">Rok</th><th scope="col">Úmysly spolu</th><th scope="col">Omše</th><th scope="col">Všeobecné</th>'
                . '<th scope="col">Milodary</th><th scope="col">Priemerný milodar</th><th scope="col">Bez milodaru</th><th scope="col">Čakanie</th>'
                . '</tr></thead><tbody></tbody></table></div>',
                '',
                'is-wide'
            )
            . $panel('Rekordy', 'Dokončené mesiace a roky; rozpracovaný mesiac a rok sa nepočítajú.', '<div class="umysly-stats__records" data-records></div>', '', 'is-wide')
            . $panel(
                'Kontrola kvality údajov',
                'Záznamy, ktoré je dobré poznať pred čítaním čísel.',
                '<div class="umysly-stats__table-wrap"><table class="umysly-stats__table is-text" data-quality-table><tbody></tbody></table></div>',
                '',
                'is-wide'
            );

        return self::header('Štatistiky', 'Odslúžené úmysly, milodary a čakanie všeobecných úmyslov.')
            . '<div class="umysly-stats" data-umysly-stats data-chart-src="' . esc_url($chart_src) . '"'
            . ' data-stats="' . esc_attr((string) wp_json_encode($stats)) . '">'
            . $toolbar . '<div class="umysly-stats__body" data-stats-body>'
            . $cards_html
            . '<div class="umysly-stats__grid">' . $period_panels . '</div>'
            . $divider('Celá história', 'Tieto údaje nezávisia od zvoleného obdobia.')
            . '<div class="umysly-stats__grid">' . $history_panels . '</div>'
            . '</div></div>';
    }

    /**
     * @param string $path SVG path data drawn on a 24 x 24 grid.
     * @return string
     */
    private static function stat_icon($path)
    {
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor"'
            . ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr($path) . '"/></svg>';
    }

    /**
     * The printable PDFs: the monthly Mass schedule and the archive list of celebrated general intentions.
     *
     * @param array{months:string[],default:string} $print Months of the calendar.
     * @param array{months:string[],default:string} $general Months with celebrated general intentions.
     * @return string
     */
    public static function print_section(array $print, array $general)
    {
        return self::header('Tlač', 'PDF na vytlačenie alebo archiváciu.')
            . self::print_form(
                'umysly_admin_print',
                'Umysly_',
                'Rozpis omší',
                'Stiahne sa jedno PDF vo formáte A4 rozdelené na tri strany.',
                $print,
                'umysly-print-month'
            )
            . self::print_form(
                'umysly_admin_print_general',
                'Umysly_vseobecne_',
                'Odslúžené všeobecné úmysly',
                'Zoznam úmyslov odslúžených v mesiaci (dátum, úmysel, milodar, kňaz) so súčtami. Vhodné na archiváciu.',
                $general,
                'umysly-print-general-month',
                'Zatiaľ nie sú žiadne odslúžené všeobecné úmysly.'
            );
    }

    /**
     * @param string $action AJAX action that creates the PDF.
     * @param string $prefix File name prefix, for the download.
     * @param string $title
     * @param string $hint
     * @param array{months:string[],default:string} $months
     * @param string $field_id
     * @param string $empty Shown instead of the form when there is no month.
     * @return string
     */
    private static function print_form($action, $prefix, $title, $hint, array $months, $field_id, $empty = '')
    {
        $output = '<form class="umysly-app__card umysly-print-form" data-umysly-print-form'
            . ' data-action="' . esc_attr($action) . '" data-file-prefix="' . esc_attr($prefix) . '">'
            . '<h3>' . esc_html($title) . '</h3>';

        if (empty($months['months'])) {
            return $output . '<p class="umysly-app__empty">' . esc_html($empty) . '</p></form>';
        }

        $output .= '<div class="umysly-admin__field">'
            . '<label for="' . esc_attr($field_id) . '">Mesiac</label>'
            . '<select id="' . esc_attr($field_id) . '" name="month">';
        foreach ($months['months'] as $month) {
            $output .= '<option value="' . esc_attr($month) . '"' . selected($month, $months['default'], false) . '>'
                . esc_html(Umysly_Schedule::month_label($month)) . '</option>';
        }

        return $output . '</select>'
            . '<small class="umysly-admin__hint">' . esc_html($hint) . '</small>'
            . '</div>'
            . '<p class="umysly-admin__form-error" role="alert" data-umysly-print-error hidden></p>'
            . '<div class="umysly-app__actions">'
            . '<button type="submit" class="umysly-admin__button is-primary">Stiahnuť PDF</button>'
            . '</div></form>';
    }

    /**
     * General intentions: the list with its filter, search and the add button.
     *
     * @param array<int, array<string, mixed>> $items From Umysly_General::all().
     * @param array{pending:int,served:int,all:int} $counts
     * @param string[] $names Suggested names for "who celebrated".
     * @return string
     */
    public static function general_section(array $items, array $counts, array $names)
    {
        $output = self::header('Všeobecné úmysly', 'Úmysly bez dátumu, ktoré čakajú, kým ich niekto odslúži.')
            . '<div class="umysly-general" data-umysly-general data-served-names="' . esc_attr((string) wp_json_encode(array_values($names))) . '">'
            . '<div class="umysly-general__controls">'
            . '<div class="umysly-general__tabs" role="group" aria-label="Filter úmyslov">';

        $tabs = array('all' => 'Všetky', 'pending' => 'Čakajúce', 'served' => 'Odslúžené');
        foreach ($tabs as $key => $label) {
            $output .= '<button type="button" class="umysly-general__tab" data-umysly-action="general-filter"'
                . ' data-filter="' . esc_attr($key) . '" aria-pressed="' . ('all' === $key ? 'true' : 'false') . '">'
                . esc_html($label) . ' <span class="umysly-general__count">' . (int) $counts[$key] . '</span></button>';
        }

        $output .= '</div>'
            . '<div class="umysly-general__search">'
            . '<label class="umysly-intentions__screen-reader-text" for="umysly-general-search">Vyhľadať úmysel</label>'
            . '<input type="search" id="umysly-general-search" data-umysly-general-search placeholder="Hľadať úmysel" autocomplete="off">'
            . '</div>'
            . '<label class="umysly-intentions__screen-reader-text" for="umysly-general-sort">Zoradiť úmysly</label>'
            . '<select id="umysly-general-sort" class="umysly-general__sort" data-umysly-general-sort>'
            . '<option value="newest">Najnovšie</option><option value="oldest">Najstaršie</option></select>'
            . '<button type="button" class="umysly-admin__button is-primary umysly-general__add" data-umysly-action="add-general">+ Pridať úmysel</button>'
            . '</div>';

        $output .= '<ul class="umysly-general__list">';
        foreach ($items as $item) {
            $output .= self::general_item($item);
        }
        $output .= '</ul>'
            . '<button type="button" class="umysly-admin__button umysly-general__more" data-umysly-action="general-more" data-umysly-general-more hidden></button>'
            . '<p class="umysly-general__empty" data-umysly-general-empty role="status" hidden></p>'
            . '</div>';

        return $output;
    }

    /**
     * @param array<string, mixed> $item
     * @return string
     */
    private static function general_item(array $item)
    {
        $served = null !== $item['served_date'];
        $meta = '<span>Zadané ' . esc_html(Umysly_Schedule::long_date($item['received_date'])) . '</span>';
        if (null !== $item['donation']) {
            $meta .= '<span>Milodar: ' . esc_html(Umysly_Schedule::format_donation($item['donation'])) . '</span>';
        }

        $output = '<li class="umysly-general__item' . ($served ? ' is-served' : '') . '" data-umysly-general-item'
            . ' data-general-id="' . (int) $item['id'] . '" data-rev="' . (int) $item['rev'] . '"'
            . ' data-status="' . ($served ? 'served' : 'pending') . '"'
            . ' data-intention="' . esc_attr($item['intention']) . '"'
            . ' data-donation="' . esc_attr((string) $item['donation']) . '"'
            . ' data-note="' . esc_attr($item['note']) . '"'
            . ' data-received="' . esc_attr($item['received_date']) . '"'
            . ' data-served-date="' . esc_attr((string) $item['served_date']) . '"'
            . ' data-served-by="' . esc_attr($item['served_by']) . '">'
            . '<div class="umysly-general__main">'
            . '<p class="umysly-general__text">' . esc_html($item['intention']) . '</p>'
            . '<p class="umysly-general__meta">' . $meta . '</p>';

        if ('' !== $item['note']) {
            $output .= '<p class="umysly-general__note"><span>Poznámka:</span> ' . esc_html($item['note']) . '</p>';
        }
        if ($served) {
            $output .= '<p class="umysly-general__served">Odslúžil: <strong>' . esc_html($item['served_by']) . '</strong> · '
                . esc_html(Umysly_Schedule::long_date($item['served_date'])) . '</p>';
        }

        $output .= '</div><div class="umysly-general__actions">'
            . ($served
                ? '<button type="button" class="umysly-admin__button" data-umysly-action="unserve-general">Vrátiť späť</button>'
                : '<button type="button" class="umysly-admin__button is-primary" data-umysly-action="serve-general">Odslúžiť</button>')
            . '<button type="button" class="umysly-admin__icon-button" data-umysly-action="edit-general" aria-label="Upraviť úmysel" title="Upraviť úmysel">'
            . '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M3 14.5V17h2.5L15 7.5 12.5 5 3 14.5zM16.7 5.8a.9.9 0 0 0 0-1.3l-1.2-1.2a.9.9 0 0 0-1.3 0l-1 1 2.5 2.5 1-1z" fill="currentColor"/></svg>'
            . '</button></div></li>';

        return $output;
    }

    /**
     * @param string $key
     * @return string
     */
    private static function icon($key)
    {
        $paths = array(
            'kalendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
            'vseobecne' => '<path d="M4 6.5h16M4 12h16M4 17.5h10"/>',
            'statistiky' => '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
            'tlac' => '<path d="M7 8V3.5h10V8M7 17H4.5v-7.5h15V17H17M7 14h10v6.5H7z"/>',
        );

        return '<svg class="umysly-app__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none"'
            . ' stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
            . ($paths[$key] ?? '') . '</svg>';
    }
}
