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
        wp_enqueue_style('umysly-stats');
        wp_enqueue_script('umysly-public');
        wp_enqueue_script('umysly-stats');
        wp_enqueue_script('umysly-admin');

        $today = wp_date('Y-m-d');
        $all_days = Umysly_DB::get_days();
        $months = Umysly_Schedule::by_month($all_days);
        if (empty($months)) {
            return self::notice('Databáza je zatiaľ prázdna. Importujte súbor CSV v administrácii WordPressu (Úmysly omší → Import / Export).');
        }

        $app = Umysly_Admin_Views::app(array(
            'kalendar' => Umysly_Admin_Views::header('Kalendár omší') . Umysly_Renderer::widget($months, array('mode' => 'admin', 'today' => $today)),
            'vseobecne' => self::general_html(),
            'statistiky' => Umysly_Admin_Views::stats_section(
                self::stats_data(null, null, $all_days),
                UMYSLY_PLUGIN_URL . 'assets/vendor/chart.umd.js?ver=4.4.7'
            ),
            'tlac' => self::print_html($all_days, $today),
        ), self::badges());

        $output = '<div class="umysly-admin" data-umysly-admin'
            . ' data-ajax-url="' . esc_url(admin_url('admin-ajax.php')) . '"'
            . ' data-nonce="' . esc_attr(wp_create_nonce(self::nonce_action($page_id))) . '"'
            . ' data-page-id="' . (int) $page_id . '">'
            . $app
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
            . '<button type="submit">Zobraziť úmysly</button>'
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
        foreach (array('save_mass', 'delete_mass', 'save_day', 'print', 'print_general', 'save_general', 'delete_general', 'restore_general', 'restore_mass', 'serve_general', 'unserve_general', 'stats') as $operation) {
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

        $mass_id = absint(self::post('mass_id'));
        $before = $mass_id > 0 ? Umysly_DB::get_mass($mass_id) : null;
        if ($mass_id > 0 && null === $before) {
            self::fail('Táto omša už neexistuje. Obnovte stránku.', 404);
        }

        // The priest is a hidden value that this UI never shows or changes.
        $validated = Umysly_Validator::validate_mass(array(
            'time' => self::post('time'),
            'intention' => self::post('intention'),
            'donation' => self::post('donation'),
            'priest' => '',
            'note' => self::post('note'),
        ));
        if (! empty($validated['errors'])) {
            self::fail('Skontrolujte zvýraznené polia.', 422, $validated['errors']);
        }
        $values = $validated['values'];

        $rev = self::post('rev');
        $rev = '' === $rev ? null : absint($rev);

        Umysly_Snapshots::ensure_daily();

        if ($mass_id > 0) {
            $values['priest'] = $before['priest'];
            if (Umysly_Import::mass_values($before) === Umysly_Import::mass_values($values)) {
                self::respond($before['date'], 'Bez zmeny.');
            }

            $after = Umysly_DB::update_mass($mass_id, $values, $rev);
            if (is_wp_error($after)) {
                self::fail_from_error($after);
            }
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
            $message = 'Omša pridaná.';
        }

        self::respond($after['date'], $message);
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

        self::respond($deleted['date'], 'Omša zmazaná.', array(
            'action' => 'umysly_admin_restore_mass',
            'params' => array(
                'date' => $deleted['date'],
                'time' => $deleted['time'],
                'intention' => $deleted['intention'],
                'donation' => (string) $deleted['donation'],
                'priest' => $deleted['priest'],
                'note' => (string) ($deleted['note'] ?? ''),
            ),
        ));
    }

    /**
     * Put back a Mass that was just deleted ("Vrátiť" in the toast).
     *
     * @return void
     */
    public static function ajax_restore_mass()
    {
        self::guard();

        $date = Umysly_Validator::normalize_date(self::post('date'));
        if (null === $date) {
            self::fail('Neplatný dátum.', 400);
        }
        $validated = Umysly_Validator::validate_mass(array(
            'time' => self::post('time'),
            'intention' => self::post('intention'),
            'donation' => self::post('donation'),
            'priest' => self::post('priest'),
            'note' => self::post('note'),
        ));
        if (! empty($validated['errors'])) {
            self::fail('Omšu sa nepodarilo vrátiť späť.', 422, $validated['errors']);
        }

        Umysly_Snapshots::ensure_daily();
        $restored = Umysly_DB::add_mass($date, $validated['values']);
        if (is_wp_error($restored)) {
            self::fail('Omšu nemožno vrátiť späť: ' . $restored->get_error_message(), 409);
        }

        self::respond($date, 'Omša bola vrátená späť.');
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
            self::respond($date, 'Bez zmeny.');
        }

        Umysly_Snapshots::ensure_daily();

        $rev = self::post('rev');
        $after = Umysly_DB::update_day($date, $validated['values'], '' === $rev ? null : absint($rev));
        if (is_wp_error($after)) {
            self::fail_from_error($after);
        }

        self::respond($date, 'Deň uložený.');
    }

    /**
     * @return void
     */
    public static function ajax_save_general()
    {
        self::guard();

        $general_id = absint(self::post('general_id'));
        $validated = Umysly_Validator::validate_general(array(
            'intention' => self::post('intention'),
            'donation' => self::post('donation'),
            'note' => self::post('note'),
            'received_date' => self::post('received_date'),
        ));
        if (! empty($validated['errors'])) {
            self::fail('Skontrolujte zvýraznené polia.', 422, $validated['errors']);
        }

        $rev = self::post('rev');
        Umysly_Snapshots::ensure_daily();
        if ($general_id > 0) {
            $saved = Umysly_General::update($general_id, $validated['values'], '' === $rev ? null : absint($rev));
            $message = 'Úmysel uložený.';
        } else {
            $saved = Umysly_General::add($validated['values']);
            $message = 'Úmysel pridaný.';
        }
        if (is_wp_error($saved)) {
            self::fail_from_error($saved);
        }

        self::respond_general((int) $saved['id'], $message);
    }

    /**
     * @return void
     */
    public static function ajax_delete_general()
    {
        self::guard();

        $rev = self::post('rev');
        Umysly_Snapshots::ensure_daily();
        $deleted = Umysly_General::delete(absint(self::post('general_id')), '' === $rev ? null : absint($rev));
        if (is_wp_error($deleted)) {
            self::fail_from_error($deleted);
        }

        self::respond_general(0, 'Úmysel zmazaný.', array(
            'action' => 'umysly_admin_restore_general',
            'params' => array(
                'intention' => $deleted['intention'],
                'donation' => (string) $deleted['donation'],
                'note' => $deleted['note'],
                'received_date' => $deleted['received_date'],
                'served_by' => $deleted['served_by'],
                'served_date' => (string) $deleted['served_date'],
            ),
        ));
    }

    /**
     * Put back a general intention that was just deleted ("Vrátiť" in the toast).
     *
     * @return void
     */
    public static function ajax_restore_general()
    {
        self::guard();

        $validated = Umysly_Validator::validate_general(array(
            'intention' => self::post('intention'),
            'donation' => self::post('donation'),
            'note' => self::post('note'),
            'received_date' => self::post('received_date'),
        ));
        $errors = $validated['errors'];
        $item = $validated['values'] + array('served_by' => '', 'served_date' => null);

        if ('' !== self::post('served_date') || '' !== self::post('served_by')) {
            $served = Umysly_Validator::validate_served(array('served_by' => self::post('served_by'), 'served_date' => self::post('served_date')));
            $errors += $served['errors'];
            $item = array_merge($item, $served['values']);
        }
        if (! empty($errors)) {
            self::fail('Úmysel sa nepodarilo vrátiť späť.', 422, $errors);
        }

        Umysly_Snapshots::ensure_daily();
        $result = Umysly_General::import(array($item), false);
        if (is_wp_error($result)) {
            self::fail($result->get_error_message(), 500);
        }

        self::respond_general(0, 'Úmysel bol vrátený späť.');
    }

    /**
     * @return void
     */
    public static function ajax_serve_general()
    {
        self::guard();

        $validated = Umysly_Validator::validate_served(array(
            'served_by' => self::post('served_by'),
            'served_date' => self::post('served_date'),
        ));
        if (! empty($validated['errors'])) {
            self::fail('Skontrolujte zvýraznené polia.', 422, $validated['errors']);
        }

        $general_id = absint(self::post('general_id'));
        $rev = self::post('rev');
        Umysly_Snapshots::ensure_daily();
        $saved = Umysly_General::serve($general_id, $validated['values'], '' === $rev ? null : absint($rev));
        if (is_wp_error($saved)) {
            self::fail_from_error($saved);
        }

        self::respond_general($general_id, 'Úmysel označený ako odslúžený.');
    }

    /**
     * @return void
     */
    public static function ajax_unserve_general()
    {
        self::guard();

        $general_id = absint(self::post('general_id'));
        $rev = self::post('rev');
        Umysly_Snapshots::ensure_daily();
        $saved = Umysly_General::unserve($general_id, '' === $rev ? null : absint($rev));
        if (is_wp_error($saved)) {
            self::fail_from_error($saved);
        }

        self::respond_general($general_id, 'Odslúženie bolo vrátené späť.');
    }

    /**
     * Send the refreshed general intentions section.
     *
     * @param int $general_id Intention to highlight, 0 for none.
     * @param string $message
     * @param array{action:string,params:array<string,string>}|null $undo What the "Vrátiť" button sends.
     * @return void
     */
    private static function respond_general($general_id, $message, $undo = null)
    {
        wp_send_json_success(array(
            'message' => $message,
            'undo' => $undo,
            'stats_stale' => true,
            'general_id' => $general_id,
            'general_html' => self::general_html(),
            'print_html' => self::print_html(),
            'badges' => (object) self::badges(),
        ));
    }

    /**
     * Figures of the statistics section for one period (see Umysly_Stats::build()).
     *
     * @return void
     */
    public static function ajax_stats()
    {
        self::guard();

        wp_send_json_success(self::stats_data(self::post('from'), self::post('to')));
    }

    /**
     * @param string|null $from YYYY-MM-DD; null opens the last 365 days, '' the whole history.
     * @param string|null $to
     * @param array<string, array>|null $days All days; loaded when omitted.
     * @return array<string, mixed>
     */
    private static function stats_data($from = null, $to = null, $days = null)
    {
        $now = new DateTimeImmutable('now', wp_timezone());
        if (null === $from) {
            $from = $now->modify('-364 days')->format('Y-m-d');
            $to = $now->format('Y-m-d');
        }

        return Umysly_Stats::build(
            null === $days ? Umysly_DB::get_days() : $days,
            Umysly_General::all(),
            $now->format('Y-m-d H:i'),
            '' === $from ? null : $from,
            '' === $to ? null : $to
        );
    }

    /**
     * @param array<string, array>|null $days All days; loaded when omitted.
     * @param string|null $today
     * @return string
     */
    private static function print_html($days = null, $today = null)
    {
        $days = null === $days ? Umysly_DB::get_days() : $days;
        $today = null === $today ? wp_date('Y-m-d') : $today;

        return Umysly_Admin_Views::print_section(
            Umysly_Print::month_range(array_keys($days), $today),
            Umysly_Print_General::months(Umysly_General::all(), $today)
        );
    }

    /**
     * @return string
     */
    private static function general_html()
    {
        return Umysly_Admin_Views::general_section(Umysly_General::newest_first(), Umysly_General::counts(), Umysly_General::served_by_names());
    }

    /**
     * @return array<string, string> Navigation badges: the number of waiting general intentions.
     */
    private static function badges()
    {
        $pending = Umysly_General::counts()['pending'];

        return $pending > 0 ? array('vseobecne' => (string) $pending) : array();
    }

    /**
     * Send the printable PDF of one calendar month as a download. Errors are answered as JSON.
     *
     * @return void
     */
    public static function ajax_print()
    {
        self::guard();

        $month = self::post('month');
        if (! Umysly_Print::is_month($month)) {
            self::fail('Neplatný mesiac.', 400);
        }

        $days = Umysly_DB::get_days(Umysly_Print::month_start($month), Umysly_Print::month_end($month));
        if (empty($days)) {
            self::fail('Pre tento mesiac nie sú v databáze žiadne dni.', 404);
        }

        try {
            $pdf = Umysly_Print::month_pdf($days, $month);
        } catch (RuntimeException $exception) {
            self::fail('PDF sa nepodarilo vytvoriť: ' . $exception->getMessage(), 500);
        }

        self::send_pdf($pdf, Umysly_Print::content_disposition($month));
    }

    /**
     * Send the archive PDF of the general intentions celebrated in one month. Errors are answered as JSON.
     *
     * @return void
     */
    public static function ajax_print_general()
    {
        self::guard();

        $month = self::post('month');
        if (! Umysly_Print::is_month($month)) {
            self::fail('Neplatný mesiac.', 400);
        }

        $rows = Umysly_Print_General::served_in(Umysly_General::all(), $month);
        if (empty($rows)) {
            self::fail('V tomto mesiaci nie sú žiadne odslúžené všeobecné úmysly.', 404);
        }

        try {
            $pdf = Umysly_Print_General::served_pdf($rows, $month);
        } catch (RuntimeException $exception) {
            self::fail('PDF sa nepodarilo vytvoriť: ' . $exception->getMessage(), 500);
        }

        self::send_pdf($pdf, Umysly_Print::disposition(Umysly_Print_General::filename($month)));
    }

    /**
     * @param string $pdf
     * @param string $disposition Content-Disposition value.
     * @return void
     */
    private static function send_pdf($pdf, $disposition)
    {
        // Stray output (notices, whitespace) would corrupt the PDF.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition);
        header('Content-Length: ' . strlen($pdf));
        header('X-Content-Type-Options: nosniff');
        echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF.
        exit;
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
        $codes = array('conflict' => 409, 'missing' => 404, 'no_day' => 404, 'duplicate' => 422);
        $code = $error->get_error_code();
        $fields = 'duplicate' === $code ? array('time' => $error->get_error_message()) : array();

        self::fail($error->get_error_message(), $codes[$code] ?? 500, $fields);
    }

    /**
     * Refresh the affected month and answer the browser.
     *
     * @param string $date
     * @param string $message
     * @param array{action:string,params:array<string,string>}|null $undo What the "Vrátiť" button sends.
     * @return void
     */
    private static function respond($date, $message, $undo = null)
    {
        Umysly_Cache::purge();

        $month = substr($date, 0, 7);
        $first = $month . '-01';
        $last = (new DateTimeImmutable($first))->format('Y-m-t');
        $days = Umysly_DB::get_days($first, $last);

        wp_send_json_success(array(
            'message' => $message,
            'undo' => $undo,
            'stats_stale' => true,
            'month' => $month,
            'date' => $date,
            'panel_html' => Umysly_Renderer::month_panel($month, $days, array('mode' => 'admin', 'today' => wp_date('Y-m-d')), false),
        ));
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
