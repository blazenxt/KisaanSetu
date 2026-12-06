<?php
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit;
}

$lang = current_lang();
$flash = consume_flash();
$headerUser = isset($pdo) ? current_user($pdo) : null;
$nextLang = $lang === 'en' ? 'hi' : 'en';
$nextLangLabel = $lang === 'en' ? 'हिन्दी' : 'English';

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'quicknum.blazenxt.in';
$siteBase = $scheme . '://' . $host;

if (!isset($pageTitle)) {
    $pageTitle = 'KisaanSetu — Bihta Direct Farm-to-Buyer Agricultural Marketplace';
}
if (!isset($pageDescription)) {
    $pageDescription = 'KisaanSetu connects Bihta, Bihar farmers directly with buyers using live Mandi price benchmarks, cross-seller comparison, and transparent order tracking.';
}
if (!isset($pageKeywords)) {
    $pageKeywords = 'KisaanSetu, Bihta agriculture, Bihar mandi price, direct farmer marketplace, MSP calculator, farm produce Bihta, Sharbati wheat, Kufri potato, Desi tomato';
}
if (!isset($pageRobots)) {
    $pageRobots = 'index, follow';
}
if (!isset($pageImage)) {
    $pageImage = $siteBase . '/assets/images/hero-farmer.jpg';
} elseif (strpos($pageImage, 'http') !== 0) {
    $pageImage = $siteBase . '/' . ltrim($pageImage, '/');
}
if (!isset($canonicalUrl)) {
    $script = basename($_SERVER['PHP_SELF'] ?? 'index.php');
    $canonicalUrl = ($script === 'index.php') ? ($siteBase . '/') : ($siteBase . '/' . $script);
}
if (!isset($activeNav)) {
    $activeNav = '';
}
$ogLocale = $lang === 'hi' ? 'hi_IN' : 'en_IN';
?>
<!DOCTYPE html>
<html lang="<?php echo e($lang); ?>">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo e($pageTitle); ?></title>
  <meta name="description" content="<?php echo e($pageDescription); ?>" />
  <meta name="keywords" content="<?php echo e($pageKeywords); ?>" />
  <meta name="author" content="KisaanSetu" />
  <meta name="robots" content="<?php echo e($pageRobots); ?>" />
  <meta name="theme-color" content="#143625" />
  <link rel="canonical" href="<?php echo e($canonicalUrl); ?>" />
  <link rel="manifest" href="manifest.webmanifest" />

  <!-- Open Graph / Social Sharing -->
  <meta property="og:type" content="<?php echo isset($ogType) ? e($ogType) : 'website'; ?>" />
  <meta property="og:site_name" content="KisaanSetu" />
  <meta property="og:locale" content="<?php echo e($ogLocale); ?>" />
  <meta property="og:title" content="<?php echo e($pageTitle); ?>" />
  <meta property="og:description" content="<?php echo e($pageDescription); ?>" />
  <meta property="og:url" content="<?php echo e($canonicalUrl); ?>" />
  <meta property="og:image" content="<?php echo e($pageImage); ?>" />

  <!-- Twitter Card -->
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="<?php echo e($pageTitle); ?>" />
  <meta name="twitter:description" content="<?php echo e($pageDescription); ?>" />
  <meta name="twitter:image" content="<?php echo e($pageImage); ?>" />

  <link rel="icon" type="image/svg+xml" href="assets/images/kisaansetu-logo.svg" />
  <link rel="apple-touch-icon" href="assets/images/kisaansetu-logo.svg" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css?v=17" />

  <?php if (!empty($jsonLd)): ?>
    <script type="application/ld+json"><?php echo json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
  <?php endif; ?>
</head>
<body>

