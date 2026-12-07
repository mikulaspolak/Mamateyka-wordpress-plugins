<?php

/**
 * Uninstall routine for Úmysly svätých omší.
 *
 * Runs only when the plugin is deleted in the WordPress admin. The Mass data (days, Masses,
 * backups) and the settings are always kept so that they cannot be lost by accident; drop the
 * umysly_* tables and options manually if they are really no longer needed.
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('umysly_daily_maintenance');
