<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$productId = (int)($_GET['id'] ?? $_POST['product_id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT p.*, u.full_name AS farmer_name, u.phone AS farmer_phone, u.district AS farmer_district,
           u.farm_name, u.farm_size, u.bio AS farmer_bio, u.is_verified AS farmer_verified
    FROM products p
    JOIN users u ON u.id = p.farmer_id
    WHERE p.id = ?
");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    set_flash('error', 'Requested crop listing was not found.');
    redirect('marketplace.php');
}

// Handle direct order submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $user = require_login($pdo);

    $qty = (float)($_POST['quantity_kg'] ?? 0);
    $address = trim((string)($_POST['delivery_address'] ?? ''));
    $payment = trim((string)($_POST['payment_method'] ?? 'UPI / Direct'));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if ($qty <= 0 || $address === '') {
        set_flash('error', 'Please enter a valid quantity and delivery address.');
        redirect('product.php?id=' . $productId);
    }

    try {
        $pdo->beginTransaction();
        $lockSql = get_active_driver() === 'mysql' ? 'SELECT * FROM products WHERE id = ? FOR UPDATE' : 'SELECT * FROM products WHERE id = ?';
        $lock = $pdo->prepare($lockSql);
        $lock->execute([$productId]);
        $fresh = $lock->fetch();

        if (!$fresh || $fresh['status'] !== 'active') {
            $pdo->rollBack();
            set_flash('error', 'This crop lot is no longer available.');
            redirect('marketplace.php');
        }
        if ((int)$fresh['farmer_id'] === $user['id']) {
            $pdo->rollBack();
            set_flash('error', 'You cannot place an order on your own farm listing.');
            redirect('product.php?id=' . $productId);
        }
        if ($qty < (float)$fresh['min_order_kg']) {
            $pdo->rollBack();
            set_flash('error', 'Minimum order quantity for this lot is ' . $fresh['min_order_kg'] . ' kg.');
            redirect('product.php?id=' . $productId);
        }
        if ($qty > (float)$fresh['quantity_kg']) {
            $pdo->rollBack();
            set_flash('error', 'Requested quantity exceeds available stock (' . $fresh['quantity_kg'] . ' kg).');
            redirect('product.php?id=' . $productId);
        }

        $remaining = round((float)$fresh['quantity_kg'] - $qty, 2);
        $newStatus = $remaining <= 0 ? 'sold_out' : 'active';
        $pdo->prepare('UPDATE products SET quantity_kg = ?, status = ? WHERE id = ?')
            ->execute([$remaining, $newStatus, $productId]);

        $unitPrice = (float)$fresh['price_per_kg'];
        $totalAmount = round($unitPrice * $qty, 2);
        $orderCode = 'KS-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

        $pdo->prepare('
            INSERT INTO orders (order_code, product_id, buyer_id, farmer_id, quantity_kg, unit_price, total_amount, delivery_address, payment_method, notes, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            $orderCode, $productId, $user['id'], (int)$fresh['farmer_id'],
            $qty, $unitPrice, $totalAmount, $address, $payment, $notes, 'Pending'
        ]);

        $pdo->commit();
        set_flash('success', "Order $orderCode confirmed (Total: ₹" . number_format($totalAmount, 2) . "). Track status below.");
        redirect('dashboard.php?tab=orders');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Order could not be placed: ' . $e->getMessage());
        redirect('product.php?id=' . $productId);
    }
}

$benchStmt = $pdo->prepare('SELECT * FROM market_benchmarks WHERE LOWER(crop_name) = LOWER(?) LIMIT 1');
$benchStmt->execute([$product['crop_name']]);
$bench = $benchStmt->fetch();

