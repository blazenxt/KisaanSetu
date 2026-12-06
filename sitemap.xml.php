<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
header('Content-Type: application/xml; charset=utf-8');

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'quicknum.blazenxt.in';
$base = $scheme . '://' . $host;
$today = date('Y-m-d');

$staticUrls = [
    ['loc' => $base . '/', 'priority' => '1.0', 'freq' => 'daily'],
    ['loc' => $base . '/marketplace.php', 'priority' => '0.9', 'freq' => 'daily'],
    ['loc' => $base . '/ai-price.php', 'priority' => '0.9', 'freq' => 'weekly'],
    ['loc' => $base . '/compare.php', 'priority' => '0.8', 'freq' => 'daily'],
    ['loc' => $base . '/farmers.php', 'priority' => '0.8', 'freq' => 'weekly'],
];

$products = $pdo->query("SELECT id, created_at FROM products WHERE status = 'active' ORDER BY id DESC")->fetchAll();
$crops = $pdo->query("SELECT crop_name FROM market_benchmarks ORDER BY crop_name ASC")->fetchAll(PDO::FETCH_COLUMN);

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

foreach ($staticUrls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . e($u['loc']) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo '    <changefreq>' . $u['freq'] . "</changefreq>\n";
    echo '    <priority>' . $u['priority'] . "</priority>\n";
    echo "  </url>\n";
}

foreach ($products as $p) {
    $lastmod = !empty($p['created_at']) ? substr((string)$p['created_at'], 0, 10) : $today;
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/product.php?id=' . (int)$p['id']) . "</loc>\n";
    echo '    <lastmod>' . e($lastmod) . "</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    echo "  </url>\n";
}

foreach ($crops as $c) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/compare.php?crop=' . urlencode($c)) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.7</priority>\n";
    echo "  </url>\n";
}

echo "</urlset>\n";
