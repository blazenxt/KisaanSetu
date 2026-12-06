<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$pageTitle = 'KisaanSetu — Bihta Direct Farm-to-Buyer Agricultural Marketplace';
$pageDescription = 'KisaanSetu is a Bihta, Bihar direct farm-to-buyer marketplace showcase featuring Mandi price benchmarks, cross-seller crop comparison, and transparent order tracking.';
$pageKeywords = 'KisaanSetu, Bihta agriculture, Bihar mandi bhav, direct farm marketplace, Sharbati wheat Bihta, Kufri potato Bihta, MSP calculator';
$activeNav = 'home';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => 'KisaanSetu',
    'url' => 'https://quicknum.blazenxt.in/',
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => 'https://quicknum.blazenxt.in/marketplace.php?q={search_term_string}',
        'query-input' => 'required name=search_term_string',
    ],
];

$farmersCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'farmer'")->fetchColumn();
$productsCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
$ordersCount = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();

$benchmarks = $pdo->query('SELECT * FROM market_benchmarks ORDER BY crop_name ASC LIMIT 8')->fetchAll();

$featured = $pdo->query("
    SELECT p.*, u.full_name AS farmer_name, u.district AS farmer_district, u.is_verified AS farmer_verified
    FROM products p
    JOIN users u ON u.id = p.farmer_id
    WHERE p.status = 'active'
    ORDER BY p.created_at DESC, p.id DESC
    LIMIT 6
")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<section class="hero">
  <div class="container hero-grid">
    <div>
      <div class="hero-badge"><?php echo e(t('hero_badge')); ?></div>
      <h1><?php echo e(t('hero_title')); ?></h1>
      <p><?php echo e(t('hero_desc')); ?></p>
      <div class="hero-cta">
        <a href="marketplace.php" class="btn btn-gold"><?php echo e(t('explore_market')); ?></a>
        <a href="ai-price.php" class="btn btn-outline"><?php echo e(t('open_ai')); ?></a>
      </div>
      <div class="hero-stats">
        <div class="stat-box">
          <div class="stat-val"><?php echo $farmersCount; ?>+</div>
          <div class="stat-lbl"><?php echo e(t('verified_farmers')); ?></div>
        </div>
        <div class="stat-box">
          <div class="stat-val"><?php echo $productsCount; ?></div>
          <div class="stat-lbl"><?php echo e(t('active_lots')); ?></div>
        </div>
        <div class="stat-box">
          <div class="stat-val"><?php echo $ordersCount; ?>+</div>
          <div class="stat-lbl"><?php echo e(t('orders_fulfilled')); ?></div>
        </div>
      </div>
    </div>

    <div class="hero-visual">
      <img src="assets/images/hero-farmer.jpg" alt="Farmer checking live crop market rates on KisaanSetu" />
      <div class="hero-float">
        <span><strong style="color:#f0b43c;">Pilot Initiative Model</strong> · Direct Farm Trade</span>
        <span>Bihta, Bihar</span>
      </div>
    </div>
  </div>
</section>

<div class="ticker-strip">
  <div class="ticker-track">
    <?php for ($loop = 0; $loop < 2; $loop++): ?>
      <?php foreach ($benchmarks as $b): ?>
        <a class="ticker-item" href="compare.php?crop=<?php echo urlencode($b['crop_name']); ?>" <?php echo $loop === 1 ? 'aria-hidden="true" tabindex="-1"' : ''; ?>>
          <span><?php echo e($b['crop_name']); ?>:</span>
          <strong>₹<?php echo number_format((float)$b['mandi_avg_per_kg'], 2); ?>/kg</strong>
          <span style="opacity:0.7;">(MSP ₹<?php echo number_format((float)$b['msp_per_kg'], 2); ?>)</span>
        </a>
      <?php endforeach; ?>
    <?php endfor; ?>
  </div>
</div>

<section class="section">
  <div class="container">
    <div class="section-head">
      <div>
        <h2><?php echo e(t('featured_title')); ?></h2>
        <p><?php echo e(t('featured_sub')); ?></p>
      </div>
      <a href="marketplace.php" class="btn btn-outline btn-sm"><?php echo e(t('view_all_crops')); ?> &rarr;</a>
    </div>

    <div class="product-grid">
      <?php foreach ($featured as $p):
        $imgSrc = crop_image_src((string)$p['image_url'], (string)$p['category']);
        $title = current_lang() === 'hi' && $p['crop_name_hi'] ? ($p['crop_name_hi'] . ' (' . $p['crop_name'] . ')') : $p['crop_name'];
      ?>
        <article class="card">
          <a href="product.php?id=<?php echo (int)$p['id']; ?>" class="product-thumb">
            <img src="<?php echo e($imgSrc); ?>" alt="<?php echo e($p['crop_name']); ?>" />
            <div class="badge-row">
              <span class="badge"><?php echo e($p['region']); ?></span>
              <?php if ((int)$p['is_organic'] === 1): ?>
                <span class="badge badge-organic">Organic</span>
              <?php else: ?>
                <span class="badge badge-gold"><?php echo e($p['grade']); ?></span>
              <?php endif; ?>
            </div>
          </a>
          <div class="card-body">
            <div class="card-title-row">
              <h3 class="card-title"><a href="product.php?id=<?php echo (int)$p['id']; ?>"><?php echo e($title); ?></a></h3>
              <div class="price-tag">₹<?php echo number_format((float)$p['price_per_kg'], 2); ?>/kg</div>
            </div>
            <div class="meta-line">
              <span><?php echo e($p['farmer_name']); ?><?php echo (int)$p['farmer_verified'] ? ' · Verified' : ''; ?></span>
              <span><?php echo number_format((float)$p['quantity_kg'], 0); ?> kg avail</span>
            </div>
            <p class="card-desc"><?php echo e($p['description']); ?></p>
            <div class="card-actions">
              <a class="btn btn-outline btn-sm" href="compare.php?crop=<?php echo urlencode($p['crop_name']); ?>">Compare Price</a>
              <a class="btn btn-primary btn-sm" href="product.php?id=<?php echo (int)$p['id']; ?>">Order Direct</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="container">
    <div class="section-head">
      <div>
        <h2><?php echo e(t('how_title')); ?></h2>
        <p><?php echo e(t('how_sub')); ?></p>
      </div>
    </div>

    <div class="steps-grid">
      <div class="step-card">
        <div class="step-num">01</div>
        <h3 style="margin:0 0 8px;color:var(--emerald-900);">AI-Guided Fair Pricing</h3>
        <p style="margin:0;color:var(--ink-600);font-size:0.92rem;">
          Farmers benchmark every lot against Government MSP, regional mandi rates, crop grade, and seasonal supply before publishing.
        </p>
      </div>
      <div class="step-card">
        <div class="step-num">02</div>
        <h3 style="margin:0 0 8px;color:var(--emerald-900);">Cross-Seller Comparison</h3>
        <p style="margin:0;color:var(--ink-600);font-size:0.92rem;">
          Buyers compare direct farm-gate offers across Bihta growers side by side to lock in fresher produce and clear savings over retail.
        </p>
      </div>
      <div class="step-card">
        <div class="step-num">03</div>
        <h3 style="margin:0 0 8px;color:var(--emerald-900);">Tracked Direct Fulfillment</h3>
        <p style="margin:0;color:var(--ink-600);font-size:0.92rem;">
          Orders move transparently from Pending to Accepted, In Transit, and Completed with direct buyer-to-farmer settlement.
        </p>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container two-col">
    <div class="panel">
      <span class="badge badge-organic" style="margin-bottom:10px;">Phase 1 Pilot · Bihta, Bihar</span>
      <h3 style="margin:0 0 8px;color:var(--emerald-900);">Starting Ground-Up in Bihta</h3>
      <p style="margin:0 0 14px;color:var(--ink-600);font-size:0.94rem;">
        KisaanSetu is an upcoming initiative focused initially on farmers in Bihta's Sone river agricultural belt — covering wheat, paddy, maize, potatoes, tomatoes, onions, mustard, and pulses before expanding further.
      </p>
      <a href="marketplace.php" class="btn btn-outline btn-sm">Explore Bihta Catalog &rarr;</a>
    </div>

    <div class="panel">
      <span class="badge badge-gold" style="margin-bottom:10px;">Initiative Showcase</span>
      <h3 style="margin:0 0 8px;color:var(--emerald-900);">Interactive Concept &amp; Live Workflow</h3>
      <p style="margin:0 0 14px;color:var(--ink-600);font-size:0.94rem;">
        This working platform demonstrates the complete farmer, buyer, and operations workflow — including AI price recommendations, cross-seller comparison, and order tracking.
      </p>
      <a href="ai-price.php" class="btn btn-outline btn-sm">Try AI Price Assistant &rarr;</a>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
