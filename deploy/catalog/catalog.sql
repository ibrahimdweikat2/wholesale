-- AMANA: every category, every brand and one product of each category, from the local database (18 December 2026).
--
-- Run it on the server, in /var/www/wholesale:
--   sudo mysql --defaults-file=/etc/amana-mysql.cnf amana < deploy/catalog/catalog.sql
--   sudo cp -rn deploy/catalog/images/. /var/www/amana/shared/storage/app/public/
--   sudo chown -R amana:amana /var/www/amana/shared/storage/app/public
--
-- It only adds what is missing: a category or brand is known by its slug, a product by its item number. What is already
-- there does not change, so it can run again. All or nothing: after an error, nothing is added.

SET NAMES utf8mb4;
START TRANSACTION;

-- ------------------------------------------------------------ categories
INSERT INTO categories (`parent_id`, `name`, `slug`, `tile_color`, `cover_path`, `summary`, `show_on_home`, `is_active`, `sort`, `dozen_mode`, `created_at`, `updated_at`)
SELECT NULL, 'Lip gloss', 'lip-gloss', 'peach', 'products/design/mx4102.jpg', 'MX488, MX4102, MX471 and more', 1, 1, 0, 'whole', UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'lip-gloss');
INSERT INTO categories (`parent_id`, `name`, `slug`, `tile_color`, `cover_path`, `summary`, `show_on_home`, `is_active`, `sort`, `dozen_mode`, `created_at`, `updated_at`)
SELECT NULL, 'Lip oil', 'lip-oil', 'mint', 'products/design/emilie.jpg', 'emilie', 1, 1, 1, 'whole', UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'lip-oil');
INSERT INTO categories (`parent_id`, `name`, `slug`, `tile_color`, `cover_path`, `summary`, `show_on_home`, `is_active`, `sort`, `dozen_mode`, `created_at`, `updated_at`)
SELECT NULL, 'Hair beads', 'hair-beads', 'sky', 'products/design/b486.jpg', '9, 12 and 18 mm, jelly and wood', 1, 1, 2, 'whole', UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'hair-beads');
INSERT INTO categories (`parent_id`, `name`, `slug`, `tile_color`, `cover_path`, `summary`, `show_on_home`, `is_active`, `sort`, `dozen_mode`, `created_at`, `updated_at`)
SELECT NULL, 'Perfume', 'perfume', 'butter', 'products/design/afnan.png', 'Afnan and Kayali', 1, 1, 3, 'off', UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'perfume');
INSERT INTO categories (`parent_id`, `name`, `slug`, `tile_color`, `cover_path`, `summary`, `show_on_home`, `is_active`, `sort`, `dozen_mode`, `created_at`, `updated_at`)
SELECT NULL, 'Lashes', 'lashes', 'blush', 'categories/w4AZkzSr28Pl9SXbUTqPjP6bvBZeojuqWhVrbTkm.jpg', 'Cluster lash kits', 1, 1, 4, 'off', UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'lashes');
INSERT INTO categories (`parent_id`, `name`, `slug`, `tile_color`, `cover_path`, `summary`, `show_on_home`, `is_active`, `sort`, `dozen_mode`, `created_at`, `updated_at`)
SELECT NULL, 'Toys', 'toys', 'sky', 'categories/xVXcPuq1R3YLjxT0dFtub3Z4XYs24XwuHYKYDMNK.jpg', 'Kids walkie-talkies', 1, 1, 5, 'off', UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'toys');
INSERT INTO categories (`parent_id`, `name`, `slug`, `tile_color`, `cover_path`, `summary`, `show_on_home`, `is_active`, `sort`, `dozen_mode`, `created_at`, `updated_at`)
SELECT NULL, 'Hair tools', 'hair-tools', 'sage', 'categories/GBVOIAtcGK8EV7OZ7NfVYrQXfflZ43gcNHI18zMD.jpg', 'Mist spray bottles', 1, 1, 6, 'off', UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'hair-tools');

