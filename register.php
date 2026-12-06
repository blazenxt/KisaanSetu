<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
if (current_user($pdo)) {
    redirect('dashboard.php');
}

$presetRole = ($_GET['role'] ?? 'buyer') === 'farmer' ? 'farmer' : 'buyer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $role = ($_POST['role'] ?? 'buyer') === 'farmer' ? 'farmer' : 'buyer';
    $region = trim((string)($_POST['region'] ?? 'Bihta, Bihar'));
    $district = trim((string)($_POST['district'] ?? ''));
    $farmName = trim((string)($_POST['farm_name'] ?? ''));
    $farmSize = trim((string)($_POST['farm_size'] ?? ''));
    $bio = trim((string)($_POST['bio'] ?? ''));

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || strlen($password) < 6) {
        set_flash('error', 'Please fill in a valid full name, email, phone number, and password (minimum 6 characters).');
        redirect('register.php?role=' . $role);
    }

    $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $exists->execute([$email]);
    if ($exists->fetch()) {
        set_flash('error', 'An account with this email address is already registered.');
        redirect('register.php?role=' . $role);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('
        INSERT INTO users (full_name, email, phone, password_hash, role, region, district, farm_name, farm_size, bio, is_verified)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([$fullName, $email, $phone, $hash, $role, $region, $district, $farmName, $farmSize, $bio, 0]);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$pdo->lastInsertId();

    set_flash('success', 'Welcome to KisaanSetu! Your account has been created.');
    redirect('dashboard.php');
}

$pageTitle = 'Create Account — KisaanSetu';
$pageDescription = 'Register a Buyer or Farmer account on KisaanSetu Bihta.';
$pageRobots = 'noindex, nofollow';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
  <div class="container auth-grid">
    <div class="auth-aside">
      <div>
        <span class="hero-badge" style="margin-bottom:14px;">Join KisaanSetu Network</span>
        <h1 style="margin:0 0 12px;font-size:2rem;line-height:1.15;">Sell Directly or Source Fresh Farm Harvests.</h1>
        <p style="margin:0;color:rgba(255,255,255,0.82);font-size:0.96rem;">
          Farmers get AI-backed price intelligence and direct buyer orders. Buyers get verified quality, price comparisons, and complete order visibility.
        </p>
      </div>

      <div style="margin-top:28px;border-top:1px solid rgba(255,255,255,0.16);padding-top:16px;font-size:0.86rem;color:rgba(255,255,255,0.78);">
        Zero middleman commission · Transparent UPI / Bank / COD settlement
      </div>
    </div>

    <div class="panel" style="padding:30px;">
      <h2 style="margin:0 0 6px;color:var(--emerald-900);">Create Account</h2>
      <p style="margin:0 0 18px;color:var(--ink-600);font-size:0.92rem;">Register as a Farmer / FPO or as a Buyer.</p>

      <form method="post" action="register.php" class="form-grid">
        <?php echo csrf_field(); ?>
        <div class="field">
          <label>Full Name</label>
          <input class="input" name="full_name" required placeholder="Ramesh Kumar" />
        </div>

        <div class="field">
          <label>Account Role</label>
          <select class="select" name="role" id="regRole" onchange="toggleRegFarmer()">
            <option value="buyer" <?php echo $presetRole === 'buyer' ? 'selected' : ''; ?>>Buyer / Customer</option>
            <option value="farmer" <?php echo $presetRole === 'farmer' ? 'selected' : ''; ?>>Farmer / FPO Seller</option>
          </select>
        </div>

        <div class="field">
          <label>Email Address</label>
          <input class="input" type="email" name="email" required placeholder="ramesh@example.com" />
        </div>

        <div class="field">
          <label>Phone Number</label>
          <input class="input" name="phone" required placeholder="+91 98765 43210" />
        </div>

        <div class="field">
          <label>Region</label>
          <select class="select" name="region">
            <option value="Bihta, Bihar">Bihta, Bihar (Pilot)</option>
            <option value="Other">Other</option>
          </select>
        </div>

        <div class="field">
          <label>Village / Block</label>
          <input class="input" name="district" placeholder="Amhara / Bihta" />
        </div>

        <div class="field farmer-field">
          <label>Farm / FPO Name</label>
          <input class="input" name="farm_name" placeholder="Green Valley Farms" />
        </div>

        <div class="field farmer-field">
          <label>Farm Size</label>
          <input class="input" name="farm_size" placeholder="8 Acres" />
        </div>

        <div class="field full-span">
          <label>Short Bio (optional)</label>
          <input class="input" name="bio" placeholder="Crops grown or procurement preferences" />
        </div>

        <div class="field full-span">
          <label>Password (min 6 characters)</label>
          <input class="input" type="password" name="password" minlength="6" required />
        </div>

        <div class="full-span">
          <button class="btn btn-primary" type="submit" style="width:100%;">Create KisaanSetu Account</button>
        </div>
      </form>

      <p style="margin:18px 0 0;font-size:0.9rem;color:var(--ink-600);">
        Already registered? <a href="login.php" style="color:var(--emerald-900);font-weight:700;text-decoration:underline;">Sign In</a>
      </p>
    </div>
  </div>
</section>

<script>
function toggleRegFarmer() {
  var isFarmer = document.getElementById('regRole').value === 'farmer';
  document.querySelectorAll('.farmer-field').forEach(function (el) {
    el.style.display = isFarmer ? 'flex' : 'none';
  });
}
toggleRegFarmer();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
