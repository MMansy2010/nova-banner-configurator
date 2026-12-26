# NOVA Banner Configurator — Admin Guide

This guide explains how store administrators manage orders, materials, finishing options, and configurator settings in the NOVA Admin Panel (`public/admin/`).

---

## 1. Admin Login & Logout
- Navigate to `/admin/login.php` (e.g., `http://localhost/NOVA-BANNER-CONFIGURATOR/public/admin/login.php` or `http://127.0.0.1:8080/admin/login.php`).
- Sign in with the username or email and password created via `php database/create_admin.php`.
- Failed login attempts are rate-limited (5 failures per 15-minute window).
- To sign out, click **Sign Out** in the top header (uses a CSRF-protected `POST` request).

## 2. Theme Switching (Light / Dark Mode)
- Click the **moon/sun icon** in the top header (or on the login card) to switch between **Light Mode** and **Dark Mode**.
- Your preference is saved in `localStorage` (`nova_admin_theme`) and persists across all admin pages (`index.php`, `orders.php`, `materials.php`, `finishings.php`, `settings.php`, `login.php`).

## 3. Dashboard (`public/admin/index.php`)
- Displays live KPIs calculated directly from MySQL:
  - **Total Orders**
  - **Pending Orders** (`pending`)
  - **In Progress** (`confirmed` + `in_production`)
  - **Completed** (`completed`)
  - **Total Revenue** (excludes `cancelled` orders)
- Displays the 10 most recent orders.

## 4. Managing Orders & Statuses (`public/admin/orders.php`)
- **Search & Filter:** Search by order number (`NV-...`) or customer name, filter by status, and navigate paginated results (15 orders per page).
- **Order Details:** Click **View** on any order to see customer contact details, inch & metric dimensions, historical material/finishing snapshots, price breakdown, customer notes, and uploaded artwork files.
- **Status Transitions:** Use the **Update Status** form on the detail page. The system enforces valid workflow transitions:
  - `pending` → `confirmed`, `in_production`, or `cancelled`
  - `confirmed` → `in_production` or `cancelled`
  - `in_production` → `completed` or `cancelled`
  - `completed` and `cancelled` are terminal states.
- **Artwork Download:** Click **Download** next to an attached file (`download-file.php?id=...`). Downloads require an active admin session and stream with `Content-Disposition: attachment`.

## 5. Managing Materials (`public/admin/materials.php`)
- View all active and inactive materials.
- **Add / Edit:** Configure `Name`, `Slug`, `Price per m²`, `Minimum Price`, `Sort Order`, `Description`, and `Active` status.
- **Activate / Deactivate:** Soft-toggle materials without deleting historical order records. Inactive materials are immediately hidden from the customer storefront while existing orders retain their original snapshots.

## 6. Managing Finishing Options (`public/admin/finishings.php`)
- View all active and inactive finishing options.
- **Add / Edit:** Configure `Name`, `Code`, `Pricing Type` (`Flat Fee`, `Per Linear Meter`, `Per Square Meter`), `Rate / Fee`, `Sort Order`, `Description`, and `Active` status.
- **Activate / Deactivate:** Soft-toggle options safely without affecting past orders.

## 7. Store Settings (`public/admin/settings.php`)
- Update editable configurator limits and currency:
  - `min_width_inches`, `max_width_inches`
  - `min_height_inches`, `max_height_inches`
  - `min_quantity`, `max_quantity`
  - `currency_code` (3-letter ISO code), `currency_symbol`
- Security-sensitive upload settings (`max_upload_mb`, `allowed_upload_extensions`) are displayed **read-only** so they remain aligned with server `php.ini` and `FileUploader` MIME policies.