-- ------------------------------------------------------------ brands
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'A&W Accessories', 'aw-accessories', NULL, NULL, 'China', 'Hair beads for braids and locs.', 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'aw-accessories');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'Lattafa', 'lattafa', NULL, NULL, 'United Arab Emirates', 'Perfume house from Dubai.', 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'lattafa');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'Rasasi', 'rasasi', NULL, NULL, 'United Arab Emirates', 'Perfume house from Dubai.', 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'rasasi');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'Armaf', 'armaf', NULL, NULL, 'United Arab Emirates', 'Perfume house from Dubai, by Sterling Parfums.', 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'armaf');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'Afnan', 'afnan', NULL, NULL, 'United Arab Emirates', 'Perfume house from Dubai.', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'afnan');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'Kayali', 'kayali', NULL, NULL, 'United States', 'Fragrance brand founded by Mona Kattan.', 1, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'kayali');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'Muxi Lumina', 'muxi-lumina', NULL, NULL, 'China', 'Keychain lip gloss displays.', 1, 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'muxi-lumina');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'Muxi Beauty', 'muxi-beauty', NULL, NULL, 'China', 'Lip gloss with charms and straps.', 1, 4, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'muxi-beauty');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'SarahHoo', 'sarahhoo', NULL, NULL, 'China', 'Shimmer lip gloss with plush keychains.', 1, 5, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'sarahhoo');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'QIAO XI beauty', 'qiao-xi-beauty', NULL, NULL, 'China', 'Plush keychain lip gloss.', 1, 6, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'qiao-xi-beauty');
INSERT INTO brands (`name`, `slug`, `logo_path`, `website`, `origin_country`, `about`, `show_in_strip`, `sort`, `created_at`, `updated_at`)
SELECT 'emilie', 'emilie', NULL, NULL, 'China', 'Keychain lip oils.', 1, 7, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM brands WHERE slug = 'emilie');

-- ------------------------------------------------------------ one product of each category

-- Bow and pearl keychain lip gloss (lip-gloss)
INSERT INTO products (`brand_id`, `category_id`, `name`, `slug`, `item_number`, `description`, `base_unit`, `status`, `ground_only`, `new_until`, `low_stock_threshold`, `variant_label`, `specs`, `packaging`, `scent_notes`, `best_seller_sort`, `published_at`, `created_at`, `updated_at`)
SELECT (SELECT id FROM brands WHERE slug = 'muxi-lumina'), (SELECT id FROM categories WHERE slug = 'lip-gloss'), 'Bow and pearl keychain lip gloss', 'bow-and-pearl-keychain-lip-gloss-mx488', 'MX488', 'Bow and pearl keychain lip gloss. Sold as a ready-to-shelve display of 12 with keychain charms.', 'piece', 'active', 0, NULL, 240, 'pink', '{"finish":"pink","contents":"12 pieces per display"}', '{"display":"Counter display box of 12","barcode":"UPC on every piece","sold_by":"The dozen, 12 pieces"}', NULL, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE item_number = 'MX488' OR slug = 'bow-and-pearl-keychain-lip-gloss-mx488');
SET @added = ROW_COUNT(), @product = LAST_INSERT_ID();
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'single', 'Dozen', 12, 2400, 1, 1, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'display', 'Display of 12', 12, 2400, 1, 1, 0, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'carton', 'Carton of 60 displays', 720, 144000, 1, 1, 0, 0, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Default', NULL, 2880, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/design/mx488.jpg', 'Bow and pearl keychain lip gloss', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;

-- Bunny keychain lip oil (lip-oil)
INSERT INTO products (`brand_id`, `category_id`, `name`, `slug`, `item_number`, `description`, `base_unit`, `status`, `ground_only`, `new_until`, `low_stock_threshold`, `variant_label`, `specs`, `packaging`, `scent_notes`, `best_seller_sort`, `published_at`, `created_at`, `updated_at`)
SELECT (SELECT id FROM brands WHERE slug = 'emilie'), (SELECT id FROM categories WHERE slug = 'lip-oil'), 'Bunny keychain lip oil', 'bunny-keychain-lip-oil-em-blo12', 'EM-BLO12', 'Bunny keychain lip oil in a pink display box, ready for the counter.', 'piece', 'active', 0, NULL, 240, 'waterproof', '{"finish":"Glossy, waterproof","contents":"12 pieces per display"}', '{"display":"Pink display box of 12","barcode":"UPC on every piece","sold_by":"The dozen, 12 pieces"}', NULL, 4, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE item_number = 'EM-BLO12' OR slug = 'bunny-keychain-lip-oil-em-blo12');
SET @added = ROW_COUNT(), @product = LAST_INSERT_ID();
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'single', 'Dozen', 12, 2400, 1, 1, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'display', 'Display box', 12, 2400, 1, 1, 0, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Default', NULL, 3480, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/design/emilie.jpg', 'Bunny keychain lip oil', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/design/hero.jpg', 'Bunny keychain lip oil', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;

