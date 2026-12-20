<?php

/**
 * Plugin Name: Úmysly svätých omší
 * Description: Úmysly svätých omší a liturgický kalendár farnosti uložené v databáze. Verejný výpis a heslom chránená správa cez shortcody.
 * Version:     1.23.0
 * Requires at least: 5.9
 * Requires PHP: 8.0
 * Author:      Mikulas Polak
 * License:     Proprietary - All rights reserved
 * Text Domain: umysly-omsi
 *
 * Changelog:
 *   1.23.0 - Release package generated.
 *   1.22.0 - Release package generated.
 *   1.21.0 - Release package generated.
 *   1.20.0 - Release package generated.
 *   1.19.0 - Release package generated.
 *   1.18.0 - Release package generated.
 *   1.17.0 - Release package generated.
 *   1.16.0 - Release package generated.
 *   1.15.0 - Release package generated.
 *   1.14.0 - Release package generated.
 *   1.13.0 - Release package generated.
 *   1.12.0 - Release package generated.
 *   1.11.0 - Release package generated.
 *   1.10.0 - Release package generated.
 *   1.9.0 - Release package generated.
 *   1.8.0 - Release package generated.
 *   1.7.0 - Release package generated.
 *   1.6.0 - Release package generated.
 *   1.5.0 - Release package generated.
 *   1.4.0 - Release package generated.
 *   1.3.0 - Release package generated.
 *   1.2.0 - Release package generated.
 *   1.1.0 - Release package generated.
 *   1.0.0 - First release: database based Mass intentions, CSV import / export, snapshots, [umysly-svatych-omsi-nove] and [umysly-svatych-omsi-admin].
 */

if (! defined('ABSPATH')) {
    exit;
}

define('UMYSLY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('UMYSLY_PLUGIN_URL', plugin_dir_url(__FILE__));
define('UMYSLY_VERSION', '1.23.0');
define('UMYSLY_DB_VERSION', '1.23.0');
define('UMYSLY_CRON_HOOK', 'umysly_daily_maintenance');

foreach (
    array(
        'validator', 'schedule', 'csv', 'general-csv', 'import', 'settings', 'db', 'snapshots', 'stats',
        'cache', 'renderer', 'public', 'pdf', 'print', 'print-general', 'general', 'admin-views', 'admin-frontend',
    ) as $umysly_part
) {
    require_once UMYSLY_PLUGIN_DIR . 'includes/class-umysly-' . $umysly_part . '.php';
}
unset($umysly_part);

register_activation_hook(__FILE__, 'umysly_activate');
register_deactivation_hook(__FILE__, 'umysly_deactivate');

function umysly_activate()
{
    umysly_upgrade();
}

function umysly_deactivate()
{
    wp_clear_scheduled_hook(UMYSLY_CRON_HOOK);
}

/**
 * Create or upgrade the tables when the stored schema is older than this code. Replacing the plugin
 * files does not run the activation hook, so every request checks the stored version.
 */
function umysly_upgrade()
{
    Umysly_DB::install();
    update_option('umysly_db_version', UMYSLY_DB_VERSION, false);
}

add_action('plugins_loaded', function () {
    if (version_compare((string) get_option('umysly_db_version', '0.0.0'), UMYSLY_DB_VERSION, '<')) {
        umysly_upgrade();
    }
});

add_action('init', function () {
    if (! wp_next_scheduled(UMYSLY_CRON_HOOK)) {
        $first_run = new DateTimeImmutable('tomorrow 00:05', wp_timezone());
        wp_schedule_event($first_run->getTimestamp(), 'daily', UMYSLY_CRON_HOOK);
    }
});

// Nightly: back up when something changed, drop expired backups, refresh month-based page caches.
add_action(UMYSLY_CRON_HOOK, function () {
    Umysly_Snapshots::create(Umysly_Snapshots::KIND_DAILY, 'Denná záloha', true);
    Umysly_Snapshots::prune();
    Umysly_Cache::purge();
});

add_shortcode('umysly-svatych-omsi-nove', array('Umysly_Public', 'render_shortcode'));
add_shortcode('umysly-svatych-omsi-admin', array('Umysly_Admin_Frontend', 'render_shortcode'));
Umysly_Admin_Frontend::register_ajax();

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('umysly-public', UMYSLY_PLUGIN_URL . 'assets/public.css', array(), UMYSLY_VERSION);
    wp_register_style('umysly-admin', UMYSLY_PLUGIN_URL . 'assets/admin.css', array('umysly-public'), UMYSLY_VERSION);
    wp_register_style('umysly-stats', UMYSLY_PLUGIN_URL . 'assets/stats.css', array('umysly-admin'), UMYSLY_VERSION);
    wp_register_style('umysly-gate', UMYSLY_PLUGIN_URL . 'assets/gate.css', array(), UMYSLY_VERSION);
    wp_register_script('umysly-public', UMYSLY_PLUGIN_URL . 'assets/public.js', array(), UMYSLY_VERSION, true);
    wp_register_script('umysly-stats', UMYSLY_PLUGIN_URL . 'assets/stats.js', array(), UMYSLY_VERSION, true);
    wp_register_script('umysly-admin', UMYSLY_PLUGIN_URL . 'assets/admin.js', array('umysly-public', 'umysly-stats'), UMYSLY_VERSION, true);
});

// Password form styling and the admin stylesheet in <head> of the admin page (runs after the registration above).
Umysly_Admin_Frontend::register_gate();

if (is_admin()) {
    require_once UMYSLY_PLUGIN_DIR . 'admin/class-umysly-admin-pages.php';
    Umysly_Admin_Pages::init();
}
