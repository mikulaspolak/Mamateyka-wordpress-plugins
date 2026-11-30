<?php

namespace BreakdanceElementsByMiki;

use function Breakdance\Elements\c;

\Breakdance\ElementStudio\registerElementForEditing(
    'BreakdanceElementsByMiki\\SectionNavigationNavigaciaSekcii',
    \Breakdance\Util\getDirectoryPathRelativeToPluginFolder(__DIR__)
);

class SectionNavigationNavigaciaSekcii extends \Breakdance\Elements\Element
{
    private const ID_PREFIX = 'sekcia-';
    private const MAX_DETECTED_SECTIONS = 100;

    /**
     * Control slug (and saved property name) for a section ID; section-navigation.js must build the same slug.
     */
    public static function slugForId(string $id): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($id)), '_');
    }

    /**
     * Default item text made from the ID: sekcia-orientacne-dni -> "Orientacne dni" (same as the script does).
     */
    public static function labelFromId(string $id): string
    {
        $text = trim((string) preg_replace('/-+/', ' ', substr($id, strlen(self::ID_PREFIX))));

        // mbstring is optional; IDs are normally plain ASCII, where ucfirst() gives the same result.
        if (function_exists('mb_strtoupper') && function_exists('mb_substr')) {
            return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        }

        return ucfirst($text);
    }

    /**
     * The ID of the page the editor is opening: Breakdance sends it as POST "id" when it loads the document
     * (the same request that asks for the element controls); later requests only carry the editor URL as referer.
     */
    private static function builderPostId(): int
    {
        if (!function_exists('current_user_can')) {
            return 0;
        }

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

        if ($id <= 0 && function_exists('wp_get_referer')) {
            $referer = wp_get_referer();
            $query = $referer ? (string) parse_url($referer, PHP_URL_QUERY) : '';
            parse_str($query, $args);

            if (isset($args['breakdance'], $args['id'])) {
                $id = (int) $args['id'];
            }
        }

        return $id > 0 && current_user_can('edit_post', $id) ? $id : 0;
    }

    /**
     * Sections with an ID starting with "sekcia-" in the saved content of the page, in page order.
     *
     * @return array<string, string> section ID => text used when nothing is typed (made from the ID)
     */
    public static function detectSections(int $postId): array
    {
        if ($postId <= 0 || !function_exists('Breakdance\\Data\\get_tree')) {
            return [];
        }

        $tree = \Breakdance\Data\get_tree($postId);
        $children = is_array($tree) ? ($tree['root']['children'] ?? null) : null;
        $found = [];

        if (is_array($children)) {
            self::collectSections($children, $found);
        }

        return $found;
    }

    private static function collectSections(array $nodes, array &$found): void
    {
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }

            $advanced = $node['data']['properties']['settings']['advanced'] ?? null;

            if (is_array($advanced)) {
                $id = is_string($advanced['id'] ?? null) ? trim($advanced['id']) : '';

                // The ID can also be set as a custom attribute named "id".
                if ($id === '') {
                    foreach (is_array($advanced['attributes'] ?? null) ? $advanced['attributes'] : [] as $attribute) {
                        if (is_array($attribute) && strtolower(trim((string) ($attribute['name'] ?? ''))) === 'id') {
                            $id = trim((string) ($attribute['value'] ?? ''));
                            break;
                        }
                    }
                }

                if (strlen($id) > strlen(self::ID_PREFIX) && str_starts_with($id, self::ID_PREFIX) && !isset($found[$id])) {
                    $found[$id] = self::labelFromId($id);
                }
            }

            if (is_array($node['children'] ?? null)) {
                self::collectSections($node['children'], $found);
            }
        }
    }

    /**
     * One text field per section found on the page being edited. They are built when the editor opens,
     * so they follow the saved content of the page.
     */
    private static function itemTextControls(): array
    {
        static $controls = null;

        if ($controls !== null) {
            return $controls;
        }

        $controls = [];

        foreach (array_slice(self::detectSections(self::builderPostId()), 0, self::MAX_DETECTED_SECTIONS, true) as $id => $text) {
            $slug = self::slugForId((string) $id);

            if ($slug === '' || isset($controls[$slug])) {
                continue;
            }

            $controls[$slug] = c($slug, (string) $id, [], ['type' => 'text', 'layout' => 'vertical', 'placeholder' => $text], false, false);
        }

        return $controls;
    }

    public static function uiIcon()
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="2.5" y="7" width="19" height="10" rx="3"/><path d="M6 12h3M11.5 12h3M17 12h1"/><path d="M6 14.5h3"/></svg>';
    }

    public static function tag()
    {
        return 'div';
    }

    public static function tagOptions()
    {
        return [];
    }

    public static function name()
    {
        return t('Section Navigation');
    }

    public static function className()
    {
        return 'bde-miki-section-navigation';
    }

    public static function category()
    {
        return 'miki-elements';
    }

    public static function slug()
    {
        return __CLASS__;
    }

    public static function template()
    {
        // The editor message is translated here because Twig cannot call t(); it is only shown in the editor.
        return str_replace(
            '%%EMPTY_TEXT%%',
            esc_attr(t('No sections with an ID starting with "sekcia-" were found on this page.')),
            file_get_contents(__DIR__ . '/html.twig')
        );
    }

    public static function defaultCss()
    {
        return file_get_contents(__DIR__ . '/default.css');
    }

    public static function cssTemplate()
    {
        return file_get_contents(__DIR__ . '/css.twig');
    }

    public static function defaultProperties()
    {
        // Nothing is saved by default: the text fields start empty and the grey placeholder is used.
        return false;
    }

    public static function contentControls()
    {
        $itemTextControls = self::itemTextControls();
        $hint = $itemTextControls
            ? t('Sections with an ID starting with "sekcia-" are listed automatically. Type a text to replace the grey one.')
            : t('No section with an ID starting with "sekcia-" found. Save the page and reload the editor.');

        return [
            c(
                'labels',
                t('Menu item texts'),
                array_merge(
                    [
                        c(
                            'labels_hint',
                            t('Automatic menu'),
                            [],
                            ['type' => 'alert_box', 'layout' => 'vertical', 'alertBoxOptions' => ['style' => 'info', 'content' => '<p>' . $hint . '</p>']],
                            false,
                            false
                        ),
                    ],
                    array_values($itemTextControls)
                ),
                ['type' => 'section', 'layout' => 'vertical'],
                false,
                false
            ),
        ];
    }

    public static function designControls()
    {
        return [];
    }

    public static function settingsControls()
    {
        return [];
    }

    public static function nestingRule()
    {
        return ['type' => 'final'];
    }
}
