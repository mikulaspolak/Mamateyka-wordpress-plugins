<?php

/**
 * Tiny PDF writer: grayscale rectangles, lines and Unicode text in embedded TrueType fonts.
 *
 * It exists so that the plugin needs no third-party PDF library. Coordinates are in points
 * with the origin in the top-left corner of the page.
 */

if (! defined('ABSPATH')) {
    exit;
}

if (class_exists('Umysly_Pdf')) {
    return;
}

class Umysly_Pdf
{
    /** @var array<string, array<string, mixed>> */
    private $fonts = array();

    /** @var array<int, array{w:float,h:float,content:string}> */
    private $pages = array();

    /** @var int */
    private $current = -1;

    /** @var string */
    private $title;

    /**
     * @param string $title Document title stored in the PDF metadata.
     */
    public function __construct($title = '')
    {
        $this->title = $title;
    }

    /**
     * @param string $key Name used in text calls.
     * @param string $path Path to a static TrueType font (glyf outlines).
     * @return void
     * @throws RuntimeException When the font cannot be read.
     */
    public function add_font($key, $path)
    {
        $data = is_readable($path) ? file_get_contents($path) : false;
        if (false === $data || strlen($data) < 12) {
            throw new RuntimeException('Font sa nepodarilo načítať.');
        }

        $this->fonts[$key] = $this->parse_font($data);
        $this->fonts[$key]['used'] = array();
    }

    /**
     * @param float $width
     * @param float $height
     * @return void
     */
    public function add_page($width, $height)
    {
        $this->pages[] = array('w' => (float) $width, 'h' => (float) $height, 'content' => '');
        $this->current = count($this->pages) - 1;
    }

    /**
     * @param string $key
     * @param float $size
     * @param string $text UTF-8
     * @return float Width in points.
     */
    public function text_width($key, $size, $text)
    {
        $font = $this->fonts[$key];
        $units = 0;
        foreach (self::code_points($text) as $code) {
            $units += $font['widths'][self::glyph_of($font, $code)] ?? 0;
        }

        return $units * $size / 1000;
    }

    /**
     * Draw one line of text.
     *
     * @param string $key
     * @param float $size
     * @param float $x Left edge.
     * @param float $baseline Distance of the baseline from the top of the page.
     * @param string $text UTF-8
     * @param float $gray 0 = black, 1 = white.
     * @return void
     */
    public function text($key, $size, $x, $baseline, $text, $gray = 0.0)
    {
        if ('' === $text) {
            return;
        }

        $font = &$this->fonts[$key];
        $hex = '';
        foreach (self::code_points($text) as $code) {
            $glyph = self::glyph_of($font, $code);
            $font['used'][$glyph] = $code;
            $hex .= sprintf('%04X', $glyph);
        }
        unset($font);

        $y = $this->pages[$this->current]['h'] - $baseline;
        $this->emit(sprintf('BT %s g /%s %s Tf %s %s Td <%s> Tj ET', self::num($gray), $this->font_name($key), self::num($size), self::num($x), self::num($y), $hex));
    }

    /**
     * @param float $x
     * @param float $y Top edge.
     * @param float $w
     * @param float $h
     * @param float|null $fill Gray level to fill with, null for none.
     * @return void
     */
    public function rect($x, $y, $w, $h, $fill)
    {
        if (null === $fill) {
            return;
        }

        $this->emit(sprintf('%s g %s %s %s %s re f', self::num($fill), self::num($x), self::num($this->pages[$this->current]['h'] - $y - $h), self::num($w), self::num($h)));
    }

    /**
     * @param float $x1
     * @param float $y1
     * @param float $x2
     * @param float $y2
     * @param float $width
     * @param float $gray
     * @return void
     */
    public function line($x1, $y1, $x2, $y2, $width, $gray = 0.0)
    {
        $page_height = $this->pages[$this->current]['h'];
        $this->emit(sprintf(
            '%s G %s w %s %s m %s %s l S',
            self::num($gray),
            self::num($width),
            self::num($x1),
            self::num($page_height - $y1),
            self::num($x2),
            self::num($page_height - $y2)
        ));
    }

