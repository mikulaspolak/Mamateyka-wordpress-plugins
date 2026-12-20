<?php

/**
 * Uninstall routine for Rozpis svätých omší.
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('rozpis_omsi_plugin_version');
delete_option('rozpis_omsi_status');
delete_option('rozpis_omsi_events_fetch_lock');

global $wpdb;
$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '_transient_rozpis_omsi_events_%'
        OR option_name LIKE '_transient_timeout_rozpis_omsi_events_%'
        OR option_name LIKE '_transient_rozpis_omsi_photo_data_%'
        OR option_name LIKE '_transient_timeout_rozpis_omsi_photo_data_%'"
);
