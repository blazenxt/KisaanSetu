<?php
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../db.php';

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function safe_next_url(string $raw, string $default = 'dashboard.php'): string
{
    $clean = ltrim(trim($raw), '/');
    if ($clean !== '' && preg_match('/^[a-zA-Z0-9_-]+\.php(\?[a-zA-Z0-9_=&%+. -]*)?$/', $clean)) {
        return $clean;
    }
    return $default;
}

function utf8_initials(string $name): string
{
    $clean = trim($name);
    if ($clean === '') {
        return 'KS';
    }
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($clean, 0, 2, 'UTF-8'), 'UTF-8');
    }
    return strtoupper(substr($clean, 0, 2));
}

function format_location(string $region, string $district = ''): string
{
    $r = trim($region);
    $d = trim($district);
    if ($d === '') {
        return $r;
    }
    if ($r === '') {
        return $d;
    }
    if (stripos($r, 'Bihta') !== false && stripos($d, 'Bihta') !== false) {
        return $d . ', Bihar';
    }
    return $r . ' (' . $d . ')';
}

function handle_language_switch(): void
{
    if (isset($_GET['set_lang']) && in_array($_GET['set_lang'], ['en', 'hi'], true)) {
        $_SESSION['lang'] = $_GET['set_lang'];
        setcookie('ks_lang', $_GET['set_lang'], time() + 86400 * 90, '/');
        $params = $_GET;
        unset($params['set_lang']);
        $base = basename($_SERVER['PHP_SELF'] ?? 'index.php');
        $qs = http_build_query($params);
        redirect($qs ? ($base . '?' . $qs) : $base);
    }
}

function current_lang(): string
{
    if (!empty($_SESSION['lang']) && in_array($_SESSION['lang'], ['en', 'hi'], true)) {
        return $_SESSION['lang'];
    }
    if (!empty($_COOKIE['ks_lang']) && in_array($_COOKIE['ks_lang'], ['en', 'hi'], true)) {
        return $_COOKIE['ks_lang'];
    }
    return 'en';
}

function t(string $key): string
{
    static $dict = [
        'en' => [
            'brand_sub' => 'Bihta Farm-to-Buyer Initiative',
            'nav_home' => 'Home',
            'nav_market' => 'Marketplace',
            'nav_compare' => 'Price Compare',
            'nav_ai' => 'AI Price Assistant',
            'nav_farmers' => 'Farmers',
            'nav_dashboard' => 'Dashboard',
            'sign_in' => 'Sign In',
            'register' => 'Get Started',
            'sign_out' => 'Sign Out',
            'hero_badge' => 'Upcoming Pilot Initiative · Bihta, Bihar',
            'hero_title' => 'Fair Prices for Farmers. Fresh Harvest for Buyers.',
            'hero_desc' => 'KisaanSetu is a proposed direct farm-to-buyer initiative launching its pilot in Bihta, Bihar — empowering local farmers with AI-guided Mandi benchmarks, transparent price comparison, and direct order tracking.',
            'explore_market' => 'Explore Marketplace',
            'open_ai' => 'AI Price Calculator',
            'verified_farmers' => 'Pilot Farmer Profiles',
            'active_lots' => 'Sample Crop Lots',
            'orders_fulfilled' => 'Demo Orders',
            'featured_title' => 'Bihta Regional Harvest Showcase',
            'featured_sub' => 'Illustrative farm-gate crop lots demonstrating quality grading, organic tags, and transparent pricing.',
            'view_all_crops' => 'View All Crops',
            'how_title' => 'Built for Transparent Agricultural Trade',
            'how_sub' => 'Designed so every step from harvest pricing to farm-gate dispatch works without middlemen margins.',
            'market_title' => 'Bihta Farm Marketplace',
            'market_sub' => 'Browse Bihta, Bihar farm-gate produce listings. Filter by crop category, organic status, or price.',
            'compare_title' => 'Cross-Seller Price Comparison',
            'compare_sub' => 'Compare direct farmer quotes side by side against Government MSP, Mandi average, and urban retail prices.',
            'ai_title' => 'AI Price Assistant & Fair Value Calculator',
            'ai_sub' => 'Rule-based pricing guidance balancing MSP protection, Bihta local mandi rates, quality grade, and harvest volume.',
            'farmers_title' => 'Bihta Farmer & Collective Profiles',
            'farmers_sub' => 'Pilot grower profiles representing local farming communities in and around Bihta, Bihar.',
            'footer_tagline' => 'An agricultural initiative preparing to connect Bihta farmers directly with buyers.',
        ],
        'hi' => [
            'brand_sub' => 'बिहटा किसान-से-खरीदार पहल',
            'nav_home' => 'होम',
            'nav_market' => 'बाज़ार',
            'nav_compare' => 'मूल्य तुलना',
            'nav_ai' => 'AI मूल्य सहायक',
            'nav_farmers' => 'किसान',
            'nav_dashboard' => 'डैशबोर्ड',
            'sign_in' => 'लॉग इन',
            'register' => 'जुड़ें',
            'sign_out' => 'लॉग आउट',
            'hero_badge' => 'आगामी पायलट पहल · बिहटा, बिहार',
            'hero_title' => 'किसानों को सही दाम, खरीदारों को ताज़ी उपज।',
            'hero_desc' => 'किसानसेतु बिहटा, बिहार में शुरू होने वाली एक प्रस्तावित सीधी कृषि पहल है — जो स्थानीय किसानों को AI-आधारित मंडी दरों, पारदर्शी मूल्य तुलना और सीधी ऑर्डर ट्रैकिंग से जोड़ती है।',
            'explore_market' => 'बाज़ार देखें',
            'open_ai' => 'AI मूल्य कैलकुलेटर',
            'verified_farmers' => 'पायलट किसान प्रोफ़ाइल',
            'active_lots' => 'नमूना फसल लॉट',
            'orders_fulfilled' => 'डेमो ऑर्डर',
            'featured_title' => 'बिहटा क्षेत्रीय उपज प्रदर्शनी',
            'featured_sub' => 'गुणवत्ता ग्रेड, जैविक पहचान और पारदर्शी दाम दिखाने वाले किसान लॉट।',
            'view_all_crops' => 'सभी फसलें देखें',
            'how_title' => 'पारदर्शी कृषि व्यापार के लिए निर्मित',
            'how_sub' => 'फसल मूल्य निर्धारण से लेकर डिलीवरी तक हर चरण बिना बिचौलियों के।',
            'market_title' => 'बिहटा कृषि बाज़ार',
            'market_sub' => 'बिहटा, बिहार की ताज़ी उपज देखें, श्रेणी या जैविक स्थिति के अनुसार फ़िल्टर करें।',
            'compare_title' => 'विक्रेता मूल्य तुलना',
            'compare_sub' => 'सरकारी MSP, मंडी औसत और खुदरा बाज़ार की तुलना में किसानों के सीधे दाम देखें।',
            'ai_title' => 'AI मूल्य सहायक एवं उचित मूल्य कैलकुलेटर',
            'ai_sub' => 'MSP सुरक्षा, बिहटा मंडी दर, गुणवत्ता ग्रेड और आपूर्ति के आधार पर स्मार्ट मूल्य सुझाव।',
            'farmers_title' => 'बिहटा किसान एवं उत्पादक प्रोफ़ाइल',
            'farmers_sub' => 'बिहटा, बिहार के स्थानीय किसान समुदायों का प्रतिनिधित्व करने वाले पायलट प्रोफ़ाइल।',
            'footer_tagline' => 'बिहटा के किसानों को सीधे खरीदारों से जोड़ने की एक प्रस्तावित कृषि पहल।',
        ],
    ];
    $lang = current_lang();
    return $dict[$lang][$key] ?? $dict['en'][$key] ?? $key;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '" />';
}

