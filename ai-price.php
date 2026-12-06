<?php
require_once __DIR__ . '/includes/core.php';

$pdo = get_db();
$pageTitle = 'Bihta Mandi Bhav Desk & Fair Price Calculator — KisaanSetu';
$pageDescription = 'Calculate fair farm-gate crop prices per kg and per quintal in Bihta, Bihar with MSP floor protection, middleman vs direct comparison, and rupee split insights.';
$pageKeywords = 'Bihta mandi bhav, quintal price calculator, MSP floor calculator, Bihar crop rate, KisaanSetu';
$activeNav = 'ai';

$benchmarks = $pdo->query('SELECT * FROM market_benchmarks ORDER BY crop_name ASC')->fetchAll();
$extraCrops = $pdo->query("SELECT DISTINCT crop_name FROM products WHERE status = 'active' ORDER BY crop_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$cropNames = array_values(array_unique(array_merge(
    array_map(static function ($b) { return $b['crop_name']; }, $benchmarks),
    $extraCrops
)));
sort($cropNames);

$cropName = trim((string)($_REQUEST['crop_name'] ?? ($cropNames[0] ?? 'Sharbati Wheat')));
$region = trim((string)($_REQUEST['region'] ?? 'Bihta, Bihar'));
$grade = trim((string)($_REQUEST['grade'] ?? 'Grade A'));
$supplyLevel = trim((string)($_REQUEST['supply_level'] ?? 'normal'));
if (!in_array($supplyLevel, ['normal', 'low', 'high'], true)) {
    $supplyLevel = 'normal';
}
$quantityKg = max(10, min(5000, (float)($_REQUEST['quantity_kg'] ?? 100)));
$isOrganic = !empty($_REQUEST['is_organic']) ? 1 : 0;

$estimate = calculate_ai_price($pdo, $cropName, $region, $grade, $isOrganic, $supplyLevel, $quantityKg);

$cropMeta = [
    'Sharbati Wheat' => ['img' => 'assets/images/crop-wheat.jpg', 'season' => 'Rabi · रबी'],
    'Basmati Paddy (1121)' => ['img' => 'assets/images/crop-paddy.jpg', 'season' => 'Kharif · खरीफ'],
    'Yellow Maize' => ['img' => 'assets/images/crop-maize.jpg', 'season' => 'Kharif / Rabi'],
    'Mustard Seeds' => ['img' => 'assets/images/crop-mustard.jpg', 'season' => 'Rabi · रबी'],
    'Desi Tomatoes' => ['img' => 'assets/images/crop-tomato.jpg', 'season' => 'Rabi / Zaid'],
    'Kufri Potatoes' => ['img' => 'assets/images/crop-potato.jpg', 'season' => 'Rabi · रबी'],
    'Red Onions' => ['img' => 'assets/images/crop-onion.jpg', 'season' => 'Rabi · रबी'],
    'Toor Dal (Arhar)' => ['img' => 'assets/images/crop-pulses.jpg', 'season' => 'Kharif · खरीफ'],
    'Soybean' => ['img' => 'assets/images/crop-pulses.jpg', 'season' => 'Kharif · खरीफ'],
];

$activePhoto = $cropMeta[$estimate['crop_name']]['img'] ?? crop_image_src('', (string)$estimate['category']);
$activeSeason = $cropMeta[$estimate['crop_name']]['season'] ?? 'Seasonal';

// Three selling scenarios for the selected lot
$scenMandi = round($estimate['traditional_farmer_price'] * $quantityKg, 2);
$scenDirect = round($estimate['suggested_price'] * $quantityKg, 2);
$scenExport = calculate_ai_price($pdo, $cropName, $region, 'Export', 1, $supplyLevel, $quantityKg);
$scenGradedTotal = round($scenExport['suggested_price'] * $quantityKg, 2);

// ₹100 consumer rupee split
$retailBase = max(1, (float)$estimate['retail_avg_per_kg']);
$tradFarmerPct = (int)round(($estimate['traditional_farmer_price'] / $retailBase) * 100);
$tradBrokerPct = 14;
$tradTransportPct = max(8, 100 - $tradFarmerPct - $tradBrokerPct - 18);
$tradRetailPct = max(8, 100 - $tradFarmerPct - $tradBrokerPct - $tradTransportPct);

