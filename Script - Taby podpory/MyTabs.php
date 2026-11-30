<?php

/**
 * Shortcode: [myTabs name="podporte" buttons="Podporiť finančne;Zapojiť sa"]
 *
 * Vykresľuje len navigáciu (tlačidlá) + CSS/JS. Obsah jednotlivých tabov
 * (napr. <div id="podporte1">, <div id="podporte2">) sa vytvára inde na
 * stránke a tento kód ho iba zobrazuje/skrýva podľa id.
 *
 * Ak je samotná navigácia skrytá (napr. cez Breakdance pre dané zariadenie),
 * zobrazia sa všetky taby naraz.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('my_tabs_slugify')) {
    // Prevedie text na URL hash slug (bez diakritiky, lowercase, medzery na pomlčky)
    function my_tabs_slugify($text)
    {
        $diacritics_map = [
            'á' => 'a',
            'ä' => 'a',
            'č' => 'c',
            'ď' => 'd',
            'é' => 'e',
            'ě' => 'e',
            'í' => 'i',
            'ľ' => 'l',
            'ĺ' => 'l',
            'ň' => 'n',
            'ó' => 'o',
            'ô' => 'o',
            'ŕ' => 'r',
            'š' => 's',
            'ť' => 't',
            'ú' => 'u',
            'ů' => 'u',
            'ý' => 'y',
            'ž' => 'z',
            'Á' => 'A',
            'Ä' => 'A',
            'Č' => 'C',
            'Ď' => 'D',
            'É' => 'E',
            'Ě' => 'E',
            'Í' => 'I',
            'Ľ' => 'L',
            'Ĺ' => 'L',
            'Ň' => 'N',
            'Ó' => 'O',
            'Ô' => 'O',
            'Ŕ' => 'R',
            'Š' => 'S',
            'Ť' => 'T',
            'Ú' => 'U',
            'Ů' => 'U',
            'Ý' => 'Y',
            'Ž' => 'Z',
        ];

        $text = strtr($text, $diacritics_map);
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);

        return trim($text, '-');
    }
}

if (!function_exists('my_tabs_label_max_width')) {
    // Pre viacslovné texty vráti užšiu šírku (v "ch"), aby sa pekne zalomili na 2+ riadky namiesto roztiahnutia na celú šírku tlačidla; jedno dlhé slovo si šírku nevyžiada (0 = bez obmedzenia)
    function my_tabs_label_max_width($label)
    {
        $words = array_filter(preg_split('/\s+/u', trim($label)));
        if (count($words) <= 1) {
            return 0;
        }

        $chars = function_exists('mb_strlen') ? mb_strlen($label, 'UTF-8') : strlen($label);

        return max(8, (int) ceil($chars * 0.62));
    }
}

if (!function_exists('my_tabs_sanitize_name')) {
    // Očistí "name" atribút pre použitie v HTML id/data atribútoch, zachová veľkosť písmen
    function my_tabs_sanitize_name($name)
    {
        $name = preg_replace('/[^A-Za-z0-9_-]/', '', $name);

        return trim($name, '-_');
    }
}

if (!function_exists('my_tabs_render_assets')) {
    // CSS + JS spoločné pre všetky inštancie shortcode na stránke (vypíše sa len raz)
    function my_tabs_render_assets()
    {
        ob_start();
?>
        <style>
            .custom-tabs {
                --tabs-accent: #537891;
                --tabs-accent-dark: #3f6178;
                --tabs-border: #d9e2e8;
                --tabs-surface: #e9eef1;
                --tabs-inactive: #e9eef1;
                --tabs-inactive-hover: #dbe6ec;
                --tabs-text: #29404e;
                --tabs-inactive-text: #70818b;
                width: 100%;
                margin: 0;
                padding: 0;
                background: var(--tabs-surface);
                box-sizing: border-box;
            }

            .custom-tabs__list {
                display: grid;
                gap: 0;
                width: 100%;
            }

            .custom-tabs__button {
                min-width: 0;
                min-height: 3.25rem;
                padding: 0.75rem 1rem;
                border: 0;
                border-radius: 0;
                background: var(--tabs-inactive);
                color: var(--tabs-inactive-text);
                cursor: pointer;
                font: inherit;
                font-weight: 700;
                line-height: 1.25;
                letter-spacing: 0.02em;
                text-align: center;
                white-space: normal;
                transition:
                    background-color 180ms ease,
                    box-shadow 180ms ease,
                    color 180ms ease,
                    transform 180ms ease;
                position: relative;
            }

            .custom-tabs__button-label {
                display: inline-block;
                max-width: 100%;
                text-wrap: balance;
                overflow-wrap: break-word;
                word-break: normal;
            }

            .custom-tabs__button:focus-visible {
                outline: 3px solid rgba(83, 120, 145, 0.35);
                outline-offset: 2px;
            }

            .custom-tabs__button.active {
                background: var(--tabs-accent);
                box-shadow: 0 0.25rem 0.75rem rgba(63, 97, 120, 0.2);
                color: #fff;
                border-radius: 20px 20px 0 0;
            }

            /* Hover only for real pointers: touch taps would otherwise get stuck in :hover, keeping the darker shade active */
            @media (hover: hover) and (pointer: fine) {
                .custom-tabs__button:hover {
                    background: var(--tabs-inactive-hover);
                    color: var(--tabs-accent-dark);
                    transform: translateY(-1px);
                }

                .custom-tabs__button.active:hover {
                    background: var(--tabs-accent-dark);
                    color: #fff;
                }
            }

            .custom-tabs__content {
                opacity: 0;
                transform: translateY(0.5rem);
                transition:
                    opacity 260ms ease,
                    transform 260ms ease;
            }

            .custom-tabs__content--visible {
                opacity: 1;
                transform: translateY(0);
            }

            @media (max-width: 480px) {
                .custom-tabs__button {
                    min-height: 3rem;
                    padding: 0.625rem 0.375rem;
                    font-size: 0.875rem;
                }

                .custom-tabs__button.active {
                    border-radius: 10px 10px 0 0;
                }
            }

            @media (prefers-reduced-motion: reduce) {

                .custom-tabs__button,
                .custom-tabs__content {
                    transition-duration: 0.01ms;
                }
            }
        </style>
        <script>
            document.addEventListener("DOMContentLoaded", function() {
                var instances = [];

                document.querySelectorAll(".custom-tabs[data-tabs]").forEach(function(nav) {
                    var mapping;
                    try {
                        mapping = JSON.parse(nav.getAttribute("data-tabs"));
                    } catch (e) {
                        return;
                    }
                    if (!mapping || !mapping.length) {
                        return;
                    }

                    var buttons = {};
                    nav.querySelectorAll("[data-tab]").forEach(function(button) {
                        buttons[button.getAttribute("data-tab")] = button;
                    });

                    var contents = {};
                    mapping.forEach(function(item) {
                        contents[item.slug] = document.getElementById(item.contentId);
                    });

                    var slugs = mapping.map(function(item) {
                        return item.slug;
                    });

                    var instance = {
                        slugs: slugs,
                        current: null,
                        navVisible: true
                    };

                    // Navigácia skrytá (napr. cez Breakdance na danom zariadení) = zobraz všetky taby naraz
                    function showAll() {
                        Object.keys(contents).forEach(function(key) {
                            var content = contents[key];
                            if (content) {
                                content.classList.remove("custom-tabs__content", "custom-tabs__content--visible");
                                content.style.display = "";
                            }
                        });
                    }

                    function showTab(slug, updateUrl) {
                        if (slugs.indexOf(slug) === -1) {
                            slug = slugs[0];
                        }

                        if (!instance.navVisible) {
                            instance.current = slug;
                            showAll();
                            return;
                        }

                        Object.keys(contents).forEach(function(key) {
                            var content = contents[key];
                            if (content) {
                                content.classList.remove("custom-tabs__content--visible");
                                content.style.display = "none";
                            }
                        });

                        Object.keys(buttons).forEach(function(key) {
                            buttons[key].classList.remove("active");
                            buttons[key].setAttribute("aria-selected", "false");
                        });

                        var activeContent = contents[slug];
                        if (activeContent) {
                            activeContent.classList.add("custom-tabs__content");
                            activeContent.style.display = "block";

                            requestAnimationFrame(function() {
                                activeContent.classList.add("custom-tabs__content--visible");
                            });
                        }

                        var activeButton = buttons[slug];
                        if (activeButton) {
                            activeButton.classList.add("active");
                            activeButton.setAttribute("aria-selected", "true");
                        }

                        instance.current = slug;

                        if (updateUrl) {
                            history.pushState(null, "", "#" + slug);
                        }
                    }

                    instance.showTab = showTab;

                    Object.keys(buttons).forEach(function(slug) {
                        buttons[slug].addEventListener("click", function(event) {
                            event.preventDefault();
                            showTab(slug, true);
                        });
                    });

                    var initialHash = window.location.hash.replace("#", "");
                    instance.current = slugs.indexOf(initialHash) !== -1 ? initialHash : slugs[0];

                    function syncVisibility() {
                        var visible = nav.getClientRects().length > 0;
                        if (visible === instance.navVisible && instance.initialized) {
                            return;
                        }
                        instance.initialized = true;
                        instance.navVisible = visible;
                        showTab(instance.current, false);
                    }

                    syncVisibility();

                    if (window.ResizeObserver) {
                        new ResizeObserver(syncVisibility).observe(nav);
                    } else {
                        window.addEventListener("resize", syncVisibility);
                    }

                    instances.push(instance);
                });

                function syncFromHash() {
                    var hash = window.location.hash.replace("#", "");
                    instances.forEach(function(instance) {
                        if (instance.slugs.indexOf(hash) !== -1 && instance.current !== hash) {
                            instance.showTab(hash, false);
                        }
                    });
                }

                // Fungovanie tlačidiel Späť / Dopredu a priamych odkazov s hashom
                window.addEventListener("popstate", syncFromHash);
                window.addEventListener("hashchange", syncFromHash);
            });
        </script>
    <?php
        return ob_get_clean();
    }
}