$otherStmt = $pdo->prepare("
    SELECT p.*, u.full_name AS farmer_name
    FROM products p
    JOIN users u ON u.id = p.farmer_id
    WHERE p.status = 'active' AND LOWER(p.crop_name) = LOWER(?) AND p.id != ?
    ORDER BY p.price_per_kg ASC
");
$otherStmt->execute([$product['crop_name'], $productId]);
$otherOffers = $otherStmt->fetchAll();

$user = current_user($pdo);
$imgSrc = crop_image_src((string)$product['image_url'], (string)$product['category']);
$pageTitle = $product['crop_name'] . ' (₹' . number_format((float)$product['price_per_kg'], 2) . '/kg) — KisaanSetu';
$pageDescription = $product['crop_name'] . ' direct from ' . ($product['farm_name'] ?: $product['farmer_name']) . ' in ' . format_location((string)$product['region'], (string)($product['farmer_district'] ?? '')) . '. ' . $product['description'];
$pageKeywords = $product['crop_name'] . ', ' . $product['category'] . ', Bihta direct farm produce, KisaanSetu';
$pageImage = $imgSrc;
$ogType = 'product';
$canonicalUrl = 'https://quicknum.blazenxt.in/product.php?id=' . (int)$product['id'];
$activeNav = 'marketplace';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => $product['crop_name'],
    'image' => ['https://quicknum.blazenxt.in/' . ltrim($imgSrc, '/')],
    'description' => $product['description'],
    'category' => $product['category'],
    'offers' => [
        '@type' => 'Offer',
        'priceCurrency' => 'INR',
        'price' => number_format((float)$product['price_per_kg'], 2, '.', ''),
        'availability' => ((float)$product['quantity_kg'] > 0 && $product['status'] === 'active') ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => $canonicalUrl,
        'seller' => [
            '@type' => 'Person',
            'name' => $product['farmer_name'],
        ],
    ],
];

require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <div class="breadcrumb"><a href="index.php">Home</a> / <a href="marketplace.php">Marketplace</a> / <?php echo e($product['crop_name']); ?></div>
    <h1><?php echo e($product['crop_name']); ?><?php echo $product['crop_name_hi'] ? ' (' . e($product['crop_name_hi']) . ')' : ''; ?></h1>
    <p>Direct lot from <?php echo e($product['farm_name'] ?: $product['farmer_name']); ?> · <?php echo e($product['region']); ?></p>
  </div>
</section>