$ksFarmerPct = (int)min(92, round(($estimate['suggested_price'] / $retailBase) * 100));
$ksSavedPct = max(8, 100 - $ksFarmerPct);

require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <div class="breadcrumb"><a href="index.php"><?php echo e(t('nav_home')); ?></a> / <?php echo e(t('nav_ai')); ?></div>
    <h1>Bihta Mandi Bhav Desk &amp; Fair Price Calculator</h1>
    <p>Dual ₹/kg and ₹/Quintal valuation built around Bihta farm-gate realities, MSP protection, and middleman-free savings.</p>
  </div>
</section>

<section class="section">
  <div class="container">
    <!-- Photo Crop Selector Strip -->
    <div class="bhav-crop-strip">
      <?php foreach ($cropNames as $cn):
        $cImg = $cropMeta[$cn]['img'] ?? 'assets/images/crop-wheat.jpg';
        $chipUrl = 'ai-price.php?' . http_build_query([
            'crop_name' => $cn,
            'region' => $region,
            'grade' => $grade,
            'supply_level' => $supplyLevel,
            'quantity_kg' => $quantityKg,
            'is_organic' => $isOrganic,
        ]);
      ?>
        <a class="bhav-crop-card <?php echo strcasecmp($cropName, $cn) === 0 ? 'active' : ''; ?>" href="<?php echo e($chipUrl); ?>">
          <img src="<?php echo e($cImg); ?>" alt="<?php echo e($cn); ?>" />
          <span><?php echo e($cn); ?></span>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="desk-grid">
      <!-- Left: Tactile Harvest Lot Form -->
      <form method="get" action="ai-price.php" class="ledger-panel form-grid" id="bhavForm">
        <div class="field full-span">
          <h3 style="margin:0 0 2px;color:var(--emerald-900);">1. Enter Your Harvest Details</h3>
          <p style="margin:0;color:var(--ink-600);font-size:0.86rem;">Adjust lot parameters below — prices update both per kg and per quintal (100 kg).</p>
        </div>

        <div class="field">
          <label>Crop (फसल)</label>
          <select class="select" name="crop_name" id="bhavCrop">
            <?php foreach ($cropNames as $cn): ?>
              <option value="<?php echo e($cn); ?>" <?php echo strcasecmp($cropName, $cn) === 0 ? 'selected' : ''; ?>><?php echo e($cn); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label>Market Belt</label>
          <select class="select" name="region" id="bhavRegion">
            <?php foreach (['Bihta, Bihar', 'Other'] as $r): ?>
              <option value="<?php echo e($r); ?>" <?php echo $region === $r ? 'selected' : ''; ?>><?php echo e($r); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label>Cleaning &amp; Grade</label>
          <select class="select" name="grade" id="bhavGrade">
            <option value="Grade A" <?php echo $grade === 'Grade A' ? 'selected' : ''; ?>>Grade A (Cleaned FAQ)</option>
            <option value="Export" <?php echo $grade === 'Export' ? 'selected' : ''; ?>>Sortex / Premium (+12%)</option>
            <option value="Grade B" <?php echo $grade === 'Grade B' ? 'selected' : ''; ?>>Field Run / Grade B (-8%)</option>
          </select>
        </div>

        <div class="field">
          <label>Local Arrival / Supply</label>
          <select class="select" name="supply_level" id="bhavSupply">
            <option value="normal" <?php echo $supplyLevel === 'normal' ? 'selected' : ''; ?>>Normal Arrivals (0%)</option>
            <option value="low" <?php echo $supplyLevel === 'low' ? 'selected' : ''; ?>>Tight Supply / High Demand (+8%)</option>
            <option value="high" <?php echo $supplyLevel === 'high' ? 'selected' : ''; ?>>Peak Harvest Surplus (-6%)</option>
          </select>
        </div>

        <div class="field full-span">
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <label>Lot Weight: <strong id="qtyReadout"><?php echo number_format($quantityKg, 0); ?> kg</strong> (<span id="qtlReadout"><?php echo number_format($quantityKg / 100, 2); ?></span> Quintals)</label>
          </div>
          <input class="range-slider" type="range" min="10" max="2000" step="10" id="qtySlider" value="<?php echo e($quantityKg); ?>" />
          <input type="hidden" name="quantity_kg" id="qtyHidden" value="<?php echo e($quantityKg); ?>" />
        </div>

        <div class="field full-span">
          <label class="check-pill">
            <input type="checkbox" name="is_organic" id="bhavOrganic" value="1" <?php echo $isOrganic ? 'checked' : ''; ?> />
            <span>Naturally Grown / Residue-Free (+14% direct premium)</span>
          </label>
        </div>

        <div class="full-span">
          <button class="btn btn-primary" type="submit" style="width:100%;">Update Bhav Parchi</button>
        </div>
      </form>

      <!-- Right: Authentic Mandi Bhav Parchi (Receipt Card) -->
      <div class="parchi-card">
        <div class="parchi-head">
          <div style="display:flex;align-items:center;gap:12px;">
            <img src="<?php echo e($activePhoto); ?>" alt="<?php echo e($estimate['crop_name']); ?>" style="width:60px;height:60px;border-radius:10px;object-fit:cover;border:1px solid #d7ccb2;" />
            <div>
              <div style="font-size:0.74rem;font-weight:800;color:var(--ink-600);text-transform:uppercase;">KisaanSetu · Bihta Bhav Parchi</div>
              <h2 style="margin:2px 0;font-size:1.25rem;color:var(--emerald-900);">
                <?php echo e($estimate['crop_name']); ?><?php echo $estimate['crop_name_hi'] ? ' (' . e($estimate['crop_name_hi']) . ')' : ''; ?>
              </h2>
              <span class="season-tag"><?php echo e($activeSeason); ?></span>
            </div>
          </div>
          <div class="parchi-stamp">MSP Protected</div>
        </div>

        <div class="parchi-rate-box">
          <div>
            <small>Direct Rate / kg</small>
            <strong id="pRateKg">₹<?php echo number_format($estimate['suggested_price'], 2); ?></strong>
          </div>
          <div>
            <small>Per Quintal (100 kg)</small>
            <strong id="pRateQtl">₹<?php echo number_format($estimate['suggested_price'] * 100, 0); ?></strong>
          </div>
        </div>

        <div class="parchi-rows">
          <div class="parchi-row">
            <span>Fair Negotiation Band</span>
            <strong id="pBand">₹<?php echo number_format($estimate['suggested_min'], 2); ?> – ₹<?php echo number_format($estimate['suggested_max'], 2); ?> / kg</strong>
          </div>
          <div class="parchi-row">
            <span>Govt MSP Floor</span>
            <strong>₹<?php echo number_format($estimate['msp_per_kg'], 2); ?>/kg (₹<?php echo number_format($estimate['msp_per_kg'] * 100, 0); ?>/qtl)</strong>
          </div>
          <div class="parchi-row">
            <span>Bihta Mandi Average</span>
            <strong>₹<?php echo number_format($estimate['mandi_avg_per_kg'], 2); ?>/kg</strong>
          </div>
          <div class="parchi-row">
            <span>Estimated Lot Payout (<span id="pQtyLbl"><?php echo number_format($quantityKg, 0); ?> kg</span>)</span>
            <strong id="pLotTotal" style="color:var(--emerald-800);font-size:1.05rem;">₹<?php echo number_format($estimate['estimated_total'], 2); ?></strong>
          </div>
          <div class="parchi-row">
            <span>Extra Over Traditional Mandi Net</span>
            <strong id="pExtra" style="color:#166534;">+₹<?php echo number_format(max(0, $estimate['farmer_extra_rs']), 0); ?></strong>
          </div>
        </div>

        <div style="display:flex;gap:10px;flex-wrap:wrap;">
          <a class="btn btn-primary" style="flex:1;" id="pPublishLink" href="dashboard.php?tab=sell&crop=<?php echo urlencode($estimate['crop_name']); ?>&price=<?php echo urlencode((string)$estimate['suggested_price']); ?>">List This Harvest Lot</a>
          <a class="btn btn-outline" href="compare.php?crop=<?php echo urlencode($estimate['crop_name']); ?>">Live Sellers</a>
        </div>
      </div>
    </div>

    <!-- Unique Feature 1: 3 Real Selling Scenarios -->
    <div class="scenario-grid">
      <div class="scenario-card">
        <div style="font-size:0.76rem;font-weight:800;color:var(--ink-600);text-transform:uppercase;">Option A · Local Mandi Sale</div>
        <h3 style="margin:4px 0 8px;color:var(--ink-900);">Sell Through Middleman</h3>
        <div style="font-size:1.45rem;font-weight:800;color:var(--ink-600);" id="scMandi">₹<?php echo number_format($scenMandi, 0); ?></div>
        <p style="margin:6px 0 0;font-size:0.84rem;color:var(--ink-600);">After ~16% mandi commission, weighing, and handling deductions (₹<?php echo number_format($estimate['traditional_farmer_price'], 2); ?>/kg net).</p>
      </div>

      <div class="scenario-card recommended">
        <div style="font-size:0.76rem;font-weight:800;color:var(--emerald-800);text-transform:uppercase;">Option B · KisaanSetu Direct</div>
        <h3 style="margin:4px 0 8px;color:var(--emerald-900);">Sell Direct as Configured</h3>
        <div style="font-size:1.45rem;font-weight:800;color:var(--emerald-900);" id="scDirect">₹<?php echo number_format($scenDirect, 0); ?></div>
        <p style="margin:6px 0 0;font-size:0.84rem;color:var(--emerald-800);">Zero brokerage cut — farmer gains <strong id="scGain">+₹<?php echo number_format(max(0, $scenDirect - $scenMandi), 0); ?></strong> extra on this lot.</p>
      </div>

      <div class="scenario-card">
        <div style="font-size:0.76rem;font-weight:800;color:#9a5b00;text-transform:uppercase;">Option C · Value-Add Target</div>
        <h3 style="margin:4px 0 8px;color:var(--emerald-900);">Cleaned Sortex + Organic</h3>
        <div style="font-size:1.45rem;font-weight:800;color:#b86e00;" id="scExport">₹<?php echo number_format($scenGradedTotal, 0); ?></div>
        <p style="margin:6px 0 0;font-size:0.84rem;color:var(--ink-600);">Potential realization at ₹<?php echo number_format($scenExport['suggested_price'], 2); ?>/kg when cleaned &amp; residue-free.</p>
      </div>
    </div>

    <!-- Unique Feature 2: Where Every ₹100 Goes -->
    <div class="rupee-split-box">
      <h3 style="margin:0 0 4px;color:var(--emerald-900);">Where Every ₹100 Paid by a Buyer Goes</h3>
      <p style="margin:0 0 16px;color:var(--ink-600);font-size:0.88rem;">Comparing consumer rupee distribution for <?php echo e($estimate['crop_name']); ?> (Urban Retail ₹<?php echo number_format($estimate['retail_avg_per_kg'], 2); ?>/kg).</p>

      <div style="font-size:0.84rem;font-weight:700;color:var(--ink-600);">Traditional Supply Chain</div>
      <div class="split-bar">
        <div class="split-seg" style="width:<?php echo $tradFarmerPct; ?>%;background:#475569;">Farmer ₹<?php echo $tradFarmerPct; ?></div>
        <div class="split-seg" style="width:<?php echo $tradBrokerPct; ?>%;background:#d97706;">Broker ₹<?php echo $tradBrokerPct; ?></div>
        <div class="split-seg" style="width:<?php echo $tradTransportPct; ?>%;background:#94a3b8;">Loss/Transit ₹<?php echo $tradTransportPct; ?></div>
        <div class="split-seg" style="width:<?php echo $tradRetailPct; ?>%;background:#dc2626;">Retail ₹<?php echo $tradRetailPct; ?></div>
      </div>

      <div style="font-size:0.84rem;font-weight:700;color:var(--emerald-900);margin-top:14px;">KisaanSetu Direct Model</div>
      <div class="split-bar">
        <div class="split-seg" style="width:<?php echo $ksFarmerPct; ?>%;background:#143625;">Farmer Receives ₹<?php echo $ksFarmerPct; ?> (Direct)</div>
        <div class="split-seg" style="width:<?php echo $ksSavedPct; ?>%;background:#22a055;">Buyer Saves ₹<?php echo $ksSavedPct; ?></div>
      </div>
    </div>

    <!-- Bihta Seasonal Bhav Ledger -->
    <div class="panel" style="margin-top:24px;">
      <div class="section-head" style="margin-bottom:14px;">
        <div>
          <h3 style="margin:0;color:var(--emerald-900);">Bihta Crop Bhav Reference Ledger</h3>
          <p style="margin:2px 0 0;font-size:0.86rem;">Dual per-kg and per-quintal reference benchmarks across seasonal crops.</p>
        </div>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Crop &amp; Season</th>
              <th>Govt MSP</th>
              <th>Bihta Mandi Avg</th>
              <th>Suggested Direct Rate</th>
              <th>Per Quintal (100 kg)</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($benchmarks as $b):
              $rowAi = round((float)$b['mandi_avg_per_kg'] * (float)$b['bihar_factor'], 2);
              $rowAi = max(round((float)$b['msp_per_kg'] * 1.02, 2), $rowAi);
              $season = $cropMeta[$b['crop_name']]['season'] ?? 'Seasonal';
            ?>
              <tr>
                <td>
                  <strong><?php echo e($b['crop_name']); ?></strong> <small style="color:var(--ink-600);">(<?php echo e($b['crop_name_hi']); ?>)</small><br>
                  <span class="season-tag"><?php echo e($season); ?></span>
                </td>
                <td>₹<?php echo number_format((float)$b['msp_per_kg'], 2); ?>/kg</td>
                <td>₹<?php echo number_format((float)$b['mandi_avg_per_kg'], 2); ?>/kg</td>
                <td><strong style="color:var(--emerald-800);">₹<?php echo number_format($rowAi, 2); ?>/kg</strong></td>
                <td><strong>₹<?php echo number_format($rowAi * 100, 0); ?></strong></td>
                <td><a class="btn btn-outline btn-sm" href="ai-price.php?crop_name=<?php echo urlencode($b['crop_name']); ?>">Calculate</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<script>
