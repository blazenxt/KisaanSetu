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
        <a href="#walkthrough" class="btn btn-banner-ghost">Watch Video Guide</a>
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

<section id="walkthrough" class="section video-guide-section">
  <div class="container">
    <div class="section-head">
      <div>
        <span class="badge badge-gold" style="margin-bottom:8px;">Animated Cartoon Walkthrough · 7 Indian Languages</span>
        <h2>How to Use KisaanSetu (Complete Video Guide)</h2>
        <p>Watch in natural human voice synced beat-by-beat with subtitles across 7 Indian languages — streamed directly from GitHub.</p>
      </div>
      <a id="ksGithubVideoLink" href="https://github.com/blazenxt/KisaanSetu/tree/main/media" target="_blank" rel="noopener" class="btn btn-outline btn-sm">All 7 Videos on GitHub &rarr;</a>
    </div>

    <?php
      $defaultVidLang = current_lang() === 'hi' ? 'hi' : 'en';
      $videoLangs = [
        'hi' => 'हिन्दी (Hindi)',
        'en' => 'English',
        'bn' => 'বাংলা (Bengali)',
        'mr' => 'मराठी (Marathi)',
        'ta' => 'தமிழ் (Tamil)',
        'te' => 'తెలుగు (Telugu)',
        'gu' => 'ગુજરાતી (Gujarati)',
      ];
    ?>
    <div class="video-lang-bar" id="ksVideoLangBar" role="group" aria-label="Choose Video Language">
      <?php foreach ($videoLangs as $lCode => $lName): ?>
        <button type="button" class="video-lang-pill <?php echo $defaultVidLang === $lCode ? 'active' : ''; ?>" data-lang="<?php echo e($lCode); ?>"><?php echo e($lName); ?></button>
      <?php endforeach; ?>
    </div>

    <div class="video-showcase-grid" id="ksVideoShowcase">
      <div class="video-player-card">
        <div class="ks-player-shell is-paused show-controls" id="ksPlayerShell" tabindex="0" aria-label="KisaanSetu Custom Video Player">
          <video id="ksExplainerVideo" class="ks-video-player" playsinline preload="metadata" poster="assets/images/hero-farmer.jpg">
            <source id="ksSrcPrimary" src="https://raw.githubusercontent.com/blazenxt/KisaanSetu/main/media/kisaansetu-<?php echo e($defaultVidLang); ?>.mp4" type="video/mp4" />
            <source id="ksSrcFallback" src="https://cdn.jsdelivr.net/gh/blazenxt/KisaanSetu@main/media/kisaansetu-<?php echo e($defaultVidLang); ?>.mp4" type="video/mp4" />
            Your browser does not support HTML5 video playback.
          </video>

          <!-- Top Glass HUD -->
          <div class="ks-hud-top">
            <div class="ks-hud-pill"><span class="ks-live-dot"></span><span id="ksHudChapter">01 · Bihta Story &amp; Middleman Problem</span></div>
            <div class="ks-hud-pill ks-hud-lang" id="ksHudLang"><?php echo e($videoLangs[$defaultVidLang]); ?></div>
          </div>

          <!-- Center Play Overlay & Loading Spinner -->
          <button type="button" class="ks-center-play" id="ksBtnCenterPlay" aria-label="Play Video">
            <span class="ks-center-ring"></span>
            <svg viewBox="0 0 24 24" aria-hidden="true"><polygon points="7,4 20,12 7,20"/></svg>
          </button>
          <div class="ks-loader" id="ksLoader" hidden aria-hidden="true"></div>
          <div class="ks-toast-overlay" id="ksToastOverlay" aria-hidden="true"></div>

          <!-- Custom Styled Bilingual/Multilingual Subtitle Pill -->
          <div class="ks-custom-captions" id="ksCustomCaption" hidden></div>

          <!-- Bottom Glass Control Dock -->
          <div class="ks-ctrl-dock" id="ksCtrlDock">
            <div class="ks-progress-wrap" id="ksProgressWrap" role="slider" aria-label="Seek timeline" aria-valuemin="0" aria-valuemax="127" aria-valuenow="0">
              <div class="ks-scrub-tooltip" id="ksScrubTooltip">0:00</div>
              <div class="ks-progress-track">
                <div class="ks-progress-buf" id="ksBufFill"></div>
                <div class="ks-progress-fill" id="ksPlayFill"></div>
                <div class="ks-chapter-dots" id="ksChapterDots"></div>
                <div class="ks-progress-thumb" id="ksPlayThumb"></div>
              </div>
            </div>

            <div class="ks-ctrl-row">
              <div class="ks-ctrl-left">
                <button type="button" class="ks-icon-btn" id="ksBtnPlay" title="Play / Pause (Space)" aria-label="Play or Pause">
                  <svg id="ksIconPlay" viewBox="0 0 24 24"><polygon points="6,4 20,12 6,20"/></svg>
                  <svg id="ksIconPause" viewBox="0 0 24 24" style="display:none;"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></svg>
                </button>
                <button type="button" class="ks-icon-btn ks-skip-btn" id="ksBtnRew" title="Back 10s" aria-label="Rewind 10 seconds">-10s</button>
                <button type="button" class="ks-icon-btn ks-skip-btn" id="ksBtnFwd" title="Forward 10s" aria-label="Forward 10 seconds">+10s</button>

                <div class="ks-vol-group">
                  <button type="button" class="ks-icon-btn" id="ksBtnMute" title="Mute / Unmute (M)" aria-label="Toggle Mute">
                    <svg id="ksIconVolOn" viewBox="0 0 24 24"><path d="M11 5L6 9H2v6h4l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M18.5 6a8.5 8.5 0 0 1 0 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <svg id="ksIconVolOff" viewBox="0 0 24 24" style="display:none;"><path d="M11 5L6 9H2v6h4l5 4V5z"/><path d="M22 9l-6 6M16 9l6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                  </button>
                  <input type="range" class="ks-vol-slider" id="ksVolRange" min="0" max="1" step="0.05" value="1" aria-label="Volume" />
                </div>

                <span class="ks-timecode" id="ksTimeDisplay">0:00 / 2:07</span>
              </div>

              <div class="ks-ctrl-right">
                <button type="button" class="ks-chip-btn active" id="ksBtnCC" title="Toggle Subtitles (C)">CC</button>
                <button type="button" class="ks-chip-btn" id="ksBtnSpeed" title="Playback Speed">1x</button>
                <button type="button" class="ks-icon-btn" id="ksBtnTheater" title="Theater Mode" aria-label="Toggle Theater Mode">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M15 5v14"/></svg>
                </button>
                <button type="button" class="ks-icon-btn" id="ksBtnFs" title="Fullscreen (F)" aria-label="Toggle Fullscreen">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="video-source-bar">
          <span>Active Audio: <strong id="ksActiveLangLbl"><?php echo e($videoLangs[$defaultVidLang]); ?></strong> · Streamed from <code>blazenxt/KisaanSetu</code></span>
          <span>1280×720 HD · Natural Multi-Voice + Custom Player</span>
        </div>
      </div>

      <aside class="video-chapters-panel">
        <h3>Jump to Any Step</h3>
        <div class="video-chapter-list" id="ksChapterList">
          <button type="button" class="video-chapter-btn active" data-sec="0"><span>0:00</span><strong>Bihta Story &amp; Middleman Problem</strong></button>
          <button type="button" class="video-chapter-btn" data-sec="20.19"><span>0:20</span><strong>0% Commission Direct Bridge</strong></button>
          <button type="button" class="video-chapter-btn" data-sec="34.24"><span>0:34</span><strong>Farmer Step 1: Bihta Bhav Desk</strong></button>
          <button type="button" class="video-chapter-btn" data-sec="49.83"><span>0:50</span><strong>Farmer Step 2: Publish &amp; Edit Lots</strong></button>
          <button type="button" class="video-chapter-btn" data-sec="66.67"><span>1:07</span><strong>Buyer Step 3: Marketplace &amp; Compare</strong></button>
          <button type="button" class="video-chapter-btn" data-sec="81.13"><span>1:21</span><strong>Checkout &amp; 4-Stage Delivery Tracking</strong></button>
          <button type="button" class="video-chapter-btn" data-sec="95.62"><span>1:36</span><strong>Super Dashboard, Parchi &amp; Admin KYC</strong></button>
        </div>
      </aside>
    </div>
  </div>
