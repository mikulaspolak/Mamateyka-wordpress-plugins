<?php

/**
 * Focused tests for PDF preview cache refresh and resolution checks.
 *
 * Run from the project root:
 *   php Tests/run.php
 */

define('ABSPATH', __DIR__);

class WP_Error
{
    private $code;
    private $message;

    public function __construct($code, $message)
    {
        $this->code = $code;
        $this->message = $message;
    }

    public function get_error_code()
    {
        return $this->code;
    }

    public function get_error_message()
    {
        return $this->message;
    }
}

function is_wp_error($value)
{
    return $value instanceof WP_Error;
}

function wp_parse_url($url)
{
    return parse_url($url);
}

function wp_mkdir_p($dir)
{
    return is_dir($dir) || mkdir($dir, 0777, true);
}

function esc_html($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function wp_html_split($html)
{
    return array((string) $html);
}

function wp_strip_all_tags($html)
{
    return strip_tags((string) $html);
}

function add_query_arg($args, $url)
{
    $separator = false === strpos($url, '?') ? '?' : '&';
    return $url . $separator . http_build_query($args);
}

function wp_remote_retrieve_response_code($response)
{
    return (int) ($response['code'] ?? 0);
}

function wp_remote_retrieve_body($response)
{
    return (string) ($response['body'] ?? '');
}

function wp_remote_get($url, $args = array())
{
    global $oznamy_test_preview_bytes;

    if (false !== strpos($url, 'www.googleapis.com')) {
        return array(
            'code' => 200,
            'body' => json_encode(array(
                'thumbnailLink' => 'https://lh3.googleusercontent.com/d/test-file=s220',
            )),
        );
    }

    if (! empty($args['stream']) && ! empty($args['filename'])) {
        file_put_contents($args['filename'], $oznamy_test_preview_bytes);
    }

    return array('code' => 200, 'body' => '');
}

function sanitize_file_name($name)
{
    return preg_replace('/[^a-zA-Z0-9_.-]+/', '-', (string) $name);
}

function trailingslashit($path)
{
    return rtrim($path, '/\\') . '/';
}

function wp_upload_dir()
{
    global $oznamy_test_upload_dir;
    return array(
        'basedir' => $oznamy_test_upload_dir,
        'baseurl' => 'https://example.test/uploads',
    );
}

function get_transient($key)
{
    return false;
}

function set_transient($key, $value, $ttl)
{
    return true;
}

function png_bytes($width, $height)
{
    $signature = "\x89PNG\r\n\x1a\n";
    $ihdr_data = pack('N2C5', $width, $height, 8, 6, 0, 0, 0);
    $ihdr = pack('N', strlen($ihdr_data)) . 'IHDR' . $ihdr_data;
    $ihdr .= pack('N', crc32('IHDR' . $ihdr_data) & 0xffffffff);
    $iend = pack('N', 0) . 'IEND' . pack('N', crc32('IEND') & 0xffffffff);
    return $signature . $ihdr . $iend;
}

function test_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function test_assert_same($expected, $actual, $message)
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true)
        );
    }
}

function test_assert_error_code($expected, $actual, $message)
{
    test_assert(is_wp_error($actual), $message . ': expected WP_Error');
    test_assert_same($expected, $actual->get_error_code(), $message);
}

function invoke_private($class, $method, $args)
{
    $reflection = new ReflectionMethod($class, $method);
    return $reflection->invokeArgs(null, $args);
}

