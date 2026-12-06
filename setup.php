<?php
/**
 * KisaanSetu Database Setup & Diagnostics
 * Locked to Operations Admin once MySQL is configured.
 */
require_once __DIR__ . '/includes/core.php';

$isConfigured = (DB_DRIVER === 'mysql' && DB_NAME !== '' && DB_USER !== '');
if ($isConfigured) {
    try {
        $pdo = get_db();
        $u = current_user($pdo);
        if (!$u || $u['role'] !== 'admin') {
            http_response_code(403);
            die('Setup is locked. Please sign in as Operations Admin to manage database configuration.');
        }
    } catch (Throwable $e) {
        // Allow recovery setup if current DB credentials fail to connect
    }
}

$message = '';
$error = '';
$driver = get_active_driver();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $host = trim($_POST['db_host'] ?? 'localhost');
    $port = trim($_POST['db_port'] ?? '3306');
    $name = trim($_POST['db_name'] ?? '');
    $user = trim($_POST['db_user'] ?? '');
    $pass = (string)($_POST['db_pass'] ?? '');

    if ($name === '' || $user === '') {
        $error = 'Database name and username are required for MySQL.';
    } else {
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
            $testPdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            ensure_schema_mysql($testPdo);
            seed_initial_data($testPdo);

            $configContent = "<?php\n"
                . "/**\n * KisaanSetu Application Configuration\n */\n\n"
                . "date_default_timezone_set('Asia/Kolkata');\n\n"
                . "define('APP_NAME', 'KisaanSetu');\n"
                . "define('APP_TAGLINE', 'Direct Farm-to-Buyer Agricultural Marketplace');\n\n"
                . "define('DB_DRIVER', 'mysql');\n"
                . "define('DB_HOST', " . var_export($host, true) . ");\n"
                . "define('DB_PORT', " . var_export($port, true) . ");\n"
                . "define('DB_NAME', " . var_export($name, true) . ");\n"
                . "define('DB_USER', " . var_export($user, true) . ");\n"
                . "define('DB_PASS', " . var_export($pass, true) . ");\n\n"
                . "define('SQLITE_PATH', __DIR__ . '/data/kisaansetu.sqlite');\n"
                . "define('UPLOAD_DIR', __DIR__ . '/uploads');\n"
                . "define('MAX_UPLOAD_BYTES', 3 * 1024 * 1024);\n\n"
                . "if (session_status() === PHP_SESSION_NONE) {\n"
                . "    ini_set('session.cookie_httponly', '1');\n"
                . "    ini_set('session.use_strict_mode', '1');\n"
                . "    session_start();\n"
                . "}\n";

            file_put_contents(__DIR__ . '/config.php', $configContent);
            $message = 'MySQL connected, schema verified, and initial catalog ready.';
            $driver = 'mysql';
        } catch (Throwable $e) {
            $error = 'Connection failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>KisaanSetu — Database Configuration</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; background: #fbf9f4; color: #15221b; margin: 0; padding: 36px 16px; }
    .card { max-width: 540px; margin: 0 auto; background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 12px 32px rgba(20,54,37,0.08); border: 1px solid #e1ddd1; }
    h1 { margin: 0 0 6px; font-size: 1.5rem; color: #143625; }
    .sub { color: #4c5e54; margin: 0 0 18px; font-size: 0.94rem; }
    .pill { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 0.8rem; font-weight: 700; background: #e5f3eb; color: #143625; margin-bottom: 18px; }
    label { display: block; font-size: 0.84rem; font-weight: 700; margin: 12px 0 4px; color: #143625; }
    input { width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid #d5d0c3; font-size: 0.94rem; }
    button { margin-top: 18px; width: 100%; padding: 12px; border: none; border-radius: 10px; background: #143625; color: #fff; font-weight: 700; font-size: 0.96rem; cursor: pointer; }
    .alert { padding: 12px 14px; border-radius: 10px; margin-bottom: 16px; font-size: 0.9rem; }
    .ok { background: #ecfdf3; color: #065f46; border: 1px solid #a7f3d0; }
    .err { background: #fef3f2; color: #b42318; border: 1px solid #fecdca; }
    .back { display: inline-block; margin-top: 16px; color: #143625; text-decoration: none; font-weight: 700; }
  </style>
</head>
<body>
  <div class="card">
    <h1>KisaanSetu Database Setup</h1>
    <p class="sub">Configure MySQL/MariaDB storage and initialize marketplace tables.</p>
    <div class="pill">Active Driver: <?php echo e(strtoupper($driver)); ?> | PHP <?php echo e(PHP_VERSION); ?></div>

    <?php if ($message): ?>
      <div class="alert ok"><?php echo e($message); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert err"><?php echo e($error); ?></div>
    <?php endif; ?>

    <form method="post">
      <?php echo csrf_field(); ?>
      <label>MySQL Host</label>
      <input name="db_host" value="<?php echo e(DB_HOST); ?>" required />
      <label>MySQL Port</label>
      <input name="db_port" value="<?php echo e(DB_PORT); ?>" required />
      <label>Database Name</label>
      <input name="db_name" value="<?php echo e(DB_NAME); ?>" required />
      <label>Database Username</label>
      <input name="db_user" value="<?php echo e(DB_USER); ?>" required />
      <label>Database Password</label>
      <input type="password" name="db_pass" value="" />
      <button type="submit">Connect MySQL &amp; Initialize Schema</button>
    </form>

    <a class="back" href="index.php">&larr; Return to KisaanSetu</a>
  </div>
</body>
</html>