</section>

<script>
(function () {
  var shell = document.getElementById('ksPlayerShell');
  var showcase = document.getElementById('ksVideoShowcase');
  var vid = document.getElementById('ksExplainerVideo');
  var srcPrimary = document.getElementById('ksSrcPrimary');
  var srcFallback = document.getElementById('ksSrcFallback');
  var list = document.getElementById('ksChapterList');
  var langBar = document.getElementById('ksVideoLangBar');
  var langLbl = document.getElementById('ksActiveLangLbl');
  var hudLang = document.getElementById('ksHudLang');
  var hudChapter = document.getElementById('ksHudChapter');
  var captionBox = document.getElementById('ksCustomCaption');
  var loader = document.getElementById('ksLoader');
  var toastEl = document.getElementById('ksToastOverlay');

  var btnCenter = document.getElementById('ksBtnCenterPlay');
  var btnPlay = document.getElementById('ksBtnPlay');
  var iconPlay = document.getElementById('ksIconPlay');
  var iconPause = document.getElementById('ksIconPause');
  var btnRew = document.getElementById('ksBtnRew');
  var btnFwd = document.getElementById('ksBtnFwd');
  var btnMute = document.getElementById('ksBtnMute');
  var iconVolOn = document.getElementById('ksIconVolOn');
  var iconVolOff = document.getElementById('ksIconVolOff');
  var volRange = document.getElementById('ksVolRange');
  var timeDisplay = document.getElementById('ksTimeDisplay');
  var btnCC = document.getElementById('ksBtnCC');
  var btnSpeed = document.getElementById('ksBtnSpeed');
  var btnTheater = document.getElementById('ksBtnTheater');
  var btnFs = document.getElementById('ksBtnFs');
  var progWrap = document.getElementById('ksProgressWrap');
  var bufFill = document.getElementById('ksBufFill');
  var playFill = document.getElementById('ksPlayFill');
  var playThumb = document.getElementById('ksPlayThumb');
  var scrubTip = document.getElementById('ksScrubTooltip');
  var chDotsWrap = document.getElementById('ksChapterDots');

  if (!vid || !shell || !list) return;

  var baseRaw = 'https://raw.githubusercontent.com/blazenxt/KisaanSetu/main/media/';
  var baseCdn = 'https://cdn.jsdelivr.net/gh/blazenxt/KisaanSetu@main/media/';
  var ccEnabled = true;
  var cues = [];
  var speeds = [1, 1.25, 1.5, 0.75];
  var speedIdx = 0;
  var hideTimer = null;
  var toastTimer = null;
  var scrubbing = false;
  var btns = Array.prototype.slice.call(list.querySelectorAll('.video-chapter-btn'));
  var chapters = btns.map(function (b) {
    return { sec: parseFloat(b.getAttribute('data-sec') || '0'), label: (b.querySelector('strong') ? b.querySelector('strong').textContent : ''), el: b };
  });

  function fmtTime(s) {
    s = Math.max(0, Math.floor(s || 0));
    var m = Math.floor(s / 60);
    var r = s % 60;
    return m + ':' + (r < 10 ? '0' : '') + r;
  }

  function showToast(txt) {
    if (!toastEl) return;
    toastEl.textContent = txt;
    toastEl.classList.add('visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toastEl.classList.remove('visible'); }, 900);
  }

  function revealControls() {
    shell.classList.add('show-controls');
    clearTimeout(hideTimer);
    if (!vid.paused) {
      hideTimer = setTimeout(function () {
        if (!vid.paused && !scrubbing) shell.classList.remove('show-controls');
      }, 2400);
    }
  }

  function parseVttTime(ts) {
    var parts = ts.trim().split(':');
    var secParts = parts[parts.length - 1].split('.');
    var sec = parseFloat(secParts[0] || 0) + parseFloat('0.' + (secParts[1] || '0'));
    var min = parts.length >= 2 ? parseInt(parts[parts.length - 2], 10) : 0;
    var hr = parts.length === 3 ? parseInt(parts[0], 10) : 0;
    return hr * 3600 + min * 60 + sec;
  }

  function parseVtt(raw) {
    var out = [];
    var blocks = raw.replace(/\r/g, '').split(/\n\n+/);
    blocks.forEach(function (blk) {
      var lines = blk.trim().split('\n');
      var timeIdx = lines.findIndex(function (l) { return l.indexOf('-->') !== -1; });
      if (timeIdx === -1) return;
      var pair = lines[timeIdx].split('-->');
      var txt = lines.slice(timeIdx + 1).join(' ').trim();
      if (txt) out.push({ start: parseVttTime(pair[0]), end: parseVttTime(pair[1]), text: txt });
    });
    return out;
  }

  function loadVtt(code) {
    cues = [];
    if (captionBox) captionBox.hidden = true;
    fetch(baseRaw + 'subs/' + code + '.vtt')
      .then(function (r) { return r.text(); })
      .then(function (txt) {
        cues = parseVtt(txt);
        renderCaption(vid.currentTime || 0);
      })
      .catch(function () {});
  }

  function renderCaption(cur) {
    if (!captionBox) return;
    if (!ccEnabled || !cues.length) { captionBox.hidden = true; return; }
    var active = null;
    for (var i = 0; i < cues.length; i++) {
      if (cur >= cues[i].start && cur <= cues[i].end) { active = cues[i]; break; }
    }
    if (active) {
      captionBox.textContent = active.text;
      captionBox.hidden = false;
    } else {
      captionBox.hidden = true;
    }
  }

  function renderChapterDots(dur) {
    if (!chDotsWrap || !dur) return;
    chDotsWrap.innerHTML = '';
    chapters.forEach(function (ch) {
      if (ch.sec <= 0.5) return;
      var dot = document.createElement('span');
      dot.className = 'ks-chapter-dot';
      dot.style.left = Math.min(99, (ch.sec / dur) * 100) + '%';
      chDotsWrap.appendChild(dot);
    });
  }

  function syncPlayState() {
    var paused = vid.paused;
    shell.classList.toggle('is-paused', paused);
    if (iconPlay) iconPlay.style.display = paused ? 'block' : 'none';
    if (iconPause) iconPause.style.display = paused ? 'none' : 'block';
    if (paused) revealControls();
    else revealControls();
  }

  function syncVolState() {
    var muted = vid.muted || vid.volume === 0;
    if (iconVolOn) iconVolOn.style.display = muted ? 'none' : 'block';
    if (iconVolOff) iconVolOff.style.display = muted ? 'block' : 'none';
    if (volRange) volRange.value = muted ? 0 : vid.volume;
  }

  function togglePlay() {
    if (vid.paused) {
      vid.play().then(function () { showToast('▶ Playing'); }).catch(function () {});
    } else {
      vid.pause();
      showToast('⏸ Paused');
    }
  }

  function updateProgressUI() {
    var dur = vid.duration || 127.3;
    var cur = vid.currentTime || 0;
    var pct = Math.max(0, Math.min(100, (cur / dur) * 100));
    if (playFill) playFill.style.width = pct + '%';
    if (playThumb) playThumb.style.left = pct + '%';
    if (progWrap) progWrap.setAttribute('aria-valuenow', Math.round(cur));
    if (timeDisplay) timeDisplay.textContent = fmtTime(cur) + ' / ' + fmtTime(dur);

    if (vid.buffered && vid.buffered.length > 0 && bufFill) {
      var bEnd = vid.buffered.end(vid.buffered.length - 1);
      bufFill.style.width = Math.min(100, (bEnd / dur) * 100) + '%';
    }

    var activeCh = chapters[0];
    chapters.forEach(function (ch) { if (cur >= ch.sec) activeCh = ch; });
    chapters.forEach(function (ch) { ch.el.classList.toggle('active', ch === activeCh); });
    if (hudChapter && activeCh) hudChapter.textContent = activeCh.label;

    renderCaption(cur);
  }

  loadVtt(<?php echo json_encode($defaultVidLang); ?>);
  renderChapterDots(127.3);

  vid.addEventListener('play', syncPlayState);
  vid.addEventListener('pause', syncPlayState);
  vid.addEventListener('ended', syncPlayState);
  vid.addEventListener('volumechange', syncVolState);
  vid.addEventListener('timeupdate', updateProgressUI);
  vid.addEventListener('loadedmetadata', function () {
    renderChapterDots(vid.duration || 127.3);
    updateProgressUI();
  });
  vid.addEventListener('waiting', function () { if (loader) loader.hidden = false; });
  vid.addEventListener('canplay', function () { if (loader) loader.hidden = true; });
  vid.addEventListener('playing', function () { if (loader) loader.hidden = true; });

  vid.addEventListener('click', togglePlay);
  if (btnCenter) btnCenter.addEventListener('click', togglePlay);
  if (btnPlay) btnPlay.addEventListener('click', togglePlay);
  if (btnRew) btnRew.addEventListener('click', function () { vid.currentTime = Math.max(0, vid.currentTime - 10); showToast('⏪ -10s'); });
  if (btnFwd) btnFwd.addEventListener('click', function () { vid.currentTime = Math.min(vid.duration || 127, vid.currentTime + 10); showToast('⏩ +10s'); });

  if (btnMute) btnMute.addEventListener('click', function () {
    vid.muted = !vid.muted;
    showToast(vid.muted ? '🔇 Muted' : '🔊 Sound On');
  });
  if (volRange) volRange.addEventListener('input', function () {
    vid.volume = parseFloat(volRange.value);
    vid.muted = vid.volume === 0;
  });

  if (btnCC) btnCC.addEventListener('click', function () {
    ccEnabled = !ccEnabled;
    btnCC.classList.toggle('active', ccEnabled);
    renderCaption(vid.currentTime || 0);
    showToast(ccEnabled ? 'Subtitles ON' : 'Subtitles OFF');
  });

  if (btnSpeed) btnSpeed.addEventListener('click', function () {
    speedIdx = (speedIdx + 1) % speeds.length;
    vid.playbackRate = speeds[speedIdx];
    btnSpeed.textContent = speeds[speedIdx] + 'x';
    showToast(speeds[speedIdx] + 'x Speed');
  });

  if (btnTheater && showcase) btnTheater.addEventListener('click', function () {
    var on = showcase.classList.toggle('is-theater');
    btnTheater.classList.toggle('active', on);
  });

  if (btnFs) btnFs.addEventListener('click', function () {
    if (document.fullscreenElement) {
      document.exitFullscreen().catch(function () {});
    } else if (shell.requestFullscreen) {
      shell.requestFullscreen().catch(function () {});
    }
  });

  // Interactive Scrubber + Tooltip
  function scrubAt(clientX, seekNow) {
    var rect = progWrap.getBoundingClientRect();
    var ratio = Math.max(0, Math.min(1, (clientX - rect.left) / rect.width));
    var dur = vid.duration || 127.3;
    var sec = ratio * dur;
    if (scrubTip) {
      var chLbl = chapters[0].label;
      chapters.forEach(function (ch) { if (sec >= ch.sec) chLbl = ch.label; });
      scrubTip.textContent = fmtTime(sec) + ' · ' + chLbl;
      scrubTip.style.left = Math.max(12, Math.min(88, ratio * 100)) + '%';
    }
    if (seekNow) {
      vid.currentTime = sec;
      updateProgressUI();
    }
  }
  if (progWrap) {
    progWrap.addEventListener('pointerdown', function (ev) {
      scrubbing = true;
      scrubAt(ev.clientX, true);
    });
    progWrap.addEventListener('pointermove', function (ev) {
      scrubAt(ev.clientX, scrubbing);
    });
    window.addEventListener('pointerup', function () { scrubbing = false; });
  }

  shell.addEventListener('mousemove', revealControls);
  shell.addEventListener('touchstart', revealControls, { passive: true });
  shell.addEventListener('keydown', function (ev) {
    if (ev.code === 'Space' || ev.key === 'k' || ev.key === 'K') { ev.preventDefault(); togglePlay(); }
    else if (ev.code === 'ArrowRight') { ev.preventDefault(); vid.currentTime += 5; }
    else if (ev.code === 'ArrowLeft') { ev.preventDefault(); vid.currentTime -= 5; }
    else if (ev.key === 'm' || ev.key === 'M') { vid.muted = !vid.muted; }
    else if (ev.key === 'c' || ev.key === 'C') { if (btnCC) btnCC.click(); }
    else if (ev.key === 'f' || ev.key === 'F') { if (btnFs) btnFs.click(); }
  });

  // Language Switcher
  if (langBar) {
    langBar.addEventListener('click', function (ev) {
      var pill = ev.target.closest('.video-lang-pill');
      if (!pill) return;
      var code = pill.getAttribute('data-lang');
      if (!code) return;
      Array.prototype.slice.call(langBar.querySelectorAll('.video-lang-pill')).forEach(function (p) {
        p.classList.toggle('active', p === pill);
      });
      if (langLbl) langLbl.textContent = pill.textContent;
      if (hudLang) hudLang.textContent = pill.textContent;
      var wasPlaying = !vid.paused;
      var savedTime = vid.currentTime || 0;
      if (srcPrimary) srcPrimary.setAttribute('src', baseRaw + 'kisaansetu-' + code + '.mp4');
      if (srcFallback) srcFallback.setAttribute('src', baseCdn + 'kisaansetu-' + code + '.mp4');
      if (loader) loader.hidden = false;
      vid.load();
      loadVtt(code);
      vid.addEventListener('loadedmetadata', function onMeta() {
        vid.removeEventListener('loadedmetadata', onMeta);
        if (savedTime > 0 && savedTime < (vid.duration || 127)) vid.currentTime = savedTime;
        if (wasPlaying) vid.play().catch(function () {});
        showToast(pill.textContent);
      });
    });
  }

  // Side Chapter List
  list.addEventListener('click', function (ev) {
    var b = ev.target.closest('.video-chapter-btn');
    if (!b) return;
    var sec = parseFloat(b.getAttribute('data-sec') || '0');
    vid.currentTime = sec;
    updateProgressUI();
    vid.play().catch(function () {});
    revealControls();
  });
})();
</script>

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
