<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$user = require_login($pdo);

$tab = trim((string)($_GET['tab'] ?? 'orders'));
$statusFilter = trim((string)($_GET['status'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = (string)($_POST['op'] ?? '');

    if ($op === 'add_product' && in_array($user['role'], ['farmer', 'admin'], true)) {
        $cropName = trim((string)($_POST['crop_name'] ?? ''));
        $cropNameHi = trim((string)($_POST['crop_name_hi'] ?? ''));
        $category = trim((string)($_POST['category'] ?? 'Grains'));
        $quantityKg = (float)($_POST['quantity_kg'] ?? 0);
        $minOrderKg = max(1, (float)($_POST['min_order_kg'] ?? 5));
        $pricePerKg = (float)($_POST['price_per_kg'] ?? 0);
        $grade = trim((string)($_POST['grade'] ?? 'Grade A'));
        $isOrganic = !empty($_POST['is_organic']) ? 1 : 0;
        $region = trim((string)($_POST['region'] ?? $user['region']));
        $harvestDate = trim((string)($_POST['harvest_date'] ?? date('Y-m-d')));
        $description = trim((string)($_POST['description'] ?? ''));
        $imagePreset = trim((string)($_POST['image_preset'] ?? 'crop-wheat'));

        if ($cropName === '' || $quantityKg <= 0 || $pricePerKg <= 0) {
            set_flash('error', 'Crop name, positive quantity, and positive price are required.');
            redirect('dashboard.php?tab=sell');
        }

        $imageUrl = crop_image_src($imagePreset, $category);
        if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            if ($_FILES['image']['size'] > MAX_UPLOAD_BYTES) {
                set_flash('error', 'Uploaded image must be smaller than 3 MB.');
                redirect('dashboard.php?tab=sell');
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['image']['tmp_name']);
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($allowed[$mime])) {
                set_flash('error', 'Only JPG, PNG, and WEBP crop images are supported.');
                redirect('dashboard.php?tab=sell');
            }
            if (!is_dir(UPLOAD_DIR)) {
                mkdir(UPLOAD_DIR, 0755, true);
            }
            $filename = 'crop_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
            if (move_uploaded_file($_FILES['image']['tmp_name'], UPLOAD_DIR . '/' . $filename)) {
                $imageUrl = 'uploads/' . $filename;
            }
        }

        $pdo->prepare('
            INSERT INTO products (farmer_id, crop_name, crop_name_hi, category, quantity_kg, min_order_kg, price_per_kg, grade, is_organic, region, harvest_date, description, image_url, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            $user['id'], $cropName, $cropNameHi, $category, $quantityKg, $minOrderKg,
            $pricePerKg, $grade, $isOrganic, $region, $harvestDate, $description, $imageUrl, 'active'
        ]);
        set_flash('success', "Crop lot \"$cropName\" published to the marketplace.");
        redirect('dashboard.php?tab=sell');
    }

    if ($op === 'update_product' && in_array($user['role'], ['farmer', 'admin'], true)) {
        $productId = (int)($_POST['product_id'] ?? 0);
        $newPrice = (float)($_POST['price_per_kg'] ?? 0);
        $newQty = (float)($_POST['quantity_kg'] ?? -1);
        $stmt = $pdo->prepare('SELECT farmer_id FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $row = $stmt->fetch();
        if (!$row || ($user['role'] !== 'admin' && (int)$row['farmer_id'] !== $user['id'])) {
            set_flash('error', 'You cannot update that listing.');
        } elseif ($newPrice <= 0 || $newQty < 0) {
            set_flash('error', 'Price must be positive and quantity cannot be negative.');
        } else {
            $newStatus = $newQty > 0 ? 'active' : 'sold_out';
            $pdo->prepare('UPDATE products SET price_per_kg = ?, quantity_kg = ?, status = ? WHERE id = ?')
                ->execute([$newPrice, $newQty, $newStatus, $productId]);
            set_flash('success', 'Listing price and stock updated.');
        }
        redirect('dashboard.php?tab=sell');
    }

    if ($op === 'delete_product' && in_array($user['role'], ['farmer', 'admin'], true)) {
        $productId = (int)($_POST['product_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT farmer_id FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $row = $stmt->fetch();
        if ($row && ($user['role'] === 'admin' || (int)$row['farmer_id'] === $user['id'])) {
            $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$productId]);
            set_flash('success', 'Crop listing deleted.');
        } else {
            set_flash('error', 'You cannot remove that listing.');
        }
        redirect('dashboard.php?tab=sell');
    }

    if ($op === 'update_order_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? ''));
        $valid = ['Pending', 'Accepted', 'In Transit', 'Completed', 'Cancelled'];

        if (!in_array($status, $valid, true)) {
            set_flash('error', 'Invalid order status selected.');
            redirect('dashboard.php?tab=orders');
        }

        try {
            $pdo->beginTransaction();
            $orderSql = get_active_driver() === 'mysql' ? 'SELECT * FROM orders WHERE id = ? FOR UPDATE' : 'SELECT * FROM orders WHERE id = ?';
            $stmt = $pdo->prepare($orderSql);
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();

            if (!$order) {
                $pdo->rollBack();
                set_flash('error', 'Order not found.');
                redirect('dashboard.php?tab=orders');
            }

            $isSeller = (int)$order['farmer_id'] === $user['id'];
            $isBuyer = (int)$order['buyer_id'] === $user['id'];
            $canUpdate = ($user['role'] === 'admin') || $isSeller || ($isBuyer && $status === 'Cancelled' && $order['status'] === 'Pending');

            if (!$canUpdate) {
                $pdo->rollBack();
                set_flash('error', 'Not authorized to change this order.');
                redirect('dashboard.php?tab=orders');
            }

            if (in_array($order['status'], ['Completed', 'Cancelled'], true)) {
                $pdo->rollBack();
                set_flash('error', "Order {$order['order_code']} is already {$order['status']} and cannot be modified.");
                redirect('dashboard.php?tab=orders');
            }

            if ($status === 'Cancelled') {
                $pdo->prepare("UPDATE products SET quantity_kg = quantity_kg + ?, status = 'active' WHERE id = ?")
                    ->execute([(float)$order['quantity_kg'], (int)$order['product_id']]);
            }

            $pdo->prepare('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?')
                ->execute([$status, date('Y-m-d H:i:s'), $orderId]);
            $pdo->commit();
            set_flash('success', "Order {$order['order_code']} updated to $status" . ($status === 'Cancelled' ? ' and stock restored.' : '.'));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Could not update order: ' . $e->getMessage());
        }
        redirect('dashboard.php?tab=orders');
    }

    if ($op === 'update_profile') {
        $fullName = trim((string)($_POST['full_name'] ?? $user['full_name']));
        $phone = trim((string)($_POST['phone'] ?? $user['phone']));
        $region = trim((string)($_POST['region'] ?? $user['region']));
        $district = trim((string)($_POST['district'] ?? $user['district']));
        $farmName = trim((string)($_POST['farm_name'] ?? $user['farm_name']));
        $farmSize = trim((string)($_POST['farm_size'] ?? $user['farm_size']));
        $bio = trim((string)($_POST['bio'] ?? $user['bio']));

        if ($fullName === '' || $phone === '') {
            set_flash('error', 'Name and phone cannot be empty.');
        } else {
            $pdo->prepare('UPDATE users SET full_name = ?, phone = ?, region = ?, district = ?, farm_name = ?, farm_size = ?, bio = ? WHERE id = ?')
                ->execute([$fullName, $phone, $region, $district, $farmName, $farmSize, $bio, $user['id']]);
            set_flash('success', 'Profile updated.');
        }
        redirect('dashboard.php?tab=profile');
    }

    if ($op === 'toggle_verify' && $user['role'] === 'admin') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT is_verified FROM users WHERE id = ?');
        $stmt->execute([$targetId]);
        $row = $stmt->fetch();
        if ($row) {
            $next = $row['is_verified'] ? 0 : 1;
            $pdo->prepare('UPDATE users SET is_verified = ? WHERE id = ?')->execute([$next, $targetId]);
            set_flash('success', 'Account verification status updated.');
        }
        redirect('dashboard.php?tab=admin');
    }
}

