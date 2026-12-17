<?php

/**
 * Plugin settings stored in a single option.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Settings')) {
    return;
}

class Umysly_Settings
{
    const OPTION = 'umysly_settings';

    /**
     * @return array<string, mixed>
     */
    public static function defaults()
    {
        return array(
            'retention_days' => 30,
            'show_previous_days' => true,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function get()
    {
        $stored = get_option(self::OPTION, array());

        return array_merge(self::defaults(), is_array($stored) ? $stored : array());
    }

    /**
     * @return int
     */
    public static function retention_days()
    {
        return max(7, min(365, (int) self::get()['retention_days']));
    }

    /**
     * @return bool
     */
    public static function show_previous_days()
    {
        return ! empty(self::get()['show_previous_days']);
    }

    /**
     * @param array<string, mixed> $input Raw form values.
     * @return array<string, mixed> Sanitised settings that were saved.
     */
    public static function update(array $input)
    {
        $settings = array(
            'retention_days' => max(7, min(365, (int) ($input['retention_days'] ?? 30))),
            'show_previous_days' => ! empty($input['show_previous_days']),
        );

        update_option(self::OPTION, $settings, false);

        return $settings;
    }
}