-- Hair beads 9 mm value pack (hair-beads)
INSERT INTO products (`brand_id`, `category_id`, `name`, `slug`, `item_number`, `description`, `base_unit`, `status`, `ground_only`, `new_until`, `low_stock_threshold`, `variant_label`, `specs`, `packaging`, `scent_notes`, `best_seller_sort`, `published_at`, `created_at`, `updated_at`)
SELECT (SELECT id FROM brands WHERE slug = 'aw-accessories'), (SELECT id FROM categories WHERE slug = 'hair-beads'), 'Hair beads 9 mm value pack', 'hair-beads-9-mm-value-pack-321', '321', 'Hair beads 9 mm value pack for braids and locs, one color per pack. Hangs on a peg hook with a header card.', 'pack', 'active', 0, NULL, 300, '15 colors', '{"bead_size":"9 mm, round","material":"Acrylic","colors":"15, one color per pack","best_for":"Braids, locs and kids styles"}', '{"pack":"[pcs] beads in a bag with a header card","display":"Peg hook ready","barcode":"UPC on every pack","sold_by":"The dozen, 12 packs of one color"}', NULL, 3, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE item_number = '321' OR slug = 'hair-beads-9-mm-value-pack-321');
SET @added = ROW_COUNT(), @product = LAST_INSERT_ID();
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'single', 'Dozen', 12, 1200, 1, 1, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'carton', 'Carton of 144 packs', 144, 12960, 1, 1, 1, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Clear', '#EEF2F5', 456, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'White', '#FFFFFF', 420, 0, 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Black', '#1B1B1B', 420, 0, 1, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Pink', '#F7A8C4', 420, 0, 1, 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Hot pink', '#F2477E', 420, 0, 1, 4, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Red', '#C81E2B', 480, 0, 1, 5, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Orange', '#F28C28', 1200, 0, 1, 6, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Yellow', '#F6C445', 420, 0, 1, 7, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Lime', '#A8D94B', 480, 0, 1, 8, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Green', '#2E9E5B', 480, 0, 1, 9, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Turquoise', '#3CC6C0', 360, 0, 1, 10, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Blue', '#2F6FD6', 420, 0, 1, 11, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Purple', '#8E3DB8', 480, 0, 1, 12, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Gold', '#C9A13B', 720, 0, 1, 13, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Silver', '#B9BEC4', 480, 0, 1, 14, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/design/b321.jpg', 'Hair beads 9 mm value pack', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/design/b486.jpg', 'Hair beads 9 mm value pack', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/design/b313.jpg', 'Hair beads 9 mm value pack', 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;

-- Yara Eau de Parfum, 100 ml (perfume)
INSERT INTO products (`brand_id`, `category_id`, `name`, `slug`, `item_number`, `description`, `base_unit`, `status`, `ground_only`, `new_until`, `low_stock_threshold`, `variant_label`, `specs`, `packaging`, `scent_notes`, `best_seller_sort`, `published_at`, `created_at`, `updated_at`)
SELECT (SELECT id FROM brands WHERE slug = 'lattafa'), (SELECT id FROM categories WHERE slug = 'perfume'), 'Yara Eau de Parfum, 100 ml', 'yara-eau-de-parfum-100-ml-lt-yara-100', 'LT-YARA-100', 'Lattafa Yara, a sweet, creamy fragrance for women: orchid, heliotrope and tangerine over a gourmand heart of tropical fruits, with vanilla, musk and sandalwood. A glossy pink bottle with a silver flower cap. Every bottle ships in its own pink and white floral gift box, ready for the shelf.', 'bottle', 'active', 0, '2027-01-15', 24, 'Eau de Parfum · 100 ml', '{"concentration":"Eau de Parfum","size":"100 ml (3.4 fl oz)","for":"Women","scent":"Sweet, creamy, fruity, vanilla","top_notes":"Orchid, heliotrope, tangerine","heart_notes":"Gourmand accord, tropical fruits","base_notes":"Vanilla, musk, sandalwood"}', '{"bottle":"Glossy pink glass, silver flower cap","box":"Pink and white floral gift box"}', NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE item_number = 'LT-YARA-100' OR slug = 'yara-eau-de-parfum-100-ml-lt-yara-100');
SET @added = ROW_COUNT(), @product = LAST_INSERT_ID();
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'single', 'Bottle', 1, 2000, 1, 1, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'display', 'Display of 12', 12, 0, 1, 1, 0, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'carton', 'Carton of 24', 24, 50000, 1, 1, 0, 1, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Default', NULL, 240, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/25/TlUmaWp7cOe8N4tmmt4AAbeYgRx8ZJvyZNOjcxzm.jpg', 'Yara Eau de Parfum, 100 ml', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/25/wzi4TwEaemJjLeXo788zTd3Geo9wPdVtdG956uGn.jpg', 'Yara Eau de Parfum, 100 ml', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/25/pcuyefI5uMWVDHa018BCwj9PCQo1cazf4i6hNI0Z.jpg', 'Yara Eau de Parfum, 100 ml', 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/25/qrGRgMmng9oqMVBfC5b6U4fIRwusta2QziaElrUA.jpg', 'Yara Eau de Parfum, 100 ml', 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/25/5LdzB4zP4rXItTAKje3801N3Hacf0HLi3vIsRuoj.jpg', 'Yara Eau de Parfum, 100 ml', 4, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/25/MrPyUKBTIErXkwbs0aFJz69GCfLzYgBvwhm2yoP6.jpg', 'Yara Eau de Parfum, 100 ml', 5, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;

