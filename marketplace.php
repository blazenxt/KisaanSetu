<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$pageTitle = 'Bihta Farm Marketplace — Browse Fresh Crops | KisaanSetu';
$pageDescription = 'Browse direct farm-gate crops from Bihta, Bihar including Sharbati wheat, Basmati paddy, yellow maize, mustard seeds, desi tomatoes, Kufri potatoes, onions, and pulses.';
$pageKeywords = 'Bihta crop marketplace, buy farm produce Bihta, Bihar organic vegetables, direct grains Bihta, KisaanSetu';
$activeNav = 'marketplace';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://quicknum.blazenxt.in/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Marketplace', 'item' => 'https://quicknum.blazenxt.in/marketplace.php'],
    ],
];

$q = trim((string)($_GET['q'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));
$region = trim((string)($_GET['region'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'newest'));
$organicOnly = !empty($_GET['organic']);

$where = ["p.status = 'active'"];
$params = [];

if ($category !== '') {
    $where[] = 'p.category = ?';
    $params[] = $category;
}
if ($region !== '') {
    $where[] = 'p.region = ?';
    $params[] = $region;
}
if ($organicOnly) {
    $where[] = 'p.is_organic = 1';
}
if ($q !== '') {
    $where[] = '(LOWER(p.crop_name) LIKE ? OR LOWER(p.crop_name_hi) LIKE ? OR LOWER(p.description) LIKE ? OR LOWER(u.full_name) LIKE ? OR LOWER(u.district) LIKE ?)';
    $like = '%' . strtolower($q) . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$orderBy = 'p.created_at DESC, p.id DESC';
if ($sort === 'price_asc') {
    $orderBy = 'p.price_per_kg ASC';
} elseif ($sort === 'price_desc') {
    $orderBy = 'p.price_per_kg DESC';
}

$sql = "
    SELECT p.*, u.full_name AS farmer_name, u.district AS farmer_district, u.farm_name, u.is_verified AS farmer_verified
    FROM products p
    JOIN users u ON u.id = p.farmer_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY $orderBy
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <div class="breadcrumb"><a href="index.php"><?php echo e(t('nav_home')); ?></a> / <?php echo e(t('nav_market')); ?></div>
    <h1><?php echo e(t('market_title')); ?></h1>
    <p><?php echo e(t('market_sub')); ?></p>
  </div>
</section>

<section class="section">
  <div class="container">
    <form method="get" action="marketplace.php" class="filter-bar">
      <input class="input" type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search wheat, tomatoes, maize, Bihta..." />
      <select class="select" name="category">
        <option value="">All Categories</option>
        <?php foreach (['Grains', 'Vegetables', 'Oilseeds', 'Pulses', 'Cash Crops'] as $cat): ?>
          <option value="<?php echo e($cat); ?>" <?php echo $category === $cat ? 'selected' : ''; ?>><?php echo e($cat); ?></option>
        <?php endforeach; ?>
      </select>
      <select class="select" name="region">
        <option value="">Bihta, Bihar (All Areas)</option>
        <?php foreach (['Bihta, Bihar'] as $reg): ?>
          <option value="<?php echo e($reg); ?>" <?php echo $region === $reg ? 'selected' : ''; ?>><?php echo e($reg); ?></option>
        <?php endforeach; ?>
      </select>
      <select class="select" name="sort">
        <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Sort: Newest</option>
        <option value="price_asc" <?php echo $sort === 'price_asc' ? 'selected' : ''; ?>>Price: Low to High</option>
        <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Price: High to Low</option>
      </select>
      <label class="check-pill">
        <input type="checkbox" name="organic" value="1" <?php echo $organicOnly ? 'checked' : ''; ?> />
        <span>Organic</span>
      </label>
      <div style="display:flex;gap:6px;">
        <button class="btn btn-primary btn-sm" type="submit">Apply</button>
        <a class="btn btn-outline btn-sm" href="marketplace.php">Reset</a>
      </div>
    </form>

    <div class="section-head" style="margin-bottom:16px;">
      <p>Showing <strong><?php echo count($products); ?></strong> active farm lots</p>
      <a href="dashboard.php?tab=sell" class="btn btn-outline btn-sm">+ List Crop Lot</a>
    </div>

    <?php if (empty($products)): ?>
      <div class="panel" style="text-align:center;padding:36px;">
        <h3 style="margin:0 0 8px;color:var(--emerald-900);">No crops matched your filters</h3>
        <p style="margin:0 0 16px;color:var(--ink-600);">Try clearing one or more filters to view all regional harvests.</p>
        <a href="marketplace.php" class="btn btn-primary btn-sm">Show All Listings</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($products as $p):
          $imgSrc = crop_image_src((string)$p['image_url'], (string)$p['category']);
          $title = current_lang() === 'hi' && $p['crop_name_hi'] ? ($p['crop_name_hi'] . ' (' . $p['crop_name'] . ')') : $p['crop_name'];
        ?>
          <article class="card">
            <a href="product.php?id=<?php echo (int)$p['id']; ?>" class="product-thumb">
              <img src="<?php echo e($imgSrc); ?>" alt="<?php echo e($p['crop_name']); ?>" />
              <div class="badge-row">
                <span class="badge"><?php echo e($p['region']); ?></span>
                <?php if ((int)$p['is_organic'] === 1): ?>
                  <span class="badge badge-organic">Organic</span>
                <?php else: ?>
                  <span class="badge badge-gold"><?php echo e($p['grade']); ?></span>
                <?php endif; ?>
              </div>
            </a>
            <div class="card-body">
              <div class="card-title-row">
                <h3 class="card-title"><a href="product.php?id=<?php echo (int)$p['id']; ?>"><?php echo e($title); ?></a></h3>
                <div class="price-tag">₹<?php echo number_format((float)$p['price_per_kg'], 2); ?>/kg</div>
              </div>
              <div class="meta-line">
                <span><?php echo e($p['farmer_name']); ?><?php echo (int)$p['farmer_verified'] ? ' · Verified' : ''; ?></span>
                <span><?php echo number_format((float)$p['quantity_kg'], 0); ?> kg avail</span>
                <span>Min <?php echo number_format((float)$p['min_order_kg'], 0); ?> kg</span>
              </div>
              <p class="card-desc"><?php echo e($p['description']); ?></p>
              <div class="card-actions">
                <a class="btn btn-outline btn-sm" href="compare.php?crop=<?php echo urlencode($p['crop_name']); ?>">Compare</a>
                <a class="btn btn-primary btn-sm" href="product.php?id=<?php echo (int)$p['id']; ?>">Order Direct</a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
