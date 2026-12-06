<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$user = require_login($pdo);

$tab = trim((string)($_GET['tab'] ?? 'orders'));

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

// Fetch role-scoped orders
if ($user['role'] === 'admin') {
    $orders = $pdo->query("
        SELECT o.*, p.crop_name, f.full_name AS farmer_name, b.full_name AS buyer_name
        FROM orders o
        JOIN products p ON p.id = o.product_id
        JOIN users f ON f.id = o.farmer_id
        JOIN users b ON b.id = o.buyer_id
        ORDER BY o.created_at DESC, o.id DESC
    ")->fetchAll();
} else {
    $stmt = $pdo->prepare("
        SELECT o.*, p.crop_name, f.full_name AS farmer_name, b.full_name AS buyer_name
        FROM orders o
        JOIN products p ON p.id = o.product_id
        JOIN users f ON f.id = o.farmer_id
        JOIN users b ON b.id = o.buyer_id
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

$prefillCrop = trim((string)($_GET['crop'] ?? ''));
$prefillPrice = trim((string)($_GET['price'] ?? ''));

$pageTitle = 'Dashboard — KisaanSetu';
$pageRobots = 'noindex, nofollow';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <div class="breadcrumb"><a href="index.php">Home</a> / Dashboard</div>
    <h1>Welcome, <?php echo e($user['full_name']); ?></h1>
    <p><?php echo e(ucfirst($user['role'])); ?> Workspace · <?php echo e(format_location((string)$user['region'], (string)($user['district'] ?? ''))); ?></p>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="tabs">
      <a class="tab-btn <?php echo $tab === 'orders' ? 'active' : ''; ?>" href="dashboard.php?tab=orders">Order Tracking (<?php echo count($orders); ?>)</a>
      <?php if (in_array($user['role'], ['farmer', 'admin'], true)): ?>
        <a class="tab-btn <?php echo $tab === 'sell' ? 'active' : ''; ?>" href="dashboard.php?tab=sell">Crop Listings (<?php echo count($myProducts); ?>)</a>
      <?php endif; ?>
      <a class="tab-btn <?php echo $tab === 'profile' ? 'active' : ''; ?>" href="dashboard.php?tab=profile">My Profile</a>
      <?php if ($user['role'] === 'admin'): ?>
        <a class="tab-btn <?php echo $tab === 'admin' ? 'active' : ''; ?>" href="dashboard.php?tab=admin">Operations Console</a>
      <?php endif; ?>
    </div>

    <?php if ($tab === 'orders'): ?>
      <div class="panel">
        <h3 style="margin:0 0 14px;color:var(--emerald-900);">Direct Orders</h3>
        <?php if (empty($orders)): ?>
          <p style="color:var(--ink-600);">No orders yet. Visit the <a href="marketplace.php" style="text-decoration:underline;font-weight:700;">Marketplace</a> to browse regional crops.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Order Code</th>
                  <th>Crop</th>
                  <th>Farmer / Buyer</th>
                  <th>Qty &amp; Amount</th>
                  <th>Delivery &amp; Payment</th>
                  <th>Status</th>
                  <th>Manage</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($orders as $o):
                  $isSeller = (int)$o['farmer_id'] === $user['id'] || $user['role'] === 'admin';
                  $statusClass = 'status-' . str_replace(' ', '-', $o['status']);
                ?>
                  <tr>
                    <td><strong><?php echo e($o['order_code']); ?></strong></td>
                    <td><a href="product.php?id=<?php echo (int)$o['product_id']; ?>" style="font-weight:700;color:var(--emerald-900);"><?php echo e($o['crop_name']); ?></a></td>
                    <td>
                      <div>Farmer: <?php echo e($o['farmer_name']); ?></div>
                      <div style="font-size:0.78rem;color:var(--ink-600);">Buyer: <?php echo e($o['buyer_name']); ?></div>
                    </td>
                    <td><?php echo number_format((float)$o['quantity_kg'], 0); ?> kg<br><strong>₹<?php echo number_format((float)$o['total_amount'], 2); ?></strong></td>
                    <td>
                      <div style="font-size:0.84rem;"><?php echo e($o['delivery_address']); ?></div>
                      <div style="font-size:0.78rem;color:var(--ink-600);"><?php echo e($o['payment_method']); ?></div>
                    </td>
                    <td><span class="status-pill <?php echo e($statusClass); ?>"><?php echo e($o['status']); ?></span></td>
                    <td>
                      <?php if ($isSeller): ?>
                        <form method="post" action="dashboard.php?tab=orders" style="display:flex;gap:6px;">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="op" value="update_order_status" />
                          <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>" />
                          <select name="status" class="select" style="padding:6px 8px;min-width:125px;">
                            <?php foreach (['Pending', 'Accepted', 'In Transit', 'Completed', 'Cancelled'] as $st): ?>
                              <option value="<?php echo e($st); ?>" <?php echo $o['status'] === $st ? 'selected' : ''; ?>><?php echo e($st); ?></option>
                            <?php endforeach; ?>
                          </select>
                          <button class="btn btn-outline btn-sm" type="submit">Save</button>
                        </form>
                      <?php elseif ($o['status'] === 'Pending'): ?>
                        <form method="post" action="dashboard.php?tab=orders">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="op" value="update_order_status" />
                          <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>" />
                          <input type="hidden" name="status" value="Cancelled" />
                          <button class="btn btn-danger btn-sm" type="submit">Cancel</button>
                        </form>
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

    <?php elseif ($tab === 'sell' && in_array($user['role'], ['farmer', 'admin'], true)): ?>
      <div class="two-col">
        <form method="post" action="dashboard.php?tab=sell" enctype="multipart/form-data" class="panel form-grid">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="op" value="add_product" />
          <div class="field full-span">
            <h3 style="margin:0;color:var(--emerald-900);">Publish New Crop Lot</h3>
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
            <label>Price per kg (₹)</label>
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
              <option value="Export">Export</option>
              <option value="Grade B">Grade B</option>
            </select>
          </div>
          <div class="field">
            <label>Default Crop Artwork</label>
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
            <label>Upload Crop Photo (optional, max 3MB)</label>
            <input class="input" type="file" name="image" accept="image/jpeg,image/png,image/webp" />
          </div>
          <div class="field full-span">
            <label class="check-pill"><input type="checkbox" name="is_organic" value="1" /> Certified / Chemical-Free Organic</label>
          </div>
          <div class="field full-span">
            <label>Description</label>
            <textarea class="textarea" name="description" rows="2" placeholder="Harvest quality, moisture level, packing details"></textarea>
          </div>
          <div class="full-span">
            <button class="btn btn-primary" type="submit" style="width:100%;">Publish Crop Lot</button>
          </div>
        </form>

        <div class="panel">
          <h3 style="margin:0 0 12px;color:var(--emerald-900);">Active Listings (<?php echo count($myProducts); ?>)</h3>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Crop</th><th>Price &amp; Stock</th><th>Actions</th></tr></thead>
              <tbody>
                <?php foreach ($myProducts as $mp): ?>
                  <tr>
                    <td>
                      <a href="product.php?id=<?php echo (int)$mp['id']; ?>" style="font-weight:700;color:var(--emerald-900);"><?php echo e($mp['crop_name']); ?></a>
                      <div style="font-size:0.78rem;color:var(--ink-600);"><?php echo e($mp['region']); ?> · <?php echo e($mp['status']); ?></div>
                    </td>
                    <td>
                      <form method="post" action="dashboard.php?tab=sell" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="op" value="update_product" />
                        <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                        <input class="input" type="number" step="0.1" min="1" name="price_per_kg" value="<?php echo e(number_format((float)$mp['price_per_kg'], 2, '.', '')); ?>" style="width:94px;padding:5px 8px;" title="Price ₹/kg" />
                        <input class="input" type="number" step="1" min="0" name="quantity_kg" value="<?php echo e((float)$mp['quantity_kg']); ?>" style="width:94px;padding:5px 8px;" title="Stock kg" />
                        <button class="btn btn-outline btn-sm" type="submit">Save</button>
                      </form>
                    </td>
                    <td>
                      <form method="post" action="dashboard.php?tab=sell">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="op" value="delete_product" />
                        <input type="hidden" name="product_id" value="<?php echo (int)$mp['id']; ?>" />
                        <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    <?php elseif ($tab === 'profile'): ?>
      <form method="post" action="dashboard.php?tab=profile" class="panel form-grid" style="max-width:760px;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="op" value="update_profile" />
        <div class="field"><label>Full Name</label><input class="input" name="full_name" value="<?php echo e($user['full_name']); ?>" required /></div>
        <div class="field"><label>Phone</label><input class="input" name="phone" value="<?php echo e($user['phone']); ?>" required /></div>
        <div class="field">
          <label>Region</label>
          <select class="select" name="region">
            <option value="Bihta, Bihar" <?php echo $user['region'] === 'Bihta, Bihar' ? 'selected' : ''; ?>>Bihta, Bihar</option>
            <option value="Other" <?php echo $user['region'] === 'Other' ? 'selected' : ''; ?>>Other</option>
          </select>
        </div>
        <div class="field"><label>District</label><input class="input" name="district" value="<?php echo e($user['district']); ?>" /></div>
        <div class="field"><label>Farm / FPO Name</label><input class="input" name="farm_name" value="<?php echo e($user['farm_name']); ?>" /></div>
        <div class="field"><label>Farm Size</label><input class="input" name="farm_size" value="<?php echo e($user['farm_size']); ?>" /></div>
        <div class="field full-span"><label>Bio</label><textarea class="textarea" name="bio" rows="3"><?php echo e($user['bio']); ?></textarea></div>
        <div class="full-span"><button class="btn btn-primary" type="submit">Save Profile Changes</button></div>
      </form>

    <?php elseif ($tab === 'admin' && $user['role'] === 'admin'): ?>
      <div class="kpi-grid">
        <div class="kpi-card"><small>Registered Users</small><strong><?php echo count($adminUsers); ?></strong></div>
        <div class="kpi-card"><small>Total Direct Orders</small><strong><?php echo count($orders); ?></strong></div>
        <div class="kpi-card"><small>Platform Order Value</small><strong>₹<?php echo number_format($adminGmv, 2); ?></strong></div>
      </div>

      <div class="panel">
        <h3 style="margin:0 0 12px;color:var(--emerald-900);">User &amp; Farmer KYC Management</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Name &amp; Email</th><th>Role</th><th>Region</th><th>Phone</th><th>KYC Status</th><th>Action</th></tr></thead>
            <tbody>
              <?php foreach ($adminUsers as $au): ?>
                <tr>
                  <td><strong><?php echo e($au['full_name']); ?></strong><br><small><?php echo e($au['email']); ?></small></td>
                  <td><?php echo e(ucfirst($au['role'])); ?></td>
                  <td><?php echo e($au['region']); ?></td>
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
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