    /**
     * @return string The finished PDF file.
     */
    public function output()
    {
        $objects = array();
        $add = static function ($body) use (&$objects) {
            $objects[] = $body;

            return count($objects);
        };

        // Objects 1 and 2 are reserved for the catalog and the page tree.
        $add('');
        $add('');

        $font_refs = array();
        foreach ($this->fonts as $key => $font) {
            $font_refs[$key] = $this->write_font($key, $font, $add);
        }
        $resources = '<< /Font << ';
        foreach ($font_refs as $key => $ref) {
            $resources .= '/' . $this->font_name($key) . ' ' . $ref . ' 0 R ';
        }
        $resources .= '>> >>';

        $kids = array();
        foreach ($this->pages as $page) {
            $stream = self::stream($page['content']);
            $content = $add($stream);
            $kids[] = $add(sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>',
                self::num($page['w']),
                self::num($page['h']),
                $resources,
                $content
            ));
        }

        $info = $add('<< /Title ' . self::text_string($this->title) . ' /Producer (Umysly omsi) >>');
        $objects[0] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[1] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static function ($id) {
            return $id . ' 0 R';
        }, $kids)) . '] /Count ' . count($kids) . ' >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = array();
        foreach ($objects as $index => $body) {
            $offsets[$index + 1] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . 'trailer << /Size ' . (count($objects) + 1) . ' /Root 1 0 R /Info ' . $info . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }

    /**
     * @param string $text UTF-8
     * @return int[]
     */
    public static function code_points($text)
    {
        $codes = array();
        $chars = preg_split('//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach (false === $chars ? array() : $chars as $char) {
            $first = ord($char[0]);
            if ($first < 0x80) {
                $codes[] = $first;
            } elseif ($first < 0xE0) {
                $codes[] = (($first & 0x1F) << 6) | (ord($char[1]) & 0x3F);
            } elseif ($first < 0xF0) {
                $codes[] = (($first & 0x0F) << 12) | ((ord($char[1]) & 0x3F) << 6) | (ord($char[2]) & 0x3F);
            } else {
                $codes[] = (($first & 0x07) << 18) | ((ord($char[1]) & 0x3F) << 12) | ((ord($char[2]) & 0x3F) << 6) | (ord($char[3]) & 0x3F);
            }
        }

        return $codes;
    }

    /**
     * @param string $content
     * @return void
     */
    private function emit($content)
    {
        $this->pages[$this->current]['content'] .= $content . "\n";
    }

    /**
     * @param string $key
     * @return string
     */
    private function font_name($key)
    {
        return 'F' . (array_search($key, array_keys($this->fonts), true) + 1);
    }

    /**
     * @param float $value
     * @return string
     */
    private static function num($value)
    {
        return rtrim(rtrim(sprintf('%.3F', $value), '0'), '.');
    }

    /**
     * @param string $data
     * @return string A PDF stream object, Flate compressed when zlib is available.
     */
    private static function stream($data, $extra = '')
    {
        $filter = '';
        if (function_exists('gzcompress')) {
            $compressed = gzcompress($data, 9);
            if (is_string($compressed)) {
                $data = $compressed;
                $filter = ' /Filter /FlateDecode';
            }
        }

        return '<< /Length ' . strlen($data) . $filter . $extra . " >>\nstream\n" . $data . "\nendstream";
    }

    /**
     * @param string $text
     * @return string PDF text string in UTF-16BE.
     */
    private static function text_string($text)
    {
        $out = '';
        foreach (self::code_points($text) as $code) {
            if ($code > 0xFFFF) {
                $code -= 0x10000;
                $out .= sprintf('%04X%04X', 0xD800 + ($code >> 10), 0xDC00 + ($code & 0x3FF));
            } else {
                $out .= sprintf('%04X', $code);
            }
        }

        return '<FEFF' . $out . '>';
    }

    /**
     * @param array<string, mixed> $font
     * @param int $code
     * @return int Glyph id; a question mark stands in for characters the font does not have.
     */
    private static function glyph_of(array $font, $code)
    {
        if (isset($font['cmap'][$code])) {
            return $font['cmap'][$code];
        }

        return $font['cmap'][63] ?? 0;
    }

    /**
     * Write the font objects (Type0 font, CIDFont, descriptor, font file, ToUnicode).
     *
     * @param string $key
     * @param array<string, mixed> $font
     * @param callable $add Appends an object and returns its number.
     * @return int Object number of the Type0 font.
     */
    private function write_font($key, array $font, callable $add)
    {
        $scale = 1000 / $font['units'];
        $base = 'UmyslyNotoSans' . preg_replace('/[^A-Za-z0-9]/', '', ucfirst($key));

        $file = $add(self::stream($font['data'], ' /Length1 ' . strlen($font['data'])));
        $descriptor = $add(sprintf(
            '<< /Type /FontDescriptor /FontName /%s /Flags 32 /FontBBox [%d %d %d %d] /ItalicAngle 0 /Ascent %d /Descent %d /CapHeight %d /StemV 80 /FontFile2 %d 0 R >>',
            $base,
            $font['bbox'][0] * $scale,
            $font['bbox'][1] * $scale,
            $font['bbox'][2] * $scale,
            $font['bbox'][3] * $scale,
            $font['ascent'] * $scale,
            $font['descent'] * $scale,
            714,
            $file
        ));

        ksort($font['used']);
        $widths = '';
        $map = '';
        $entries = 0;
        $bf = array();
        foreach ($font['used'] as $glyph => $code) {
            $widths .= $glyph . ' [' . (int) round(($font['widths'][$glyph] ?? 0)) . '] ';
            $bf[] = sprintf('<%04X> <%s>', $glyph, substr(self::text_string(self::from_code($code)), 5, -1));
            if (100 === ++$entries) {
                $map .= count($bf) . " beginbfchar\n" . implode("\n", $bf) . "\nendbfchar\n";
                $bf = array();
                $entries = 0;
            }
        }
        if (! empty($bf)) {
            $map .= count($bf) . " beginbfchar\n" . implode("\n", $bf) . "\nendbfchar\n";
        }

        $cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n"
            . "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n"
            . "1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n" . $map . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
        $unicode = $add(self::stream($cmap));

        $cid = $add(sprintf(
            '<< /Type /Font /Subtype /CIDFontType2 /BaseFont /%s /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor %d 0 R /DW 0 /W [%s] /CIDToGIDMap /Identity >>',
            $base,
            $descriptor,
            trim($widths)
        ));

        return $add(sprintf(
            '<< /Type /Font /Subtype /Type0 /BaseFont /%s /Encoding /Identity-H /DescendantFonts [%d 0 R] /ToUnicode %d 0 R >>',
            $base,
            $cid,
            $unicode
        ));
    }

    /**
     * @param int $code
     * @return string UTF-8
     */
    private static function from_code($code)
    {
        if ($code < 0x80) {
            return chr($code);
        }
        if ($code < 0x800) {
            return chr(0xC0 | ($code >> 6)) . chr(0x80 | ($code & 0x3F));
        }
        if ($code < 0x10000) {
            return chr(0xE0 | ($code >> 12)) . chr(0x80 | (($code >> 6) & 0x3F)) . chr(0x80 | ($code & 0x3F));
        }

        return chr(0xF0 | ($code >> 18)) . chr(0x80 | (($code >> 12) & 0x3F)) . chr(0x80 | (($code >> 6) & 0x3F)) . chr(0x80 | ($code & 0x3F));
    }

    /**
     * Read the tables of a TrueType font that PDF embedding needs.
     *
     * @param string $data
     * @return array<string, mixed>
     * @throws RuntimeException When the file is not a usable TrueType font.
     */
    private function parse_font($data)
    {
        $tables = array();
        $count = self::u16($data, 4);
        for ($i = 0; $i < $count; $i++) {
            $entry = 12 + $i * 16;
            $tables[substr($data, $entry, 4)] = array(self::u32($data, $entry + 8), self::u32($data, $entry + 12));
        }
        foreach (array('head', 'hhea', 'hmtx', 'maxp', 'cmap', 'glyf', 'loca') as $required) {
            if (! isset($tables[$required])) {
                throw new RuntimeException('Font nie je platný TrueType súbor.');
            }
        }

        $head = $tables['head'][0];
        $hhea = $tables['hhea'][0];
        $units = self::u16($data, $head + 18);
        $metrics = self::u16($data, $hhea + 34);
        $glyphs = self::u16($data, $tables['maxp'][0] + 4);

        $widths = array();
        $hmtx = $tables['hmtx'][0];
        $advance = 0;
        for ($glyph = 0; $glyph < $glyphs; $glyph++) {
            if ($glyph < $metrics) {
                $advance = self::u16($data, $hmtx + $glyph * 4);
            }
            $widths[$glyph] = (int) round($advance * 1000 / $units);
        }

        return array(
            'data' => $data,
            'units' => $units,
            'bbox' => array(self::s16($data, $head + 36), self::s16($data, $head + 38), self::s16($data, $head + 40), self::s16($data, $head + 42)),
            'ascent' => self::s16($data, $hhea + 4),
            'descent' => self::s16($data, $hhea + 6),
            'widths' => $widths,
            'cmap' => $this->parse_cmap($data, $tables['cmap'][0]),
        );
    }

    /**
     * @param string $data
     * @param int $table
     * @return array<int, int> Unicode code point => glyph id.
     */
    private function parse_cmap($data, $table)
    {
        $best = null;
        $records = self::u16($data, $table + 2);
        for ($i = 0; $i < $records; $i++) {
            $platform = self::u16($data, $table + 4 + $i * 8);
            $encoding = self::u16($data, $table + 6 + $i * 8);
            $offset = $table + self::u32($data, $table + 8 + $i * 8);
            $format = self::u16($data, $offset);
            $unicode = 0 === $platform || (3 === $platform && in_array($encoding, array(1, 10), true));
            if ($unicode && in_array($format, array(4, 12), true) && (null === $best || 12 === $format)) {
                $best = array($offset, $format);
            }
        }
        if (null === $best) {
            throw new RuntimeException('Font nemá Unicode tabuľku znakov.');
        }

        $map = array();
        list($offset, $format) = $best;
        if (12 === $format) {
            $groups = self::u32($data, $offset + 12);
            for ($g = 0; $g < $groups; $g++) {
                $at = $offset + 16 + $g * 12;
                $start = self::u32($data, $at);
                $end = self::u32($data, $at + 4);
                $glyph = self::u32($data, $at + 8);
                for ($code = $start; $code <= $end && $code - $start < 70000; $code++) {
                    $map[$code] = $glyph + $code - $start;
                }
            }

            return $map;
        }

        $segments = self::u16($data, $offset + 6) / 2;
        $ends = $offset + 14;
        $starts = $ends + $segments * 2 + 2;
        $deltas = $starts + $segments * 2;
        $ranges = $deltas + $segments * 2;
        for ($s = 0; $s < $segments; $s++) {
            $end = self::u16($data, $ends + $s * 2);
            $start = self::u16($data, $starts + $s * 2);
            $delta = self::s16($data, $deltas + $s * 2);
            $range = self::u16($data, $ranges + $s * 2);
            for ($code = $start; $code <= $end && 0xFFFF !== $code; $code++) {
                if (0 === $range) {
                    $glyph = ($code + $delta) & 0xFFFF;
                } else {
                    $glyph = self::u16($data, $ranges + $s * 2 + $range + ($code - $start) * 2);
                    $glyph = 0 === $glyph ? 0 : ($glyph + $delta) & 0xFFFF;
                }
                if ($glyph > 0) {
                    $map[$code] = $glyph;
                }
            }
        }

        return $map;
    }

    private static function u16($data, $offset)
    {
        return (ord($data[$offset]) << 8) | ord($data[$offset + 1]);
    }

    private static function s16($data, $offset)
    {
        $value = self::u16($data, $offset);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    private static function u32($data, $offset)
    {
        return (ord($data[$offset]) << 24) | (ord($data[$offset + 1]) << 16) | (ord($data[$offset + 2]) << 8) | ord($data[$offset + 3]);
    }
}
