<?php

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Oznamy_Load_Health')) {
    return;
}

class Oznamy_Load_Health
{
    const OPTION_KEY = 'oznamy_load_issues';
    const SEVERITY_ERROR = 'error';
    const SEVERITY_NOTICE = 'notice';

    /**
     * Error codes meaning "the Drive folder is empty / the Google Doc is missing".
     * This is an expected state, so it is reported only on the plugin's own admin page.
     */
    const MISSING_CONTENT_CODES = array(
        'oznamy_no_doc',
        'oznamy_empty_doc',
        'oznamy_no_subfolder',
        'oznamy_no_future_subfolder',
    );

    private static function sources()
    {
        return array(
            'announcements' => __('Aktuálne farské oznamy', 'oznamy-gdocs'),
            'announcement_versions' => __('Verzie farských oznamov', 'oznamy-gdocs'),
            'future_announcements' => __('Budúce farské oznamy', 'oznamy-gdocs'),
            'archive_index' => __('Archív oznamov', 'oznamy-gdocs'),
            'archive_announcements' => __('Oznamy v archíve', 'oznamy-gdocs'),
            'intentions' => __('Úmysly svätých omší', 'oznamy-gdocs'),
            'images' => __('Obrázky pri aktuálnych oznamoch', 'oznamy-gdocs'),
            'future_images' => __('Obrázky pri budúcich oznamoch', 'oznamy-gdocs'),
            'archive_images' => __('Obrázky v archíve', 'oznamy-gdocs'),
        );
    }

    public static function record_issue($source, $message, $severity = self::SEVERITY_ERROR)
    {
        $sources = self::sources();
        if (! isset($sources[$source])) {
            return;
        }

        $issues = get_option(self::OPTION_KEY, array());
        if (! is_array($issues)) {
            $issues = array();
        }

        $message = sanitize_text_field((string) $message);
        if ('' === $message) {
            $message = __('Obsah sa nepodarilo načítať alebo overiť.', 'oznamy-gdocs');
        }

        $severity = self::SEVERITY_NOTICE === $severity ? self::SEVERITY_NOTICE : self::SEVERITY_ERROR;

        if (
            isset($issues[$source]['message'])
            && $issues[$source]['message'] === $message
            && self::issue_severity($issues[$source]) === $severity
        ) {
            return;
        }

        $issues[$source] = array(
            'message' => $message,
            'severity' => $severity,
            'timestamp' => time(),
        );
        update_option(self::OPTION_KEY, $issues, false);
    }

    /**
     * Record an informational notice (shown only on the plugin's admin page).
     */
    public static function record_notice($source, $message)
    {
        self::record_issue($source, $message, self::SEVERITY_NOTICE);
    }

    /**
     * Record a WP_Error, classifying a missing folder content / Google Doc as a notice.
     *
     * @param string   $source
     * @param WP_Error $error
     */
    public static function record_wp_error($source, $error)
    {
        $severity = self::is_missing_content_error($error) ? self::SEVERITY_NOTICE : self::SEVERITY_ERROR;
        self::record_issue($source, is_wp_error($error) ? $error->get_error_message() : '', $severity);
    }

    /**
     * Whether the error only says that the Drive folder is empty or the Google Doc is missing.
     * A wrapped error can expose the original code through the 'cause' error data.
     */
    public static function is_missing_content_error($error)
    {
        if (! is_wp_error($error)) {
            return false;
        }

        $data = $error->get_error_data();
        $code = is_array($data) && isset($data['cause']) ? (string) $data['cause'] : (string) $error->get_error_code();

        return in_array($code, self::MISSING_CONTENT_CODES, true);
    }

