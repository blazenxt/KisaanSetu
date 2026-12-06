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
