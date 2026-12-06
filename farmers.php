<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$pageTitle = 'Bihta Farmers & Collectives Directory — KisaanSetu';
$pageDescription = 'Explore pilot farmer and producer collective profiles in Amhara, Katesar, and Purushottampur, Bihta, Bihar.';
$pageKeywords = 'Bihta farmers, Bihar FPO, direct farm growers Bihta, Sone valley organics, KisaanSetu';
$activeNav = 'farmers';

$region = trim((string)($_GET['region'] ?? ''));
$where = "role = 'farmer'";
$params = [];
if ($region !== '') {
    $where .= ' AND region = ?';
    $params[] = $region;
}

$stmt = $pdo->prepare("
    SELECT id, full_name, region, district, farm_name, farm_size, bio, is_verified,
           (SELECT COUNT(*) FROM products p WHERE p.farmer_id = users.id AND p.status = 'active') AS active_listings
    FROM users
    WHERE $where
    ORDER BY is_verified DESC, id ASC
");
$stmt->execute($params);
$farmers = $stmt->fetchAll();

$prodStmt = $pdo->prepare("SELECT id, crop_name, price_per_kg, quantity_kg FROM products WHERE farmer_id = ? AND status = 'active' ORDER BY id DESC LIMIT 3");

require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <div class="breadcrumb"><a href="index.php"><?php echo e(t('nav_home')); ?></a> / <?php echo e(t('nav_farmers')); ?></div>
    <h1><?php echo e(t('farmers_title')); ?></h1>
    <p><?php echo e(t('farmers_sub')); ?></p>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="tabs">
      <a class="tab-btn <?php echo $region === '' ? 'active' : ''; ?>" href="farmers.php">All Bihta Pilots</a>
      <a class="tab-btn <?php echo $region === 'Bihta, Bihar' ? 'active' : ''; ?>" href="farmers.php?region=<?php echo urlencode('Bihta, Bihar'); ?>">Bihta, Bihar</a>
    </div>

    <div class="farmers-grid">
      <?php foreach ($farmers as $f):
        $prodStmt->execute([(int)$f['id']]);
        $crops = $prodStmt->fetchAll();
      ?>
        <div class="farmer-card">
          <div class="farmer-head">
            <div style="display:flex;align-items:center;gap:12px;">
              <div class="avatar"><?php echo e(utf8_initials((string)$f['full_name'])); ?></div>
              <div>
                <strong style="color:var(--emerald-900);font-size:1.05rem;"><?php echo e($f['full_name']); ?></strong>
                <div style="font-size:0.82rem;color:var(--ink-600);"><?php echo e($f['farm_name'] ?: 'Independent Grower'); ?></div>
              </div>
            </div>
            <?php if ((int)$f['is_verified']): ?>
              <span class="badge badge-organic">Verified</span>
            <?php else: ?>
              <span class="badge">Pending KYC</span>
            <?php endif; ?>
          </div>

          <div class="meta-line" style="margin-bottom:10px;">
            <span><?php echo e(format_location((string)$f['region'], (string)($f['district'] ?? ''))); ?></span>
            <?php if ($f['farm_size']): ?>
              <span><?php echo e($f['farm_size']); ?></span>
            <?php endif; ?>
            <span><?php echo (int)$f['active_listings']; ?> active lots</span>
          </div>

          <p class="card-desc" style="margin-bottom:14px;"><?php echo e($f['bio'] ?: 'Direct farm produce seller on KisaanSetu.'); ?></p>

          <?php if (!empty($crops)): ?>
            <div style="border-top:1px solid var(--border);padding-top:10px;display:flex;flex-direction:column;gap:6px;">
              <div style="font-size:0.76rem;font-weight:700;color:var(--ink-600);text-transform:uppercase;">Active Harvest Lots</div>
              <?php foreach ($crops as $c): ?>
                <a href="product.php?id=<?php echo (int)$c['id']; ?>" style="display:flex;justify-content:space-between;font-size:0.86rem;padding:4px 0;">
                  <span style="font-weight:600;color:var(--emerald-900);"><?php echo e($c['crop_name']); ?></span>
                  <span><strong>₹<?php echo number_format((float)$c['price_per_kg'], 2); ?>/kg</strong> · <?php echo number_format((float)$c['quantity_kg'], 0); ?> kg</span>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