-- Cluster lash kit with bond and tools (lashes)
INSERT INTO products (`brand_id`, `category_id`, `name`, `slug`, `item_number`, `description`, `base_unit`, `status`, `ground_only`, `new_until`, `low_stock_threshold`, `variant_label`, `specs`, `packaging`, `scent_notes`, `best_seller_sort`, `published_at`, `created_at`, `updated_at`)
SELECT (SELECT id FROM brands WHERE slug = 'aw-accessories'), (SELECT id FROM categories WHERE slug = 'lashes'), 'Cluster lash kit with bond and tools', 'cluster-lash-kit-with-bond-and-tools-yt-8602', 'YT-8602', 'A full cluster lash set in one gift-style box: 12 rows of lash clusters from 10 to 16 mm, lash bond, remover, lash brush, eyelash curler and tweezers. The box has a clear front window and a hang hole, so it goes straight on a peg hook.', 'pack', 'active', 0, '2027-01-13', 30, '10 to 16 mm', '{"in_the_kit":"Cluster lashes, bond, remover, lash brush, eyelash curler, tweezers","lash_lengths":"10, 12, 14 and 16 mm","lash_rows":"12","made_in":"China"}', '{"box":"Pink gift-style box with a clear window","display":"Peg hook ready","on_the_back":"Step by step directions"}', NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE item_number = 'YT-8602' OR slug = 'cluster-lash-kit-with-bond-and-tools-yt-8602');
SET @added = ROW_COUNT(), @product = LAST_INSERT_ID();
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'single', 'Kit', 1, 800, 1, 1, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'display', 'Display of 12', 12, 0, 1, 1, 0, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'carton', 'Carton', 100, 0, 1, 1, 0, 0, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Default', NULL, 200, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/16/XkBMl7axjUalHY51DYBOuxxiXyx6MvkcfEhTf2Z2.jpg', 'Cluster lash kit with bond and tools', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/16/pZGUbAVCbVatGoIOXkZv6OsG8qAhpPwG8PR5dJv8.jpg', 'Cluster lash kit with bond and tools', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/16/fTGktqYyi3eVQxDtXKiHhDVzJydrkHsCXHQJzOBx.jpg', 'Cluster lash kit with bond and tools', 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/16/UyE4n5780diXUd38c1xPVrD05EwaTb79NodEWc5J.jpg', 'Cluster lash kit with bond and tools', 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/16/f4s078irJ0M75JTlZL3UAl7nz5PMXe8qWHAmUUbF.jpg', 'Cluster lash kit with bond and tools', 4, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/16/RHTa15moTZrk1cpnBzkXDECHUtteQgS2bYX1TK4N.jpg', 'Cluster lash kit with bond and tools', 5, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;