function remove_test_dir($dir)
{
    if (! is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $entry) {
        if ('.' === $entry || '..' === $entry) {
            continue;
        }
        $path = $dir . '/' . $entry;
        if (is_dir($path)) {
            remove_test_dir($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

require_once dirname(__DIR__) . '/farske-oznamy/includes/class-gdrive-client.php';
require_once dirname(__DIR__) . '/farske-oznamy/includes/class-shortcode.php';

$tests = array();

$tests['small resolution is accepted'] = function () {
    foreach (array(array(164, 220), array(750, 1000)) as $dimensions) {
        $path = sys_get_temp_dir() . '/oznamy-small-' . uniqid('', true) . '.png';
        file_put_contents($path, png_bytes($dimensions[0], $dimensions[1]));
        test_assert(
            Oznamy_GDrive_Client::is_pdf_preview_sufficient($path),
            $dimensions[0] . ' x ' . $dimensions[1] . ' preview was rejected'
        );
        unlink($path);
    }
};

$tests['high resolution is accepted'] = function () {
    $path = sys_get_temp_dir() . '/oznamy-high-' . uniqid('', true) . '.png';
    file_put_contents($path, png_bytes(1024, 1371));
    test_assert(Oznamy_GDrive_Client::is_pdf_preview_sufficient($path), '1024 x 1371 preview was rejected');
    unlink($path);
};

$tests['invalid image is rejected'] = function () {
    $path = sys_get_temp_dir() . '/oznamy-invalid-' . uniqid('', true) . '.png';
    file_put_contents($path, 'not an image');
    test_assert(! Oznamy_GDrive_Client::is_pdf_preview_sufficient($path), 'Invalid preview was accepted');
    unlink($path);
};

$tests['small Drive response is accepted'] = function () {
    global $oznamy_test_preview_bytes;
    $oznamy_test_preview_bytes = png_bytes(164, 220);
    $path = sys_get_temp_dir() . '/oznamy-fetch-low-' . uniqid('', true) . '.png';
    $client = new Oznamy_GDrive_Client(array());
    $reflection = new ReflectionProperty(Oznamy_GDrive_Client::class, 'access_token');
    $reflection->setValue($client, 'test-token');

    $result = $client->fetch_pdf_preview_to_file('test-file', $path);
    test_assert_same(true, $result, 'Small preview was rejected');
    test_assert(Oznamy_GDrive_Client::is_pdf_preview_sufficient($path), 'Downloaded small preview is not sufficient');
    unlink($path);
};

$tests['high Drive response is accepted'] = function () {
    global $oznamy_test_preview_bytes;
    $oznamy_test_preview_bytes = png_bytes(1024, 1371);
    $path = sys_get_temp_dir() . '/oznamy-fetch-high-' . uniqid('', true) . '.png';
    $client = new Oznamy_GDrive_Client(array());
    $reflection = new ReflectionProperty(Oznamy_GDrive_Client::class, 'access_token');
    $reflection->setValue($client, 'test-token');

    $result = $client->fetch_pdf_preview_to_file('test-file', $path);
    test_assert_same(true, $result, 'High preview was rejected');
    test_assert(Oznamy_GDrive_Client::is_pdf_preview_sufficient($path), 'Downloaded high preview is not sufficient');
    unlink($path);
};

$tests['small cached preview is reused'] = function () {
    global $oznamy_test_upload_dir;
    $oznamy_test_upload_dir = sys_get_temp_dir() . '/oznamy-cache-' . uniqid('', true);
    mkdir($oznamy_test_upload_dir . '/oznamy-images/folder', 0777, true);

    $filename = invoke_private(
        Oznamy_Shortcode::class,
        'pdf_preview_filename',
        array('manzelske-vecery', 'file-id', '2026-12-15T16:53:40Z', 'png')
    );
    test_assert(false !== strpos($filename, '-pdf-v2-'), 'PDF preview cache format version is missing');

    $low_path = $oznamy_test_upload_dir . '/oznamy-images/folder/' . $filename;
    file_put_contents($low_path, png_bytes(164, 220));

    $fake_client = new class {
        public $fetch_count = 0;

        public function fetch_pdf_preview_to_file($file_id, $destination_path)
        {
            $this->fetch_count++;
            return true;
        }
    };

    $result = invoke_private(
        Oznamy_Shortcode::class,
        'ensure_pdf_cached',
        array('file-id', 'manzelske-vecery.pdf', 'folder', $fake_client, '2026-12-15T16:53:40Z', true)
    );
    test_assert_same(0, $fake_client->fetch_count, 'Small cache was unnecessarily refreshed');
    test_assert_same($filename, $result['preview_file'], 'Small cache preview filename changed');
    test_assert(Oznamy_GDrive_Client::is_pdf_preview_sufficient($oznamy_test_upload_dir . '/oznamy-images/folder/' . $result['preview_file']), 'Small cached preview is not sufficient');

    remove_test_dir($oznamy_test_upload_dir);
};

$tests['high cached preview is reused'] = function () {
    global $oznamy_test_upload_dir;
    $oznamy_test_upload_dir = sys_get_temp_dir() . '/oznamy-cache-' . uniqid('', true);
    mkdir($oznamy_test_upload_dir . '/oznamy-images/folder', 0777, true);

    $filename = invoke_private(
        Oznamy_Shortcode::class,
        'pdf_preview_filename',
        array('vianocne-trhy-FMA', 'file-id', '2026-12-15T16:53:40Z', 'png')
    );
    $high_path = $oznamy_test_upload_dir . '/oznamy-images/folder/' . $filename;
    file_put_contents($high_path, png_bytes(1024, 1448));

    $fake_client = new class {
        public $fetch_count = 0;

        public function fetch_pdf_preview_to_file($file_id, $destination_path)
        {
            $this->fetch_count++;
            return true;
        }
    };

    $result = invoke_private(
        Oznamy_Shortcode::class,
        'ensure_pdf_cached',
        array('file-id', 'vianocne-trhy-FMA.pdf', 'folder', $fake_client, '2026-12-15T16:53:40Z', true)
    );
    test_assert_same(0, $fake_client->fetch_count, 'High cache was unnecessarily refreshed');
    test_assert_same($filename, $result['preview_file'], 'High cache preview filename changed');

    remove_test_dir($oznamy_test_upload_dir);
};

$tests['normal shortcode passes Drive modification time'] = function () {
    $source = file_get_contents(dirname(__DIR__) . '/farske-oznamy/includes/class-shortcode.php');
    $first_call = strpos($source, '$cached = self::ensure_image_cached(');
    $normal_call = strpos($source, '$cached = self::ensure_image_cached(', $first_call + 1);
    test_assert(
        false !== $normal_call
        && false !== strpos(substr($source, $normal_call, 500), '$image[\'modifiedTime\']'),
        'Normal shortcode does not pass modifiedTime to cache'
    );
};

$tests['document selection prefers exact Oznamy name'] = function () {
    $files = array(
        array('id' => 'contains', 'name' => 'Farské oznamy 2026'),
        array('id' => 'prefix', 'name' => 'Oznamy 2026'),
        array('id' => 'exact', 'name' => '  OZNAMY  '),
    );

    test_assert_same(
        'exact',
        invoke_private(Oznamy_GDrive_Client::class, 'select_doc_id_from_files', array($files)),
        'Exact Oznamy name was not preferred'
    );
};

$tests['document selection prefers prefix before contains'] = function () {
    $files = array(
        array('id' => 'contains', 'name' => 'Farské oznamy 2026'),
        array('id' => 'prefix', 'name' => 'oznamy_2026'),
    );

    test_assert_same(
        'prefix',
        invoke_private(Oznamy_GDrive_Client::class, 'select_doc_id_from_files', array($files)),
        'Oznamy prefix was not preferred'
    );
};

$tests['document selection uses contains before first file'] = function () {
    $files = array(
        array('id' => 'fallback', 'name' => 'Iný dokument'),
        array('id' => 'contains', 'name' => 'Farské OZNAMY 2026'),
    );

    test_assert_same(
        'contains',
        invoke_private(Oznamy_GDrive_Client::class, 'select_doc_id_from_files', array($files)),
        'Oznamy substring was not preferred'
    );
};

$tests['document selection falls back to first file'] = function () {
    $files = array(
        array('id' => 'fallback', 'name' => 'Iný dokument'),
        array('id' => 'later', 'name' => 'Ďalší dokument'),
    );

    test_assert_same(
        'fallback',
        invoke_private(Oznamy_GDrive_Client::class, 'select_doc_id_from_files', array($files)),
        'First Google Doc was not used as fallback'
    );
};

$tests['calendar includes a bold subheading and its events'] = function () {
    $nodes = array(
        '<p><strong>Liturgický kalendár</strong></p>',
        '<p><strong>Vianoce 2026</strong></p>',
        '<ul class="oznamy-list-lvl-0"><li>od 24.12. do 8.1.2027</li></ul>',
        '<p><strong>27</strong><strong>. december</strong> - nedeľa</p>',
        '<ul class="oznamy-list-lvl-0"><li>PRVÁ NEDEĽA PO NARODENÍ PÁNA</li></ul>',
    );
    $node_texts = array(
        'Liturgický kalendár',
        'Vianoce 2026',
        'od 24.12. do 8.1.2027',
        '27. december - nedeľa',
        'PRVÁ NEDEĽA PO NARODENÍ PÁNA',
    );
    $section_headings = array(false, false, false, false, false);
    $end_index = 0;

    $output = invoke_private(
        Oznamy_Shortcode::class,
        'format_modern_calendar',
        array($nodes, 0, &$end_index, $node_texts, $section_headings)
    );

    test_assert(false !== strpos($output, 'oznamy-modern-calendar-section'), 'Calendar subheading wrapper is missing');
    test_assert(false !== strpos($output, 'Vianoce 2026'), 'Calendar subheading text is missing');
    test_assert(false !== strpos($output, 'od 24.12. do 8.1.2027'), 'Event below subheading is missing');
    test_assert(false !== strpos($output, 'december'), 'Calendar date after subheading is missing');
    test_assert_same(4, $end_index, 'Calendar did not consume the expected nodes');
};

$tests['calendar without a date remains unchanged'] = function () {
    $nodes = array(
        '<p><strong>Liturgický kalendár</strong></p>',
        '<p><strong>Vianoce 2026</strong></p>',
    );
    $node_texts = array('Liturgický kalendár', 'Vianoce 2026');
    $section_headings = array(false, false);
    $end_index = 0;

    $output = invoke_private(
        Oznamy_Shortcode::class,
        'format_modern_calendar',
        array($nodes, 0, &$end_index, $node_texts, $section_headings)
    );

    test_assert_same(false, $output, 'Calendar without a date was formatted');
};

$tests['calendar recognizes heading tags as subheadings'] = function () {
    test_assert(
        invoke_private(Oznamy_Shortcode::class, 'is_modern_calendar_subheading', array('<h2>Advent</h2>')),
        'Heading tag was not recognized as a calendar subheading'
    );
    test_assert(
        ! invoke_private(Oznamy_Shortcode::class, 'is_modern_calendar_subheading', array('<p>Bežný odsek</p>')),
        'Plain paragraph was recognized as a calendar subheading'
    );
};

$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR, "FAIL {$name}: {$error->getMessage()}\n");
    }
}

if ($failed > 0) {
    exit(1);
}

echo 'All ' . count($tests) . " PDF preview tests passed.\n";
