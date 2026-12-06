<div align="center">
  <img src="assets/images/kisaansetu-logo.svg" alt="KisaanSetu Logo" width="84" height="84" />
  <h1>KisaanSetu — Bihta Direct Farm-to-Buyer Agricultural Marketplace</h1>
  <p><strong>Fair Prices for Farmers. Fresh Harvest for Buyers.</strong><br/>An upcoming direct farm-to-buyer agricultural commerce &amp; Mandi Bhav intelligence platform piloting in <strong>Bihta, Bihar (India)</strong>.</p>

  <p>
    <a href="https://quicknum.blazenxt.in"><img src="https://img.shields.io/badge/Live%20Demo-quicknum.blazenxt.in-143625?style=for-the-badge" alt="Live Demo" /></a>
    <img src="https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3" />
    <img src="https://img.shields.io/badge/MySQL-InnoDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL" />
    <img src="https://img.shields.io/badge/Architecture-Pure%20MPA-276747?style=for-the-badge" alt="Pure MPA" />
    <img src="https://img.shields.io/badge/Language-English%20%7C%20%E0%A4%B9%E0%A4%BF%E0%A4%A8%E0%A5%8D%E0%A4%A6%E0%A5%80-e29d21?style=for-the-badge" alt="Bilingual EN HI" />
  </p>
</div>

<p align="center">
  <img src="assets/images/hero-farmer.jpg" alt="KisaanSetu Farmer Platform Preview" width="760" />
</p>

---

## Overview

**KisaanSetu** is a pure Multi-Page Application (MPA) built with **PHP 8**, **MySQL (PDO)**, **HTML5**, and **CSS3** designed to eliminate middlemen margins in agricultural trade. Starting with its Phase 1 pilot model in **Bihta, Bihar**, the platform connects farmers and Farmer Producer Organizations (FPOs) directly with buyers using MSP-protected pricing intelligence, cross-seller comparison, and transactional order tracking.

**Live Platform:** [https://quicknum.blazenxt.in](https://quicknum.blazenxt.in)

---

## Key Features

- **Farm Marketplace (`marketplace.php`):** Searchable and filterable catalog (`GET` parameters) across grains, vegetables, oilseeds, and pulses with real crop photography, grade badges, and organic certification tags.
- **Bihta Mandi Bhav Desk & Fair Price Calculator (`ai-price.php`):**
  - Dual **`₹/kg`** and **`₹/Quintal (100 kg)`** valuation with authentic **Bihta Bhav Parchi** receipt card.
  - Interactive live weight slider (`10 kg` – `2,000 kg`), **Rabi / Kharif / Zaid** crop seasonality tags, and **102% Government MSP floor protection**.
  - **3 Selling Scenarios** (Local Mandi Net vs KisaanSetu Direct vs Sortex/Organic Target) and **"Where Every ₹100 Goes"** consumer rupee split visualization.
- **Cross-Seller Price Comparison (`compare.php`):** Side-by-side farmer pricing benchmarked against Govt MSP, Mandi average, and urban retail rates.
- **Direct Crop Ordering & Transaction Locking (`product.php`):** Transactional order placement (`SELECT ... FOR UPDATE` on MySQL) that atomically deducts available stock and restores stock upon cancellation.
- **Role-Based Workspaces (`dashboard.php`):**
  - **Farmers:** Publish new harvest lots (with secure image upload), inline edit price and stock, and update order fulfillment statuses (`Pending` → `Accepted` → `In Transit` → `Completed`).
  - **Buyers:** Track placed orders, cancel pending orders with automatic stock restoration, and manage delivery profiles.
  - **Operations Admin:** Platform GMV analytics and farmer KYC verification management.
- **Bilingual Experience (English & हिन्दी):** Instant cookie/session-persisted English and Hindi language switching across pages.
- **Full Technical SEO:** Dynamic `<meta>` tags, canonical URLs, Open Graph & Twitter Cards, Schema.org JSON-LD (`WebSite`, `BreadcrumbList`, `Product`), `robots.txt`, `sitemap.xml`, `sitemap.xml.php`, and `manifest.webmanifest`.

---

## Architecture (Pure MPA)

```text
KisaanSetu/
├── index.php              # Home landing page, live Mandi ticker & Bihta showcase
├── marketplace.php        # Searchable & filterable crop catalog
├── product.php            # Crop detail, benchmarks & transactional direct ordering
├── compare.php            # Cross-seller price comparison vs MSP & retail
├── ai-price.php           # Bihta Mandi Bhav Desk & fair price calculator
├── farmers.php            # Bihta farmer & collective directory
├── login.php              # CSRF-protected user sign-in
├── register.php           # Buyer & Farmer account registration
├── logout.php             # Session termination
├── dashboard.php          # Role-based Farmer, Buyer & Admin workspace
├── db.php                 # PDO MySQL / SQLite connection & schema bootstrapper
├── config.example.php     # Configuration template
├── schema.sql             # MySQL InnoDB database schema
├── setup.php              # Admin-locked database configuration wizard
├── robots.txt             # Search engine crawler directives
├── sitemap.xml            # XML sitemap for public routes & products
├── sitemap.xml.php        # Dynamic XML sitemap generator
├── manifest.webmanifest   # Web app manifest
├── style.css              # Responsive design system & animations
├── includes/
│   ├── core.php           # Translations, CSRF, auth, pricing engine & helpers
│   ├── header.php         # Shared SEO <head> & responsive navbar
│   └── footer.php         # Footer & scroll-reveal observer
└── assets/images/         # Brand SVG logo & crop photography
```

---

## Quick Start (Local or Shared Hosting)

1. Clone the repository:
   ```bash
   git clone https://github.com/blazenxt/KisaanSetu.git
   cd KisaanSetu
   ```
2. Copy `config.example.php` to `config.php`:
   ```bash
   cp config.example.php config.php
   ```
   - Out of the box (`DB_DRIVER = 'auto'`), KisaanSetu runs automatically using SQLite (`data/kisaansetu.sqlite`) if MySQL credentials are empty.
   - For **MySQL**, fill `DB_NAME`, `DB_USER`, and `DB_PASS` in `config.php` (or import `schema.sql` and visit `setup.php`).
3. Serve with PHP 8.x (`php -S localhost:8000`) or deploy to Apache / OpenLiteSpeed (CyberPanel).

---

## Evaluation Demo Accounts

All sample accounts use password: **`kisaan123`**

| Role | Email | Location |
|---|---|---|
| Farmer 1 | `mahendra@kisaansetu.in` | Amhara, Bihta, Bihar |
| Farmer 2 | `suresh@kisaansetu.in` | Katesar, Bihta, Bihar |
| Farmer 3 (FPO) | `sunita@kisaansetu.in` | Purushottampur, Bihta, Bihar |
| Buyer | `buyer@kisaansetu.in` | Bihta Market, Bihar |
| Operations Admin | `admin@kisaansetu.in` | Bihta, Bihar |
