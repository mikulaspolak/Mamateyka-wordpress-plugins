<?php

/**
 * [umysly-svatych-omsi-nove] - read-only public list of Mass intentions.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Public')) {
    return;
}

class Umysly_Public
{
    /**
     * @param array<string, string>|string $atts
     * @return string
     */
    public static function render_shortcode($atts)
    {
        if (! empty($atts)) {
            return '<div class="umysly-intentions umysly-intentions--error">'
                . esc_html('Tento shortcode nepodporuje atribúty. Použite ho bez parametrov.')
                . '</div>';
        }

        $today = wp_date('Y-m-d');
        $months = Umysly_Schedule::public_months(Umysly_Schedule::by_month(Umysly_DB::get_days()), $today, true);

        if (empty($months)) {
            return '<div class="umysly-intentions umysly-intentions--empty">'
                . esc_html('Momentálne nie sú zverejnené úmysly omší pre tento ani budúce mesiace.')
                . '</div>';
        }

        wp_enqueue_script('umysly-public');

        return Umysly_Renderer::widget($months, array(
            'mode' => 'public',
            'today' => $today,
            'show_previous_days' => Umysly_Settings::show_previous_days(),
        ));
    }
}
