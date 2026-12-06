<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$user = require_login($pdo);

$tab = trim((string)($_GET['tab'] ?? 'orders'));
$allowedTabs = ['orders', 'profile'];
if (in_array($user['role'], ['farmer', 'admin'], true)) {
    $allowedTabs[] = 'sell';
}
if ($user['role'] === 'admin') {
    $allowedTabs[] = 'admin';
}
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'orders';
}

$statusFilter = trim((string)($_GET['status'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = (string)($_POST['op'] ?? '');
    $returnTab = trim((string)($_POST['return_tab'] ?? ''));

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
        $stmt = $pdo->prepare('SELECT farmer_id, status FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $row = $stmt->fetch();
        if (!$row || ($user['role'] !== 'admin' && (int)$row['farmer_id'] !== $user['id'])) {
            set_flash('error', 'You cannot update that listing.');
        } elseif ($newPrice <= 0 || $newQty < 0) {
            set_flash('error', 'Price must be positive and quantity cannot be negative.');
        } else {
            $newStatus = $newQty > 0 ? ($row['status'] === 'paused' ? 'paused' : 'active') : 'sold_out';
            $pdo->prepare('UPDATE products SET price_per_kg = ?, quantity_kg = ?, status = ? WHERE id = ?')
                ->execute([$newPrice, $newQty, $newStatus, $productId]);
            set_flash('success', 'Listing price and stock updated.');
        }
        redirect('dashboard.php?tab=' . ($returnTab === 'admin' && $user['role'] === 'admin' ? 'admin' : 'sell'));
    }

    if ($op === 'toggle_product_status' && in_array($user['role'], ['farmer', 'admin'], true)) {
        $productId = (int)($_POST['product_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT farmer_id, quantity_kg, status FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $row = $stmt->fetch();
        if ($row && ($user['role'] === 'admin' || (int)$row['farmer_id'] === $user['id'])) {
            if ($row['status'] === 'paused') {
                $nextStatus = ((float)$row['quantity_kg'] > 0) ? 'active' : 'sold_out';
                set_flash('success', 'Crop listing resumed.');
            } else {
                $nextStatus = 'paused';
                set_flash('success', 'Crop listing paused from buyer view.');
            }
            $pdo->prepare('UPDATE products SET status = ? WHERE id = ?')->execute([$nextStatus, $productId]);
        } else {
            set_flash('error', 'You cannot modify that listing.');
        }
        redirect('dashboard.php?tab=' . ($returnTab === 'admin' && $user['role'] === 'admin' ? 'admin' : 'sell'));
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
        redirect('dashboard.php?tab=' . ($returnTab === 'admin' && $user['role'] === 'admin' ? 'admin' : 'sell'));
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
$adminGmv = 0.0;
$verifiedCount = 0;
$farmerCount = 0;
$buyerCount = 0;
if ($user['role'] === 'admin') {
    $adminUsers = $pdo->query('SELECT * FROM users ORDER BY id DESC')->fetchAll();
    $adminGmv = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status != 'Cancelled'")->fetchColumn();
    foreach ($adminUsers as $au) {
        if ((int)$au['is_verified'] === 1) {
            $verifiedCount++;
        }
        if ($au['role'] === 'farmer') {
            $farmerCount++;
        } elseif ($au['role'] === 'buyer') {
            $buyerCount++;
        }
    }
}

// Compute Role KPIs & Status Counts
$statusCounts = [
    '' => count($orders),
    'Pending' => 0,
    'Accepted' => 0,
    'In Transit' => 0,
    'Completed' => 0,
    'Cancelled' => 0,
];
$activeOrdersCount = 0;
$completedOrdersCount = 0;
$totalSpendOrRev = 0.0;
$totalBuyerSaved = 0.0;
$totalStockKg = 0.0;
$activeLotsCount = 0;
$lowStockCount = 0;
$inventoryValue = 0.0;

foreach ($orders as $ord) {
    $st = $ord['status'];
    if (isset($statusCounts[$st])) {
        $statusCounts[$st]++;
    }
    if (in_array($st, ['Pending', 'Accepted', 'In Transit'], true)) {
        $activeOrdersCount++;
    }
    if ($st === 'Completed') {
        $completedOrdersCount++;
    }
    if ($st !== 'Cancelled') {
        $totalSpendOrRev += (float)$ord['total_amount'];
        $savedUnit = max(0, (float)$ord['retail_avg_per_kg'] - (float)$ord['unit_price']);
        $totalBuyerSaved += $savedUnit * (float)$ord['quantity_kg'];
    }
}
foreach ($myProducts as $mp) {
    if ($mp['status'] === 'active') {
        $activeLotsCount++;
        $totalStockKg += (float)$mp['quantity_kg'];
        $inventoryValue += (float)$mp['quantity_kg'] * (float)$mp['price_per_kg'];
        if ((float)$mp['quantity_kg'] < 50) {
            $lowStockCount++;
        }
    }
}

// Role Insight Data
$buyerQuickLots = [];
$farmerBenchmarks = [];
$adminTopCrops = [];

if ($user['role'] === 'buyer') {
    $buyerQuickLots = $pdo->query("
        SELECT p.id, p.crop_name, p.price_per_kg, p.quantity_kg, p.grade, p.image_url, p.category,
               u.full_name AS farmer_name,
               COALESCE(mb.retail_avg_per_kg, p.price_per_kg * 1.25) AS retail_avg_per_kg
        FROM products p
        JOIN users u ON u.id = p.farmer_id
        LEFT JOIN market_benchmarks mb ON LOWER(mb.crop_name) = LOWER(p.crop_name)
        WHERE p.status = 'active' AND p.quantity_kg > 0
        ORDER BY p.is_organic DESC, p.id DESC
        LIMIT 3
    ")->fetchAll();
} elseif ($user['role'] === 'farmer') {
    $farmerBenchmarks = $pdo->query("
        SELECT crop_name, msp_per_kg, mandi_avg_per_kg, retail_avg_per_kg
        FROM market_benchmarks
        ORDER BY id ASC
        LIMIT 3
    ")->fetchAll();
} else {
    $adminTopCrops = $pdo->query("
        SELECT p.crop_name,
               SUM(o.quantity_kg) AS total_kg,
               SUM(o.total_amount) AS total_val,
               COUNT(o.id) AS order_cnt
        FROM orders o
        JOIN products p ON p.id = o.product_id
        WHERE o.status != 'Cancelled'
        GROUP BY p.crop_name
        ORDER BY total_kg DESC
        LIMIT 4
    ")->fetchAll();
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

<section class="page-banner dash-banner">
  <div class="container dash-banner-row">
    <div>
      <div class="breadcrumb"><a href="index.php">Home</a> / <?php echo e($roleLabel); ?></div>
      <h1>Welcome, <?php echo e($user['full_name']); ?></h1>
      <div class="dash-banner-meta">
        <span><?php echo e($roleLabel); ?> · <?php echo e(format_location((string)$user['region'], (string)($user['district'] ?? ''))); ?></span>
        <?php if ($user['is_verified']): ?>
          <span class="dash-kyc-badge verified">Verified KYC</span>
        <?php else: ?>
          <span class="dash-kyc-badge pending">KYC Pending</span>
        <?php endif; ?>
      </div>
    </div>

    <div class="dash-banner-actions">
      <?php if ($user['role'] === 'buyer'): ?>
        <a href="marketplace.php" class="btn btn-gold btn-sm">+ Browse Fresh Lots</a>
        <a href="ai-price.php" class="btn btn-banner-ghost btn-sm">Bihta Bhav Desk</a>
      <?php elseif ($user['role'] === 'farmer'): ?>
        <a href="dashboard.php?tab=sell" class="btn btn-gold btn-sm">+ Publish New Harvest</a>
        <a href="ai-price.php" class="btn btn-banner-ghost btn-sm">Check Today's Bhav</a>
      <?php else: ?>
        <a href="dashboard.php?tab=admin" class="btn btn-gold btn-sm">KYC Queue (<?php echo max(0, count($adminUsers) - $verifiedCount); ?> pending)</a>
        <a href="marketplace.php" class="btn btn-banner-ghost btn-sm">View Marketplace</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container dash-shell">
    <!-- Left Workspace Rail -->
    <aside class="dash-rail">
      <div class="dash-profile-box">
        <div class="avatar"><?php echo e(utf8_initials((string)$user['full_name'])); ?></div>
        <div style="min-width:0;">
          <strong style="display:block;color:var(--emerald-900);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo e($user['full_name']); ?></strong>
          <div style="font-size:0.78rem;color:var(--ink-600);">
            <?php echo e(ucfirst($user['role'])); ?>
            <?php if ($user['is_verified']): ?> · <span style="color:#166534;font-weight:700;">Verified</span><?php endif; ?>
          </div>
          <?php if (!empty($user['farm_name'])): ?>
            <div style="font-size:0.74rem;color:var(--ink-400);margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo e($user['farm_name']); ?></div>
          <?php endif; ?>
        </div>
      </div>

      <nav class="dash-nav" aria-label="Workspace Sections">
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

      <div class="dash-rail-meta">
        <div><span>Pilot Zone</span><strong>Bihta, Bihar</strong></div>
        <div><span>Platform Fee</span><strong>0% Direct</strong></div>
        <?php if ($user['role'] === 'farmer' && !empty($user['farm_size'])): ?>
          <div><span>Farm Size</span><strong><?php echo e($user['farm_size']); ?></strong></div>
        <?php elseif ($user['role'] === 'admin'): ?>
          <div><span>Verified KYC</span><strong><?php echo $verifiedCount; ?> / <?php echo count($adminUsers); ?></strong></div>
        <?php else: ?>
          <div><span>Delivered</span><strong><?php echo $completedOrdersCount . ' ' . ($completedOrdersCount === 1 ? 'order' : 'orders'); ?></strong></div>
        <?php endif; ?>
      </div>
    </aside>

    <!-- Main Workspace Area -->
    <div style="min-width:0;">
      <!-- Role-Specific KPI Summary Cards -->
      <?php if ($user['role'] === 'buyer'): ?>
        <div class="dash-kpis">
          <div class="dash-kpi">
            <small>Active Orders</small>
            <strong><?php echo $activeOrdersCount; ?></strong>
            <span><?php echo $statusCounts['Pending']; ?> pending · <?php echo $statusCounts['In Transit']; ?> in transit</span>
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
            <span><?php echo $statusCounts['Pending']; ?> need approval</span>
          </div>
          <div class="dash-kpi">
            <small>Direct Order Value</small>
            <strong>₹<?php echo number_format($totalSpendOrRev, 0); ?></strong>
            <span>Zero commission cut</span>
          </div>
          <div class="dash-kpi">
            <small>Active Crop Lots</small>
            <strong><?php echo $activeLotsCount; ?></strong>
            <span><?php echo $lowStockCount > 0 ? ($lowStockCount . ' low stock (&lt;50 kg)') : 'Healthy stock levels'; ?></span>
          </div>
          <div class="dash-kpi">
            <small>Ready Harvest Stock</small>
            <strong><?php echo number_format($totalStockKg, 0); ?> kg</strong>
            <span>≈ ₹<?php echo number_format($inventoryValue, 0); ?> stock value</span>
          </div>
        </div>
      <?php else: ?>
        <div class="dash-kpis">
          <div class="dash-kpi">
            <small>Pilot Users</small>
            <strong><?php echo count($adminUsers); ?></strong>
            <span><?php echo $farmerCount; ?> farmers · <?php echo $buyerCount; ?> buyers</span>
          </div>
          <div class="dash-kpi">
            <small>Active Lots</small>
            <strong><?php echo $activeLotsCount; ?> / <?php echo count($myProducts); ?></strong>
            <span><?php echo number_format($totalStockKg, 0); ?> kg available</span>
          </div>
          <div class="dash-kpi">
            <small>Order Pipeline</small>
            <strong><?php echo count($orders); ?></strong>
            <span><?php echo $statusCounts['Pending']; ?> pending · <?php echo $completedOrdersCount; ?> done</span>
          </div>
          <div class="dash-kpi gold">
            <small>Platform Volume</small>
            <strong>₹<?php echo number_format($adminGmv, 0); ?></strong>
            <span><?php echo $verifiedCount; ?> / <?php echo count($adminUsers); ?> KYC verified</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($tab === 'orders'): ?>
        <!-- Contextual Insights & Quick Actions Strip -->
        <div class="dash-insights-grid">
          <div class="dash-insight-card">
            <div class="dash-insight-head">
              <h3>Fulfillment Pipeline</h3>
              <span class="dash-mini-tag"><?php echo count($orders); ?> total</span>
            </div>
            <?php
              $pipeTotal = max(1, count($orders) - $statusCounts['Cancelled']);
              $pPct = round(($statusCounts['Pending'] / $pipeTotal) * 100, 1);
              $aPct = round(($statusCounts['Accepted'] / $pipeTotal) * 100, 1);
              $tPct = round(($statusCounts['In Transit'] / $pipeTotal) * 100, 1);
              $cPct = round(($statusCounts['Completed'] / $pipeTotal) * 100, 1);
            ?>
            <div class="dash-pipe-bar" aria-label="Order status distribution">
              <?php if ($pPct > 0): ?><span class="pipe-seg pending" style="width:<?php echo $pPct; ?>%;" title="Pending: <?php echo $statusCounts['Pending']; ?>"></span><?php endif; ?>
              <?php if ($aPct > 0): ?><span class="pipe-seg accepted" style="width:<?php echo $aPct; ?>%;" title="Accepted: <?php echo $statusCounts['Accepted']; ?>"></span><?php endif; ?>
              <?php if ($tPct > 0): ?><span class="pipe-seg transit" style="width:<?php echo $tPct; ?>%;" title="In Transit: <?php echo $statusCounts['In Transit']; ?>"></span><?php endif; ?>
              <?php if ($cPct > 0): ?><span class="pipe-seg completed" style="width:<?php echo $cPct; ?>%;" title="Completed: <?php echo $statusCounts['Completed']; ?>"></span><?php endif; ?>
            </div>
            <div class="dash-pipe-legend">
              <span><i class="dot pending"></i>Pending: <strong><?php echo $statusCounts['Pending']; ?></strong></span>
              <span><i class="dot accepted"></i>Accepted: <strong><?php echo $statusCounts['Accepted']; ?></strong></span>
              <span><i class="dot transit"></i>Transit: <strong><?php echo $statusCounts['In Transit']; ?></strong></span>
              <span><i class="dot completed"></i>Delivered: <strong><?php echo $statusCounts['Completed']; ?></strong></span>
            </div>
            <?php if ($user['role'] === 'farmer' && $statusCounts['Pending'] > 0): ?>
              <div class="dash-action-banner">
                <span><strong><?php echo $statusCounts['Pending']; ?> incoming order(s)</strong> waiting for your acceptance.</span>
                <a href="dashboard.php?tab=orders&status=Pending" class="btn btn-primary btn-sm">Review Pending</a>
              </div>
            <?php elseif ($user['role'] === 'admin' && (count($adminUsers) - $verifiedCount) > 0): ?>
              <div class="dash-action-banner">
                <span><strong><?php echo count($adminUsers) - $verifiedCount; ?> user account(s)</strong> awaiting KYC verification.</span>
                <a href="dashboard.php?tab=admin" class="btn btn-primary btn-sm">Open KYC</a>
              </div>
            <?php endif; ?>
          </div>

          <div class="dash-insight-card">
            <?php if ($user['role'] === 'buyer'): ?>
              <div class="dash-insight-head">
                <h3>Fresh Bihta Lots For You</h3>
                <a href="marketplace.php" class="dash-link-all">All crops &rarr;</a>
              </div>
              <div class="dash-mini-list">
                <?php foreach ($buyerQuickLots as $ql):
                  $qlSave = max(0, (float)$ql['retail_avg_per_kg'] - (float)$ql['price_per_kg']);
                ?>
                  <a class="dash-mini-row" href="product.php?id=<?php echo (int)$ql['id']; ?>">
                    <img src="<?php echo e(crop_image_src((string)$ql['image_url'], (string)$ql['category'])); ?>" alt="<?php echo e($ql['crop_name']); ?>" />
                    <div style="min-width:0;">
                      <strong><?php echo e($ql['crop_name']); ?></strong>
                      <span><?php echo e($ql['farmer_name']); ?> · <?php echo number_format((float)$ql['quantity_kg'], 0); ?> kg left</span>
                    </div>
                    <div style="text-align:right;flex-shrink:0;">
                      <strong>₹<?php echo number_format((float)$ql['price_per_kg'], 0); ?>/kg</strong>
                      <?php if ($qlSave > 0): ?><span>Save ₹<?php echo number_format($qlSave, 0); ?></span><?php endif; ?>
                    </div>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php elseif ($user['role'] === 'farmer'): ?>
              <div class="dash-insight-head">
                <h3>Today's Bihta Bhav Snapshot</h3>
                <a href="ai-price.php" class="dash-link-all">Calculator &rarr;</a>
              </div>
              <div class="dash-mini-list">
                <?php foreach ($farmerBenchmarks as $fb):
                  $fairSug = round(((float)$fb['mandi_avg_per_kg'] + (float)$fb['retail_avg_per_kg']) / 2, 1);
                ?>
                  <a class="dash-mini-row" href="dashboard.php?tab=sell&crop=<?php echo urlencode($fb['crop_name']); ?>&price=<?php echo urlencode((string)$fairSug); ?>">
                    <div class="bhav-dot-icon">₹</div>
                    <div style="min-width:0;">
                      <strong><?php echo e($fb['crop_name']); ?></strong>
                      <span>MSP ₹<?php echo number_format((float)$fb['msp_per_kg'], 0); ?> · Mandi ₹<?php echo number_format((float)$fb['mandi_avg_per_kg'], 0); ?></span>
                    </div>
                    <div style="text-align:right;flex-shrink:0;">
                      <strong>₹<?php echo number_format($fairSug, 1); ?>/kg</strong>
                      <span>List at rate &rarr;</span>
                    </div>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="dash-insight-head">
                <h3>Top Traded Bihta Crops</h3>
                <a href="compare.php" class="dash-link-all">Price Compare &rarr;</a>
              </div>
              <div class="dash-mini-list">
                <?php foreach ($adminTopCrops as $tc): ?>
                  <div class="dash-mini-row">
                    <div class="bhav-dot-icon"><?php echo (int)$tc['order_cnt']; ?>x</div>
                    <div style="min-width:0;">
                      <strong><?php echo e($tc['crop_name']); ?></strong>
                      <span><?php echo number_format((float)$tc['total_kg'], 0); ?> kg fulfilled</span>
                    </div>
                    <div style="text-align:right;flex-shrink:0;">
                      <strong>₹<?php echo number_format((float)$tc['total_val'], 0); ?></strong>
                      <span>Direct GMV</span>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Order Toolbar: Title + Live Search + Status Filter Pills with Counts -->
        <div class="dash-orders-toolbar">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <h2 style="margin:0;color:var(--emerald-900);font-size:1.28rem;">
              <?php echo $user['role'] === 'farmer' ? 'Incoming Orders &amp; Dispatch' : 'Order Tracking'; ?>
              <span style="font-size:0.86rem;font-weight:600;color:var(--ink-600);margin-left:6px;">(<?php echo count($filteredOrders); ?>)</span>
            </h2>
            <div class="dash-search-wrap">
              <input id="orderSearchInput" type="search" class="input dash-search-input" placeholder="Search order ID, crop, person, or address..." aria-label="Search orders" />
            </div>
          </div>

          <div class="tabs" style="margin-bottom:0;">
            <?php foreach (['' => 'All', 'Pending' => 'Pending', 'Accepted' => 'Accepted', 'In Transit' => 'In Transit', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $stVal => $stLbl):
              $cnt = $statusCounts[$stVal] ?? 0;
            ?>
              <a class="tab-btn <?php echo $statusFilter === $stVal ? 'active' : ''; ?>" style="padding:6px 12px;font-size:0.82rem;" href="dashboard.php?tab=orders<?php echo $stVal !== '' ? '&status=' . urlencode($stVal) : ''; ?>">
                <?php echo e($stLbl); ?> <span class="tab-cnt"><?php echo $cnt; ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <?php if (empty($filteredOrders)): ?>
          <div class="panel" style="text-align:center;padding:34px;">
            <h3 style="margin:0 0 8px;color:var(--emerald-900);">No orders in this view</h3>
            <p style="margin:0 0 16px;color:var(--ink-600);">
              <?php echo $user['role'] === 'buyer' ? 'Explore fresh Bihta harvests to place your first direct order.' : 'Orders matching this filter will appear here.'; ?>
            </p>
            <?php if ($statusFilter !== ''): ?>
              <a href="dashboard.php?tab=orders" class="btn btn-outline btn-sm">Show All Orders</a>
            <?php elseif ($user['role'] === 'buyer'): ?>
              <a href="marketplace.php" class="btn btn-primary btn-sm">Explore Marketplace</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div id="orderTicketsList" class="order-tickets">
            <?php foreach ($filteredOrders as $o):
              $isSeller = (int)$o['farmer_id'] === $user['id'] || $user['role'] === 'admin';
              $statusClass = 'status-' . str_replace(' ', '-', $o['status']);
              $imgSrc = crop_image_src((string)$o['image_url'], (string)$o['category']);
              $stepRank = ['Pending' => 1, 'Accepted' => 2, 'In Transit' => 3, 'Completed' => 4][$o['status']] ?? 0;
              $orderSaving = max(0, ((float)$o['retail_avg_per_kg'] - (float)$o['unit_price']) * (float)$o['quantity_kg']);
              $searchHaystack = strtolower($o['order_code'] . ' ' . $o['crop_name'] . ' ' . $o['farmer_name'] . ' ' . $o['buyer_name'] . ' ' . $o['delivery_address'] . ' ' . $o['status']);
            ?>
              <article class="order-ticket" data-search="<?php echo e($searchHaystack); ?>">
                <div class="order-ticket-head">
                  <div class="order-head-left">
                    <strong style="color:var(--emerald-900);font-size:1rem;"><?php echo e($o['order_code']); ?></strong>
                    <span class="order-date-meta"><?php echo e(substr((string)$o['created_at'], 0, 10)); ?> · <?php echo e($o['payment_method']); ?></span>
                    <?php if ($user['role'] === 'buyer' && $orderSaving > 0): ?>
                      <span class="order-edge-pill">Saved ₹<?php echo number_format($orderSaving, 0); ?> vs retail</span>
                    <?php elseif ($user['role'] === 'farmer'): ?>
                      <span class="order-edge-pill">100% Direct · 0% Fee</span>
                    <?php endif; ?>
                  </div>
                  <span class="status-pill <?php echo e($statusClass); ?>"><?php echo e($o['status']); ?></span>
                </div>

                <div class="order-ticket-body">
                  <img src="<?php echo e($imgSrc); ?>" alt="<?php echo e($o['crop_name']); ?>" class="order-crop-img" />

                  <div style="min-width:0;">
                    <div style="font-size:1.05rem;font-weight:800;color:var(--emerald-900);">
                      <a href="product.php?id=<?php echo (int)$o['product_id']; ?>"><?php echo e($o['crop_name']); ?></a>
                      <span style="font-weight:600;color:var(--ink-600);font-size:0.9rem;">· <?php echo number_format((float)$o['quantity_kg'], 0); ?> kg × ₹<?php echo number_format((float)$o['unit_price'], 2); ?>/kg</span>
                    </div>
                    <div class="meta-line" style="margin-top:4px;">
                      <?php if ($user['role'] === 'buyer'): ?>
                        <span>Grower: <strong><?php echo e($o['farmer_name']); ?></strong> (<a href="tel:<?php echo e(preg_replace('/\s+/', '', (string)$o['farmer_phone'])); ?>" class="tel-link"><?php echo e($o['farmer_phone']); ?></a>)</span>
                      <?php elseif ($user['role'] === 'farmer'): ?>
                        <span>Buyer: <strong><?php echo e($o['buyer_name']); ?></strong> (<a href="tel:<?php echo e(preg_replace('/\s+/', '', (string)$o['buyer_phone'])); ?>" class="tel-link"><?php echo e($o['buyer_phone']); ?></a>)</span>
                      <?php else: ?>
                        <span><?php echo e($o['farmer_name']); ?> &rarr; <strong><?php echo e($o['buyer_name']); ?></strong> (<a href="tel:<?php echo e(preg_replace('/\s+/', '', (string)$o['buyer_phone'])); ?>" class="tel-link"><?php echo e($o['buyer_phone']); ?></a>)</span>
                      <?php endif; ?>
                    </div>
                    <div style="font-size:0.84rem;color:var(--ink-600);margin-top:4px;">
                      Delivery: <?php echo e($o['delivery_address']); ?>
                      <?php if (!empty($o['notes'])): ?> · <em>"<?php echo e($o['notes']); ?>"</em><?php endif; ?>
                    </div>
                  </div>

                  <div class="order-right-col">
                    <div style="font-size:1.25rem;font-weight:800;color:var(--emerald-900);">₹<?php echo number_format((float)$o['total_amount'], 2); ?></div>
                    <div class="order-action-btns">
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

                      <button type="button"
                        class="btn btn-outline btn-sm js-parchi-btn"
                        data-code="<?php echo e($o['order_code']); ?>"
                        data-date="<?php echo e(substr((string)$o['created_at'], 0, 10)); ?>"
                        data-status="<?php echo e($o['status']); ?>"
                        data-crop="<?php echo e($o['crop_name']); ?>"
                        data-qty="<?php echo e(number_format((float)$o['quantity_kg'], 0) . ' kg'); ?>"
                        data-rate="<?php echo e('₹' . number_format((float)$o['unit_price'], 2) . '/kg'); ?>"
                        data-total="<?php echo e('₹' . number_format((float)$o['total_amount'], 2)); ?>"
                        data-saving="<?php echo e('₹' . number_format($orderSaving, 0)); ?>"
                        data-farmer="<?php echo e($o['farmer_name'] . (!empty($o['farm_name']) ? ' (' . $o['farm_name'] . ')' : '')); ?>"
                        data-buyer="<?php echo e($o['buyer_name']); ?>"
                        data-payment="<?php echo e($o['payment_method']); ?>"
                        data-address="<?php echo e($o['delivery_address']); ?>">Parchi</button>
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
          <div id="orderSearchEmpty" class="panel" style="display:none;text-align:center;padding:28px;">
            <strong style="color:var(--emerald-900);">No matching orders found</strong>
            <p style="margin:6px 0 0;color:var(--ink-600);font-size:0.9rem;">Try clearing the search box or switching status filter.</p>
          </div>
        <?php endif; ?>

      <?php elseif ($tab === 'sell' && in_array($user['role'], ['farmer', 'admin'], true)): ?>
        <div class="two-col">
          <div class="panel">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
              <div>
                <h3 style="margin:0;color:var(--emerald-900);">Your Harvest Inventory (<?php echo count($myProducts); ?>)</h3>
                <p style="margin:2px 0 0;font-size:0.84rem;color:var(--ink-600);">Edit rates or stock directly below, pause seasonal lots, or compare against Bihta Mandi rates.</p>
              </div>
              <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <span class="dash-mini-tag"><?php echo $activeLotsCount; ?> Active</span>
                <?php if ($lowStockCount > 0): ?><span class="dash-mini-tag warn"><?php echo $lowStockCount; ?> Low Stock</span><?php endif; ?>
              </div>
            </div>

            <?php if (empty($myProducts)): ?>
              <p style="color:var(--ink-600);margin:0;">You have no crop lots yet. Publish your first harvest lot below.</p>
            <?php else: ?>
              <?php foreach ($myProducts as $mp):
                $mpImg = crop_image_src((string)$mp['image_url'], (string)$mp['category']);
                $isLow = $mp['status'] === 'active' && (float)$mp['quantity_kg'] < 50;
              ?>
                <div class="lot-row-card">
                  <img src="<?php echo e($mpImg); ?>" alt="<?php echo e($mp['crop_name']); ?>" class="lot-thumb" />
                  <div style="min-width:0;">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                      <a href="product.php?id=<?php echo (int)$mp['id']; ?>" style="font-weight:800;color:var(--emerald-900);"><?php echo e($mp['crop_name']); ?></a>
                      <span class="lot-status-pill <?php echo e($mp['status']); ?>"><?php echo e(ucwords(str_replace('_', ' ', $mp['status']))); ?></span>
                      <?php if ($isLow): ?><span class="lot-status-pill low">Low Stock</span><?php endif; ?>
                    </div>
                    <div style="font-size:0.78rem;color:var(--ink-600);margin-top:3px;">
                      <?php echo e($mp['grade']); ?> · <?php echo e($mp['category']); ?>
                      <?php if ($user['role'] === 'admin' && !empty($mp['farmer_name'])): ?> · Grower: <?php echo e($mp['farmer_name']); ?><?php endif; ?>
                      · <a href="ai-price.php?crop_name=<?php echo urlencode($mp['crop_name']); ?>" style="text-decoration:underline;font-weight:700;color:var(--emerald-800);">Check Bhav</a>
                    </div>
                  </div>
                  <div class="lot-controls-wrap">
                    <form method="post" action="dashboard.php?tab=sell" class="lot-inline-form">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="op" value="update_product" />
                      <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                      <label class="mini-field">
                        <span>Rate ₹/kg</span>
                        <input class="input" type="number" step="0.1" min="1" name="price_per_kg" value="<?php echo e(number_format((float)$mp['price_per_kg'], 2, '.', '')); ?>" />
                      </label>
                      <label class="mini-field">
                        <span>Stock kg</span>
                        <input class="input" type="number" step="1" min="0" name="quantity_kg" value="<?php echo e((float)$mp['quantity_kg']); ?>" />
                      </label>
                      <button class="btn btn-primary btn-sm" type="submit">Save</button>
                    </form>
                    <form method="post" action="dashboard.php?tab=sell">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="op" value="toggle_product_status" />
                      <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                      <button class="btn btn-outline btn-sm" type="submit"><?php echo $mp['status'] === 'paused' ? 'Resume' : 'Pause'; ?></button>
                    </form>
                    <form method="post" action="dashboard.php?tab=sell" onsubmit="return confirm('Delete this crop listing?');">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="op" value="delete_product" />
                      <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                      <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <form method="post" action="dashboard.php?tab=sell" enctype="multipart/form-data" class="panel form-grid">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="op" value="add_product" />
            <div class="field full-span">
              <h3 style="margin:0;color:var(--emerald-900);">Publish New Harvest Lot</h3>
              <p style="margin:2px 0 0;font-size:0.84rem;color:var(--ink-600);">Need rate guidance? Open <a href="ai-price.php" style="text-decoration:underline;font-weight:700;color:var(--emerald-900);">Bihta Bhav Desk</a> to check MSP &amp; retail gap.</p>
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
        </div>

      <?php elseif ($tab === 'profile'): ?>
        <div class="panel dash-identity-card">
          <div class="dash-identity-grid">
            <div><small>Account Email</small><strong><?php echo e($user['email']); ?></strong></div>
            <div><small>Workspace Role</small><strong><?php echo e(ucfirst($user['role'])); ?></strong></div>
            <div><small>KYC Status</small><strong><?php echo $user['is_verified'] ? 'Verified Pilot Member' : 'Verification Pending'; ?></strong></div>
            <div><small>Member Since</small><strong><?php echo e(substr((string)($user['created_at'] ?? date('Y-m-d')), 0, 10)); ?></strong></div>
          </div>
        </div>

        <form method="post" action="dashboard.php?tab=profile" class="panel form-grid" style="margin-top:16px;">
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
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
            <div>
              <h3 style="margin:0;color:var(--emerald-900);">Pilot Grower &amp; Buyer KYC Directory</h3>
              <p style="margin:2px 0 0;font-size:0.84rem;color:var(--ink-600);"><?php echo $verifiedCount; ?> verified of <?php echo count($adminUsers); ?> accounts · <?php echo $farmerCount; ?> farmers, <?php echo $buyerCount; ?> buyers.</p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
              <input id="adminUserSearch" type="search" class="input dash-search-input" style="max-width:220px;" placeholder="Filter name or phone..." />
            </div>
          </div>

          <div class="tabs" id="adminRoleFilters" style="margin-bottom:14px;">
            <button type="button" class="tab-btn active" data-filter="all">All (<?php echo count($adminUsers); ?>)</button>
            <button type="button" class="tab-btn" data-filter="unverified">Pending KYC (<?php echo max(0, count($adminUsers) - $verifiedCount); ?>)</button>
            <button type="button" class="tab-btn" data-filter="farmer">Farmers (<?php echo $farmerCount; ?>)</button>
            <button type="button" class="tab-btn" data-filter="buyer">Buyers (<?php echo $buyerCount; ?>)</button>
          </div>

          <div class="table-wrap">
            <table>
              <thead><tr><th>Name &amp; Email</th><th>Role</th><th>Location</th><th>Phone</th><th>KYC Status</th><th>Action</th></tr></thead>
              <tbody id="adminUserRows">
                <?php foreach ($adminUsers as $au): ?>
                  <tr data-role="<?php echo e($au['role']); ?>" data-verified="<?php echo (int)$au['is_verified']; ?>" data-search="<?php echo e(strtolower($au['full_name'] . ' ' . $au['email'] . ' ' . $au['phone'] . ' ' . $au['district'])); ?>">
                    <td><strong><?php echo e($au['full_name']); ?></strong><br><small><?php echo e($au['email']); ?></small></td>
                    <td><?php echo e(ucfirst($au['role'])); ?></td>
                    <td><?php echo e(format_location((string)$au['region'], (string)($au['district'] ?? ''))); ?></td>
                    <td><a href="tel:<?php echo e(preg_replace('/\s+/', '', (string)$au['phone'])); ?>" class="tel-link"><?php echo e($au['phone']); ?></a></td>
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

        <div class="panel" style="margin-top:18px;">
          <h3 style="margin:0 0 12px;color:var(--emerald-900);">Marketplace Crop Lot Moderation (<?php echo count($myProducts); ?>)</h3>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Crop Lot</th><th>Grower</th><th>Direct Rate</th><th>Stock</th><th>Status</th><th>Moderation</th></tr></thead>
              <tbody>
                <?php foreach ($myProducts as $mp): ?>
                  <tr>
                    <td><a href="product.php?id=<?php echo (int)$mp['id']; ?>" style="font-weight:700;color:var(--emerald-900);"><?php echo e($mp['crop_name']); ?></a><br><small><?php echo e($mp['grade']); ?></small></td>
                    <td><?php echo e($mp['farmer_name'] ?? 'Pilot Grower'); ?></td>
                    <td>₹<?php echo number_format((float)$mp['price_per_kg'], 2); ?>/kg</td>
                    <td><?php echo number_format((float)$mp['quantity_kg'], 0); ?> kg</td>
                    <td><span class="lot-status-pill <?php echo e($mp['status']); ?>"><?php echo e(ucwords(str_replace('_', ' ', $mp['status']))); ?></span></td>
                    <td>
                      <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <form method="post" action="dashboard.php?tab=admin">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="op" value="toggle_product_status" />
                          <input type="hidden" name="return_tab" value="admin" />
                          <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                          <button class="btn btn-outline btn-sm" type="submit"><?php echo $mp['status'] === 'paused' ? 'Resume' : 'Pause'; ?></button>
                        </form>
                        <form method="post" action="dashboard.php?tab=admin" onsubmit="return confirm('Remove this marketplace listing?');">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="op" value="delete_product" />
                          <input type="hidden" name="return_tab" value="admin" />
                          <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                          <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                        </form>
                      </div>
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

<!-- Order Parchi / Receipt Modal -->
<div id="parchiModal" class="ks-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="parchiModalTitle">
  <div class="ks-modal">
    <div class="ks-modal-head">
      <div>
        <small style="color:var(--ink-600);font-weight:700;text-transform:uppercase;letter-spacing:0.05em;">KisaanSetu Direct Parchi</small>
        <h3 id="parchiModalTitle" style="margin:2px 0 0;color:var(--emerald-900);">Order Receipt</h3>
      </div>
      <button type="button" class="btn btn-outline btn-sm" id="parchiCloseBtn">Close</button>
    </div>
    <div class="ks-parchi-body" id="parchiBody">
      <div class="parchi-line"><span>Order Reference</span><strong id="pCode">—</strong></div>
      <div class="parchi-line"><span>Date &amp; Status</span><strong id="pDateStatus">—</strong></div>
      <div class="parchi-line"><span>Harvest Commodity</span><strong id="pCrop">—</strong></div>
      <div class="parchi-line"><span>Quantity × Farm-Gate Rate</span><strong id="pQtyRate">—</strong></div>
      <div class="parchi-line"><span>Grower / Collective</span><strong id="pFarmer">—</strong></div>
      <div class="parchi-line"><span>Buyer</span><strong id="pBuyer">—</strong></div>
      <div class="parchi-line"><span>Delivery Point</span><strong id="pAddress">—</strong></div>
      <div class="parchi-line"><span>Settlement Mode</span><strong id="pPayment">—</strong></div>
      <div class="parchi-total-row">
        <div><span>Total Direct Payout (0% Commission)</span><small id="pSaving" style="display:block;color:#166534;font-weight:700;"></small></div>
        <strong id="pTotal" style="font-size:1.35rem;color:var(--emerald-900);">—</strong>
      </div>
    </div>
    <div class="ks-modal-foot">
      <button type="button" class="btn btn-primary btn-sm" onclick="window.print();">Print Parchi</button>
    </div>
  </div>
</div>

<!-- Responsive Bottom Navigation Bar -->
<nav class="dash-bottom-nav" aria-label="Dashboard Navigation">
  <a class="dash-bnav-item <?php echo $tab === 'orders' ? 'active' : ''; ?>" <?php echo $tab === 'orders' ? 'aria-current="page"' : ''; ?> href="dashboard.php?tab=orders">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/></svg>
    <span><?php echo $user['role'] === 'farmer' ? 'Incoming' : 'Orders'; ?></span>
    <?php if (count($orders) > 0): ?><span class="dash-bnav-badge"><?php echo count($orders); ?></span><?php endif; ?>
  </a>

  <?php if (in_array($user['role'], ['farmer', 'admin'], true)): ?>
    <a class="dash-bnav-item <?php echo $tab === 'sell' ? 'active' : ''; ?>" <?php echo $tab === 'sell' ? 'aria-current="page"' : ''; ?> href="dashboard.php?tab=sell">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
      <span>Crop Lots</span>
      <?php if (count($myProducts) > 0): ?><span class="dash-bnav-badge"><?php echo count($myProducts); ?></span><?php endif; ?>
    </a>
  <?php else: ?>
    <a class="dash-bnav-item" href="marketplace.php">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9l1-5h16l1 5"/><path d="M4 9v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9"/><path d="M9 21v-6h6v6"/></svg>
      <span>Market</span>
    </a>
  <?php endif; ?>

  <a class="dash-bnav-item" href="ai-price.php">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="M7 14l4-4 3 3 5-6"/></svg>
    <span>Bhav Desk</span>
  </a>

  <a class="dash-bnav-item <?php echo $tab === 'profile' ? 'active' : ''; ?>" <?php echo $tab === 'profile' ? 'aria-current="page"' : ''; ?> href="dashboard.php?tab=profile">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.8-3.8 5-5.5 8-5.5s6.2 1.7 8 5.5"/></svg>
    <span>Profile</span>
  </a>

  <?php if ($user['role'] === 'admin'): ?>
    <a class="dash-bnav-item <?php echo $tab === 'admin' ? 'active' : ''; ?>" <?php echo $tab === 'admin' ? 'aria-current="page"' : ''; ?> href="dashboard.php?tab=admin">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      <span>KYC</span>
    </a>
  <?php else: ?>
    <a class="dash-bnav-item" href="compare.php">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 3h5v5"/><path d="M4 20L21 3"/><path d="M21 16v5h-5"/><path d="M15 15l6 6"/><path d="M4 4l5 5"/></svg>
      <span>Compare</span>
    </a>
  <?php endif; ?>
</nav>

<script>
document.body.classList.add('dash-page-pad');
(function () {
  // Instant Order Search
  var orderSearch = document.getElementById('orderSearchInput');
  var ticketsWrap = document.getElementById('orderTicketsList');
  var emptyState = document.getElementById('orderSearchEmpty');
  if (orderSearch && ticketsWrap) {
    var cards = Array.prototype.slice.call(ticketsWrap.querySelectorAll('.order-ticket'));
    orderSearch.addEventListener('input', function () {
      var q = orderSearch.value.trim().toLowerCase();
      var shown = 0;
      cards.forEach(function (c) {
        var hay = c.getAttribute('data-search') || '';
        var ok = !q || hay.indexOf(q) !== -1;
        c.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
      if (emptyState) emptyState.style.display = shown === 0 ? 'block' : 'none';
    });
  }

  // Admin KYC Role/Verification Filter + Search
  var roleTabs = document.getElementById('adminRoleFilters');
  var adminSearch = document.getElementById('adminUserSearch');
  var adminRowsWrap = document.getElementById('adminUserRows');
  if (roleTabs && adminRowsWrap) {
    var activeFilter = 'all';
    var applyAdminFilter = function () {
      var q = adminSearch ? adminSearch.value.trim().toLowerCase() : '';
      Array.prototype.slice.call(adminRowsWrap.querySelectorAll('tr')).forEach(function (tr) {
        var r = tr.getAttribute('data-role') || '';
        var v = tr.getAttribute('data-verified') || '0';
        var hay = tr.getAttribute('data-search') || '';
        var matchRole = activeFilter === 'all' || (activeFilter === 'unverified' && v === '0') || (r === activeFilter);
        var matchQ = !q || hay.indexOf(q) !== -1;
        tr.style.display = (matchRole && matchQ) ? '' : 'none';
      });
    };
    roleTabs.addEventListener('click', function (ev) {
      var btn = ev.target.closest('button[data-filter]');
      if (!btn) return;
      activeFilter = btn.getAttribute('data-filter');
      Array.prototype.slice.call(roleTabs.querySelectorAll('button')).forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      applyAdminFilter();
    });
    if (adminSearch) adminSearch.addEventListener('input', applyAdminFilter);
  }

  // Order Parchi Modal
  var modal = document.getElementById('parchiModal');
  var closeBtn = document.getElementById('parchiCloseBtn');
  if (modal) {
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest('.js-parchi-btn');
      if (!btn) return;
      document.getElementById('pCode').textContent = btn.getAttribute('data-code') || '—';
      document.getElementById('pDateStatus').textContent = (btn.getAttribute('data-date') || '') + ' · ' + (btn.getAttribute('data-status') || '');
      document.getElementById('pCrop').textContent = btn.getAttribute('data-crop') || '—';
      document.getElementById('pQtyRate').textContent = (btn.getAttribute('data-qty') || '') + ' × ' + (btn.getAttribute('data-rate') || '');
      document.getElementById('pFarmer').textContent = btn.getAttribute('data-farmer') || '—';
      document.getElementById('pBuyer').textContent = btn.getAttribute('data-buyer') || '—';
      document.getElementById('pAddress').textContent = btn.getAttribute('data-address') || '—';
      document.getElementById('pPayment').textContent = btn.getAttribute('data-payment') || '—';
      document.getElementById('pTotal').textContent = btn.getAttribute('data-total') || '—';
      var sav = btn.getAttribute('data-saving') || '₹0';
      document.getElementById('pSaving').textContent = sav !== '₹0' ? ('Estimated saving vs retail: ' + sav) : '';
      modal.hidden = false;
    });
    if (closeBtn) closeBtn.addEventListener('click', function () { modal.hidden = true; });
    modal.addEventListener('click', function (ev) { if (ev.target === modal) modal.hidden = true; });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !modal.hidden) modal.hidden = true; });
  }
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
