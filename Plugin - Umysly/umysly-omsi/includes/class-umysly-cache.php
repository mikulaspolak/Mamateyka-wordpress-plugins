<?php

/**
 * Page-cache invalidation after data changes.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Cache')) {
    return;
}

class Umysly_Cache
{
    const SHORTCODES = array('umysly-svatych-omsi-nove', 'umysly-svatych-omsi-admin');

    /**
     * Drop cached copies of pages that show the public list. Does nothing without WP Super Cache.
     *
     * @return void
     */
    public static function purge()
    {
        do_action('umysly_data_changed');

        if (! function_exists('wpsc_delete_url_cache')) {
            return;
        }

        global $wpdb;

        $ids = array();
        foreach (self::SHORTCODES as $shortcode) {
            $like = '%' . $wpdb->esc_like('[' . $shortcode) . '%';
            // Page builders such as Breakdance keep shortcodes in post meta, not in post_content.
            $found = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_status = %s AND post_content LIKE %s
                     UNION
                     SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
                     WHERE p.post_status = %s AND m.meta_value LIKE %s",
                    'publish',
                    $like,
                    'publish',
                    $like
                )
            );
            $ids = array_merge($ids, (array) $found);
        }

        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $url = get_permalink($id);
            if ($url) {
                wpsc_delete_url_cache($url);
            }
        }
    }
}
