# NOVA Banner Configurator — Technical Overview

## 1. Application Architecture

```text
NOVA-BANNER-CONFIGURATOR/
├── config/
│   ├── config.php                  # App constants, paths, INCHES_TO_METERS, DB defaults
│   └── database.php                # PDO singleton (ERRMODE_EXCEPTION, native prepares)
├── database/
│   ├── schema.sql                  # MySQL schema (8 InnoDB tables)
│   ├── seed.sql                    # Default settings, materials, finishing options
│   └── create_admin.php            # CLI-only admin account creation
├── src/
│   ├── Auth.php                    # Admin login, session regeneration, route/API guards
│   ├── Csrf.php                    # Session cookie setup & constant-time CSRF validation
│   ├── FileUploader.php            # Extension, size, Fileinfo MIME & traversal guards
│   ├── JsonResponse.php            # JSON emitter, 405 method guard, JSON body parser
│   ├── LoginRateLimiter.php        # File-backed rate limiter (LOCK_EX / LOCK_SH)
│   ├── OrderService.php            # Transactional order orchestration & rollback cleanup
│   ├── PricingEngine.php           # Authoritative server-side quote calculation
│   ├── ValidationException.php     # Structured 422 field-error exception
│   └── Repositories/               # PDO repositories (Admin, Dashboard, Finishing, Idempotency, Material, Order, Settings)
├── public/
│   ├── index.php                   # Customer configurator storefront
│   ├── api/                        # JSON endpoints (config.php, calculate.php, orders.php)
│   ├── admin/                      # Protected admin pages + download-file.php
│   └── assets/                     # CSS, JS, and local product/swatch images
├── storage/
│   ├── uploads/                    # Non-public uploaded artwork (.htaccess protected)
│   └── rate_limits/                # Rate-limit buckets (.htaccess protected)
└── tests/                          # 8 automated PHP/HTTP/MySQL test suites
```

## 2. Database Schema & Relationships

- **`settings`**: Key-value store (`setting_key` UNIQUE, `setting_value`, `setting_type`, `description`).
- **`materials`**: Banner substrates (`slug` UNIQUE, `price_per_sqm`, `min_price`, `is_active`, `sort_order`).
- **`finishing_options`**: Finishing upgrades (`code` UNIQUE, `pricing_type` ENUM `flat|per_linear_m|per_sqm`, `price_value`, `is_active`, `sort_order`).
- **`orders`**: Customer orders (`order_number` UNIQUE, `external_order_ref`, customer contact fields, inch/metric dimensions, `quantity`, `material_id` FK `ON DELETE RESTRICT`, material & price snapshots, `status` ENUM `pending|confirmed|in_production|completed|cancelled`).
- **`order_finishing_options`**: Junction table (`order_id` FK `ON DELETE CASCADE`, `finishing_option_id` FK `ON DELETE RESTRICT`) storing `option_name_snapshot`, `pricing_type_snapshot`, `price_value_snapshot`, `unit_calculated_fee`, `total_calculated_fee`.
- **`order_files`**: Uploaded artwork metadata (`order_id` FK `ON DELETE CASCADE`, `original_name`, `stored_name`, `mime_type`, `file_size`, `storage_path`).
- **`order_idempotency`**: Durable idempotency locks (`idempotency_key` UNIQUE, `payload_hash CHAR(64)`, `order_id` FK `ON DELETE CASCADE`, `status` ENUM `processing|completed`).
- **`admin_users`**: Admin accounts (`username` UNIQUE, `email` UNIQUE, `password_hash`, `is_active`, `last_login_at`).

## 3. API Endpoints

| Endpoint | Method | Purpose | Auth / Protection |
| :--- | :--- | :--- | :--- |
| `public/api/config.php` | `GET` | Returns `csrf_token`, public `settings`, active `materials`, active `finishing_options` | `405` on non-GET |
| `public/api/calculate.php` | `POST` | Validates inputs and returns authoritative quote JSON | `405` on non-POST, `422` on validation |
| `public/api/orders.php` | `POST` | Validates customer + config, uploads artwork, persists order atomically | `413` size check, CSRF `403`, DB idempotency (`200`/`409`), `422`, `201` |

## 4. Pricing Calculation Logic (`PricingEngine::calculate`)

1. Validates `width_inches`, `height_inches`, `quantity` against DB `settings`.
2. Validates `material_id` and `finishing_ids` against active DB records.
3. Converts inches to meters (`INCHES_TO_METERS = 0.0254`):
   - `area_sqm = width_m * height_m`
   - `perimeter_m = 2 * (width_m + height_m)`
4. `unit_material_price = round(max(area_sqm * price_per_sqm, min_price), 2)`
5. For each finishing option:
   - `flat`: `round(price_value, 2)`
   - `per_linear_m`: `round(perimeter_m * price_value, 2)`
   - `per_sqm`: `round(area_sqm * price_value, 2)`
6. `unit_price = round(unit_material_price + unit_finishing_price, 2)`
7. `total_price = round(unit_price * quantity, 2)`

## 5. Order Submission & Idempotency

- `orders.php` checks `CONTENT_LENGTH` against `post_max_size` (`413`) before parsing.
- Validates CSRF token (`403`) and `idempotency_key` (`400`).
- `IdempotencyRepository::acquire()` inserts `(idempotency_key, payload_hash, 'processing')` under `UNIQUE KEY uk_idempotency_key`:
  - Same key + different `payload_hash` → `409 Conflict`.
  - Same key + `completed` → reconstructs confirmation via `OrderRepository::findConfirmationById()` (`200`, `idempotent: true`).
  - Validation or server failure releases the `'processing'` lock.
- `OrderService::submitOrder()` executes `PricingEngine::calculate()`, `FileUploader::upload()`, and `OrderRepository::createOrder()` inside `OrderRepository::runInTransaction()`, deleting any moved file on rollback.

## 6. Upload Security (`FileUploader`)

- Enforces DB `max_upload_mb` and `allowed_upload_extensions` (`pdf`, `png`, `jpg`, `jpeg`).
- Rejects double-extension tricks (`FORBIDDEN_INNER_EXTENSIONS`).
- Verifies actual file content via `finfo(FILEINFO_MIME_TYPE)` mapped against `ALLOWED_UPLOAD_MIMES`.
- Stores files outside `public/` in `storage/uploads/` using `bin2hex(random_bytes(16)) . '.' . $safeExt` and `realpath()` containment.
- `public/admin/download-file.php` requires `Auth::requireLogin()`, validates `realpath()` containment inside `UPLOAD_PATH`, and forces `Content-Disposition: attachment` + `X-Content-Type-Options: nosniff`.

## 7. Authentication & Authorization (`Auth`)

- Passwords hashed with `password_hash(..., PASSWORD_DEFAULT)` and verified with `password_verify()`.
- `session_regenerate_id(true)` on login; cookies configured with `HttpOnly`, `SameSite=Lax`, and conditional `Secure`.
- `LoginRateLimiter` limits failed attempts (`5` per `15` min per IP+identifier) using `flock(LOCK_EX)` / `flock(LOCK_SH)`.
- `Auth::requireLogin()` (HTML `302`) and `Auth::requireApiLogin()` (JSON `401`) revalidate `admin_users.is_active` every 60 seconds.
