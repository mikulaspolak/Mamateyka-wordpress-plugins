<?php

/**
 * Local preview of the statistics section with dummy data (see start-preview.ps1).
 * It runs the real plugin classes and assets; only the data and the WordPress functions are replaced.
 */

define('ABSPATH', __DIR__);
define('UMYSLY_PLUGIN_URL', '/plugin/');
date_default_timezone_set('Europe/Bratislava');
error_reporting(E_ALL);

$plugin = realpath(__DIR__ . '/../umysly-omsi');

function esc_html($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function esc_attr($value)
{
    return esc_html($value);
}

function esc_url($value)
{
    return esc_html($value);
}

function home_url($path = '')
{
    return '/';
}

function wp_json_encode($data)
{
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

require $plugin . '/includes/class-umysly-stats.php';
require $plugin . '/includes/class-umysly-admin-views.php';
require __DIR__ . '/dummy-data.php';

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// The plugin's own CSS, JS and Chart.js.
if (0 === strpos($path, '/plugin/')) {
    $file = realpath($plugin . '/' . substr($path, 8));
    $types = array('css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'md' => 'text/plain');
    $extension = $file ? pathinfo($file, PATHINFO_EXTENSION) : '';
    if (! $file || 0 !== strpos($file, $plugin . DIRECTORY_SEPARATOR . 'assets') || ! isset($types[$extension])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $types[$extension] . '; charset=utf-8');
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}

$now = new DateTimeImmutable('now');
$data = umysly_preview_data($now);

function umysly_preview_stats(array $data, DateTimeImmutable $now, $from, $to)
{
    return Umysly_Stats::build($data['days'], $data['general'], $now->format('Y-m-d H:i'), '' === $from ? null : $from, '' === $to ? null : $to);
}

// Same answer as the WordPress AJAX action umysly_admin_stats.
if ('/ajax' === $path) {
    header('Content-Type: application/json; charset=utf-8');
    usleep(250000);
    echo wp_json_encode(array(
        'success' => true,
        'data' => umysly_preview_stats($data, $now, (string) ($_POST['from'] ?? ''), (string) ($_POST['to'] ?? '')),
    ));
    exit;
}

$stats = umysly_preview_stats($data, $now, $now->modify('-364 days')->format('Y-m-d'), $now->format('Y-m-d'));
$app = Umysly_Admin_Views::app(
    array('statistiky' => Umysly_Admin_Views::stats_section($stats, '/plugin/assets/vendor/chart.umd.js')),
    array('vseobecne' => (string) $stats['quality']['waiting'])
);

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="sk" class="umysly-app-open">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Úmysly svätých omší – náhľad štatistík (ukážkové údaje)</title>
  <link rel="stylesheet" href="/plugin/assets/public.css">
  <link rel="stylesheet" href="/plugin/assets/admin.css">
  <link rel="stylesheet" href="/plugin/assets/stats.css">
  <style>
    body { margin: 0; font-family: "Segoe UI", Roboto, Arial, sans-serif; font-size: 16px; line-height: 1.5; }
    .preview-ribbon { position: fixed; z-index: 100000; right: 1rem; bottom: 1rem; padding: .4rem .9rem; border-radius: 999px; background: #d9a441; color: #3b2a00; font: 700 .8rem/1.4 "Segoe UI", Arial, sans-serif; box-shadow: 0 6px 16px rgb(0 0 0 / 25%); }
  </style>
</head>
<body>
  <div class="umysly-admin" data-umysly-admin>
    <?php echo $app; // phpcs:ignore ?>
  </div>
  <div class="preview-ribbon">Náhľad · ukážkové údaje</div>
  <script src="/plugin/assets/stats.js"></script>
  <script>
    (function () {
      var sections = document.querySelectorAll("[data-umysly-section]");
      sections.forEach(function (section) {
        section.hidden = section.getAttribute("data-umysly-section") !== "statistiky";
      });
      var link = document.querySelector('[data-umysly-nav="statistiky"]');
      if (link) { link.setAttribute("aria-current", "page"); }

      var root = document.querySelector("[data-umysly-stats]");
      window.UmyslyStats.mount(root, {
        chartSrc: root.getAttribute("data-chart-src"),
        fetch: function (params) {
          return fetch("/ajax", { method: "POST", body: new URLSearchParams(params) })
            .then(function (response) { return response.json(); })
            .then(function (json) {
              if (!json.success) { throw new Error("Chyba servera"); }
              return json.data;
            });
        }
      });
    })();
  </script>
</body>
</html>