// Fetch role-scoped orders with crop images, phone numbers & retail benchmark
if ($user['role'] === 'admin') {
    $orders = $pdo->query("
        SELECT o.*, p.crop_name, p.category, p.image_url,
               f.full_name AS farmer_name, f.phone AS farmer_phone, f.farm_name,
               b.full_name AS buyer_name, b.phone AS buyer_phone,
               COALESCE(mb.retail_avg_per_kg, o.unit_price * 1.25) AS retail_avg_per_kg
        FROM orders o
        JOIN products p ON p.id = o.product_id
        JOIN users f ON f.id = o.farmer_id
        JOIN users b ON b.id = o.buyer_id
        LEFT JOIN market_benchmarks mb ON LOWER(mb.crop_name) = LOWER(p.crop_name)
        ORDER BY o.created_at DESC, o.id DESC
    ")->fetchAll();
} else {
    $stmt = $pdo->prepare("
        SELECT o.*, p.crop_name, p.category, p.image_url,
               f.full_name AS farmer_name, f.phone AS farmer_phone, f.farm_name,
               b.full_name AS buyer_name, b.phone AS buyer_phone,
               COALESCE(mb.retail_avg_per_kg, o.unit_price * 1.25) AS retail_avg_per_kg
        FROM orders o
        JOIN products p ON p.id = o.product_id
        JOIN users f ON f.id = o.farmer_id
        JOIN users b ON b.id = o.buyer_id
        LEFT JOIN market_benchmarks mb ON LOWER(mb.crop_name) = LOWER(p.crop_name)
        WHERE o.farmer_id = ? OR o.buyer_id = ?
        ORDER BY o.created_at DESC, o.id DESC
    ");
    $stmt->execute([$user['id'], $user['id']]);
    $orders = $stmt->fetchAll();
}

$myProducts = [];
if (in_array($user['role'], ['farmer', 'admin'], true)) {
    if ($user['role'] === 'admin') {
        $myProducts = $pdo->query('SELECT p.*, u.full_name AS farmer_name FROM products p JOIN users u ON u.id = p.farmer_id ORDER BY p.id DESC')->fetchAll();
    } else {
        $stmt = $pdo->prepare('SELECT * FROM products WHERE farmer_id = ? ORDER BY id DESC');
        $stmt->execute([$user['id']]);
        $myProducts = $stmt->fetchAll();
    }
}

$adminUsers = [];
$adminGmv = 0;
if ($user['role'] === 'admin') {
    $adminUsers = $pdo->query('SELECT * FROM users ORDER BY id DESC')->fetchAll();
    $adminGmv = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status != 'Cancelled'")->fetchColumn();
}

// Compute Role KPIs
$activeOrdersCount = 0;
$completedOrdersCount = 0;
$totalSpendOrRev = 0.0;
$totalBuyerSaved = 0.0;
$totalStockKg = 0.0;

foreach ($orders as $ord) {
    if (in_array($ord['status'], ['Pending', 'Accepted', 'In Transit'], true)) {
        $activeOrdersCount++;
    }
    if ($ord['status'] === 'Completed') {
        $completedOrdersCount++;
    }
    if ($ord['status'] !== 'Cancelled') {
        $totalSpendOrRev += (float)$ord['total_amount'];
        $savedUnit = max(0, (float)$ord['retail_avg_per_kg'] - (float)$ord['unit_price']);
        $totalBuyerSaved += $savedUnit * (float)$ord['quantity_kg'];
    }
}
foreach ($myProducts as $mp) {
    if ($mp['status'] === 'active') {
        $totalStockKg += (float)$mp['quantity_kg'];
    }
}

$filteredOrders = $orders;
if ($statusFilter !== '') {
    $filteredOrders = array_values(array_filter($orders, static function ($o) use ($statusFilter) {
        return $o['status'] === $statusFilter;
    }));
}

$prefillCrop = trim((string)($_GET['crop'] ?? ''));
$prefillPrice = trim((string)($_GET['price'] ?? ''));

$roleLabel = $user['role'] === 'buyer' ? 'Buyer Workspace' : ($user['role'] === 'farmer' ? 'Farmer Workspace' : 'Pilot Operations Console');
$pageTitle = $roleLabel . ' — KisaanSetu';
$pageRobots = 'noindex, nofollow';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <div class="breadcrumb"><a href="index.php">Home</a> / <?php echo e($roleLabel); ?></div>
    <h1>Welcome, <?php echo e($user['full_name']); ?></h1>
    <p><?php echo e($roleLabel); ?> · <?php echo e(format_location((string)$user['region'], (string)($user['district'] ?? ''))); ?></p>
  </div>
</section>

<section class="section">
  <div class="container dash-shell">
    <!-- Left Workspace Rail -->
    <aside class="dash-rail">
      <div class="dash-profile-box">
        <div class="avatar"><?php echo e(utf8_initials((string)$user['full_name'])); ?></div>
        <div>
          <strong style="display:block;color:var(--emerald-900);"><?php echo e($user['full_name']); ?></strong>
          <div style="font-size:0.78rem;color:var(--ink-600);">
            <?php echo e(ucfirst($user['role'])); ?>
            <?php if ($user['is_verified']): ?> · <span style="color:#166534;font-weight:700;">Verified</span><?php endif; ?>
          </div>
        </div>
      </div>

      <nav class="dash-nav">
        <a class="dash-nav-item <?php echo $tab === 'orders' ? 'active' : ''; ?>" href="dashboard.php?tab=orders">
          <span><?php echo $user['role'] === 'farmer' ? 'Incoming Orders' : 'My Orders'; ?></span>
          <span class="dash-count"><?php echo count($orders); ?></span>
        </a>

        <?php if (in_array($user['role'], ['farmer', 'admin'], true)): ?>
          <a class="dash-nav-item <?php echo $tab === 'sell' ? 'active' : ''; ?>" href="dashboard.php?tab=sell">
            <span>My Crop Lots</span>
            <span class="dash-count"><?php echo count($myProducts); ?></span>
          </a>
        <?php else: ?>
          <a class="dash-nav-item" href="marketplace.php">
            <span>Browse Crops</span>
            <span class="dash-count">&rarr;</span>
          </a>
        <?php endif; ?>

        <a class="dash-nav-item" href="ai-price.php">
          <span>Bihta Bhav Desk</span>
          <span class="dash-count">&rarr;</span>
        </a>

        <a class="dash-nav-item <?php echo $tab === 'profile' ? 'active' : ''; ?>" href="dashboard.php?tab=profile">
          <span>Account Profile</span>
        </a>

        <?php if ($user['role'] === 'admin'): ?>
          <a class="dash-nav-item <?php echo $tab === 'admin' ? 'active' : ''; ?>" href="dashboard.php?tab=admin">
            <span>KYC &amp; Oversight</span>
            <span class="dash-count"><?php echo count($adminUsers); ?></span>
          </a>
        <?php endif; ?>
      </nav>
    </aside>

    <!-- Main Workspace Area -->
    <div>
      <!-- Role-Specific KPI Summary Cards -->
      <?php if ($user['role'] === 'buyer'): ?>
        <div class="dash-kpis">
          <div class="dash-kpi">
            <small>Active Orders</small>
            <strong><?php echo $activeOrdersCount; ?></strong>
            <span>Pending or in transit</span>
          </div>
          <div class="dash-kpi">
            <small>Completed</small>
            <strong><?php echo $completedOrdersCount; ?></strong>
            <span>Delivered harvests</span>
          </div>
          <div class="dash-kpi gold">
            <small>Total Procurement</small>
            <strong>₹<?php echo number_format($totalSpendOrRev, 0); ?></strong>
            <span>Direct to farmers</span>
          </div>
          <div class="dash-kpi">
            <small>Est. Retail Savings</small>
            <strong style="color:#166534;">₹<?php echo number_format($totalBuyerSaved, 0); ?></strong>
            <span>Saved vs urban retail</span>
          </div>
        </div>
      <?php elseif ($user['role'] === 'farmer'): ?>
        <div class="dash-kpis">
          <div class="dash-kpi gold">
            <small>Orders to Fulfill</small>
            <strong><?php echo $activeOrdersCount; ?></strong>
            <span>Awaiting dispatch/delivery</span>
          </div>
          <div class="dash-kpi">
            <small>Direct Order Value</small>
            <strong>₹<?php echo number_format($totalSpendOrRev, 0); ?></strong>
            <span>Zero commission cut</span>
          </div>
          <div class="dash-kpi">
            <small>Active Crop Lots</small>
            <strong><?php echo count($myProducts); ?></strong>
            <span>Listed on marketplace</span>
          </div>
          <div class="dash-kpi">
            <small>Ready Harvest Stock</small>
            <strong><?php echo number_format($totalStockKg, 0); ?> kg</strong>
            <span><?php echo number_format($totalStockKg / 100, 1); ?> Quintals available</span>
          </div>
        </div>
      <?php else: ?>
        <div class="dash-kpis">
          <div class="dash-kpi">
            <small>Pilot Users</small>
            <strong><?php echo count($adminUsers); ?></strong>
            <span>Registered accounts</span>
          </div>
          <div class="dash-kpi">
            <small>Active Lots</small>
            <strong><?php echo count($myProducts); ?></strong>
            <span><?php echo number_format($totalStockKg, 0); ?> kg total stock</span>
          </div>
          <div class="dash-kpi">
            <small>Total Orders</small>
            <strong><?php echo count($orders); ?></strong>
            <span><?php echo $activeOrdersCount; ?> active in pipeline</span>
          </div>
          <div class="dash-kpi gold">
            <small>Platform Volume</small>
            <strong>₹<?php echo number_format($adminGmv, 0); ?></strong>
            <span>Excluding cancelled</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($tab === 'orders'): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
          <h2 style="margin:0;color:var(--emerald-900);font-size:1.3rem;">
            <?php echo $user['role'] === 'farmer' ? 'Incoming Orders &amp; Dispatch' : 'Order Tracking'; ?>
          </h2>
          <div class="tabs" style="margin-bottom:0;">
            <?php foreach (['' => 'All', 'Pending' => 'Pending', 'Accepted' => 'Accepted', 'In Transit' => 'In Transit', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $stVal => $stLbl): ?>
              <a class="tab-btn <?php echo $statusFilter === $stVal ? 'active' : ''; ?>" style="padding:6px 12px;font-size:0.82rem;" href="dashboard.php?tab=orders<?php echo $stVal !== '' ? '&status=' . urlencode($stVal) : ''; ?>"><?php echo e($stLbl); ?></a>
            <?php endforeach; ?>
          </div>
        </div>

        <?php if (empty($filteredOrders)): ?>
          <div class="panel" style="text-align:center;padding:34px;">
            <h3 style="margin:0 0 8px;color:var(--emerald-900);">No orders in this view</h3>
            <p style="margin:0 0 16px;color:var(--ink-600);">
              <?php echo $user['role'] === 'buyer' ? 'Explore fresh Bihta harvests to place your first direct order.' : 'Orders placed by buyers on your crop lots will appear here.'; ?>
            </p>
            <?php if ($user['role'] === 'buyer'): ?>
              <a href="marketplace.php" class="btn btn-primary btn-sm">Explore Marketplace</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="order-tickets">
            <?php foreach ($filteredOrders as $o):
              $isSeller = (int)$o['farmer_id'] === $user['id'] || $user['role'] === 'admin';
              $statusClass = 'status-' . str_replace(' ', '-', $o['status']);
              $imgSrc = crop_image_src((string)$o['image_url'], (string)$o['category']);
              $stepRank = ['Pending' => 1, 'Accepted' => 2, 'In Transit' => 3, 'Completed' => 4][$o['status']] ?? 0;
            ?>
              <article class="order-ticket">
                <div class="order-ticket-head">
                  <div>
                    <strong style="color:var(--emerald-900);font-size:1rem;"><?php echo e($o['order_code']); ?></strong>
                    <span style="font-size:0.8rem;color:var(--ink-600);margin-left:8px;"><?php echo e(substr((string)$o['created_at'], 0, 10)); ?> · <?php echo e($o['payment_method']); ?></span>
                  </div>
                  <span class="status-pill <?php echo e($statusClass); ?>"><?php echo e($o['status']); ?></span>
                </div>

                <div class="order-ticket-body">
                  <img src="<?php echo e($imgSrc); ?>" alt="<?php echo e($o['crop_name']); ?>" class="order-crop-img" />

                  <div>
                    <div style="font-size:1.05rem;font-weight:800;color:var(--emerald-900);">
                      <a href="product.php?id=<?php echo (int)$o['product_id']; ?>"><?php echo e($o['crop_name']); ?></a>
                      <span style="font-weight:600;color:var(--ink-600);font-size:0.9rem;">· <?php echo number_format((float)$o['quantity_kg'], 0); ?> kg × ₹<?php echo number_format((float)$o['unit_price'], 2); ?>/kg</span>
                    </div>
                    <div class="meta-line" style="margin-top:4px;">
                      <?php if ($user['role'] === 'buyer'): ?>
                        <span>Grower: <strong><?php echo e($o['farmer_name']); ?></strong> (<?php echo e($o['farmer_phone']); ?>)</span>
                      <?php else: ?>
                        <span>Buyer: <strong><?php echo e($o['buyer_name']); ?></strong> (<?php echo e($o['buyer_phone']); ?>)</span>
                      <?php endif; ?>
                    </div>
                    <div style="font-size:0.84rem;color:var(--ink-600);margin-top:4px;">
                      Delivery: <?php echo e($o['delivery_address']); ?>
                      <?php if (!empty($o['notes'])): ?> · <em>"<?php echo e($o['notes']); ?>"</em><?php endif; ?>
                    </div>
                  </div>

                  <div style="text-align:right;">
                    <div style="font-size:1.25rem;font-weight:800;color:var(--emerald-900);">₹<?php echo number_format((float)$o['total_amount'], 2); ?></div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end;margin-top:8px;">
                      <?php if ($isSeller && !in_array($o['status'], ['Completed', 'Cancelled'], true)): ?>
                        <?php if ($o['status'] === 'Pending'): ?>
                          <form method="post" action="dashboard.php?tab=orders">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="op" value="update_order_status" />
                            <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>" />
                            <input type="hidden" name="status" value="Accepted" />
                            <button class="btn btn-primary btn-sm" type="submit">Accept Order</button>
                          </form>
                        <?php elseif ($o['status'] === 'Accepted'): ?>
                          <form method="post" action="dashboard.php?tab=orders">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="op" value="update_order_status" />
                            <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>" />
                            <input type="hidden" name="status" value="In Transit" />
                            <button class="btn btn-primary btn-sm" type="submit">Mark In Transit</button>
                          </form>
                        <?php elseif ($o['status'] === 'In Transit'): ?>
                          <form method="post" action="dashboard.php?tab=orders">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="op" value="update_order_status" />
                            <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>" />
                            <input type="hidden" name="status" value="Completed" />
                            <button class="btn btn-primary btn-sm" type="submit">Mark Delivered</button>
                          </form>
                        <?php endif; ?>
                        <form method="post" action="dashboard.php?tab=orders">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="op" value="update_order_status" />
                          <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>" />
                          <input type="hidden" name="status" value="Cancelled" />
                          <button class="btn btn-danger btn-sm" type="submit">Cancel</button>
                        </form>
                      <?php elseif ((int)$o['buyer_id'] === $user['id'] && $o['status'] === 'Pending'): ?>
                        <form method="post" action="dashboard.php?tab=orders">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="op" value="update_order_status" />
                          <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>" />
                          <input type="hidden" name="status" value="Cancelled" />
                          <button class="btn btn-danger btn-sm" type="submit">Cancel Order</button>
                        </form>
                      <?php elseif ($o['status'] === 'Completed' && $user['role'] === 'buyer'): ?>
                        <a href="product.php?id=<?php echo (int)$o['product_id']; ?>" class="btn btn-outline btn-sm">Order Again</a>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>

                <?php if ($o['status'] !== 'Cancelled'): ?>
                  <div class="order-stepper">
                    <div class="step-node <?php echo $stepRank >= 1 ? 'done' : ''; ?>"><span class="step-dot">1</span><span>Placed</span></div>
                    <div class="step-node <?php echo $stepRank >= 2 ? 'done' : ''; ?>"><span class="step-dot">2</span><span>Accepted</span></div>
                    <div class="step-node <?php echo $stepRank >= 3 ? 'done' : ''; ?>"><span class="step-dot">3</span><span>In Transit</span></div>
                    <div class="step-node <?php echo $stepRank >= 4 ? 'done' : ''; ?>"><span class="step-dot">4</span><span>Delivered</span></div>
                  </div>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      <?php elseif ($tab === 'sell' && in_array($user['role'], ['farmer', 'admin'], true)): ?>
        <div class="two-col">
          <form method="post" action="dashboard.php?tab=sell" enctype="multipart/form-data" class="panel form-grid">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="op" value="add_product" />
            <div class="field full-span">
              <h3 style="margin:0;color:var(--emerald-900);">Publish New Harvest Lot</h3>
              <p style="margin:2px 0 0;font-size:0.84rem;color:var(--ink-600);">Need rate guidance? Check the <a href="ai-price.php" style="text-decoration:underline;font-weight:700;color:var(--emerald-900);">Bihta Bhav Desk</a>.</p>
            </div>
            <div class="field">
              <label>Crop Name (English)</label>
              <input class="input" name="crop_name" required value="<?php echo e($prefillCrop); ?>" placeholder="Sharbati Wheat" />
            </div>
            <div class="field">
              <label>Crop Name (Hindi optional)</label>
              <input class="input" name="crop_name_hi" placeholder="शरबती गेहूं" />
            </div>
            <div class="field">
              <label>Category</label>
              <select class="select" name="category">
                <option value="Grains">Grains</option>
                <option value="Vegetables">Vegetables</option>
                <option value="Oilseeds">Oilseeds</option>
                <option value="Pulses">Pulses</option>
                <option value="Cash Crops">Cash Crops</option>
              </select>
            </div>
            <div class="field">
              <label>Direct Price per kg (₹)</label>
              <input class="input" type="number" step="0.1" name="price_per_kg" required value="<?php echo e($prefillPrice); ?>" placeholder="25.50" />
            </div>
            <div class="field">
              <label>Available Quantity (kg)</label>
              <input class="input" type="number" step="1" name="quantity_kg" required placeholder="500" />
            </div>
            <div class="field">
              <label>Min Order (kg)</label>
              <input class="input" type="number" step="1" name="min_order_kg" value="10" required />
            </div>
            <div class="field">
              <label>Region</label>
              <select class="select" name="region">
                <option value="Bihta, Bihar" <?php echo $user['region'] === 'Bihta, Bihar' ? 'selected' : ''; ?>>Bihta, Bihar</option>
                <option value="Other">Other</option>
              </select>
            </div>
            <div class="field">
              <label>Quality Grade</label>
              <select class="select" name="grade">
                <option value="Grade A">Grade A</option>
                <option value="Export">Sortex / Premium</option>
                <option value="Grade B">Grade B</option>
              </select>
            </div>
            <div class="field">
              <label>Crop Photo Preset</label>
              <select class="select" name="image_preset">
                <option value="crop-wheat">Wheat / Grain</option>
                <option value="crop-paddy">Basmati Paddy / Rice</option>
                <option value="crop-maize">Yellow Maize</option>
                <option value="crop-mustard">Mustard Seeds</option>
                <option value="crop-tomato">Desi Tomatoes</option>
                <option value="crop-potato">Kufri Potatoes</option>
                <option value="crop-onion">Red Onions</option>
                <option value="crop-pulses">Toor Dal / Pulses</option>
              </select>
            </div>
            <div class="field">
              <label>Or Upload Custom Photo (max 3MB)</label>
              <input class="input" type="file" name="image" accept="image/jpeg,image/png,image/webp" />
            </div>
            <div class="field full-span">
              <label class="check-pill"><input type="checkbox" name="is_organic" value="1" /> Naturally Grown / Chemical-Free Organic</label>
            </div>
            <div class="field full-span">
              <label>Harvest Description</label>
              <textarea class="textarea" name="description" rows="2" placeholder="Harvest quality, moisture level, packing details"></textarea>
            </div>
            <div class="full-span">
              <button class="btn btn-primary" type="submit" style="width:100%;">Publish Crop Lot</button>
            </div>
          </form>

          <div class="panel">
            <h3 style="margin:0 0 10px;color:var(--emerald-900);">Your Harvest Inventory (<?php echo count($myProducts); ?>)</h3>
            <?php foreach ($myProducts as $mp):
              $mpImg = crop_image_src((string)$mp['image_url'], (string)$mp['category']);
            ?>
              <div class="lot-row-card">
                <img src="<?php echo e($mpImg); ?>" alt="<?php echo e($mp['crop_name']); ?>" class="lot-thumb" />
                <div>
                  <a href="product.php?id=<?php echo (int)$mp['id']; ?>" style="font-weight:800;color:var(--emerald-900);"><?php echo e($mp['crop_name']); ?></a>
                  <div style="font-size:0.78rem;color:var(--ink-600);">
                    <?php echo e($mp['grade']); ?> · <?php echo e($mp['status']); ?> · <a href="ai-price.php?crop_name=<?php echo urlencode($mp['crop_name']); ?>" style="text-decoration:underline;">Check Bhav</a>
                  </div>
                </div>
                <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                  <form method="post" action="dashboard.php?tab=sell" style="display:flex;gap:6px;align-items:center;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="op" value="update_product" />
                    <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                    <input class="input" type="number" step="0.1" min="1" name="price_per_kg" value="<?php echo e(number_format((float)$mp['price_per_kg'], 2, '.', '')); ?>" style="width:92px;padding:5px 8px;" title="Price ₹/kg" />
                    <input class="input" type="number" step="1" min="0" name="quantity_kg" value="<?php echo e((float)$mp['quantity_kg']); ?>" style="width:92px;padding:5px 8px;" title="Stock kg" />
                    <button class="btn btn-outline btn-sm" type="submit">Save</button>
                  </form>
                  <form method="post" action="dashboard.php?tab=sell">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="op" value="delete_product" />
                    <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                    <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

      <?php elseif ($tab === 'profile'): ?>
        <form method="post" action="dashboard.php?tab=profile" class="panel form-grid">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="op" value="update_profile" />
          <div class="field full-span"><h3 style="margin:0;color:var(--emerald-900);">Account &amp; Location Details</h3></div>
          <div class="field"><label>Full Name</label><input class="input" name="full_name" value="<?php echo e($user['full_name']); ?>" required /></div>
          <div class="field"><label>Phone</label><input class="input" name="phone" value="<?php echo e($user['phone']); ?>" required /></div>
          <div class="field">
            <label>Region</label>
            <select class="select" name="region">
              <option value="Bihta, Bihar" <?php echo $user['region'] === 'Bihta, Bihar' ? 'selected' : ''; ?>>Bihta, Bihar</option>
              <option value="Other" <?php echo $user['region'] === 'Other' ? 'selected' : ''; ?>>Other</option>
            </select>
          </div>
          <div class="field"><label>Village / Block</label><input class="input" name="district" value="<?php echo e($user['district']); ?>" /></div>
          <div class="field"><label>Farm / Business Name</label><input class="input" name="farm_name" value="<?php echo e($user['farm_name']); ?>" /></div>
          <div class="field"><label>Farm Size (if grower)</label><input class="input" name="farm_size" value="<?php echo e($user['farm_size']); ?>" /></div>
          <div class="field full-span"><label>Bio</label><textarea class="textarea" name="bio" rows="3"><?php echo e($user['bio']); ?></textarea></div>
          <div class="full-span"><button class="btn btn-primary" type="submit">Save Profile Changes</button></div>
        </form>

      <?php elseif ($tab === 'admin' && $user['role'] === 'admin'): ?>
        <div class="panel">
          <h3 style="margin:0 0 12px;color:var(--emerald-900);">Pilot Grower &amp; Buyer KYC Directory</h3>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Name &amp; Email</th><th>Role</th><th>Location</th><th>Phone</th><th>KYC Status</th><th>Action</th></tr></thead>
              <tbody>
                <?php foreach ($adminUsers as $au): ?>
                  <tr>
                    <td><strong><?php echo e($au['full_name']); ?></strong><br><small><?php echo e($au['email']); ?></small></td>
                    <td><?php echo e(ucfirst($au['role'])); ?></td>
                    <td><?php echo e(format_location((string)$au['region'], (string)($au['district'] ?? ''))); ?></td>
                    <td><?php echo e($au['phone']); ?></td>
                    <td><?php echo (int)$au['is_verified'] ? '<span class="badge badge-organic">Verified</span>' : '<span class="badge">Unverified</span>'; ?></td>
                    <td>
                      <form method="post" action="dashboard.php?tab=admin">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="op" value="toggle_verify" />
                        <input type="hidden" name="user_id" value="<?php echo (int)$au['id']; ?>" />
                        <button class="btn btn-outline btn-sm" type="submit"><?php echo (int)$au['is_verified'] ? 'Revoke' : 'Verify'; ?></button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Dashboard Bottom Navigation -->
<nav class="dash-bottom-nav" aria-label="Dashboard Navigation">
  <a class="dash-bnav-item <?php echo $tab === 'orders' ? 'active' : ''; ?>" href="dashboard.php?tab=orders">
    <?php if (count($orders) > 0): ?><span class="dash-bnav-badge"><?php echo count($orders); ?></span><?php endif; ?>
    <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/></svg>
    <span>Orders</span>
  </a>

  <?php if (in_array($user['role'], ['farmer', 'admin'], true)): ?>
    <a class="dash-bnav-item <?php echo $tab === 'sell' ? 'active' : ''; ?>" href="dashboard.php?tab=sell">
      <span class="dash-bnav-badge"><?php echo count($myProducts); ?></span>
      <svg viewBox="0 0 24 24"><path d="M12 20v-9"/><path d="M12 11c0-4-3.5-7-8-7 0 4.5 3 8 8 7Z"/><path d="M12 14c0-4 3.5-7 8-7 0 4.5-3 8-8 7Z"/></svg>
      <span>Crop Lots</span>
    </a>
  <?php else: ?>
    <a class="dash-bnav-item" href="marketplace.php">
      <svg viewBox="0 0 24 24"><path d="M3 9l1-4h16l1 4"/><path d="M4 9v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9"/><path d="M9 21V13h6v8"/></svg>
      <span>Market</span>
    </a>
  <?php endif; ?>

  <a class="dash-bnav-item" href="ai-price.php">
    <svg viewBox="0 0 24 24"><path d="M3 3v18h18"/><path d="M7 15l4-4 4 3 5-6"/></svg>
    <span>Bhav Desk</span>
  </a>

  <a class="dash-bnav-item <?php echo $tab === 'profile' ? 'active' : ''; ?>" href="dashboard.php?tab=profile">
    <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
    <span>Profile</span>
  </a>

  <?php if ($user['role'] === 'admin'): ?>
    <a class="dash-bnav-item <?php echo $tab === 'admin' ? 'active' : ''; ?>" href="dashboard.php?tab=admin">
      <span class="dash-bnav-badge"><?php echo count($adminUsers); ?></span>
      <svg viewBox="0 0 24 24"><path d="M12 2l7 4v6c0 5-3.5 9-7 10-3.5-1-7-5-7-10V6l7-4z"/><path d="M9 12l2 2 4-4"/></svg>
      <span>KYC</span>
    </a>
  <?php else: ?>
    <a class="dash-bnav-item" href="compare.php">
      <svg viewBox="0 0 24 24"><path d="M16 3h5v5"/><path d="M4 20L21 3"/><path d="M21 16v5h-5"/><path d="M15 15l6 6"/><path d="M4 4l5 5"/></svg>
      <span>Compare</span>
    </a>
  <?php endif; ?>
</nav>

<script>document.body.classList.add('dash-page-pad');</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