function verify_csrf(): void
{
    $posted = (string)($_POST['csrf_token'] ?? '');
    if ($posted === '' || !hash_equals(csrf_token(), $posted)) {
        set_flash('error', 'Security verification expired. Please submit the form again.');
        $fallback = basename($_SERVER['PHP_SELF'] ?? 'index.php');
        redirect($fallback);
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function consume_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function current_user(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, full_name, email, phone, role, region, district, farm_name, farm_size, bio, is_verified, created_at FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    $user['id'] = (int)$user['id'];
    $user['is_verified'] = (int)$user['is_verified'];
    return $user;
}

function require_login(PDO $pdo, array $roles = []): array
{
    $user = current_user($pdo);
    if (!$user) {
        set_flash('error', 'Please sign in to continue.');
        $next = safe_next_url((string)($_SERVER['REQUEST_URI'] ?? 'dashboard.php'));
        redirect('login.php?next=' . urlencode($next));
    }
    if (!empty($roles) && !in_array($user['role'], $roles, true)) {
        set_flash('error', 'You do not have permission to access that section.');
        redirect('dashboard.php');
    }
    return $user;
}

function crop_image_src(string $imageUrl, string $category = 'Grains'): string
{
    $clean = trim($imageUrl);
    if ($clean !== '' && (strpos($clean, 'uploads/') === 0 || strpos($clean, 'assets/images/') === 0)) {
        if (file_exists(__DIR__ . '/../' . $clean)) {
            return $clean;
        }
    }

    $presetMap = [
        'crop-wheat' => 'assets/images/crop-wheat.jpg',
        'crop-paddy' => 'assets/images/crop-paddy.jpg',
        'crop-maize' => 'assets/images/crop-maize.jpg',
        'crop-mustard' => 'assets/images/crop-mustard.jpg',
        'crop-tomato' => 'assets/images/crop-tomato.jpg',
        'crop-potato' => 'assets/images/crop-potato.jpg',
        'crop-onion' => 'assets/images/crop-onion.jpg',
        'crop-pulses' => 'assets/images/crop-pulses.jpg',
    ];
    if (isset($presetMap[$clean]) && file_exists(__DIR__ . '/../' . $presetMap[$clean])) {
        return $presetMap[$clean];
    }

    $catFallback = [
        'Grains' => 'assets/images/crop-wheat.jpg',
        'Vegetables' => 'assets/images/crop-tomato.jpg',
        'Oilseeds' => 'assets/images/crop-mustard.jpg',
        'Pulses' => 'assets/images/crop-pulses.jpg',
    ];
    $candidate = $catFallback[$category] ?? 'assets/images/crop-wheat.jpg';
    if (file_exists(__DIR__ . '/../' . $candidate)) {
        return $candidate;
    }
    return 'assets/images/hero-farmer.jpg';
}

function calculate_ai_price(PDO $pdo, string $cropName, string $region, string $grade, int $isOrganic, string $supplyLevel, float $quantityKg): array
{
    $stmt = $pdo->prepare('SELECT * FROM market_benchmarks WHERE LOWER(crop_name) = LOWER(?) LIMIT 1');
    $stmt->execute([trim($cropName)]);
    $bench = $stmt->fetch();

    if (!$bench) {
        $msp = 25.00;
        $mandi = 32.00;
        $retail = 45.00;
        $haryanaFactor = 1.03;
        $biharFactor = 0.96;
        $matched = false;
    } else {
        $msp = (float)$bench['msp_per_kg'];
        $mandi = (float)$bench['mandi_avg_per_kg'];
        $retail = (float)$bench['retail_avg_per_kg'];
        $haryanaFactor = (float)$bench['haryana_factor'];
        $biharFactor = (float)$bench['bihar_factor'];
        $matched = true;
    }

    $regionFactor = 1.00;
    if (stripos($region, 'Haryana') !== false) {
        $regionFactor = $haryanaFactor;
    } elseif (stripos($region, 'Bihar') !== false || stripos($region, 'Bihta') !== false) {
        $regionFactor = $biharFactor;
    }

    $gradeFactor = 1.00;
    if ($grade === 'Export' || $grade === 'Premium') {
        $gradeFactor = 1.12;
    } elseif ($grade === 'Grade B' || $grade === 'Standard') {
        $gradeFactor = 0.92;
    }

    $organicBonus = $isOrganic ? 1.14 : 1.00;

    $supplyFactor = 1.00;
    if ($supplyLevel === 'low') {
        $supplyFactor = 1.08;
    } elseif ($supplyLevel === 'high') {
        $supplyFactor = 0.94;
    }

    $bulkDiscount = 1.00;
    if ($quantityKg >= 500) {
        $bulkDiscount = 0.95;
    } elseif ($quantityKg >= 100) {
        $bulkDiscount = 0.97;
    }

    $baseSuggested = $mandi * $regionFactor * $gradeFactor * $organicBonus * $supplyFactor * $bulkDiscount;
    $minFair = max($msp * 1.02, $baseSuggested * 0.94);
    $suggested = max($minFair, round($baseSuggested, 2));
    $maxFair = round($suggested * 1.07, 2);

    $buyerSavingsPct = $retail > 0 ? max(0, round((($retail - $suggested) / $retail) * 100, 1)) : 0;
    $farmerGainPct = $msp > 0 ? round((($suggested - $msp) / $msp) * 100, 1) : 0;
    $qty = max(1, $quantityKg);
    $traditionalFarmerPrice = round($mandi * 0.84, 2); // typical net after 16% mandi/commission/weighing deductions
    $farmerExtraRs = round(($suggested - $traditionalFarmerPrice) * $qty, 2);
    $buyerSavedRs = round(max(0, $retail - $suggested) * $qty, 2);

    return [
        'crop_name' => $bench ? $bench['crop_name'] : $cropName,
        'crop_name_hi' => $bench ? $bench['crop_name_hi'] : '',
        'category' => $bench ? $bench['category'] : 'Grains',
        'benchmark_matched' => $matched,
        'msp_per_kg' => round($msp, 2),
        'mandi_avg_per_kg' => round($mandi, 2),
        'retail_avg_per_kg' => round($retail, 2),
        'traditional_farmer_price' => $traditionalFarmerPrice,
        'region_factor' => $regionFactor,
        'grade_factor' => $gradeFactor,
        'organic_factor' => $organicBonus,
        'supply_factor' => $supplyFactor,
        'bulk_factor' => $bulkDiscount,
        'msp_floor_applied' => ($suggested <= round($msp * 1.02, 2)),
        'suggested_min' => round($minFair, 2),
        'suggested_price' => round($suggested, 2),
        'suggested_max' => round($maxFair, 2),
        'estimated_total' => round($suggested * $qty, 2),
        'farmer_extra_rs' => $farmerExtraRs,
        'buyer_saved_rs' => $buyerSavedRs,
        'buyer_savings_pct' => $buyerSavingsPct,
        'farmer_gain_over_msp_pct' => $farmerGainPct,
    ];
}

function build_lang_url(string $targetLang): string
{
    $params = $_GET;
    $params['set_lang'] = $targetLang;
    $path = basename($_SERVER['PHP_SELF'] ?? 'index.php');
    return $path . '?' . http_build_query($params);
}

handle_language_switch();