<header class="site-header">
  <div class="container header-inner">
    <a href="index.php" class="brand">
      <img src="assets/images/kisaansetu-logo.svg" alt="KisaanSetu Logo" class="brand-logo" />
      <div>
        <div class="brand-title">Kisaan<span class="brand-accent">Setu</span></div>
        <div class="brand-sub"><?php echo e(t('brand_sub')); ?></div>
      </div>
    </a>

    <nav class="nav-links" id="mainNav">
      <a href="index.php" class="nav-link <?php echo $activeNav === 'home' ? 'active' : ''; ?>"><?php echo e(t('nav_home')); ?></a>
      <a href="marketplace.php" class="nav-link <?php echo $activeNav === 'marketplace' ? 'active' : ''; ?>"><?php echo e(t('nav_market')); ?></a>
      <a href="compare.php" class="nav-link <?php echo $activeNav === 'compare' ? 'active' : ''; ?>"><?php echo e(t('nav_compare')); ?></a>
      <a href="ai-price.php" class="nav-link <?php echo $activeNav === 'ai' ? 'active' : ''; ?>"><?php echo e(t('nav_ai')); ?></a>
      <a href="farmers.php" class="nav-link <?php echo $activeNav === 'farmers' ? 'active' : ''; ?>"><?php echo e(t('nav_farmers')); ?></a>
      <?php if ($headerUser): ?>
        <a href="dashboard.php" class="nav-link <?php echo $activeNav === 'dashboard' ? 'active' : ''; ?>"><?php echo e(t('nav_dashboard')); ?></a>
      <?php endif; ?>
    </nav>

    <div class="header-actions">
      <a href="<?php echo e(build_lang_url($nextLang)); ?>" class="lang-toggle"><?php echo e($nextLangLabel); ?></a>
      <?php if ($headerUser): ?>
        <a href="dashboard.php" class="btn btn-outline btn-sm user-chip">
          <span class="chip-dot"></span>
          <?php echo e(explode(' ', $headerUser['full_name'])[0]); ?> · <?php echo e(ucfirst($headerUser['role'])); ?>
        </a>
        <a href="logout.php" class="btn btn-danger btn-sm"><?php echo e(t('sign_out')); ?></a>
      <?php else: ?>
        <a href="login.php" class="btn btn-outline btn-sm"><?php echo e(t('sign_in')); ?></a>
        <a href="register.php" class="btn btn-primary btn-sm"><?php echo e(t('register')); ?></a>
      <?php endif; ?>
      <button type="button" id="menuToggleBtn" class="menu-toggle" aria-label="Toggle menu" aria-expanded="false" onclick="var d=document.getElementById('mobileDrawer'); var o=d.classList.toggle('open'); this.classList.toggle('is-open', o); this.setAttribute('aria-expanded', o ? 'true' : 'false');">
        <span class="hamburger-lines" aria-hidden="true">
          <span class="hbar hbar-1"></span>
          <span class="hbar hbar-2"></span>
          <span class="hbar hbar-3"></span>
        </span>
      </button>
    </div>
  </div>

  <div id="mobileDrawer" class="mobile-drawer">
    <a href="index.php"><?php echo e(t('nav_home')); ?></a>
    <a href="marketplace.php"><?php echo e(t('nav_market')); ?></a>
    <a href="compare.php"><?php echo e(t('nav_compare')); ?></a>
    <a href="ai-price.php"><?php echo e(t('nav_ai')); ?></a>
    <a href="farmers.php"><?php echo e(t('nav_farmers')); ?></a>
    <?php if ($headerUser): ?>
      <a href="dashboard.php"><?php echo e(t('nav_dashboard')); ?></a>
      <a href="logout.php"><?php echo e(t('sign_out')); ?></a>
    <?php else: ?>
      <a href="login.php"><?php echo e(t('sign_in')); ?></a>
      <a href="register.php"><?php echo e(t('register')); ?></a>
    <?php endif; ?>
  </div>
</header>

<?php if ($flash): ?>
  <div class="container" style="margin-top:16px;">
    <div class="alert alert-<?php echo e($flash['type']); ?>">
      <?php echo e($flash['message']); ?>
    </div>
  </div>
<?php endif; ?>
