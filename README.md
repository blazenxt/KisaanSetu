# KisaanSetu — Bihta Direct Farm-to-Buyer Initiative

A Multi-Page Application (MPA) showcase built with **PHP 8** and **MySQL** demonstrating the upcoming **KisaanSetu** direct agricultural marketplace pilot in **Bihta, Bihar**.

## Architecture (Pure MPA)
- `index.php` — Home landing page with live Mandi price strip, Bihta harvest showcase, and pilot initiative overview
- `marketplace.php` — Searchable and filterable catalog (`GET` filters by crop, category, organic, price sort)
- `product.php` — Dedicated crop detail, market price transparency, grower profile, and transactional direct ordering
- `compare.php` — Cross-seller price comparison against Govt MSP, Mandi average, and urban retail rates
- `ai-price.php` — AI Price Assistant & Fair Value Calculator
- `farmers.php` — Bihta pilot farmer & collective profiles directory
- `login.php` / `register.php` / `logout.php` — Session-based authentication with CSRF protection and password hashing
- `dashboard.php` — Role-aware workspace for Farmers, Buyers, and Pilot Operations Admin
- `includes/core.php`, `includes/header.php`, `includes/footer.php` — Shared layout, English/Hindi bilingual translation, and database helpers

## Quick Start
1. Copy `config.example.php` to `config.php` (defaults to `auto`, using SQLite out of the box or MySQL when configured).
2. Or configure MySQL credentials via `setup.php` / import `schema.sql`.