if (!function_exists('my_tabs_shortcode')) {
    function my_tabs_shortcode($atts)
    {
        static $assets_printed = false;

        $atts = shortcode_atts(
            [
                'name' => '',
                'buttons' => '',
            ],
            $atts,
            'myTabs'
        );

        $name = my_tabs_sanitize_name($atts['name']);
        if ($name === '') {
            return '';
        }

        $labels = array_values(array_filter(array_map('trim', explode(';', $atts['buttons']))));
        if (empty($labels)) {
            return '';
        }

        $tabs = [];
        $used_slugs = [];
        foreach ($labels as $index => $label) {
            $base_slug = my_tabs_slugify($label);
            $slug = $base_slug;
            $suffix = 2;
            while (isset($used_slugs[$slug])) {
                $slug = $base_slug . '-' . $suffix;
                $suffix++;
            }
            $used_slugs[$slug] = true;

            $tabs[] = [
                'label' => $label,
                'labelMaxWidth' => my_tabs_label_max_width($label),
                'slug' => $slug,
                'contentId' => $name . ($index + 1),
            ];
        }

        $data_tabs = wp_json_encode(
            array_map(function ($tab) {
                return ['slug' => $tab['slug'], 'contentId' => $tab['contentId']];
            }, $tabs)
        );

        $aria_label = implode(' / ', wp_list_pluck($tabs, 'label'));

        ob_start();
    ?>
        <nav
            class="custom-tabs"
            data-name="<?php echo esc_attr($name); ?>"
            data-tabs='<?php echo esc_attr($data_tabs); ?>'
            aria-label="<?php echo esc_attr($aria_label); ?>">
            <div
                class="custom-tabs__list"
                role="tablist"
                aria-orientation="horizontal"
                style="grid-template-columns: repeat(<?php echo (int) count($tabs); ?>, minmax(0, 1fr));">
                <?php foreach ($tabs as $index => $tab) : ?>
                    <button
                        id="tabs-<?php echo esc_attr($name); ?>-btn-<?php echo (int) ($index + 1); ?>"
                        class="custom-tabs__button"
                        type="button"
                        role="tab"
                        data-tab="<?php echo esc_attr($tab['slug']); ?>"
                        aria-controls="<?php echo esc_attr($tab['contentId']); ?>"
                        aria-selected="false"><span class="custom-tabs__button-label" <?php echo $tab['labelMaxWidth'] ? ' style="max-width: ' . (int) $tab['labelMaxWidth'] . 'ch;"' : ''; ?>><?php echo esc_html($tab['label']); ?></span></button>
                <?php endforeach; ?>
            </div>
        </nav>
<?php
        $output = ob_get_clean();

        if (!$assets_printed) {
            $assets_printed = true;
            $output .= my_tabs_render_assets();
        }

        return $output;
    }

    add_shortcode('myTabs', 'my_tabs_shortcode');
}
