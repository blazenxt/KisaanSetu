<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
if (current_user($pdo)) {
    redirect('dashboard.php');
}

$next = safe_next_url((string)($_GET['next'] ?? $_POST['next'] ?? 'dashboard.php'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
        redirect($next);
    } else {
        set_flash('error', 'Invalid email address or password.');
        redirect('login.php?next=' . urlencode($next));
    }
}

$pageTitle = 'Sign In — KisaanSetu';
$pageDescription = 'Sign in to your KisaanSetu Farmer, Buyer, or Pilot Operations dashboard.';
$pageRobots = 'noindex, nofollow';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
  <div class="container auth-grid">
    <div class="auth-aside">
      <div>
        <span class="hero-badge" style="margin-bottom:14px;">KisaanSetu Account Access</span>
        <h1 style="margin:0 0 12px;font-size:2rem;line-height:1.15;">Direct Agricultural Commerce, Built on Trust.</h1>
        <p style="margin:0;color:rgba(255,255,255,0.82);font-size:0.96rem;">
          Manage farm crop lots, compare live regional mandi rates, place direct bulk or household orders, and track delivery status in real time.
        </p>
      </div>

      <div style="margin-top:28px;border-top:1px solid rgba(255,255,255,0.16);padding-top:16px;font-size:0.86rem;color:rgba(255,255,255,0.78);">
        Pilot Initiative Region: Bihta, Bihar
      </div>
    </div>

    <div class="panel" style="padding:30px;">
      <h2 style="margin:0 0 6px;color:var(--emerald-900);">Sign In</h2>
      <p style="margin:0 0 20px;color:var(--ink-600);font-size:0.92rem;">Access your Farmer, Buyer, or Operations workspace.</p>

      <form method="post" action="login.php" class="form-grid">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="next" value="<?php echo e($next); ?>" />

        <div class="field full-span">
          <label>Email Address</label>
          <input class="input" type="email" name="email" id="loginEmail" required placeholder="name@example.com" />
        </div>

        <div class="field full-span">
          <label>Password</label>
          <input class="input" type="password" name="password" id="loginPass" required placeholder="••••••••" />
        </div>

        <div class="full-span">
          <button class="btn btn-primary" type="submit" style="width:100%;">Sign In to KisaanSetu</button>
        </div>
      </form>

      <p style="margin:18px 0 0;font-size:0.9rem;color:var(--ink-600);">
        Don't have an account yet? <a href="register.php" style="color:var(--emerald-900);font-weight:700;text-decoration:underline;">Create an account</a>
      </p>

      <details style="margin-top:20px;background:var(--cream-50);border:1px solid var(--border);border-radius:10px;padding:12px;">
        <summary style="cursor:pointer;font-weight:700;font-size:0.84rem;color:var(--emerald-900);">Sample Evaluation Credentials</summary>
        <div style="font-size:0.82rem;color:var(--ink-600);margin-top:10px;display:flex;flex-direction:column;gap:6px;">
          <div>Password for all sample accounts: <code>kisaan123</code></div>
          <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:4px;">
            <button type="button" class="btn btn-outline btn-sm" onclick="fillCreds('mahendra@kisaansetu.in')">Farmer 1 (Bihta)</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="fillCreds('suresh@kisaansetu.in')">Farmer 2 (Bihta)</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="fillCreds('buyer@kisaansetu.in')">Buyer</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="fillCreds('admin@kisaansetu.in')">Operations Admin</button>
          </div>
        </div>
      </details>
    </div>
  </div>
</section>

<script>
function fillCreds(email) {
  document.getElementById('loginEmail').value = email;
  document.getElementById('loginPass').value = 'kisaan123';
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
