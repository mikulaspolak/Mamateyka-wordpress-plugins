<?php

/**
 * [umysly-svatych-omsi-admin] - editing of Masses and days on a password protected page.
 *
 * Access rule: the shortcode and every AJAX request require a WordPress page that is protected by a
 * page password and unlocked in the visitor's browser. Requests also carry a nonce bound to that page
 * and to the unlock cookie.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Admin_Frontend')) {
    return;
}

class Umysly_Admin_Frontend
{
    const PAGES_OPTION = 'umysly_admin_pages';

    /**
     * @param array<string, string>|string $atts
     * @return string
     */
    public static function render_shortcode($atts)
    {
        if (! empty($atts)) {
            return self::notice('Tento shortcode nepodporuje atribúty. Použite ho bez parametrov.');
        }

        $page_id = (int) get_queried_object_id();
        $post = get_post($page_id);
        if (! ($post instanceof WP_Post) || 'page' !== $post->post_type) {
            return self::notice('Správa úmyslov funguje iba na stránke WordPressu.');
        }
        if ('' === $post->post_password) {
            return self::notice('Táto stránka musí byť chránená heslom. Nastavte jej heslo vo WordPresse (Viditeľnosť → Chránené heslom).');
        }
        if (post_password_required($post)) {
            return self::notice('Stránku najprv odomknite jej heslom.');
        }

        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        if (! headers_sent()) {
            nocache_headers();
        }

        self::remember_page($page_id);
        wp_enqueue_style('umysly-admin');
        wp_enqueue_script('umysly-public');
        wp_enqueue_script('umysly-admin');

        $today = wp_date('Y-m-d');
        $months = Umysly_Schedule::by_month(Umysly_DB::get_days());
        if (empty($months)) {
            return self::notice('Databáza je zatiaľ prázdna. Importujte súbor CSV v administrácii WordPressu (Úmysly omší → Import / Export).');
        }

        $types = Umysly_Settings::types();
        $output = '<div class="umysly-admin" data-umysly-admin'
            . ' data-ajax-url="' . esc_url(admin_url('admin-ajax.php')) . '"'
            . ' data-nonce="' . esc_attr(wp_create_nonce(self::nonce_action($page_id))) . '"'
            . ' data-page-id="' . (int) $page_id . '"'
            . ' data-types="' . esc_attr(wp_json_encode($types)) . '">'
            . Umysly_Renderer::widget($months, array('mode' => 'admin', 'today' => $today))
            . '<details class="umysly-admin__changes" data-umysly-changes>'
            . self::changes_html()
            . '</details>'
            . '<dialog class="umysly-admin__dialog" data-umysly-dialog aria-labelledby="umysly-dialog-title"></dialog>'
            . '<div class="umysly-admin__toast" data-umysly-toast role="status" aria-live="polite" hidden></div>'
            . '</div>';

        return $output;
    }

    /**
     * Hooks that style the password form of the admin page like the "Príprava farských oznamov" page.
     *
     * @return void
     */
    public static function register_gate()
    {
        add_filter('the_password_form', array(__CLASS__, 'password_form'), 10, 2);
        add_filter('body_class', array(__CLASS__, 'body_class'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_page_styles'), 20);
    }

    /**
     * @param string $output Default WordPress form.
     * @param WP_Post|int|null $post
     * @return string
     */
    public static function password_form($output, $post = null)
    {
        $post = get_post($post);
        if (! ($post instanceof WP_Post) || ! self::is_admin_page($post)) {
            return $output;
        }

        $field_id = 'pwbox-' . (int) $post->ID;
        $action = esc_url(site_url('wp-login.php?action=postpass', 'login_post'));
        // A password cookie that still fails the check means the visitor typed a wrong password.
        $wrong = isset($_COOKIE['wp-postpass_' . COOKIEHASH]);

        return '<section class="umysly-password-gate">'
            . '<div class="umysly-password-gate__content">'
            . '<div class="umysly-password-gate__copy">'
            . '<p class="umysly-password-gate__eyebrow">ÚMYSLY SVÄTÝCH OMŠÍ</p>'
            . '<h1>Správa úmyslov svätých omší</h1>'
            . '<p>Táto stránka je chránená heslom. Zadajte heslo a zobrazí sa správa úmyslov svätých omší.</p>'
            . '</div>'
            . '<div class="umysly-password-gate__form-panel">'
            . '<form class="umysly-password-gate__form" action="' . $action . '" method="post">'
            . '<label for="' . esc_attr($field_id) . '">Heslo</label>'
            . '<input name="post_password" id="' . esc_attr($field_id) . '" type="password" required'
            . ' autocomplete="current-password" placeholder="Zadajte heslo"' . ($wrong ? ' aria-invalid="true"' : '') . '>'
            . ($wrong ? '<p class="umysly-password-gate__error" role="alert">Heslo nie je správne. Skúste to znova.</p>' : '')
            . '<button type="submit">Zobraziť správu</button>'
            . '</form></div></div></section>';
    }

    /**
     * @param string[] $classes
     * @return string[]
     */
    public static function body_class(array $classes)
    {
        $post = self::locked_admin_page();
        if (null !== $post) {
            $classes[] = 'umysly-password-page';
        }

        return $classes;
    }

    /**
     * @return void
     */
    public static function enqueue_page_styles()
    {
        $post = self::locked_admin_page();
        if (null !== $post) {
            wp_enqueue_style('umysly-gate');
        }

        $current = is_page() ? get_queried_object() : null;
        if ($current instanceof WP_Post && '' !== $current->post_password && self::is_admin_page($current)) {
            wp_enqueue_style('umysly-admin');
        }
    }

    /**
     * @return WP_Post|null The current page when it is the admin page and still locked.
     */
    private static function locked_admin_page()
    {
        if (! is_page()) {
            return null;
        }

        $post = get_queried_object();
        if (! ($post instanceof WP_Post) || '' === $post->post_password || ! post_password_required($post) || ! self::is_admin_page($post)) {
            return null;
        }

        return $post;
    }

    /**
     * Whether a page is meant to show the admin shortcode. Page builders may keep shortcodes outside
     * post_content, so the page slug, a page that already rendered the shortcode and builder data count too.
     *
     * @param WP_Post $post
     * @return bool
     */
    private static function is_admin_page(WP_Post $post)
    {
        if ('page' !== $post->post_type) {
            return false;
        }

        $found = 'umysly-svatych-omsi-admin' === $post->post_name
            || in_array((int) $post->ID, array_map('intval', (array) get_option(self::PAGES_OPTION, array())), true)
            || has_shortcode($post->post_content, 'umysly-svatych-omsi-admin');

        if (! $found) {
            foreach (array('_breakdance_data', 'breakdance_data') as $key) {
                $data = get_post_meta($post->ID, $key, true);
                if (is_string($data) && false !== strpos($data, '[umysly-svatych-omsi-admin')) {
                    $found = true;
                    break;
                }
            }
        }

        return (bool) apply_filters('umysly_is_admin_page', $found, $post);
    }

    /**
     * @return void
     */
    public static function register_ajax()
    {
        foreach (array('save_mass', 'delete_mass', 'save_day', 'undo') as $operation) {
            add_action('wp_ajax_umysly_admin_' . $operation, array(__CLASS__, 'ajax_' . $operation));
            add_action('wp_ajax_nopriv_umysly_admin_' . $operation, array(__CLASS__, 'ajax_' . $operation));
        }
    }

    /**
     * @return void
     */
    public static function ajax_save_mass()
    {
        self::guard();

        // The priest is a hidden value that this UI never shows or changes.
        $validated = Umysly_Validator::validate_mass(array(
            'time' => self::post('time'),
            'intention' => self::post('intention'),
            'donation' => self::post('donation'),
            'priest' => '',
        ));
        if (! empty($validated['errors'])) {
            self::fail('Skontrolujte zvýraznené polia.', 422, $validated['errors']);
        }
        $values = $validated['values'];

        $mass_id = absint(self::post('mass_id'));
        $rev = self::post('rev');
        $rev = '' === $rev ? null : absint($rev);

        Umysly_Snapshots::ensure_daily();

        if ($mass_id > 0) {
            $before = Umysly_DB::get_mass($mass_id);
            if (null === $before) {
                self::fail('Táto omša už neexistuje. Obnovte stránku.', 404);
            }
            $values['priest'] = $before['priest'];
            if (Umysly_Import::mass_values($before) === Umysly_Import::mass_values($values)) {
                self::respond($before['date'], 'Bez zmeny.', 0);
            }

            $after = Umysly_DB::update_mass($mass_id, $values, $rev);
            if (is_wp_error($after)) {
                self::fail_from_error($after);
            }
            $log_id = Umysly_Changelog::log(
                Umysly_Changelog::ACTION_MASS_EDIT,
                'Upravená omša ' . Umysly_Changelog::describe_mass($after),
                self::snapshot_mass($before),
                self::snapshot_mass($after)
            );
            $message = 'Omša uložená.';
        } else {
            $date = Umysly_Validator::normalize_date(self::post('date'));
            if (null === $date) {
                self::fail('Neplatný dátum.', 400);
            }
            $after = Umysly_DB::add_mass($date, $values);
            if (is_wp_error($after)) {
                self::fail_from_error($after);
            }
            $log_id = Umysly_Changelog::log(
                Umysly_Changelog::ACTION_MASS_ADD,
                'Pridaná omša ' . Umysly_Changelog::describe_mass($after),
                null,
                self::snapshot_mass($after)
            );
            $message = 'Omša pridaná.';
        }

        self::respond($after['date'], $message, $log_id);
    }

    /**
     * @return void
     */
    public static function ajax_delete_mass()
    {
        self::guard();

        $mass_id = absint(self::post('mass_id'));
        $rev = self::post('rev');

        Umysly_Snapshots::ensure_daily();

        $deleted = Umysly_DB::delete_mass($mass_id, '' === $rev ? null : absint($rev));
        if (is_wp_error($deleted)) {
            self::fail_from_error($deleted);
        }

        $log_id = Umysly_Changelog::log(
            Umysly_Changelog::ACTION_MASS_DELETE,
            'Zmazaná omša ' . Umysly_Changelog::describe_mass($deleted),
            self::snapshot_mass($deleted),
            null
        );

        self::respond($deleted['date'], 'Omša zmazaná.', $log_id);
    }

    /**
     * @return void
     */
    public static function ajax_save_day()
    {
        self::guard();

        $date = Umysly_Validator::normalize_date(self::post('date'));
        if (null === $date) {
            self::fail('Neplatný dátum.', 400);
        }

        $validated = Umysly_Validator::validate_day(array(
            'day_name' => self::post('day_name'),
            'type' => self::post('type'),
            'name' => self::post('name'),
        ));
        if (! empty($validated['errors'])) {
            self::fail('Skontrolujte zvýraznené polia.', 422, $validated['errors']);
        }

        $before = Umysly_DB::get_day($date);
        if (null === $before) {
            self::fail('Tento deň v databáze neexistuje.', 404);
        }
        if (Umysly_Import::day_attributes($before) === $validated['values']) {
            self::respond($date, 'Bez zmeny.', 0);
        }

        Umysly_Snapshots::ensure_daily();

        $rev = self::post('rev');
        $after = Umysly_DB::update_day($date, $validated['values'], '' === $rev ? null : absint($rev));
        if (is_wp_error($after)) {
            self::fail_from_error($after);
        }

        $log_id = Umysly_Changelog::log(
            Umysly_Changelog::ACTION_DAY_EDIT,
            'Upravený deň ' . Umysly_Schedule::long_date($date),
            self::snapshot_day($before),
            self::snapshot_day($after)
        );

        self::respond($date, 'Deň uložený.', $log_id);
    }

    /**
     * @return void
     */
    public static function ajax_undo()
    {
        self::guard();

        $result = Umysly_Changelog::undo(absint(self::post('change_id')));
        if (is_wp_error($result)) {
            self::fail_from_error($result);
        }

        if ('' === $result['date']) {
            Umysly_Cache::purge();
            wp_send_json_success(array('message' => $result['summary'], 'changes_html' => self::changes_html()));
        }

        self::respond($result['date'], $result['summary'], 0);
    }

    /**
     * @param int $page_id
     * @return string
     */
    private static function nonce_action($page_id)
    {
        $cookie = 'wp-postpass_' . COOKIEHASH;
        $session = isset($_COOKIE[$cookie]) ? substr(hash('sha256', (string) $_COOKIE[$cookie]), 0, 16) : '';

        return 'umysly_admin_' . (int) $page_id . '_' . $session;
    }

    /**
     * Whether the page is one that rendered the admin shortcode, is password protected and is unlocked now.
     *
     * @param int $page_id
     * @return bool
     */
    private static function is_page_unlocked($page_id)
    {
        $post = get_post($page_id);
        if (
            ! ($post instanceof WP_Post)
            || 'page' !== $post->post_type
            || 'publish' !== $post->post_status
            || '' === $post->post_password
            || ! in_array((int) $page_id, array_map('intval', (array) get_option(self::PAGES_OPTION, array())), true)
        ) {
            return false;
        }

        return ! post_password_required($post);
    }

    /**
     * Remember pages that displayed the shortcode while unlocked. Page builders may keep shortcodes outside
     * post_content, so the page is registered when the shortcode actually runs instead of scanning content.
     *
     * @param int $page_id
     * @return void
     */
    private static function remember_page($page_id)
    {
        $pages = array_map('intval', (array) get_option(self::PAGES_OPTION, array()));
        if (in_array($page_id, $pages, true)) {
            return;
        }

        $pages[] = $page_id;
        update_option(self::PAGES_OPTION, array_slice($pages, -20), false);
    }

    /**
     * @return void
     */
    private static function guard()
    {
        $page_id = absint(self::post('page_id'));
        $nonce = self::post('nonce');
        if ('' === $nonce || ! wp_verify_nonce($nonce, self::nonce_action($page_id))) {
            self::fail('Relácia vypršala. Obnovte stránku a skúste to znova.', 403);
        }
        if (! self::is_page_unlocked($page_id)) {
            self::fail('Stránka už nie je odomknutá. Obnovte ju a zadajte heslo.', 403);
        }
    }

    /**
     * @param string $key
     * @return string
     */
    private static function post($key)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
        return isset($_POST[$key]) && is_scalar($_POST[$key]) ? (string) wp_unslash($_POST[$key]) : '';
    }

    /**
     * @param string $message
     * @param int $status
     * @param array<string, string> $fields
     * @return void
     */
    private static function fail($message, $status, array $fields = array())
    {
        wp_send_json_error(array('message' => $message, 'fields' => (object) $fields), $status);
    }

    /**
     * @param WP_Error $error
     * @return void
     */
    private static function fail_from_error(WP_Error $error)
    {
        $codes = array('conflict' => 409, 'missing' => 404, 'no_day' => 404, 'gone' => 409, 'changed' => 409, 'exists' => 409, 'done' => 409, 'duplicate' => 422);
        $code = $error->get_error_code();
        $fields = 'duplicate' === $code ? array('time' => $error->get_error_message()) : array();

        self::fail($error->get_error_message(), $codes[$code] ?? 500, $fields);
    }

    /**
     * Refresh the affected month and answer the browser.
     *
     * @param string $date
     * @param string $message
     * @param int $log_id
     * @return void
     */
    private static function respond($date, $message, $log_id)
    {
        Umysly_Cache::purge();

        $month = substr($date, 0, 7);
        $first = $month . '-01';
        $last = (new DateTimeImmutable($first))->format('Y-m-t');
        $days = Umysly_DB::get_days($first, $last);

        wp_send_json_success(array(
            'message' => $message,
            'month' => $month,
            'date' => $date,
            'panel_html' => Umysly_Renderer::month_panel($month, $days, array('mode' => 'admin', 'today' => wp_date('Y-m-d')), false),
            'changes_html' => self::changes_html(),
            'undo_id' => (int) $log_id,
        ));
    }

    /**
     * @return string Inner markup of the "recent changes" section.
     */
    private static function changes_html()
    {
        $rows = Umysly_Changelog::recent(20);
        $output = '<summary>Posledné zmeny</summary>';

        if (empty($rows)) {
            return $output . '<p class="umysly-admin__changes-empty">Zatiaľ tu nie sú žiadne zmeny.</p>';
        }

        $output .= '<ul class="umysly-admin__changes-list">';
        foreach ($rows as $row) {
            $when = get_date_from_gmt($row['created_at'], 'j.n.Y H:i');
            $output .= '<li><span class="umysly-admin__change-time">' . esc_html($when) . '</span>'
                . '<span class="umysly-admin__change-text">' . esc_html($row['summary']) . '</span>';

            if (! empty($row['undone_at'])) {
                $output .= '<span class="umysly-admin__change-state">vrátené</span>';
            } elseif (Umysly_Changelog::is_undoable($row['action'])) {
                $output .= '<button type="button" class="umysly-admin__button is-secondary" data-umysly-action="undo"'
                    . ' data-change-id="' . (int) $row['id'] . '">Vrátiť</button>';
            }
            $output .= '</li>';
        }

        return $output . '</ul>';
    }

    /**
     * @param array $mass
     * @return array<string, mixed>
     */
    private static function snapshot_mass(array $mass)
    {
        return array_merge(array('date' => $mass['date']), Umysly_Import::mass_values($mass));
    }

    /**
     * @param array $day
     * @return array<string, string>
     */
    private static function snapshot_day(array $day)
    {
        return array_merge(array('date' => $day['date']), Umysly_Import::day_attributes($day));
    }

    /**
     * @param string $message
     * @return string
     */
    private static function notice($message)
    {
        return '<div class="umysly-admin__notice">' . esc_html($message) . '</div>';
    }
}
