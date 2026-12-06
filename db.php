<?php
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/config.php';

/**
 * Returns a configured PDO connection and initializes tables + initial catalog if empty.
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $driver = get_active_driver();

    if ($driver === 'mysql') {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            DB_HOST,
            DB_PORT,
            DB_NAME
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        ensure_schema_mysql($pdo);
    } else {
        $dataDir = dirname(SQLITE_PATH);
        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0755, true);
        }
        $pdo = new PDO('sqlite:' . SQLITE_PATH, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        ensure_schema_sqlite($pdo);
    }

    seed_initial_data($pdo);
    return $pdo;
}

function get_active_driver(): string
{
    if (DB_DRIVER === 'auto') {
        return (DB_NAME !== '' && DB_USER !== '') ? 'mysql' : 'sqlite';
    }
    return DB_DRIVER;
}

function ensure_schema_mysql(PDO $pdo): void
{
    $schemaPath = __DIR__ . '/schema.sql';
    $sql = file_exists($schemaPath) ? file_get_contents($schemaPath) : false;
    if ($sql === false) {
        $sql = "
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                full_name VARCHAR(120) NOT NULL,
                email VARCHAR(160) NOT NULL UNIQUE,
                phone VARCHAR(24) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM('farmer', 'buyer', 'admin') NOT NULL DEFAULT 'buyer',
                region VARCHAR(100) NOT NULL DEFAULT 'Bihta, Bihar',
                district VARCHAR(100) DEFAULT '',
                farm_name VARCHAR(140) DEFAULT '',
                farm_size VARCHAR(60) DEFAULT '',
                bio TEXT,
                is_verified TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            CREATE TABLE IF NOT EXISTS products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                farmer_id INT NOT NULL,
                crop_name VARCHAR(120) NOT NULL,
                crop_name_hi VARCHAR(120) DEFAULT '',
                category VARCHAR(60) NOT NULL,
                quantity_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
                min_order_kg DECIMAL(10,2) NOT NULL DEFAULT 5,
                price_per_kg DECIMAL(10,2) NOT NULL,
                grade VARCHAR(20) NOT NULL DEFAULT 'Grade A',
                is_organic TINYINT(1) NOT NULL DEFAULT 0,
                region VARCHAR(100) NOT NULL DEFAULT 'Bihta, Bihar',
                harvest_date DATE NULL,
                description TEXT,
                image_url VARCHAR(255) DEFAULT '',
                status ENUM('active', 'sold_out', 'paused') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (farmer_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            CREATE TABLE IF NOT EXISTS orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_code VARCHAR(32) NOT NULL UNIQUE,
                product_id INT NOT NULL,
                buyer_id INT NOT NULL,
                farmer_id INT NOT NULL,
                quantity_kg DECIMAL(10,2) NOT NULL,
                unit_price DECIMAL(10,2) NOT NULL,
                total_amount DECIMAL(12,2) NOT NULL,
                delivery_address TEXT NOT NULL,
                payment_method VARCHAR(40) NOT NULL DEFAULT 'UPI / Direct',
                notes TEXT,
                status ENUM('Pending', 'Accepted', 'In Transit', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
                FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (farmer_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            CREATE TABLE IF NOT EXISTS market_benchmarks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                crop_name VARCHAR(120) NOT NULL UNIQUE,
                crop_name_hi VARCHAR(120) NOT NULL,
                category VARCHAR(60) NOT NULL,
                msp_per_kg DECIMAL(10,2) NOT NULL,
                mandi_avg_per_kg DECIMAL(10,2) NOT NULL,
                retail_avg_per_kg DECIMAL(10,2) NOT NULL,
                haryana_factor DECIMAL(5,2) NOT NULL DEFAULT 1.02,
                bihar_factor DECIMAL(5,2) NOT NULL DEFAULT 0.97
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
    }
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if ($stmt !== '') {
            $pdo->exec($stmt);
        }
    }
}

function ensure_schema_sqlite(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            phone TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'buyer',
            region TEXT NOT NULL DEFAULT 'Bihta, Bihar',
            district TEXT DEFAULT '',
            farm_name TEXT DEFAULT '',
            farm_size TEXT DEFAULT '',
            bio TEXT DEFAULT '',
            is_verified INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            farmer_id INTEGER NOT NULL,
            crop_name TEXT NOT NULL,
            crop_name_hi TEXT DEFAULT '',
            category TEXT NOT NULL,
            quantity_kg REAL NOT NULL DEFAULT 0,
            min_order_kg REAL NOT NULL DEFAULT 5,
            price_per_kg REAL NOT NULL,
            grade TEXT NOT NULL DEFAULT 'Grade A',
            is_organic INTEGER NOT NULL DEFAULT 0,
            region TEXT NOT NULL DEFAULT 'Bihta, Bihar',
            harvest_date TEXT DEFAULT '',
            description TEXT DEFAULT '',
            image_url TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (farmer_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_code TEXT NOT NULL UNIQUE,
            product_id INTEGER NOT NULL,
            buyer_id INTEGER NOT NULL,
            farmer_id INTEGER NOT NULL,
            quantity_kg REAL NOT NULL,
            unit_price REAL NOT NULL,
            total_amount REAL NOT NULL,
            delivery_address TEXT NOT NULL,
            payment_method TEXT NOT NULL DEFAULT 'UPI / Direct',
            notes TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'Pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (farmer_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS market_benchmarks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            crop_name TEXT NOT NULL UNIQUE,
            crop_name_hi TEXT NOT NULL,
            category TEXT NOT NULL,
            msp_per_kg REAL NOT NULL,
            mandi_avg_per_kg REAL NOT NULL,
            retail_avg_per_kg REAL NOT NULL,
            haryana_factor REAL NOT NULL DEFAULT 1.02,
            bihar_factor REAL NOT NULL DEFAULT 0.97
        );
    ");
}

function seed_initial_data(PDO $pdo): void
{
    $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount > 0) {
        return;
    }

    $defaultHash = password_hash('kisaan123', PASSWORD_DEFAULT);

    $insertUser = $pdo->prepare('
        INSERT INTO users (full_name, email, phone, password_hash, role, region, district, farm_name, farm_size, bio, is_verified)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');

    $insertUser->execute([
        'Rajesh Verma',
        'admin@kisaansetu.in',
        '+91 98110 20400',
        $defaultHash,
        'admin',
        'Bihta, Bihar',
        'Bihta',
        'KisaanSetu Pilot Desk',
        '',
        'Initiative operations, pilot farmer onboarding, and quality verification in Bihta.',
        1,
    ]);

    $insertUser->execute([
        'Mahendra Singh',
        'mahendra@kisaansetu.in',
        '+91 98120 44510',
        $defaultHash,
        'farmer',
        'Bihta, Bihar',
        'Amhara, Bihta',
        'Amhara Krishi Farm',
        '9 Acres',
        'Pilot wheat, paddy, and onion grower in Amhara, Bihta adopting direct-to-buyer grading.',
        1,
    ]);
    $farmer1Id = (int)$pdo->lastInsertId();

    $insertUser->execute([
        'Suresh Prasad',
        'suresh@kisaansetu.in',
        '+91 94310 77821',
        $defaultHash,
        'farmer',
        'Bihta, Bihar',
        'Katesar, Bihta',
        'Sone Valley Organics',
        '8.5 Acres',
        'Growing residue-free vegetables, yellow maize, and Kufri potatoes in the Sone river belt, Bihta.',
        1,
    ]);
    $farmer2Id = (int)$pdo->lastInsertId();

    $insertUser->execute([
        'Sunita Devi',
        'sunita@kisaansetu.in',
        '+91 97280 31904',
        $defaultHash,
        'farmer',
        'Bihta, Bihar',
        'Purushottampur, Bihta',
        'Gramin Ekta FPO (Bihta)',
        '11 Acres',
        'Women-led farmer collective in Bihta preparing direct lots of pulses, mustard, and fresh tomatoes.',
        1,
    ]);
    $farmer3Id = (int)$pdo->lastInsertId();

    $insertUser->execute([
        'Ananya Sharma',
        'buyer@kisaansetu.in',
        '+91 99100 55219',
        $defaultHash,
        'buyer',
        'Bihta, Bihar',
        'Bihta Market',
        '',
        '',
        'Local retail and household buyer participating in the Bihta pilot showcase.',
        1,
    ]);
    $buyerId = (int)$pdo->lastInsertId();

    $benchmarks = [
        ['Sharbati Wheat', 'शरबती गेहूं', 'Grains', 22.75, 26.50, 34.00, 1.02, 0.97],
        ['Basmati Paddy (1121)', 'बासमती धान (1121)', 'Grains', 23.00, 38.00, 54.00, 1.05, 0.96],
        ['Yellow Maize', 'पीला मक्का', 'Grains', 20.90, 23.50, 31.00, 1.01, 0.95],
        ['Soybean', 'सोयाबीन', 'Oilseeds', 46.00, 49.50, 62.00, 1.03, 0.98],
        ['Mustard Seeds', 'सरसों', 'Oilseeds', 56.50, 60.00, 74.00, 1.04, 0.97],
        ['Desi Tomatoes', 'देसी टमाटर', 'Vegetables', 14.00, 24.00, 38.00, 1.04, 0.94],
        ['Red Onions', 'लाल प्याज', 'Vegetables', 18.00, 26.00, 39.00, 1.03, 0.96],
        ['Kufri Potatoes', 'कुफरी आलू', 'Vegetables', 12.00, 18.50, 28.00, 1.02, 0.92],
        ['Toor Dal (Arhar)', 'तूर दाल (अरहर)', 'Pulses', 70.00, 96.00, 128.00, 1.03, 0.98],
    ];

    $insertBench = $pdo->prepare('
        INSERT INTO market_benchmarks (crop_name, crop_name_hi, category, msp_per_kg, mandi_avg_per_kg, retail_avg_per_kg, haryana_factor, bihar_factor)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ');
    foreach ($benchmarks as $b) {
        $insertBench->execute($b);
    }

    $products = [
        [$farmer1Id, 'Sharbati Wheat', 'शरबती गेहूं', 'Grains', 1200, 25, 25.50, 'Grade A', 0, 'Bihta, Bihar', '2026-11-22', 'Sun-dried Amhara Sharbati wheat, machine-cleaned and packed in breathable 25kg/50kg jute sacks.', 'assets/images/crop-wheat.jpg'],
        [$farmer2Id, 'Sharbati Wheat', 'शरबती गेहूं', 'Grains', 800, 20, 24.20, 'Grade A', 1, 'Bihta, Bihar', '2026-11-25', 'Organically cultivated Bihta wheat with natural moisture balance and zero artificial polishing.', 'assets/images/crop-wheat.jpg'],
        [$farmer1Id, 'Basmati Paddy (1121)', 'बासमती धान (1121)', 'Grains', 950, 20, 36.00, 'Export', 0, 'Bihta, Bihar', '2026-11-18', 'Long-grain aromatic paddy from Amhara, Bihta, naturally aged for cooking quality.', 'assets/images/crop-paddy.jpg'],
        [$farmer2Id, 'Yellow Maize', 'पीला मक्का', 'Grains', 1500, 25, 22.00, 'Grade A', 0, 'Bihta, Bihar', '2026-11-29', 'Freshly shelled Bihta yellow maize suitable for stone mills, snacks, and poultry feed.', 'assets/images/crop-maize.jpg'],
        [$farmer3Id, 'Mustard Seeds', 'सरसों', 'Oilseeds', 600, 10, 58.00, 'Grade A', 1, 'Bihta, Bihar', '2026-11-15', 'High oil-yield black mustard seeds from Bihta collective, ideal for cold-pressed kachi ghani extraction.', 'assets/images/crop-mustard.jpg'],
        [$farmer2Id, 'Desi Tomatoes', 'देसी टमाटर', 'Vegetables', 420, 10, 21.00, 'Grade A', 1, 'Bihta, Bihar', '2026-12-05', 'Morning-harvested juicy desi tomatoes from Katesar, Bihta, naturally vine-ripened.', 'assets/images/crop-tomato.jpg'],
        [$farmer3Id, 'Desi Tomatoes', 'देसी टमाटर', 'Vegetables', 350, 10, 23.00, 'Grade A', 0, 'Bihta, Bihar', '2026-12-05', 'Firm Grade-A tomatoes graded and packed in ventilated 15kg harvest crates.', 'assets/images/crop-tomato.jpg'],
        [$farmer2Id, 'Kufri Potatoes', 'कुफरी आलू', 'Vegetables', 2000, 25, 16.50, 'Grade A', 0, 'Bihta, Bihar', '2026-12-01', 'Clean sorted Kufri Jyoti potatoes from the fertile Sone river belt in Bihta.', 'assets/images/crop-potato.jpg'],
        [$farmer3Id, 'Toor Dal (Arhar)', 'तूर दाल (अरहर)', 'Pulses', 500, 10, 92.00, 'Grade A', 1, 'Bihta, Bihar', '2026-11-10', 'Unpolished farm-milled arhar dal directly from Gramin Ekta FPO in Bihta.', 'assets/images/crop-pulses.jpg'],
        [$farmer1Id, 'Red Onions', 'लाल प्याज', 'Vegetables', 750, 15, 24.50, 'Grade A', 0, 'Bihta, Bihar', '2026-12-02', 'Well-cured medium-to-large red onions with firm skin and extended shelf life.', 'assets/images/crop-onion.jpg'],
    ];

    $insertProd = $pdo->prepare('
        INSERT INTO products (farmer_id, crop_name, crop_name_hi, category, quantity_kg, min_order_kg, price_per_kg, grade, is_organic, region, harvest_date, description, image_url)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $prodIds = [];
    foreach ($products as $p) {
        $insertProd->execute($p);
        $prodIds[] = (int)$pdo->lastInsertId();
    }

    $insertOrder = $pdo->prepare('
        INSERT INTO orders (order_code, product_id, buyer_id, farmer_id, quantity_kg, unit_price, total_amount, delivery_address, payment_method, notes, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $insertOrder->execute(['KS-2026-101', $prodIds[0], $buyerId, $farmer1Id, 50, 25.50, 1275.00, 'Amhara Main Road, Bihta, Bihar', 'UPI / Direct', 'Pack in 25kg jute sacks.', 'Accepted']);
    $insertOrder->execute(['KS-2026-102', $prodIds[5], $buyerId, $farmer2Id, 20, 21.00, 420.00, 'Bihta Station Road, Bihta, Bihar', 'Cash on Delivery', 'Morning pickup showcase.', 'Pending']);
    $insertOrder->execute(['KS-2026-103', $prodIds[4], $buyerId, $farmer3Id, 30, 58.00, 1740.00, 'Katesar Chowk, Bihta, Bihar', 'Bank Transfer', 'Pilot fulfillment sample.', 'Completed']);
}