(function () {
  var slider = document.getElementById('qtySlider');
  var hidden = document.getElementById('qtyHidden');
  var qtyReadout = document.getElementById('qtyReadout');
  var qtlReadout = document.getElementById('qtlReadout');
  var pQtyLbl = document.getElementById('pQtyLbl');
  var pLotTotal = document.getElementById('pLotTotal');
  var pExtra = document.getElementById('pExtra');
  var scMandi = document.getElementById('scMandi');
  var scDirect = document.getElementById('scDirect');
  var scGain = document.getElementById('scGain');
  var scExport = document.getElementById('scExport');
  if (!slider) return;

  var unitDirect = <?php echo json_encode((float)$estimate['suggested_price']); ?>;
  var unitMandi = <?php echo json_encode((float)$estimate['traditional_farmer_price']); ?>;
  var unitExport = <?php echo json_encode((float)$scenExport['suggested_price']); ?>;

  slider.addEventListener('input', function () {
    var q = Number(this.value || 100);
    hidden.value = q;
    qtyReadout.textContent = q.toLocaleString('en-IN') + ' kg';
    if (qtlReadout) qtlReadout.textContent = (q / 100).toFixed(2);
    pQtyLbl.textContent = q.toLocaleString('en-IN') + ' kg';
    var directTot = unitDirect * q;
    var mandiTot = unitMandi * q;
    var exportTot = unitExport * q;
    var extra = Math.max(0, directTot - mandiTot);
    pLotTotal.textContent = '₹' + directTot.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    pExtra.textContent = '+₹' + Math.round(extra).toLocaleString('en-IN');
    scMandi.textContent = '₹' + Math.round(mandiTot).toLocaleString('en-IN');
    scDirect.textContent = '₹' + Math.round(directTot).toLocaleString('en-IN');
    scGain.textContent = '+₹' + Math.round(extra).toLocaleString('en-IN');
    scExport.textContent = '₹' + Math.round(exportTot).toLocaleString('en-IN');
  });
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
