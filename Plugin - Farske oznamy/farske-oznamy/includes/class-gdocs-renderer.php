<?php

/**
 * Renders Google Docs API structured payload to HTML.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Oznamy_GDocs_Renderer')) {
    return;
}

class Oznamy_GDocs_Renderer
{
    /**
     * @param array $document Docs API document payload
     * @return string
     */
    public function render($document)
    {
        if (! is_array($document) || empty($document['body']['content']) || ! is_array($document['body']['content'])) {
            return '';
        }

        $context = array(
            'lists' => is_array($document['lists'] ?? null) ? $document['lists'] : array(),
            'inlineObjects' => is_array($document['inlineObjects'] ?? null) ? $document['inlineObjects'] : array(),
        );

        return $this->render_structural_elements($document['body']['content'], $context);
    }

    /**
     * @param array<int, array> $elements
     * @param array<string, mixed> $context
     * @return string
     */
    private function render_structural_elements($elements, $context)
    {
        $html = '';
        $list_stack = array();

        foreach ($elements as $element) {
            if (! is_array($element)) {
                continue;
            }

            if (! empty($element['table'])) {
                $html .= $this->close_all_lists($list_stack);
                $html .= $this->render_table($element['table'], $context);
                continue;
            }

            if (empty($element['paragraph']) || ! is_array($element['paragraph'])) {
                continue;
            }

            $paragraph = $element['paragraph'];
            $inner = $this->render_paragraph_inner($paragraph);

            // Blank paragraphs are layout, not content: they never produce output and do not split a list.
            if ($this->is_blank_html($inner)) {
                continue;
            }

            $bullet = $paragraph['bullet'] ?? null;

            if (is_array($bullet)) {
                $html .= $this->render_list_item($paragraph, $bullet, $inner, $context, $list_stack);
                continue;
            }

            $html .= $this->close_all_lists($list_stack);
            $html .= $this->render_paragraph($paragraph, $inner);
        }

        $html .= $this->close_all_lists($list_stack);

        return $html;
    }

    /**
     * @param array<string, mixed> $paragraph
     * @param array<string, mixed> $bullet
     * @param string $inner Already rendered, non-blank paragraph content.
     * @param array<string, mixed> $context
     * @param array<int, array<string, mixed>> $list_stack
     * @return string
     */
    private function render_list_item($paragraph, $bullet, $inner, $context, &$list_stack)
    {
        $list_id = (string) ($bullet['listId'] ?? '');
        $nesting_level = (int) ($bullet['nestingLevel'] ?? 0);
        $list_info = $this->get_list_level_info($context['lists'], $list_id, $nesting_level);
        $list_tag = $list_info['tag'];
        $list_style = $list_info['style'];

        $html = '';

        while (count($list_stack) > $nesting_level + 1) {
            $html .= '</li></' . array_pop($list_stack)['tag'] . '>';
        }

        if (count($list_stack) === $nesting_level + 1) {
            $top = end($list_stack);
            if ($top && $top['tag'] !== $list_tag) {
                $html .= '</li></' . array_pop($list_stack)['tag'] . '>';
            } else {
                $html .= '</li><li>';
            }
        }

        while (count($list_stack) < $nesting_level + 1) {
            $level_tag = count($list_stack) === $nesting_level ? $list_tag : 'ul';
            $level_style = count($list_stack) === $nesting_level ? $list_style : '';
            $html .= '<' . $level_tag . $this->format_attrs(array(
                'class' => 'oznamy-list-lvl-' . count($list_stack),
                'style' => $level_style,
            )) . '><li>';
            $list_stack[] = array('tag' => $level_tag);
        }

        $paragraph_style = is_array($paragraph['paragraphStyle'] ?? null) ? $paragraph['paragraphStyle'] : array();
        $style = $this->build_paragraph_style($paragraph_style, true);

        if ('' === $style) {
            $html .= $inner;
        } else {
            $html .= '<div' . $this->format_attrs(array('style' => $style)) . '>' . $inner . '</div>';
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $paragraph
     * @param string $inner Already rendered, non-blank paragraph content.
     * @return string
     */
    private function render_paragraph($paragraph, $inner)
    {
        $paragraph_style = is_array($paragraph['paragraphStyle'] ?? null) ? $paragraph['paragraphStyle'] : array();
        $tag = $this->resolve_paragraph_tag($paragraph_style);
        $style = $this->build_paragraph_style($paragraph_style);

        return '<' . $tag . $this->format_attrs(array('style' => $style)) . '>' . $inner . '</' . $tag . '>';
    }

    /**
     * Render the text of one paragraph.
     *
     * Line breaks are normalised here so Docs layout never turns into empty lines: the newline that
     * terminates every paragraph is not a break, and leading, trailing or repeated Shift+Enter breaks collapse.
     *
     * @param array<string, mixed> $paragraph
     * @return string
     */
    private function render_paragraph_inner($paragraph)
    {
        $items = array();
        $elements = is_array($paragraph['elements'] ?? null) ? $paragraph['elements'] : array();

        foreach ($elements as $element) {
            // Inline images embedded directly in Google Docs text are intentionally ignored.
            // The plugin keeps gallery images in the Drive folder separate from document body content.
            if (! is_array($element) || empty($element['textRun']) || ! is_array($element['textRun'])) {
                continue;
            }

            $content = $this->strip_placeholder_chars((string) ($element['textRun']['content'] ?? ''));
            $content = preg_replace('/\r\n|[\r\x{000B}\x{000C}\x{0085}\x{2028}\x{2029}]/u', "\n", $content);
            $text_style = is_array($element['textRun']['textStyle'] ?? null) ? $element['textRun']['textStyle'] : array();

            foreach (explode("\n", (string) $content) as $index => $part) {
                if ($index > 0) {
                    $items[] = array('break' => true);
                }
                if ('' !== $part) {
                    $items[] = array('text' => $part, 'style' => $text_style);
                }
            }
        }

        $html = '';
        foreach ($this->normalize_line_breaks($items) as $item) {
            $html .= isset($item['break']) ? '<br>' : $this->render_text($item['text'], $item['style']);
        }

        return $html;
    }

    /**
     * Drop leading and trailing breaks and collapse repeated ones, ignoring whitespace-only text between them.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function normalize_line_breaks($items)
    {
        $output = array();

        foreach ($items as $item) {
            if (! isset($item['break'])) {
                $output[] = $item;
                continue;
            }

            $whitespace = array();
            while ($output) {
                $last = end($output);
                if (! isset($last['text']) || ! $this->is_blank_text($last['text'])) {
                    break;
                }
                $whitespace[] = array_pop($output);
            }

            $previous = end($output);
            if (false === $previous || isset($previous['break'])) {
                continue;
            }

            $output = array_merge($output, array_reverse($whitespace));
            $output[] = $item;
        }

        while ($output) {
            $last = end($output);
            if (isset($last['text']) && ! $this->is_blank_text($last['text'])) {
                break;
            }
            array_pop($output);
        }

        return $output;
    }

    /**
     * @param string $text
     * @return bool
     */
    private function is_blank_text($text)
    {
        return '' === preg_replace('/[\s\x{00A0}\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]+/u', '', (string) $text);
    }

    /**
     * @param string $html
     * @return bool
     */
    private function is_blank_html($html)
    {
        return $this->is_blank_text(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param string $content
     * @param array<string, mixed> $text_style
     * @return string
     */
    private function render_text($content, $text_style)
    {
        $content = esc_html($content);
        $content = str_replace("\t", '<span class="oznamy-tab" aria-hidden="true"></span>', $content);

        if (! empty($text_style['link']['url'])) {
            $url = esc_url_raw((string) $text_style['link']['url']);
            if ($url) {
                return '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . $this->wrap_text_runs($content, $text_style) . '</a>';
            }
        }

        return $this->wrap_text_runs($content, $text_style);
    }

    /**
     * Google Docs may inject a placeholder replacement character for missing or unsupported inline objects.
     * These placeholders should never be displayed in imported text.
     *
     * @param string $content
     * @return string
     */
    private function strip_placeholder_chars($content)
    {
        $content = preg_replace('/[\x{FFFC}\x{FFFD}\x{FEFF}\x{0000}\x{001A}]/u', '', $content);

        return is_string($content) ? $content : '';
    }

    /**
     * Only semantic emphasis is carried over; colour, size and spacing come from the site's CSS.
     *
     * @param string $content
     * @param array<string, mixed> $text_style
     * @return string
     */
    private function wrap_text_runs($content, $text_style)
    {
        $open = '';
        $close = '';

        if (! empty($text_style['bold'])) {
            $open .= '<strong>';
            $close = '</strong>' . $close;
        }

        if (! empty($text_style['italic'])) {
            $open .= '<em>';
            $close = '</em>' . $close;
        }

        if (! empty($text_style['underline'])) {
            $open .= '<u>';
            $close = '</u>' . $close;
        }

        if (! empty($text_style['strikethrough'])) {
            $open .= '<span style="text-decoration:line-through">';
            $close = '</span>' . $close;
        }

        return $open . $content . $close;
    }

    /**
     * @param array<string, mixed> $table
     * @param array<string, mixed> $context
     * @return string
     */
    private function render_table($table, $context)
    {
        $rows = is_array($table['tableRows'] ?? null) ? $table['tableRows'] : array();
        if (empty($rows)) {
            return '';
        }

        $html = '<table class="oznamy-table"><tbody>';

        foreach ($rows as $row) {
            if (empty($row['tableCells']) || ! is_array($row['tableCells'])) {
                continue;
            }

            $html .= '<tr>';
            foreach ($row['tableCells'] as $cell) {
                $cell_content = is_array($cell['content'] ?? null) ? $cell['content'] : array();
                $html .= '<td>' . $this->render_structural_elements($cell_content, $context) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';

        return $html;
    }

    /**
     * @param array<string, mixed> $paragraph_style
     * @return string
     */
    private function resolve_paragraph_tag($paragraph_style)
    {
        $named = (string) ($paragraph_style['namedStyleType'] ?? '');
        $map = array(
            'HEADING_1' => 'h1',
            'HEADING_2' => 'h2',
            'HEADING_3' => 'h3',
            'HEADING_4' => 'h4',
            'HEADING_5' => 'h5',
            'HEADING_6' => 'h6',
        );

        return $map[$named] ?? 'p';
    }

    /**
     * Only alignment and indentation are carried over from Docs: centred (and right-aligned) text stays,
     * justified or start-aligned text uses the site default. Line height and spacing come from the site's CSS.
     *
     * @param array<string, mixed> $paragraph_style
     * @return string
     */
    private function build_paragraph_style($paragraph_style, $for_list_item = false)
    {
        $styles = array();

        $alignment_map = array(
            'CENTER' => 'center',
            'END' => 'right',
        );
        $alignment = strtoupper((string) ($paragraph_style['alignment'] ?? ''));
        if (isset($alignment_map[$alignment])) {
            $styles[] = 'text-align:' . $alignment_map[$alignment];
        }

        if (! $for_list_item) {
            $margin_left = $this->dimension_to_pt($paragraph_style['indentStart'] ?? null);
            if (null !== $margin_left) {
                $styles[] = 'margin-left:' . $margin_left;
            }

            $margin_right = $this->dimension_to_pt($paragraph_style['indentEnd'] ?? null);
            if (null !== $margin_right) {
                $styles[] = 'margin-right:' . $margin_right;
            }

            $text_indent = $this->dimension_to_pt($paragraph_style['indentFirstLine'] ?? null);
            if (null !== $text_indent) {
                $styles[] = 'text-indent:' . $text_indent;
            }
        }

        return implode(';', $styles);
    }

    /**
     * @param array<string, mixed> $lists
     * @param string $list_id
     * @param int $nesting_level
     * @return array{tag:string,style:string}
     */
    private function get_list_level_info($lists, $list_id, $nesting_level)
    {
        $glyph_type = '';
        if (! empty($lists[$list_id]['listProperties']['nestingLevels'][$nesting_level]['glyphType'])) {
            $glyph_type = (string) $lists[$list_id]['listProperties']['nestingLevels'][$nesting_level]['glyphType'];
        }

        $ordered_types = array('DECIMAL', 'ZERO_DECIMAL', 'UPPER_ALPHA', 'ALPHA', 'UPPER_ROMAN', 'ROMAN', 'LOWER_ALPHA', 'LOWER_ROMAN');
        $is_ordered = in_array($glyph_type, $ordered_types, true);
        $tag = $is_ordered ? 'ol' : 'ul';
        $style = '';

        $style_map = array(
            'UPPER_ALPHA' => 'upper-alpha',
            'LOWER_ALPHA' => 'lower-alpha',
            'ALPHA' => 'lower-alpha',
            'UPPER_ROMAN' => 'upper-roman',
            'LOWER_ROMAN' => 'lower-roman',
            'ROMAN' => 'lower-roman',
            'DECIMAL' => 'decimal',
            'ZERO_DECIMAL' => 'decimal-leading-zero',
            'DISC' => 'disc',
            'CIRCLE' => 'circle',
            'SQUARE' => 'square',
        );

        if (! empty($style_map[$glyph_type])) {
            $style = 'list-style-type:' . $style_map[$glyph_type];
        }

        return array('tag' => $tag, 'style' => $style);
    }

    /**
     * @param array<int, array<string, mixed>> $list_stack
     * @return string
     */
    private function close_all_lists(&$list_stack)
    {
        $html = '';
        while (! empty($list_stack)) {
            $entry = array_pop($list_stack);
            $html .= '</li></' . $entry['tag'] . '>';
        }
        return $html;
    }

    /**
     * @param mixed $dimension
     * @return string|null
     */
    private function dimension_to_pt($dimension)
    {
        if (! is_array($dimension) || ! isset($dimension['magnitude'])) {
            return null;
        }

        $magnitude = (float) $dimension['magnitude'];
        if (0.0 === $magnitude) {
            return null;
        }

        $unit = strtolower((string) ($dimension['unit'] ?? 'pt'));
        if (! in_array($unit, array('pt', 'px', 'em', 'rem'), true)) {
            $unit = 'pt';
        }

        return $magnitude . $unit;
    }

    /**
     * @param array<string, string> $attrs
     * @return string
     */
    private function format_attrs($attrs)
    {
        $pairs = array();
        foreach ($attrs as $name => $value) {
            if ('' === (string) $value) {
                continue;
            }
            $pairs[] = $name . '="' . esc_attr((string) $value) . '"';
        }

        return empty($pairs) ? '' : ' ' . implode(' ', $pairs);
    }
}