<section class="section">
  <div class="container detail-grid">
    <div>
      <div class="panel" style="padding:0;overflow:hidden;margin-bottom:20px;">
        <img src="<?php echo e($imgSrc); ?>" alt="<?php echo e($product['crop_name']); ?>" style="width:100%;max-height:360px;object-fit:cover;display:block;" />
        <div style="padding:22px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
            <div>
              <span class="badge"><?php echo e($product['category']); ?></span>
              <span class="badge badge-gold"><?php echo e($product['grade']); ?></span>
              <?php if ((int)$product['is_organic'] === 1): ?>
                <span class="badge badge-organic">Organic Certified</span>
              <?php endif; ?>
            </div>
            <div style="font-size:1.6rem;font-weight:800;color:var(--emerald-900);">₹<?php echo number_format((float)$product['price_per_kg'], 2); ?> / kg</div>
          </div>

          <p style="margin:0 0 16px;color:var(--ink-600);"><?php echo e($product['description']); ?></p>

          <div class="kpi-grid" style="margin-bottom:0;">
            <div class="kpi-card"><small>Available Stock</small><strong><?php echo number_format((float)$product['quantity_kg'], 0); ?> kg</strong></div>
            <div class="kpi-card"><small>Min Order</small><strong><?php echo number_format((float)$product['min_order_kg'], 0); ?> kg</strong></div>
            <div class="kpi-card"><small>Harvest Date</small><strong><?php echo e($product['harvest_date'] ?: 'Recent'); ?></strong></div>
          </div>
        </div>
      </div>

      <?php if ($bench):
        $savings = max(0, (float)$bench['retail_avg_per_kg'] - (float)$product['price_per_kg']);
      ?>
        <div class="panel" style="margin-bottom:20px;">
          <h3 style="margin:0 0 12px;color:var(--emerald-900);">Market Price Transparency</h3>
          <div class="kpi-grid" style="margin-bottom:10px;">
            <div class="kpi-card"><small>Govt MSP</small><strong>₹<?php echo number_format((float)$bench['msp_per_kg'], 2); ?></strong></div>
            <div class="kpi-card"><small>Mandi Average</small><strong>₹<?php echo number_format((float)$bench['mandi_avg_per_kg'], 2); ?></strong></div>
            <div class="kpi-card"><small>Retail Average</small><strong>₹<?php echo number_format((float)$bench['retail_avg_per_kg'], 2); ?></strong></div>
          </div>
          <p style="margin:0;color:var(--emerald-800);font-weight:700;font-size:0.9rem;">
            Buying this lot saves ₹<?php echo number_format($savings, 2); ?>/kg compared to typical urban retail rates.
          </p>
        </div>
      <?php endif; ?>

      <div class="panel">
        <div class="farmer-head">
          <div style="display:flex;align-items:center;gap:12px;">
            <div class="avatar"><?php echo e(utf8_initials((string)$product['farmer_name'])); ?></div>
            <div>
              <h3 style="margin:0;color:var(--emerald-900);"><?php echo e($product['farmer_name']); ?></h3>
              <div style="font-size:0.84rem;color:var(--ink-600);">
                <?php echo e($product['farm_name'] ?: 'Independent Grower'); ?> · <?php echo e(format_location((string)$product['region'], (string)($product['farmer_district'] ?? ''))); ?>
              </div>
            </div>
          </div>
          <?php if ((int)$product['farmer_verified']): ?>
            <span class="badge badge-organic">Verified Grower</span>
          <?php endif; ?>
        </div>
        <p style="margin:8px 0 0;color:var(--ink-600);font-size:0.9rem;"><?php echo e($product['farmer_bio']); ?></p>
      </div>
    </div>

    <div>
      <div class="panel" style="margin-bottom:20px;">
        <h3 style="margin:0 0 6px;color:var(--emerald-900);">Place Direct Order</h3>
        <p style="margin:0 0 16px;color:var(--ink-600);font-size:0.88rem;">Order directly from the grower with zero brokerage markup.</p>

        <?php if ($product['status'] !== 'active' || (float)$product['quantity_kg'] <= 0): ?>
          <div class="alert alert-error">This lot is currently sold out.</div>
        <?php elseif (!$user): ?>
          <div class="panel" style="background:var(--emerald-50);border-style:dashed;">
            <p style="margin:0 0 12px;font-weight:600;color:var(--emerald-900);">Sign in to place a direct order and track delivery.</p>
            <a class="btn btn-primary" style="width:100%;" href="login.php?next=<?php echo urlencode('product.php?id=' . $productId); ?>">Sign In to Order</a>
            <div style="text-align:center;margin-top:10px;font-size:0.85rem;">
              New buyer? <a href="register.php" style="text-decoration:underline;font-weight:700;">Create an account</a>
            </div>
          </div>
        <?php else: ?>
          <form method="post" action="product.php?id=<?php echo (int)$product['id']; ?>" class="form-grid">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="product_id" value="<?php echo (int)$product['id']; ?>" />
            <div class="field full-span">
              <label>Order Quantity (kg) — Min <?php echo number_format((float)$product['min_order_kg'], 0); ?> kg</label>
              <input class="input" type="number" step="0.5" min="<?php echo e($product['min_order_kg']); ?>" max="<?php echo e($product['quantity_kg']); ?>" name="quantity_kg" value="<?php echo e($product['min_order_kg']); ?>" required oninput="document.getElementById('liveTotal').textContent = '₹' + (Number(this.value || 0) * <?php echo (float)$product['price_per_kg']; ?>).toFixed(2)" />
            </div>
            <div class="field full-span">
              <label>Payment Preference</label>
              <select class="select" name="payment_method">
                <option value="UPI / Direct">UPI / Direct to Farmer</option>
                <option value="Cash on Delivery">Cash on Delivery</option>
                <option value="Bank Transfer">Bank Transfer (NEFT / IMPS)</option>
              </select>
            </div>
            <div class="field full-span">
              <label>Delivery Address</label>
              <textarea class="textarea" name="delivery_address" rows="3" required placeholder="House / Warehouse No, Street, City, PIN"></textarea>
            </div>
            <div class="field full-span">
              <label>Packing / Dispatch Notes (optional)</label>
              <input class="input" name="notes" placeholder="e.g. 25kg bags, morning delivery preferred" />
            </div>
            <div class="full-span" style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;">
              <span style="font-weight:700;">Estimated Order Total</span>
              <strong id="liveTotal" style="font-size:1.3rem;color:var(--emerald-900);">₹<?php echo number_format((float)$product['min_order_kg'] * (float)$product['price_per_kg'], 2); ?></strong>
            </div>
            <div class="full-span">
              <button class="btn btn-primary" type="submit" style="width:100%;">Confirm Direct Order</button>
            </div>
          </form>
        <?php endif; ?>
      </div>

      <?php if (!empty($otherOffers)): ?>
        <div class="panel">
          <h4 style="margin:0 0 12px;color:var(--emerald-900);">Other Sellers for <?php echo e($product['crop_name']); ?></h4>
          <?php foreach ($otherOffers as $o): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--border);">
              <div>
                <strong><?php echo e($o['farmer_name']); ?></strong>
                <div style="font-size:0.8rem;color:var(--ink-600);"><?php echo e($o['region']); ?> · <?php echo number_format((float)$o['quantity_kg'], 0); ?> kg</div>
              </div>
              <a href="product.php?id=<?php echo (int)$o['id']; ?>" class="btn btn-outline btn-sm">₹<?php echo number_format((float)$o['price_per_kg'], 2); ?>/kg</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
