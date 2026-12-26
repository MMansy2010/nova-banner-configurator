-- ============================================================================
-- NOVA Banner Configurator - Initial Seed Data
-- Note: Admin users are NOT seeded here to avoid plaintext passwords.
--       Run `php database/create_admin.php` to create the first admin user.
-- ============================================================================

USE `nova_banner_configurator`;

-- ----------------------------------------------------------------------------
-- Default Settings (dimension limits in inches, upload limits, currency)
-- ----------------------------------------------------------------------------
INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_type`, `description`) VALUES
    ('min_width_inches', '12', 'float', 'Minimum allowed banner width in inches'),
    ('max_width_inches', '600', 'float', 'Maximum allowed banner width in inches'),
    ('min_height_inches', '12', 'float', 'Minimum allowed banner height in inches'),
    ('max_height_inches', '240', 'float', 'Maximum allowed banner height in inches'),
    ('min_quantity', '1', 'int', 'Minimum order quantity per banner configuration'),
    ('max_quantity', '500', 'int', 'Maximum order quantity per banner configuration'),
    ('max_upload_mb', '25', 'int', 'Maximum artwork file upload size in megabytes'),
    ('allowed_upload_extensions', 'pdf,png,jpg,jpeg', 'string', 'Comma-separated list of allowed upload file extensions'),
    ('currency_code', 'USD', 'string', 'Three-letter ISO currency code'),
    ('currency_symbol', '$', 'string', 'Currency symbol displayed in UI')
ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`),
    `description` = VALUES(`description`);

-- ----------------------------------------------------------------------------
-- Default Materials (rates per square meter)
-- ----------------------------------------------------------------------------
INSERT INTO `materials` (`name`, `slug`, `description`, `price_per_sqm`, `min_price`, `is_active`, `sort_order`) VALUES
    ('13oz Frontlit Vinyl', '13oz-frontlit-vinyl', 'Standard indoor/outdoor scrim vinyl with smooth matte-satin finish and vibrant color reproduction.', 22.00, 15.00, 1, 1),
    ('18oz Heavy-Duty Vinyl', '18oz-heavy-duty-vinyl', 'Extra-thick reinforced vinyl engineered for long-term outdoor exposure and high-wind locations.', 32.00, 20.00, 1, 2),
    ('8oz Perforated Mesh Vinyl', '8oz-mesh-vinyl', 'Micro-perforated wind-through mesh ideal for fences, scaffolding, and breezy outdoor installations.', 26.50, 18.00, 1, 3),
    ('15oz Matte Blockout Vinyl', '15oz-matte-blockout', 'Opaque, glare-free blockout vinyl with a light-blocking layer for bright indoor or backlit-adjacent spaces.', 29.00, 18.00, 1, 4)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `price_per_sqm` = VALUES(`price_per_sqm`),
    `min_price` = VALUES(`min_price`),
    `sort_order` = VALUES(`sort_order`);

-- ----------------------------------------------------------------------------
-- Default Finishing Options (flat, per_linear_m, per_sqm)
-- ----------------------------------------------------------------------------
INSERT INTO `finishing_options` (`name`, `code`, `description`, `pricing_type`, `price_value`, `is_active`, `sort_order`) VALUES
    ('Hemmed Edges', 'hemmed_edges', 'Heat-welded reinforced perimeter hem on all four sides for added tear resistance.', 'per_linear_m', 2.50, 1, 1),
    ('Pole Pockets (Top & Bottom)', 'pole_pockets', '3-inch sewn/welded pockets along the top and bottom edges for pole mounting.', 'per_linear_m', 4.00, 1, 2),
    ('Brass Grommets', 'brass_grommets', 'Rust-resistant #2 brass grommets spaced every 24 inches around the perimeter.', 'flat', 8.00, 1, 3),
    ('UV Protective Lamination', 'uv_lamination', 'Clear protective laminate coating to resist scratches, moisture, and UV fading.', 'per_sqm', 6.50, 1, 4),
    ('Reinforced Corner Webbing', 'corner_webbing', 'Heavy-duty nylon webbing stitched into all four corners for high-tension rigging.', 'flat', 12.00, 1, 5)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `pricing_type` = VALUES(`pricing_type`),
    `price_value` = VALUES(`price_value`),
    `sort_order` = VALUES(`sort_order`);
