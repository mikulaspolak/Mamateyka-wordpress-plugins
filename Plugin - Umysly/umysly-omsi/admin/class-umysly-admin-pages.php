<?php

/**
 * WordPress admin screens: overview, import / export, backups and settings.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Admin_Pages')) {
    return;
}

class Umysly_Admin_Pages
{
    const SLUG = 'umysly-omsi';
    const MAX_UPLOAD_BYTES = 2097152;
    const PREVIEW_TTL = 3600;

    /**
     * @return void
     */
    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'register_menu'));

        $handlers = array(
            'import_preview', 'import_apply', 'export', 'general_import_preview', 'general_import_apply', 'general_export',
            'snapshot_create', 'snapshot_download', 'snapshot_restore', 'snapshot_delete', 'settings_save',
        );
        foreach ($handlers as $handler) {
            add_action('admin_post_umysly_' . $handler, array(__CLASS__, 'handle_' . $handler));
        }
    }

    /**
     * @return void
     */
    public static function register_menu()
    {
        add_menu_page(
            'Úmysly svätých omší',
            'Úmysly omší',
            'manage_options',
            self::SLUG,
            array(__CLASS__, 'render_page'),
            'dashicons-calendar-alt',
            58
        );
    }

    /**
     * @return void
     */
    public static function render_page()
    {
        self::authorize();

        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
        $tabs = array(
            'overview' => 'Prehľad',
            'import' => 'Import / Export',
            'backups' => 'Zálohy',
            'settings' => 'Nastavenia',
        );
        if (! isset($tabs[$tab])) {
            $tab = 'overview';
        }

        echo '<div class="wrap"><h1>Úmysly svätých omší</h1>';
        self::render_notice();
        echo '<nav class="nav-tab-wrapper">';
        foreach ($tabs as $key => $label) {
            printf(
                '<a href="%s" class="nav-tab%s">%s</a>',
                esc_url(self::url($key)),
                $key === $tab ? ' nav-tab-active' : '',
                esc_html($label)
            );
        }
        echo '</nav><div style="margin-top:1.25rem;max-width:1100px">';

        if ('import' === $tab) {
            self::render_import();
        } elseif ('backups' === $tab) {
            self::render_backups();
        } elseif ('settings' === $tab) {
            self::render_settings();
        } else {
            self::render_overview();
        }

        echo '</div></div>';
    }

    private static function render_overview()
    {
        $days = Umysly_DB::get_days();
        $by_month = Umysly_Schedule::by_month($days);
        $today = wp_date('Y-m-d');
        $public = Umysly_Schedule::public_months($by_month, $today, true);

        if (empty($days)) {
            echo '<div class="notice notice-info inline"><p>Databáza je zatiaľ prázdna. Začnite importom súboru CSV v záložke '
                . '<a href="' . esc_url(self::url('import')) . '">Import / Export</a>.</p></div>';
        } else {
            echo '<h2>Mesiace</h2><table class="widefat striped" style="max-width:800px"><thead><tr>'
                . '<th>Mesiac</th><th>Dní</th><th>Omší</th><th>S úmyslom</th><th>Chýba úmysel</th><th>Na webe</th></tr></thead><tbody>';
            foreach ($by_month as $month => $month_days) {
                $stats = Umysly_Schedule::month_stats($month_days);
                $shown = isset($public[$month]);
                printf(
                    '<tr><td>%s</td><td>%d</td><td>%d</td><td>%d</td><td>%s</td><td>%s</td></tr>',
                    esc_html(Umysly_Schedule::month_label($month)),
                    (int) $stats['days'],
                    (int) $stats['masses'],
                    (int) $stats['filled'],
                    $stats['missing'] > 0 ? '<strong>' . (int) $stats['missing'] . '</strong>' : '0',
                    $shown ? 'áno' : 'nie'
                );
            }
            echo '</tbody></table><p class="description">Na webe sa zobrazuje aktuálny mesiac a budúce mesiace, v ktorých majú všetky omše zadaný úmysel.</p>';
        }

        $snapshots = Umysly_Snapshots::all();
        echo '<h2>Zálohy</h2><p>';
        if (empty($snapshots)) {
            echo 'Zatiaľ neexistuje žiadna záloha. Prvá sa vytvorí pred prvou zmenou alebo importom.';
        } else {
            printf(
                'Posledná záloha: %s (%s). Uložených záloh: %d.',
                esc_html(get_date_from_gmt($snapshots[0]['created_at'], 'j.n.Y H:i')),
                esc_html(Umysly_Snapshots::kind_label($snapshots[0]['kind'])),
                count($snapshots)
            );
        }
        echo '</p><h2>Shortcody</h2><table class="widefat striped" style="max-width:800px"><tbody>'
            . '<tr><td><code>[umysly-svatych-omsi-nove]</code></td><td>Verejný výpis (iba na čítanie).</td></tr>'
            . '<tr><td><code>[umysly-svatych-omsi-admin]</code></td><td>Správa omší. Vložte ho na stránku chránenú heslom '
            . '(Viditeľnosť → Chránené heslom); bez hesla sa správa nezobrazí.</td></tr></tbody></table>';
    }

    private static function render_import()
    {
        $token = isset($_GET['preview']) ? sanitize_text_field(wp_unslash($_GET['preview'])) : '';
        if ('' !== $token) {
            self::render_preview($token);
        }

        $days = Umysly_DB::get_days();
        $years = array();
        foreach (array_keys($days) as $date) {
            $years[substr($date, 0, 4)] = true;
        }

        echo '<h2>Export</h2><p>Stiahne databázu ako súbor CSV (UTF-8, oddeľovač „;“), ktorý možno otvoriť v Exceli a znova importovať.</p><p>';
        printf('<a class="button" href="%s">Exportovať všetko</a> ', esc_url(self::export_url('')));
        foreach (array_keys($years) as $year) {
            printf('<a class="button" href="%s">Rok %s</a> ', esc_url(self::export_url((string) $year)), esc_html((string) $year));
        }
        echo '</p><h2>Import</h2>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('umysly_import_preview');
        echo '<input type="hidden" name="action" value="umysly_import_preview">'
            . '<p><input type="file" name="csv" accept=".csv,text/csv,text/plain" required></p>'
            . '<p><label><input type="radio" name="mode" value="replace" checked> <strong>Nahradiť rok(y) zo súboru</strong> – '
            . 'dni a omše týchto rokov sa nahradia obsahom súboru; ostatné roky sa nemenia.</label></p>'
            . '<p><label><input type="radio" name="mode" value="merge"> <strong>Zlúčiť</strong> – záznamy zo súboru prepíšu existujúce '
            . '(podľa dátumu a času), nič sa nemaže.</label></p>'
            . '<p class="description">Najprv sa zobrazí náhľad zmien; do databázy sa nič nezapíše, kým import nepotvrdíte. '
            . 'Pred zápisom sa automaticky vytvorí záloha. Formát: stĺpce <code>' . esc_html(implode(';', Umysly_Csv::HEADERS)) . '</code>, '
            . 'jeden riadok = jedna omša (deň bez omše = riadok s prázdnym časom). '
            . 'Typ slávenia môže byť slávnosť, sviatok, spomienka alebo prázdny (bežný deň); názov dňa sa nezadáva, vždy sa určí z dátumu.</p>'
            . '<p><button type="submit" class="button button-primary">Skontrolovať súbor</button></p></form>';

        self::render_general_import();
    }

    /**
     * Export and import of the general intentions (a separate CSV, one row per intention).
     *
     * @return void
     */
    private static function render_general_import()
    {
        echo '<hr style="margin:2rem 0"><h2>Všeobecné úmysly</h2>'
            . '<p>Úmysly bez dátumu majú samostatný súbor CSV so stĺpcami <code>' . esc_html(implode(';', Umysly_General_Csv::HEADERS)) . '</code>. '
            . 'Povinný je iba <code>umysel</code>; bez <code>datum_zadania</code> sa použije dnešný dátum. Odslúžený úmysel má vyplnené '
            . '<code>odsluzil</code> aj <code>datum_odsluzenia</code>.</p>';
        printf(
            '<p><a class="button" href="%s">Exportovať všeobecné úmysly</a></p>',
            esc_url(wp_nonce_url(admin_url('admin-post.php?action=umysly_general_export'), 'umysly_general_export'))
        );

        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('umysly_general_import_preview');
        echo '<input type="hidden" name="action" value="umysly_general_import_preview">'
            . '<p><input type="file" name="csv" accept=".csv,text/csv,text/plain" required></p>'
            . '<p><label><input type="radio" name="mode" value="append" checked> <strong>Pridať</strong> – úmysly zo súboru sa pridajú k existujúcim.</label></p>'
            . '<p><label><input type="radio" name="mode" value="replace"> <strong>Nahradiť všetky</strong> – existujúce všeobecné úmysly sa nahradia obsahom súboru.</label></p>'
            . '<p class="description">Najprv sa zobrazí náhľad; pred zápisom sa automaticky vytvorí záloha.</p>'
            . '<p><button type="submit" class="button button-primary">Skontrolovať súbor</button></p></form>';
    }

    /**
     * @param string $token
     * @param array<string, mixed> $data
     * @return void
     */
    private static function render_general_preview($token, array $data)
    {
        $parsed = $data['parsed'];
        $blocked = $parsed['error_count'] > 0;

        echo '<div style="border:1px solid #c3c4c7;background:#fff;padding:1rem 1.25rem;margin:0 0 1.5rem">';
        printf('<h2 style="margin-top:0">Náhľad importu všeobecných úmyslov: %s</h2>', esc_html($data['filename']));

        if ($blocked) {
            printf(
                '<div class="notice notice-error inline"><p><strong>Súbor obsahuje %d chýb. Import nemožno vykonať, kým ich neopravíte.</strong></p></div><ul>',
                (int) $parsed['error_count']
            );
            foreach ($parsed['errors'] as $error) {
                printf('<li>%s%s</li>', $error['row'] > 0 ? 'Riadok ' . (int) $error['row'] . ': ' : '', esc_html($error['message']));
            }
            echo '</ul><p><a class="button" href="' . esc_url(self::url('import')) . '">Späť</a></p></div>';

            return;
        }

        $replace = 'replace' === $data['mode'];
        $existing = Umysly_General::counts()['all'];
        printf(
            '<p>Režim: <strong>%s</strong>. Úmyslov v súbore: %d.%s</p>',
            $replace ? 'Nahradiť všetky' : 'Pridať',
            count($parsed['items']),
            $replace ? sprintf(' Odstráni sa %d existujúcich všeobecných úmyslov.', $existing) : ''
        );
        if ('' !== $parsed['encoding_note']) {
            echo '<p class="description">' . esc_html($parsed['encoding_note']) . '</p>';
        }

        echo '<table class="widefat striped" style="max-width:800px"><thead><tr><th>Úmysel</th><th>Zadaný</th><th>Odslúžený</th></tr></thead><tbody>';
        foreach (array_slice($parsed['items'], 0, 10) as $item) {
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html($item['intention']),
                esc_html(Umysly_Schedule::long_date($item['received_date'])),
                null === $item['served_date'] ? '–' : esc_html($item['served_by'] . ', ' . Umysly_Schedule::long_date($item['served_date']))
            );
        }
        echo '</tbody></table>';
        if (count($parsed['items']) > 10) {
            echo '<p class="description">Zobrazených je prvých 10 úmyslov.</p>';
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:1rem">';
        wp_nonce_field('umysly_general_import_apply');
        echo '<input type="hidden" name="action" value="umysly_general_import_apply">'
            . '<input type="hidden" name="token" value="' . esc_attr($token) . '">'
            . '<button type="submit" class="button button-primary">Potvrdiť a vykonať import</button> '
            . '<a class="button" href="' . esc_url(self::url('import')) . '">Zrušiť</a></form></div>';
    }

    /**
     * @param string $token
     * @return void
     */
    private static function render_preview($token)
    {
        $data = self::load_preview($token);
        if (null === $data) {
            echo '<div class="notice notice-warning inline"><p>Náhľad importu vypršal alebo nie je dostupný. Nahrajte súbor znova.</p></div>';

            return;
        }

        if ('general' === ($data['kind'] ?? '')) {
            self::render_general_preview($token, $data);

            return;
        }

        $plan = $data['plan'];
        $parsed = $data['parsed'];
        $blocked = $parsed['error_count'] > 0;

        echo '<div style="border:1px solid #c3c4c7;background:#fff;padding:1rem 1.25rem;margin:0 0 1.5rem">';
        printf('<h2 style="margin-top:0">Náhľad importu: %s</h2>', esc_html($data['filename']));

        if ($blocked) {
            printf(
                '<div class="notice notice-error inline"><p><strong>Súbor obsahuje %d chýb. Import nemožno vykonať, kým ich neopravíte.</strong></p></div><ul>',
                (int) $parsed['error_count']
            );
            foreach ($parsed['errors'] as $error) {
                printf('<li>%s%s</li>', $error['row'] > 0 ? 'Riadok ' . (int) $error['row'] . ': ' : '', esc_html($error['message']));
            }
            echo '</ul>';
            if ($parsed['error_count'] > count($parsed['errors'])) {
                echo '<p>…a ďalšie chyby.</p>';
            }
        } else {
            $mode_label = Umysly_Import::MODE_MERGE === $plan['mode'] ? 'Zlúčiť' : 'Nahradiť rok(y) ' . implode(', ', $plan['years']);
            echo '<p>Režim: <strong>' . esc_html($mode_label) . '</strong>. Riadkov v súbore: ' . (int) $parsed['rows'] . '.</p>';
            echo '<table class="widefat striped" style="max-width:520px"><thead><tr><th></th><th>Nové</th><th>Zmenené</th><th>Odstránené</th><th>Bez zmeny</th></tr></thead><tbody>';
            foreach (array('days' => 'Dni', 'masses' => 'Omše') as $key => $label) {
                printf(
                    '<tr><td><strong>%s</strong></td><td>%d</td><td>%d</td><td>%d</td><td>%d</td></tr>',
                    esc_html($label),
                    (int) $plan[$key]['new'],
                    (int) $plan[$key]['changed'],
                    (int) $plan[$key]['removed'],
                    (int) $plan[$key]['unchanged']
                );
            }
            echo '</tbody></table>';

            if ($plan['removed_with_intention'] > 0) {
                printf(
                    '<div class="notice notice-warning inline"><p><strong>Pozor:</strong> odstráni sa %d omší, ktoré majú zadaný úmysel. '
                    . 'Pred importom sa vytvorí záloha, z ktorej ich možno obnoviť.</p></div>',
                    (int) $plan['removed_with_intention']
                );
            }

            if (! empty($plan['samples'])) {
                $kinds = array('removed' => 'Odstránená', 'changed' => 'Zmenená', 'new' => 'Nová');
                echo '<h3>Ukážka zmien</h3><table class="widefat striped" style="max-width:800px"><tbody>';
                foreach (array('removed', 'changed', 'new') as $kind) {
                    foreach ($plan['samples'] as $sample) {
                        if ($sample['kind'] !== $kind) {
                            continue;
                        }
                        printf(
                            '<tr><td>%s</td><td>%s %s</td><td>%s</td></tr>',
                            esc_html($kinds[$kind]),
                            esc_html(Umysly_Schedule::long_date($sample['date'])),
                            esc_html($sample['time']),
                            esc_html('' === $sample['intention'] ? '(bez úmyslu)' : $sample['intention'])
                        );
                    }
                }
                echo '</tbody></table><p class="description">Zobrazených je najviac 10 záznamov od každého druhu.</p>';
            }
        }

        if (! empty($parsed['warnings']) || '' !== $parsed['encoding_note']) {
            echo '<h3>Upozornenia</h3><ul style="list-style:disc;margin-left:1.5rem">';
            if ('' !== $parsed['encoding_note']) {
                echo '<li>' . esc_html($parsed['encoding_note']) . '</li>';
            }
            foreach ($parsed['warnings'] as $warning) {
                echo '<li>' . esc_html($warning) . '</li>';
            }
            echo '</ul>';
        }

        if (! $blocked) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:1rem">';
            wp_nonce_field('umysly_import_apply');
            echo '<input type="hidden" name="action" value="umysly_import_apply">'
                . '<input type="hidden" name="token" value="' . esc_attr($token) . '">'
                . '<button type="submit" class="button button-primary">Potvrdiť a vykonať import</button> '
                . '<a class="button" href="' . esc_url(self::url('import')) . '">Zrušiť</a></form>';
        } else {
            echo '<p><a class="button" href="' . esc_url(self::url('import')) . '">Späť</a></p>';
        }
        echo '</div>';
    }

    private static function render_backups()
    {
        $next_run = wp_next_scheduled(UMYSLY_CRON_HOOK);
        echo '<div class="notice notice-info inline"><p><strong>Pravidelné zálohy:</strong> databáza sa zálohuje automaticky každý deň '
            . '(v noci, ak sa od poslednej zálohy niečo zmenilo) a navyše tesne pred prvou zmenou každého dňa. '
            . sprintf(
                'Automatické zálohy sa po %d dňoch mažú (najnovšia ostane vždy); ručné zálohy sa nemažú. ',
                Umysly_Settings::retention_days()
            )
            . ($next_run
                ? 'Najbližšia nočná záloha: ' . esc_html(wp_date('j.n.Y H:i', $next_run)) . ' (WordPress ju spúšťa pri prvej návšteve webu po tomto čase).'
                : '<strong>Plánovač záloh teraz nie je aktívny.</strong> Deaktivujte a znova aktivujte plugin.')
            . '</p></div>';

        echo '<h2>Vytvoriť zálohu teraz</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('umysly_snapshot_create');
        echo '<input type="hidden" name="action" value="umysly_snapshot_create">'
            . '<p><input type="text" name="note" class="regular-text" maxlength="200" placeholder="Poznámka (nepovinné)"> '
            . '<button type="submit" class="button button-primary">Vytvoriť zálohu</button></p></form>';

        $snapshots = Umysly_Snapshots::all();
        echo '<h2>Uložené zálohy</h2>';
        if (empty($snapshots)) {
            echo '<p>Zatiaľ nie sú žiadne zálohy.</p>';

            return;
        }

        echo '<p class="description">Obnovenie vždy najprv uloží zálohu aktuálneho stavu.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Vytvorená</th><th>Druh</th><th>Dní</th><th>Omší</th><th>Všeobecných</th><th>Poznámka</th><th></th></tr></thead><tbody>';
        foreach ($snapshots as $snapshot) {
            $id = (int) $snapshot['id'];
            $has_general = null !== Umysly_Snapshots::get_general_csv($id);
            printf(
                '<tr><td>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%s</td><td>%s</td><td>',
                esc_html(get_date_from_gmt($snapshot['created_at'], 'j.n.Y H:i')),
                esc_html(Umysly_Snapshots::kind_label($snapshot['kind'])),
                (int) $snapshot['days_count'],
                (int) $snapshot['masses_count'],
                $has_general ? (int) $snapshot['general_count'] : '–',
                esc_html($snapshot['note'])
            );
            printf(
                '<a class="button button-small" href="%s">Stiahnuť CSV</a> ',
                esc_url(wp_nonce_url(admin_url('admin-post.php?action=umysly_snapshot_download&id=' . $id), 'umysly_snapshot_download_' . $id))
            );
            if ($has_general) {
                printf(
                    '<a class="button button-small" href="%s">Stiahnuť všeobecné CSV</a> ',
                    esc_url(wp_nonce_url(admin_url('admin-post.php?action=umysly_snapshot_download&part=general&id=' . $id), 'umysly_snapshot_download_' . $id))
                );
            }
            self::restore_form($id, $has_general);
            self::inline_post_button('umysly_snapshot_delete', $id, 'Zmazať', 'Zmazať túto zálohu?');
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    /**
     * Restore button with the choice of what to restore.
     *
     * @param int $id
     * @param bool $has_general Whether the snapshot contains general intentions.
     * @return void
     */
    private static function restore_form($id, $has_general)
    {
        $options = array(Umysly_Snapshots::SCOPE_ALL => $has_general ? 'Oboje' : 'Kalendár');
        if ($has_general) {
            $options[Umysly_Snapshots::SCOPE_CALENDAR] = 'Iba kalendár';
            $options[Umysly_Snapshots::SCOPE_GENERAL] = 'Iba všeobecné';
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline"'
            . ' onsubmit="return confirm(' . esc_attr(wp_json_encode('Obnoviť zo zálohy? Aktuálny stav sa najprv uloží ako záloha.')) . ');">';
        wp_nonce_field('umysly_snapshot_restore_' . $id);
        echo '<input type="hidden" name="action" value="umysly_snapshot_restore"><input type="hidden" name="id" value="' . (int) $id . '">'
            . '<select name="scope" aria-label="Čo obnoviť">';
        foreach ($options as $value => $label) {
            echo '<option value="' . esc_attr($value) . '">' . esc_html($label) . '</option>';
        }
        echo '</select> <button type="submit" class="button button-small">Obnoviť</button></form> ';
    }

    private static function inline_post_button($action, $id, $label, $confirm)
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline" onsubmit="return confirm(' . esc_attr(wp_json_encode($confirm)) . ');">';
        wp_nonce_field($action . '_' . $id);
        printf(
            '<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d"><button type="submit" class="button button-small">%s</button></form> ',
            esc_attr($action),
            (int) $id,
            esc_html($label)
        );
    }

    private static function render_settings()
    {
        $settings = Umysly_Settings::get();
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('umysly_settings_save');
        echo '<input type="hidden" name="action" value="umysly_settings_save"><table class="form-table" role="presentation"><tbody>';

        echo '<tr><th scope="row"><label for="umysly-retention">Uchovávať zálohy (dni)</label></th><td>'
            . '<input id="umysly-retention" name="retention_days" type="number" min="7" max="365" value="' . (int) $settings['retention_days'] . '">'
            . '<p class="description">Platí pre automatické zálohy. Ručné zálohy ostávajú.</p></td></tr>';

        echo '<tr><th scope="row">Verejný výpis</th><td>'
            . '<label for="umysly-show-previous-days">'
            . '<input id="umysly-show-previous-days" name="show_previous_days" type="checkbox" value="1"'
            . checked($settings['show_previous_days'], true, false) . '> Zobraziť tlačidlo predchádzajúcich dní</label>'
            . '<p class="description">Ak je vypnuté, predchádzajúce dni sa vo verejnom výpise vôbec nezobrazia.</p></td></tr>';

        echo '</tbody></table><p><button type="submit" class="button button-primary">Uložiť nastavenia</button></p></form>';
    }

    /**
     * @return void
     */
    public static function handle_import_preview()
    {
        self::authorize();
        check_admin_referer('umysly_import_preview');

        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        if (! Umysly_Import::is_valid_mode($mode)) {
            self::redirect('import', 'error', 'Vyberte režim importu.');
        }

        $file = isset($_FILES['csv']) && is_array($_FILES['csv']) ? $_FILES['csv'] : array();
        if (empty($file['tmp_name']) || UPLOAD_ERR_OK !== (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) || ! is_uploaded_file($file['tmp_name'])) {
            self::redirect('import', 'error', 'Súbor sa nepodarilo nahrať.');
        }
        if ((int) $file['size'] > self::MAX_UPLOAD_BYTES) {
            self::redirect('import', 'error', 'Súbor je príliš veľký (maximum je 2 MB).');
        }

        $filename = sanitize_file_name(wp_unslash((string) $file['name']));
        if (! preg_match('/\.(csv|txt)$/i', $filename)) {
            self::redirect('import', 'error', 'Nahrajte súbor s príponou .csv.');
        }

        $content = file_get_contents($file['tmp_name']);
        $parsed = Umysly_Csv::parse(false === $content ? '' : $content);
        $plan = $parsed['error_count'] > 0 ? array() : Umysly_Import::plan($parsed['days'], Umysly_DB::get_days(), $mode);

        $token = wp_generate_password(20, false, false);
        set_transient(
            'umysly_import_' . $token,
            array('user' => get_current_user_id(), 'mode' => $mode, 'filename' => $filename, 'parsed' => $parsed, 'plan' => $plan),
            self::PREVIEW_TTL
        );

        wp_safe_redirect(self::url('import', array('preview' => $token)));
        exit;
    }

    /**
     * @return void
     */
    public static function handle_import_apply()
    {
        self::authorize();
        check_admin_referer('umysly_import_apply');

        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        $data = self::load_preview($token);
        if (null === $data || 'general' === ($data['kind'] ?? '') || $data['parsed']['error_count'] > 0) {
            self::redirect('import', 'error', 'Náhľad importu vypršal alebo obsahuje chyby. Nahrajte súbor znova.');
        }

        $snapshot_id = Umysly_Snapshots::create(Umysly_Snapshots::KIND_PRE_IMPORT, 'Pred importom ' . $data['filename']);

        Umysly_DB::begin();
        $result = Umysly_DB::apply_import($data['parsed']['days'], $data['mode']);
        if (is_wp_error($result)) {
            Umysly_DB::rollback();
            self::redirect('import', 'error', 'Import zlyhal a nič sa nezmenilo: ' . $result->get_error_message());
        }
        Umysly_DB::commit();

        $plan = $data['plan'];
        $summary = sprintf(
            'Import %s: dni +%d / zmenených %d / odstránených %d, omší +%d / zmenených %d / odstránených %d.',
            $data['filename'],
            $plan['days']['new'],
            $plan['days']['changed'],
            $plan['days']['removed'],
            $plan['masses']['new'],
            $plan['masses']['changed'],
            $plan['masses']['removed']
        );
        Umysly_Cache::purge();
        delete_transient('umysly_import_' . $token);

        self::redirect(
            'import',
            'success',
            $summary . ($snapshot_id > 0 ? ' Záloha pôvodného stavu bola uložená.' : '')
        );
    }

    /**
     * @return void
     */
    public static function handle_export()
    {
        self::authorize();
        check_admin_referer('umysly_export');

        $year = isset($_GET['year']) ? preg_replace('/\D/', '', wp_unslash((string) $_GET['year'])) : '';
        $days = Umysly_DB::get_days();
        if ('' !== $year) {
            $days = array_filter($days, static function ($date) use ($year) {
                return 0 === strpos($date, $year . '-');
            }, ARRAY_FILTER_USE_KEY);
        }

        self::send_csv(Umysly_Csv::serialize($days), 'umysly-omsi-' . ('' !== $year ? $year : wp_date('Y-m-d')) . '.csv');
    }

    /**
     * @return void
     */
    public static function handle_general_export()
    {
        self::authorize();
        check_admin_referer('umysly_general_export');

        self::send_csv(Umysly_General_Csv::serialize(Umysly_General::all()), 'umysly-vseobecne-' . wp_date('Y-m-d') . '.csv');
    }

    /**
     * @return void
     */
    public static function handle_general_import_preview()
    {
        self::authorize();
        check_admin_referer('umysly_general_import_preview');

        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        if (! in_array($mode, array('append', 'replace'), true)) {
            self::redirect('import', 'error', 'Vyberte režim importu.');
        }

        $file = isset($_FILES['csv']) && is_array($_FILES['csv']) ? $_FILES['csv'] : array();
        if (empty($file['tmp_name']) || UPLOAD_ERR_OK !== (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) || ! is_uploaded_file($file['tmp_name'])) {
            self::redirect('import', 'error', 'Súbor sa nepodarilo nahrať.');
        }
        if ((int) $file['size'] > self::MAX_UPLOAD_BYTES) {
            self::redirect('import', 'error', 'Súbor je príliš veľký (maximum je 2 MB).');
        }

        $filename = sanitize_file_name(wp_unslash((string) $file['name']));
        if (! preg_match('/\.(csv|txt)$/i', $filename)) {
            self::redirect('import', 'error', 'Nahrajte súbor s príponou .csv.');
        }

        $content = file_get_contents($file['tmp_name']);
        $parsed = Umysly_General_Csv::parse(false === $content ? '' : $content, wp_date('Y-m-d'));

        $token = wp_generate_password(20, false, false);
        set_transient(
            'umysly_import_' . $token,
            array('user' => get_current_user_id(), 'kind' => 'general', 'mode' => $mode, 'filename' => $filename, 'parsed' => $parsed),
            self::PREVIEW_TTL
        );

        wp_safe_redirect(self::url('import', array('preview' => $token)));
        exit;
    }

    /**
     * @return void
     */
    public static function handle_general_import_apply()
    {
        self::authorize();
        check_admin_referer('umysly_general_import_apply');

        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        $data = self::load_preview($token);
        if (null === $data || 'general' !== ($data['kind'] ?? '') || $data['parsed']['error_count'] > 0) {
            self::redirect('import', 'error', 'Náhľad importu vypršal alebo obsahuje chyby. Nahrajte súbor znova.');
        }

        $snapshot_id = Umysly_Snapshots::create(Umysly_Snapshots::KIND_PRE_IMPORT, 'Pred importom ' . $data['filename']);

        Umysly_DB::begin();
        $result = Umysly_General::import($data['parsed']['items'], 'replace' === $data['mode']);
        if (is_wp_error($result)) {
            Umysly_DB::rollback();
            self::redirect('import', 'error', 'Import zlyhal a nič sa nezmenilo: ' . $result->get_error_message());
        }
        Umysly_DB::commit();
        delete_transient('umysly_import_' . $token);

        self::redirect(
            'import',
            'success',
            sprintf('Import všeobecných úmyslov %s: %d úmyslov.', $data['filename'], count($data['parsed']['items']))
            . ($snapshot_id > 0 ? ' Záloha pôvodného stavu bola uložená.' : '')
        );
    }

    /**
     * @return void
     */
    public static function handle_snapshot_create()
    {
        self::authorize();
        check_admin_referer('umysly_snapshot_create');

        $note = isset($_POST['note']) ? Umysly_Validator::clean_text(wp_unslash($_POST['note'])) : '';
        $id = Umysly_Snapshots::create(Umysly_Snapshots::KIND_MANUAL, $note);

        self::redirect('backups', $id > 0 ? 'success' : 'error', $id > 0 ? 'Záloha bola vytvorená.' : 'Databáza je prázdna, nie je čo zálohovať.');
    }

    /**
     * @return void
     */
    public static function handle_snapshot_download()
    {
        self::authorize();
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
        check_admin_referer('umysly_snapshot_download_' . $id);

        $snapshot = Umysly_Snapshots::get($id);
        $general = isset($_GET['part']) && 'general' === sanitize_key(wp_unslash($_GET['part']));
        $csv = $general ? Umysly_Snapshots::get_general_csv($id) : Umysly_Snapshots::get_csv($id);
        if (null === $snapshot || null === $csv) {
            self::redirect('backups', 'error', 'Zálohu sa nepodarilo prečítať.');
        }

        self::send_csv($csv, 'umysly-omsi-' . ($general ? 'vseobecne-' : '') . 'zaloha-' . gmdate('Y-m-d-His', strtotime($snapshot['created_at'] . ' UTC')) . '.csv');
    }

    /**
     * @return void
     */
    public static function handle_snapshot_restore()
    {
        self::authorize();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('umysly_snapshot_restore_' . $id);

        $result = Umysly_Snapshots::restore($id, isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : Umysly_Snapshots::SCOPE_ALL);
        if (is_wp_error($result)) {
            self::redirect('backups', 'error', $result->get_error_message());
        }

        Umysly_Cache::purge();

        self::redirect('backups', 'success', 'Záloha bola obnovená. Predchádzajúci stav je uložený ako záloha „Pred obnovením“.');
    }

    /**
     * @return void
     */
    public static function handle_snapshot_delete()
    {
        self::authorize();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('umysly_snapshot_delete_' . $id);

        Umysly_Snapshots::delete($id);
        self::redirect('backups', 'success', 'Záloha bola zmazaná.');
    }

    /**
     * @return void
     */
    public static function handle_settings_save()
    {
        self::authorize();
        check_admin_referer('umysly_settings_save');

        Umysly_Settings::update(wp_unslash($_POST));
        self::redirect('settings', 'success', 'Nastavenia boli uložené.');
    }

    /**
     * @param string $token
     * @return array<string, mixed>|null
     */
    private static function load_preview($token)
    {
        if (! preg_match('/^[A-Za-z0-9]{20}$/', $token)) {
            return null;
        }

        $data = get_transient('umysly_import_' . $token);
        if (! is_array($data) || (int) $data['user'] !== get_current_user_id()) {
            return null;
        }

        return $data;
    }

    /**
     * @param string $csv
     * @param string $filename
     * @return void
     */
    private static function send_csv($csv, $filename)
    {
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');
        header('X-Content-Type-Options: nosniff');
        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
        exit;
    }

    /**
     * @return void
     */
    private static function authorize()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html('Na túto akciu nemáte oprávnenie.'), 403);
        }
    }

    /**
     * @param string $tab
     * @param array<string, string> $args
     * @return string
     */
    private static function url($tab, array $args = array())
    {
        return add_query_arg(array_merge(array('page' => self::SLUG, 'tab' => $tab), $args), admin_url('admin.php'));
    }

    /**
     * @param string $year
     * @return string
     */
    private static function export_url($year)
    {
        $args = 'action=umysly_export' . ('' !== $year ? '&year=' . rawurlencode($year) : '');

        return wp_nonce_url(admin_url('admin-post.php?' . $args), 'umysly_export');
    }

    /**
     * @param string $tab
     * @param string $type success|error
     * @param string $message
     * @return void
     */
    private static function redirect($tab, $type, $message)
    {
        set_transient('umysly_notice_' . get_current_user_id(), array('type' => $type, 'message' => $message), 120);
        wp_safe_redirect(self::url($tab));
        exit;
    }

    /**
     * @return void
     */
    private static function render_notice()
    {
        $key = 'umysly_notice_' . get_current_user_id();
        $notice = get_transient($key);
        if (! is_array($notice)) {
            return;
        }

        delete_transient($key);
        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            'success' === $notice['type'] ? 'success' : 'error',
            esc_html($notice['message'])
        );
    }
}
