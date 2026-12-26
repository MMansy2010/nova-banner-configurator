# NOVA Banner Configurator

A full-stack **PHP 8 + MySQL** custom banner ordering configurator and admin management portal built for **NOVA Large-Format Print Studio**.

## Project Overview & Purpose

NOVA Banner Configurator provides a responsive, production-style e-commerce ordering experience where customers configure custom-sized vinyl or mesh banners, preview proportions live, attach print-ready artwork, and submit orders with instant server-verified pricing. An authenticated admin panel lets store administrators manage materials, pricing rates, finishing options, dimension/quantity limits, and customer orders without editing code.

## Main Features

- **Customer Storefront & Configurator (`public/index.php`)**
  - Custom banner width and height in **inches** with live proportional blueprint preview (`m²` area and `m` perimeter).
  - Dynamic materials (`price_per_sqm` + `min_price`), finishing options (`flat`, `per_linear_m`, `per_sqm`), and quantity controls loaded from MySQL via `GET /api/config.php`.
  - Real-time debounced server-verified quotes via `POST /api/calculate.php`.
  - Drag-and-drop artwork preflight and secure upload (`PDF`, `PNG`, `JPG`, `JPEG`, 25 MB configurable limit).
  - Customer details validation, CSRF protection, durable database-backed idempotency, atomic order persistence, and order confirmation view.
  - Independent Light/Dark mode toggle persisted in `localStorage`.

- **Admin Panel (`public/admin/`)**
  - Session-based authentication (`password_verify()`, `session_regenerate_id(true)`, `POST` CSRF logout, file-backed login rate limiting).
  - Real-time KPI Dashboard (`index.php`).
  - Order Management (`orders.php`) with search, status filtering, pagination, enforced workflow transitions, and authenticated artwork downloads (`download-file.php`).
  - Materials Management (`materials.php`) and Finishing Options Management (`finishings.php`) with soft activation/deactivation.
  - Store Settings (`settings.php`) with read-only lock on security-sensitive upload keys.
  - Independent Light/Dark mode toggle persisted in `localStorage`.

## Technology Stack

- **Backend:** PHP 8.0+ (strict types, PDO with native prepared statements)
- **Database:** MySQL / MariaDB (InnoDB, `utf8mb4_unicode_ci`)
- **Frontend:** HTML5, CSS3 (CSS custom properties for Light/Dark themes), Vanilla JavaScript (`fetch()`, `FormData`, `IntersectionObserver`)
- **Local Server:** XAMPP (Apache + MySQL + PHP) or PHP built-in development server

## System Requirements

- **XAMPP** (or Apache + MySQL/MariaDB + PHP 8.0+)
- Enabled PHP extensions (default in XAMPP): `pdo_mysql`, `fileinfo`, `curl`, `mbstring`

## Installation Instructions (XAMPP)

### 1. Place the Project
- For **Apache**: copy or symlink the project folder to `C:\xampp\htdocs\NOVA-BANNER-CONFIGURATOR` (or configure an Apache `Alias`).
- For **PHP built-in server**: keep the folder anywhere and run from the project root.

### 2. Import the Database
Start **MySQL** in the XAMPP Control Panel, then import the schema and initial seed data:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql
C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql
```

*(Alternatively, import `database/schema.sql` followed by `database/seed.sql` via phpMyAdmin at `http://localhost/phpmyadmin`.)*

### 3. Database Configuration
Default local settings in `config/config.php`:
- Host: `127.0.0.1`, Port: `3306`
- Database: `nova_banner_configurator`
- Username: `root`, Password: `""`

To override credentials without editing tracked files, create `config/config.local.php`:

```php
<?php
return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'dbname'   => 'nova_banner_configurator',
        'username' => 'your_db_user',
        'password' => 'your_db_password',
    ],
];
```

### 4. PHP Upload Configuration (`php.ini`)
To support the 25 MB artwork upload limit, verify in `C:\xampp\php\php.ini`:

