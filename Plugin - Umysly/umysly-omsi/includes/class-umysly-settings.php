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
            'types' => array('slávnosť', 'sviatok', 'spomienka', 'vlastné slávenie'),
            'retention_days' => 30,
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
     * @return string[]
     */
    public static function types()
    {
        $types = self::get()['types'];

        return is_array($types) ? array_values($types) : array();
    }

    /**
     * @return int
     */
    public static function retention_days()
    {
        return max(7, min(365, (int) self::get()['retention_days']));
    }

    /**
     * @param array<string, mixed> $input Raw form values.
     * @return array<string, mixed> Sanitised settings that were saved.
     */
    public static function update(array $input)
    {
        $types = array();
        $lines = preg_split('/\R/u', (string) ($input['types'] ?? ''));
        foreach (is_array($lines) ? $lines : array() as $line) {
            $type = Umysly_Validator::clean_text($line);
            if ('' === $type || Umysly_Validator::length($type) > Umysly_Validator::MAX_TYPE) {
                continue;
            }
            $types[Umysly_Validator::fold($type)] = $type;
        }

        $settings = array(
            'types' => array_slice(array_values($types), 0, 20),
            'retention_days' => max(7, min(365, (int) ($input['retention_days'] ?? 30))),
        );

        update_option(self::OPTION, $settings, false);

        return $settings;
    }
}
