<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$pageTitle = 'Crop Price Comparison — Mandi & Retail Benchmarks | KisaanSetu';
$pageDescription = 'Compare direct Bihta farmer crop prices side by side against Government MSP, Mandi averages, and urban retail rates.';
$pageKeywords = 'crop price comparison, Bihta mandi comparison, direct farmer price vs retail, KisaanSetu';
$activeNav = 'compare';

$cropNames = $pdo->query("
    SELECT crop_name FROM market_benchmarks
    UNION
    SELECT DISTINCT crop_name FROM products WHERE status = 'active'
    ORDER BY crop_name ASC
")->fetchAll(PDO::FETCH_COLUMN);

$selectedCrop = trim((string)($_GET['crop'] ?? ($cropNames[0] ?? 'Sharbati Wheat')));

$benchStmt = $pdo->prepare('SELECT * FROM market_benchmarks WHERE LOWER(crop_name) = LOWER(?) LIMIT 1');
$benchStmt->execute([$selectedCrop]);
$bench = $benchStmt->fetch();

$offersStmt = $pdo->prepare("
    SELECT p.*, u.full_name AS farmer_name, u.district AS farmer_district, u.is_verified AS farmer_verified
    FROM products p
    JOIN users u ON u.id = p.farmer_id
    WHERE p.status = 'active' AND LOWER(p.crop_name) = LOWER(?)
    ORDER BY p.price_per_kg ASC
");
$offersStmt->execute([$selectedCrop]);
$offers = $offersStmt->fetchAll();

$bestPrice = !empty($offers) ? (float)$offers[0]['price_per_kg'] : 0;

require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <div class="breadcrumb"><a href="index.php"><?php echo e(t('nav_home')); ?></a> / <?php echo e(t('nav_compare')); ?></div>
    <h1><?php echo e(t('compare_title')); ?></h1>
    <p><?php echo e(t('compare_sub')); ?></p>
  </div>
</section>

<section class="section">
  <div class="container">
    <form method="get" action="compare.php" class="panel" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;margin-bottom:22px;">
      <div>
        <strong style="color:var(--emerald-900);">Select Crop to Benchmark</strong>
        <div style="font-size:0.84rem;color:var(--ink-600);">All active regional sellers sorted from lowest direct price to highest.</div>
      </div>
      <div style="display:flex;gap:10px;align-items:center;min-width:280px;">
        <select name="crop" class="select" onchange="this.form.submit()">
          <?php foreach ($cropNames as $cn): ?>
            <option value="<?php echo e($cn); ?>" <?php echo strcasecmp($selectedCrop, $cn) === 0 ? 'selected' : ''; ?>><?php echo e($cn); ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-primary btn-sm" type="submit">Compare</button>
      </div>
    </form>

    <?php if ($bench): ?>
      <div class="kpi-grid">
        <div class="kpi-card">
          <small>Govt MSP Floor</small>
          <strong>₹<?php echo number_format((float)$bench['msp_per_kg'], 2); ?> / kg</strong>
        </div>
        <div class="kpi-card">
          <small>Mandi Average</small>
          <strong>₹<?php echo number_format((float)$bench['mandi_avg_per_kg'], 2); ?> / kg</strong>
        </div>
        <div class="kpi-card">
          <small>Urban Retail Avg</small>
          <strong>₹<?php echo number_format((float)$bench['retail_avg_per_kg'], 2); ?> / kg</strong>
        </div>
        <div class="kpi-card" style="background:var(--emerald-50);border-color:#b7dfc2;">
          <small>Best Direct Offer</small>
          <strong><?php echo $bestPrice > 0 ? ('₹' . number_format($bestPrice, 2) . ' / kg') : 'No Active Lot'; ?></strong>
        </div>
      </div>
    <?php else: ?>
      <div class="kpi-grid">
        <div class="kpi-card"><small>Active Sellers</small><strong><?php echo count($offers); ?></strong></div>
        <div class="kpi-card" style="background:var(--emerald-50);border-color:#b7dfc2;"><small>Best Direct Offer</small><strong><?php echo $bestPrice > 0 ? ('₹' . number_format($bestPrice, 2) . ' / kg') : 'No Active Lot'; ?></strong></div>
      </div>
    <?php endif; ?>

    <div class="panel">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Farmer / Seller</th>
              <th>Region</th>
              <th>Grade &amp; Type</th>
              <th>Available Lot</th>
              <th>Direct Price</th>
              <th>Savings vs Retail</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($offers)): ?>
              <tr>
                <td colspan="7" style="text-align:center;padding:28px;color:var(--ink-600);">
                  No active sellers currently list <?php echo e($selectedCrop); ?>. Try another crop or check the <a href="ai-price.php?crop_name=<?php echo urlencode($selectedCrop); ?>" style="text-decoration:underline;font-weight:700;">AI Price Calculator</a>.
                </td>
              </tr>
            <?php else:
              $retail = $bench ? (float)$bench['retail_avg_per_kg'] : 0;
              foreach ($offers as $idx => $o):
                $savings = $retail > 0 ? max(0, $retail - (float)$o['price_per_kg']) : 0;
                $pct = $retail > 0 ? round(($savings / $retail) * 100) : 0;
            ?>
              <tr class="<?php echo $idx === 0 ? 'best-deal-row' : ''; ?>">
                <td>
                  <strong><?php echo e($o['farmer_name']); ?></strong>
                  <?php if ($idx === 0): ?>
                    <span class="badge badge-organic" style="margin-left:6px;">Best Price</span>
                  <?php endif; ?>
                </td>
                <td><?php echo e(format_location((string)$o['region'], (string)($o['farmer_district'] ?? ''))); ?></td>
                <td><?php echo e($o['grade']); ?><?php echo (int)$o['is_organic'] ? ' · Organic' : ''; ?></td>
                <td><?php echo number_format((float)$o['quantity_kg'], 0); ?> kg</td>
                <td><strong>₹<?php echo number_format((float)$o['price_per_kg'], 2); ?>/kg</strong></td>
                <td><?php echo $retail > 0 ? ('Save ₹' . number_format($savings, 2) . "/kg ($pct%)") : '—'; ?></td>
                <td><a class="btn btn-primary btn-sm" href="product.php?id=<?php echo (int)$o['id']; ?>">Order Direct</a></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
