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
     * Statistics. The figures come from the server as JSON; the page draws the cards, charts and tables in the browser.
     *
     * @param array{months:array,years:string[],default_year:string,general:array<string,mixed>} $stats
     * @param string $chart_src URL of the bundled Chart.js, loaded only when the section is opened.
     * @return string
     */
    public static function stats_section(array $stats, $chart_src)
    {
        $output = self::header('Štatistiky', 'Prehľad omší, úmyslov a milodarov za vybrané obdobie.')
            . '<div class="umysly-stats" data-umysly-stats data-chart-src="' . esc_url($chart_src) . '"'
            . ' data-stats="' . esc_attr((string) wp_json_encode(self::stats_payload($stats))) . '">'
            . '<div class="umysly-stats__toolbar"><label for="umysly-stats-period">Obdobie</label>'
            . '<select id="umysly-stats-period" data-umysly-stats-period>'
            . '<option value="all"' . selected('all', $stats['default_year'], false) . '>Všetky roky</option>';

        foreach (array_reverse($stats['years']) as $year) {
            $output .= '<option value="' . esc_attr($year) . '"' . selected($year, $stats['default_year'], false) . '>' . esc_html($year) . '</option>';
        }
        $output .= '</select></div>';

        $cards = array(
            'masses' => 'Omše',
            'fill' => 'Obsadenosť úmyslov',
            'donations' => 'Milodary z omší',
            'incomplete' => 'Neúplné mesiace',
            'pending' => 'Čakajúce všeobecné úmysly',
            'served' => 'Odslúžené všeobecné úmysly',
        );
        $output .= '<div class="umysly-stats__cards">';
        foreach ($cards as $key => $label) {
            $output .= '<div class="umysly-stats__card">'
                . '<span class="umysly-stats__label">' . esc_html($label) . '</span>'
                . '<strong class="umysly-stats__value" data-stat="' . esc_attr($key) . '">–</strong>'
                . '<span class="umysly-stats__note" data-stat-note="' . esc_attr($key) . '"></span></div>';
        }
        $output .= '</div><div class="umysly-stats__charts">';

        $charts = array(
            'masses' => 'Omše a úmysly po mesiacoch',
            'fill' => 'Obsadenosť úmyslov po mesiacoch (%)',
            'donations' => 'Milodary po mesiacoch (€)',
            'general' => 'Odslúžené všeobecné úmysly po mesiacoch',
        );
        foreach ($charts as $key => $label) {
            $output .= '<section class="umysly-stats__panel">'
                . '<h3>' . esc_html($label) . '</h3>'
                . '<div class="umysly-stats__canvas"><canvas data-chart="' . esc_attr($key) . '" role="img" aria-label="' . esc_attr($label) . '"></canvas></div>'
                . '</section>';
        }

        return $output . '</div><div class="umysly-stats__tables">'
            . '<section class="umysly-stats__panel"><h3>Prehľad po mesiacoch</h3>'
            . '<div class="umysly-stats__table-wrap"><table class="umysly-stats__table"><thead><tr>'
            . '<th scope="col">Mesiac</th><th scope="col">Omše</th><th scope="col">S úmyslom</th><th scope="col">Obsadenosť</th>'
            . '<th scope="col">Milodary</th><th scope="col">Odslúžené všeobecné</th>'
            . '</tr></thead><tbody data-umysly-stats-rows></tbody><tfoot data-umysly-stats-total></tfoot></table></div></section>'
            . '<section class="umysly-stats__panel"><h3>Top 10 mesiacov podľa milodarov</h3>'
            . '<div class="umysly-stats__table-wrap"><table class="umysly-stats__table"><thead><tr>'
            . '<th scope="col">#</th><th scope="col">Mesiac</th><th scope="col">Milodary</th>'
            . '</tr></thead><tbody data-umysly-stats-top></tbody></table></div></section>'
            . '<section class="umysly-stats__panel"><h3>Mesiace s chýbajúcimi úmyslami</h3>'
            . '<ul class="umysly-stats__list" data-umysly-stats-incomplete></ul></section>'
            . '</div></div>';
    }

    /**
     * The part of the figures that the browser needs; also sent after every change so the statistics stay current.
     *
     * @param array{months:array,years:string[],default_year:string,general:array<string,mixed>} $stats
     * @return array<string, mixed>
     */
    public static function stats_payload(array $stats)
    {
        return array('months' => $stats['months'], 'years' => $stats['years'], 'general' => $stats['general']);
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