```ini
upload_max_filesize = 32M
post_max_size = 40M
```

Restart Apache after modifying `php.ini`.

### 5. Create First Admin Account
No default admin credentials are stored in `seed.sql`. Create an admin user via the CLI-only setup script:

```powershell
C:\xampp\php\php.exe database\create_admin.php
```

Follow the interactive prompts (username, email, and a password of at least 10 characters).

## How to Run the Application

### Option A: XAMPP Apache
Start **Apache** and **MySQL** in the XAMPP Control Panel, then open:
- **Customer Storefront:** `http://localhost/NOVA-BANNER-CONFIGURATOR/public/`
- **Admin Login:** `http://localhost/NOVA-BANNER-CONFIGURATOR/public/admin/login.php`

### Option B: PHP Built-In Server
Run from the project root:

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public
```

- **Customer Storefront:** `http://127.0.0.1:8080/index.php`
- **Admin Login:** `http://127.0.0.1:8080/admin/login.php`

## How Pricing Works

1. Customers enter **width** and **height** in **inches**.
2. `PricingEngine` converts inches to meters (`1 in = 0.0254 m`) and computes exact **area (`m²`)** and **perimeter (`m`)**.
3. **Material cost** per banner = `max(area_sqm × price_per_sqm, min_price)`.
4. **Finishing fees** per banner:
   - `flat`: fixed fee per banner
   - `per_linear_m`: `perimeter_m × rate`
   - `per_sqm`: `area_sqm × rate`
5. **Unit price** = `unit_material_price + unit_finishing_price`, rounded to 2 decimal places.
6. **Total price** = `unit_price × quantity`.
7. Client-submitted prices are always ignored; `PricingEngine` is the sole authority and historical snapshots are stored on every order.

## How Artwork Uploads Work

- **Allowed formats:** `PDF`, `PNG`, `JPG`, `JPEG` (up to `25 MB` by default).
- **Preflight:** The frontend validates extension and file size before submission.
- **Server-side verification:** `FileUploader` checks extension, blocks double-extension tricks (e.g., `shell.php.jpg`), inspects file bytes with PHP `Fileinfo` (`FILEINFO_MIME_TYPE`), generates a 32-hex-character random filename, and stores files outside `public/` in `storage/uploads/` (protected by `.htaccess`).

## Security Measures

- Native PDO prepared statements (`ATTR_EMULATE_PREPARES => false`) across all repositories.
- HTML output escaping via `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- CSRF tokens validated on `POST /api/orders.php` and all admin `POST` actions.
- Durable database-backed idempotency (`order_idempotency` with `UNIQUE` key + SHA-256 payload hash).
- Admin session regeneration (`session_regenerate_id(true)`), `HttpOnly` + `SameSite=Lax` cookies, periodic `is_active` revalidation, and file-backed login rate limiting (`5` attempts / `15` min).
- Authenticated artwork downloads (`public/admin/download-file.php`) with `realpath()` containment inside `storage/uploads/` and `Content-Disposition: attachment`.

## Troubleshooting

- **404 on `http://localhost/NOVA-BANNER-CONFIGURATOR/public/`:** Ensure the project folder is inside `C:\xampp\htdocs\NOVA-BANNER-CONFIGURATOR` or use the PHP built-in server (`-t public`).
- **413 Payload Too Large or upload fails near 2–8 MB:** Increase `upload_max_filesize` and `post_max_size` in `C:\xampp\php\php.ini` and restart Apache.
- **Database connection failed:** Verify MySQL is running in XAMPP and `nova_banner_configurator` has been imported.
- **429 Too Many Requests on admin login:** Wait 15 minutes or clear the corresponding bucket in `storage/rate_limits/`.

## Documentation

- [Customer User Guide](docs/USER_GUIDE.md)
- [Admin Guide](docs/ADMIN_GUIDE.md)
- [Technical Overview](docs/TECHNICAL_OVERVIEW.md)
- [Screenshots Directory](docs/screenshots/README.md)