    /**
     * Reclassify issues stored before severities existed (their messages are all that is known).
     */
    public static function migrate_legacy_issues()
    {
        $issues = get_option(self::OPTION_KEY, array());
        if (! is_array($issues) || empty($issues)) {
            return;
        }

        $pattern = '/sa nenašiel Google Doc|nenašiel dokument|neobsahuje žiadny publikovateľný text|nenašiel použiteľný nedeľný oznam|Nenašiel sa žiadny zodpovedajúci podpriečinok|sa v koreňovom priečinku nenašiel/u';
        foreach ($issues as $source => $issue) {
            if (! is_array($issue) || isset($issue['severity'])) {
                continue;
            }
            $is_missing = 1 === preg_match($pattern, (string) ($issue['message'] ?? ''));
            $issues[$source]['severity'] = $is_missing ? self::SEVERITY_NOTICE : self::SEVERITY_ERROR;
        }

        update_option(self::OPTION_KEY, $issues, false);
    }

    private static function issue_severity($issue)
    {
        return is_array($issue) && self::SEVERITY_NOTICE === ($issue['severity'] ?? '')
            ? self::SEVERITY_NOTICE
            : self::SEVERITY_ERROR;
    }

    /**
     * @return array<string, array> Stored issues of the given severity, keyed by source.
     */
    private static function get_issues_by_severity($severity)
    {
        $issues = get_option(self::OPTION_KEY, array());
        if (! is_array($issues)) {
            return array();
        }

        $sources = self::sources();
        return array_filter($issues, static function ($issue, $source) use ($sources, $severity) {
            return isset($sources[$source]) && is_array($issue) && self::issue_severity($issue) === $severity;
        }, ARRAY_FILTER_USE_BOTH);
    }

    public static function resolve_issue($source)
    {
        $sources = self::sources();
        if (! isset($sources[$source])) {
            return;
        }

        $issues = get_option(self::OPTION_KEY, array());
        if (! is_array($issues) || ! isset($issues[$source])) {
            return;
        }

        unset($issues[$source]);
        if (empty($issues)) {
            delete_option(self::OPTION_KEY);
        } else {
            update_option(self::OPTION_KEY, $issues, false);
        }
    }

    /**
     * Global admin notice (every admin screen). Shows real errors only; an empty folder or
     * a missing Google Doc is shown on the plugin's own page via render_plugin_page_notices().
     */
    public static function render_admin_notice()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $issues = self::get_issues_by_severity(self::SEVERITY_ERROR);
        if (empty($issues)) {
            return;
        }

        ?>
        <div class="notice notice-warning">
            <p><strong><?php esc_html_e('Farské oznamy: pri načítaní alebo kontrole obsahu sa zistil problém.', 'oznamy-gdocs'); ?></strong></p>
            <?php self::render_issue_list($issues); ?>
            <p>
                <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=oznamy-gdocs')); ?>">
                    <?php esc_html_e('Otvoriť nastavenia a diagnostiku pluginu', 'oznamy-gdocs'); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Informational notices (empty folder, missing Google Doc) for the plugin's admin page only.
     */
    public static function render_plugin_page_notices()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $issues = self::get_issues_by_severity(self::SEVERITY_NOTICE);
        if (empty($issues)) {
            return;
        }

        ?>
        <div class="notice notice-info inline">
            <p>
                <strong><?php esc_html_e('Na Google Drive chýba alebo je prázdny niektorý obsah.', 'oznamy-gdocs'); ?></strong>
                <?php esc_html_e('Nejde o chybu pluginu. Upozornenie zmizne po doplnení obsahu a obnovení.', 'oznamy-gdocs'); ?>
            </p>
            <?php self::render_issue_list($issues); ?>
        </div>
        <?php
    }

    private static function render_issue_list($issues)
    {
        $sources = self::sources();
        ?>
        <ul>
            <?php foreach ($issues as $source => $issue) : ?>
                <li>
                    <strong><?php echo esc_html($sources[$source]); ?>:</strong>
                    <?php echo esc_html((string) ($issue['message'] ?? '')); ?>
                    <?php if (! empty($issue['timestamp'])) : ?>
                        <span><?php
                            printf(
                                /* translators: %s: dátum a čas zistenia problému */
                                esc_html__('(zistené %s)', 'oznamy-gdocs'),
                                esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), absint($issue['timestamp'])))
                            );
                        ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
    }
}