-- Kids walkie-talkie set with screen and camera (toys)
INSERT INTO products (`brand_id`, `category_id`, `name`, `slug`, `item_number`, `description`, `base_unit`, `status`, `ground_only`, `new_until`, `low_stock_threshold`, `variant_label`, `specs`, `packaging`, `scent_notes`, `best_seller_sort`, `published_at`, `created_at`, `updated_at`)
SELECT (SELECT id FROM brands WHERE slug = 'aw-accessories'), (SELECT id FROM categories WHERE slug = 'toys'), 'Kids walkie-talkie set with screen and camera', 'kids-walkie-talkie-set-with-screen-and-camera-aw-wt-2pk', 'AW-WT-2PK', 'A pair of kids walkie-talkies, one blue and one pink. Each has a color screen, a small camera on top, a speaker and side buttons in a rounded plastic body.', 'pack', 'active', 0, '2027-01-13', 10, 'Blue and pink, set of 2', '{"in_the_set":"2 walkie-talkies","colors":"One blue, one pink","on_each":"Color screen, camera, speaker, side buttons"}', '[]', NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE item_number = 'AW-WT-2PK' OR slug = 'kids-walkie-talkie-set-with-screen-and-camera-aw-wt-2pk');
SET @added = ROW_COUNT(), @product = LAST_INSERT_ID();
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'single', 'Set of 2', 1, 500, 1, 1, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'display', 'Display of 12', 12, 0, 1, 1, 0, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'carton', 'Carton', 100, 0, 1, 1, 0, 0, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Default', NULL, 200, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/18/tKTb8zAHhIxbPl37F4asZknO8AlQCzFh89paN5jK.jpg', 'Kids walkie-talkie set with screen and camera', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/18/0By8P61dMmjvJkZWjUWsG4x2hQiSSEAugvdn41RA.jpg', 'Kids walkie-talkie set with screen and camera', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/18/76aE2Z92AR5aIECTyPA5LbfbkMpnME9hyEkVyY2l.jpg', 'Kids walkie-talkie set with screen and camera', 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/18/hSJP6zuSYt9eaDXLlZ35ABO0OyV23W1C45L9eu2O.jpg', 'Kids walkie-talkie set with screen and camera', 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/18/N0944mUD0yHKAiyBlB647if0H9BhGvoEw93qyumW.jpg', 'Kids walkie-talkie set with screen and camera', 4, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/18/eXaDP5X9AtGbI8hwbR0sp7fsSYC693brgLddZPHP.jpg', 'Kids walkie-talkie set with screen and camera', 5, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;

-- Mist spray bottle for hair (hair-tools)
INSERT INTO products (`brand_id`, `category_id`, `name`, `slug`, `item_number`, `description`, `base_unit`, `status`, `ground_only`, `new_until`, `low_stock_threshold`, `variant_label`, `specs`, `packaging`, `scent_notes`, `best_seller_sort`, `published_at`, `created_at`, `updated_at`)
SELECT (SELECT id FROM brands WHERE slug = 'aw-accessories'), (SELECT id FROM categories WHERE slug = 'hair-tools'), 'Mist spray bottle for hair', 'mist-spray-bottle-for-hair-aw-mist', 'AW-MIST', 'A trigger spray bottle that sprays a fine mist, for wetting and refreshing hair at the salon chair or at home, and for plants. Comes in four colors: black, clear and pink see-through bottles, and solid white.', 'piece', 'active', 0, '2027-01-14', 20, '4 colors', '{"colors":"Black, clear, white and pink","bottle":"See-through in black, clear and pink; solid in white","use":"Wetting and refreshing hair, plants"}', '[]', NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE item_number = 'AW-MIST' OR slug = 'mist-spray-bottle-for-hair-aw-mist');
SET @added = ROW_COUNT(), @product = LAST_INSERT_ID();
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'single', 'Bottle', 1, 100, 1, 1, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'display', 'Display of 12', 12, 0, 1, 1, 0, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO selling_units (`product_id`, `type`, `label`, `base_qty`, `price_cents`, `order_step`, `min_qty`, `one_variant_per_unit`, `is_enabled`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'carton', 'Carton', 100, 0, 1, 1, 0, 0, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Black', '#1B1B1B', 100, 0, 1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Clear', '#EEF2F5', 100, 0, 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'White', '#FFFFFF', 100, 0, 1, 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_variants (`product_id`, `name`, `hex`, `stock_on_hand`, `stock_reserved`, `is_active`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'Pink', '#F7A8C4', 100, 0, 1, 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/19/VFjceLDRzvxEmXwqfJuJpWBOLIR9BRryc2n31JNS.jpg', 'Mist spray bottle for hair', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/19/5zuYhJHP46c7BkWJNRfAaYyx2DrJZWNDYgsTM98G.jpg', 'Mist spray bottle for hair', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/19/DR97QmrYHFzel9RypLbwMBuWxDFY2J4jhBqPwnNv.jpg', 'Mist spray bottle for hair', 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/19/x7KTSiA0kc5Xeg4d9uTDP85yRbBie9Hqp1IaEv7k.jpg', 'Mist spray bottle for hair', 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/19/L3rc4nGJrkBMY2Q0fMrlfxVWVNlY5z94EcxA9vwy.jpg', 'Mist spray bottle for hair', 4, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;
INSERT INTO product_media (`product_id`, `path`, `alt`, `sort`, `created_at`, `updated_at`)
SELECT @product, 'products/19/FNKkCQ6SCXrLopwB5u7uqdQ4QbMNHUXKxhck1GWS.jpg', 'Mist spray bottle for hair', 5, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL WHERE @added = 1;

COMMIT;

SELECT (SELECT COUNT(*) FROM categories) AS categories, (SELECT COUNT(*) FROM brands) AS brands, (SELECT COUNT(*) FROM products) AS products;
