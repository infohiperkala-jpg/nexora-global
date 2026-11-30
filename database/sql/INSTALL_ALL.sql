-- NEXORA GLOBAL complete initial schema for MySQL 8.0+ / phpMyAdmin.
-- Import only into a NEW, EMPTY database. Do not combine with 001_core_schema.sql.
-- Migration records are included so Laravel will not attempt to recreate these tables.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE platform_settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key VARCHAR(120) NOT NULL,
    group_name VARCHAR(60) NOT NULL DEFAULT 'general',
    setting_value JSON NULL,
    value_type VARCHAR(20) NOT NULL DEFAULT 'string',
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY platform_settings_setting_key_unique (setting_key),
    KEY platform_settings_group_name_index (group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE migrations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    migration VARCHAR(255) NOT NULL,
    batch INT NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(160) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(32) NULL,
    email_verified_at TIMESTAMP NULL,
    password VARCHAR(255) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'active',
    remember_token VARCHAR(100) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY users_email_unique (email),
    UNIQUE KEY users_phone_unique (phone),
    KEY users_status_index (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE roles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(80) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY roles_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT user_roles_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT user_roles_role_fk FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vendor_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    business_name VARCHAR(180) NOT NULL,
    legal_name VARCHAR(180) NULL,
    country_code CHAR(2) NULL,
    verification_status VARCHAR(24) NOT NULL DEFAULT 'pending',
    verification_notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY vendor_profiles_user_id_unique (user_id),
    KEY vendor_profiles_verification_status_index (verification_status),
    CONSTRAINT vendor_profiles_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    vendor_profile_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    slug VARCHAR(190) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'pending',
    default_currency CHAR(3) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY stores_slug_unique (slug),
    KEY stores_status_index (status),
    CONSTRAINT stores_vendor_profile_fk FOREIGN KEY (vendor_profile_id) REFERENCES vendor_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_user_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    subject_type VARCHAR(100) NULL,
    subject_id BIGINT UNSIGNED NULL,
    metadata JSON NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY audit_logs_action_index (action),
    KEY audit_logs_created_at_index (created_at),
    KEY audit_logs_subject_index (subject_type, subject_id),
    CONSTRAINT audit_logs_actor_fk FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_id BIGINT UNSIGNED NULL,
    name VARCHAR(160) NOT NULL,
    slug VARCHAR(190) NOT NULL,
    description TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY categories_slug_unique (slug),
    KEY categories_status_index (status),
    KEY categories_parent_status_order_index (parent_id, status, sort_order),
    CONSTRAINT categories_parent_fk FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    store_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    name VARCHAR(190) NOT NULL,
    slug VARCHAR(210) NOT NULL,
    sku VARCHAR(100) NULL,
    product_type VARCHAR(24) NOT NULL DEFAULT 'physical',
    `condition` VARCHAR(24) NOT NULL DEFAULT 'new',
    short_description TEXT NULL,
    description LONGTEXT NULL,
    attributes JSON NULL,
    stock_quantity BIGINT UNSIGNED NOT NULL DEFAULT 0,
    track_inventory TINYINT(1) NOT NULL DEFAULT 1,
    status VARCHAR(24) NOT NULL DEFAULT 'draft',
    visibility VARCHAR(24) NOT NULL DEFAULT 'public',
    weight_kg DECIMAL(12,4) NULL,
    meta_title VARCHAR(190) NULL,
    meta_description VARCHAR(320) NULL,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY products_store_slug_unique (store_id, slug),
    UNIQUE KEY products_store_sku_unique (store_id, sku),
    KEY products_status_visibility_published_index (status, visibility, published_at),
    KEY products_category_status_index (category_id, status),
    CONSTRAINT products_store_fk FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
    CONSTRAINT products_category_fk FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_prices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    currency_code CHAR(3) NOT NULL,
    amount DECIMAL(20,6) NOT NULL,
    compare_at_amount DECIMAL(20,6) NULL,
    minimum_order_quantity DECIMAL(14,3) NOT NULL DEFAULT 1,
    quantity_step DECIMAL(14,3) NOT NULL DEFAULT 1,
    min_lead_time_days INT UNSIGNED NULL,
    max_lead_time_days INT UNSIGNED NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY product_prices_product_currency_unique (product_id, currency_code),
    KEY product_prices_currency_amount_index (currency_code, amount),
    CONSTRAINT product_prices_product_fk FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    disk VARCHAR(40) NOT NULL DEFAULT 'public',
    path VARCHAR(500) NOT NULL,
    alt_text VARCHAR(190) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY product_images_product_sort_index (product_id, sort_order),
    CONSTRAINT product_images_product_fk FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_translations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    locale VARCHAR(12) NOT NULL,
    name VARCHAR(190) NOT NULL,
    short_description TEXT NULL,
    description LONGTEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY product_translations_product_locale_unique (product_id, locale),
    CONSTRAINT product_translations_product_fk FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE category_translations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NOT NULL,
    locale VARCHAR(12) NOT NULL,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY category_translations_category_locale_unique (category_id, locale),
    CONSTRAINT category_translations_category_fk FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE category_attribute_definitions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(80) NOT NULL,
    label VARCHAR(160) NOT NULL,
    field_type VARCHAR(24) NOT NULL DEFAULT 'text',
    options JSON NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    is_filterable TINYINT(1) NOT NULL DEFAULT 0,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY category_attribute_definitions_category_code_unique (category_id, code),
    KEY cat_attr_visibility_order_idx (category_id, is_visible, sort_order),
    CONSTRAINT category_attribute_definitions_category_fk FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE platform_locales (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(12) NOT NULL,
    native_name VARCHAR(100) NOT NULL,
    english_name VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY platform_locales_code_unique (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE platform_currencies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code CHAR(3) NOT NULL,
    name VARCHAR(100) NOT NULL,
    symbol VARCHAR(12) NULL,
    decimal_places TINYINT UNSIGNED NOT NULL DEFAULT 2,
    manual_rate_to_base DECIMAL(24,12) NULL,
    rate_source VARCHAR(30) NOT NULL DEFAULT 'manual',
    rate_updated_at TIMESTAMP NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY platform_currencies_code_unique (code),
    KEY platform_currencies_active_order_idx (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cms_pages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 slug VARCHAR(190) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft',
 show_in_footer TINYINT(1) NOT NULL DEFAULT 0,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY cms_pages_slug_unique (slug),
 KEY cms_pages_status_index (status),
 CONSTRAINT cms_pages_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cms_page_translations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 page_id BIGINT UNSIGNED NOT NULL,
 locale VARCHAR(12) NOT NULL,
 title VARCHAR(190) NOT NULL,
 meta_title VARCHAR(190) NULL,
 meta_description VARCHAR(320) NULL,
 content_blocks JSON NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY cms_page_translation_unique (page_id, locale),
 CONSTRAINT cms_page_translation_page_fk FOREIGN KEY (page_id) REFERENCES cms_pages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cms_banners (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 placement VARCHAR(60) NOT NULL DEFAULT 'home.hero',
 image_path VARCHAR(500) NULL,
 target_url VARCHAR(1000) NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft',
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 starts_at TIMESTAMP NULL,
 ends_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY cms_banners_placement_index (placement),
 KEY cms_banners_status_index (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cms_banner_translations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 banner_id BIGINT UNSIGNED NOT NULL,
 locale VARCHAR(12) NOT NULL,
 title VARCHAR(190) NULL,
 subtitle VARCHAR(320) NULL,
 button_label VARCHAR(80) NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY cms_banner_translation_unique (banner_id, locale),
 CONSTRAINT cms_banner_translation_banner_fk FOREIGN KEY (banner_id) REFERENCES cms_banners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cms_menu_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 menu_location VARCHAR(60) NOT NULL DEFAULT 'header',
 parent_id BIGINT UNSIGNED NULL,
 label VARCHAR(120) NOT NULL,
 url VARCHAR(1000) NOT NULL,
 locale VARCHAR(12) NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY cms_menu_location_active_order_idx (menu_location, is_active, sort_order),
 CONSTRAINT cms_menu_parent_fk FOREIGN KEY (parent_id) REFERENCES cms_menu_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE media_assets (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 uploaded_by BIGINT UNSIGNED NULL,
 disk VARCHAR(40) NOT NULL DEFAULT 'public',
 path VARCHAR(500) NOT NULL,
 original_name VARCHAR(255) NULL,
 mime_type VARCHAR(100) NOT NULL,
 size_bytes BIGINT UNSIGNED NOT NULL,
 width INT UNSIGNED NULL,
 height INT UNSIGNED NULL,
 alt_text VARCHAR(190) NULL,
 collection VARCHAR(60) NOT NULL DEFAULT 'general',
 sha256 CHAR(64) NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY media_assets_path_unique (path),
 KEY media_assets_collection_index (collection),
 KEY media_assets_sha256_index (sha256),
 KEY media_assets_mime_created_index (mime_type, created_at),
 CONSTRAINT media_assets_uploader_fk FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE carts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'active',
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY carts_user_currency_status_unique (user_id, currency_code, status),
 KEY carts_user_status_index (user_id, status),
 CONSTRAINT carts_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cart_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 cart_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 product_price_id BIGINT UNSIGNED NOT NULL,
 quantity DECIMAL(14,3) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY cart_items_cart_price_unique (cart_id, product_price_id),
 KEY cart_items_product_index (product_id),
 CONSTRAINT cart_items_cart_fk FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
 CONSTRAINT cart_items_product_fk FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
 CONSTRAINT cart_items_price_fk FOREIGN KEY (product_price_id) REFERENCES product_prices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_number VARCHAR(40) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'pending_payment',
 subtotal DECIMAL(24,9) NOT NULL,
 shipping_total DECIMAL(20,6) NOT NULL DEFAULT 0,
 tax_total DECIMAL(20,6) NOT NULL DEFAULT 0,
 grand_total DECIMAL(24,9) NOT NULL,
 idempotency_key VARCHAR(64) NOT NULL,
 placed_at TIMESTAMP NULL,
 cancelled_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY orders_order_number_unique (order_number),
 UNIQUE KEY orders_user_idempotency_unique (user_id, idempotency_key),
 KEY orders_user_status_created_index (user_id, status, created_at),
 CONSTRAINT orders_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NULL,
 store_id BIGINT UNSIGNED NULL,
 product_name VARCHAR(190) NOT NULL,
 sku VARCHAR(100) NULL,
 quantity DECIMAL(14,3) NOT NULL,
 unit_price DECIMAL(20,6) NOT NULL,
 line_total DECIMAL(24,9) NOT NULL,
 inventory_reserved TINYINT(1) NOT NULL DEFAULT 0,
 currency_code CHAR(3) NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY order_items_order_store_index (order_id, store_id),
 CONSTRAINT order_items_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
 CONSTRAINT order_items_product_fk FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
 CONSTRAINT order_items_store_fk FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_histories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_id BIGINT UNSIGNED NOT NULL,
 from_status VARCHAR(30) NULL,
 to_status VARCHAR(30) NOT NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 note VARCHAR(500) NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY order_status_histories_order_created_index (order_id, created_at),
 CONSTRAINT order_status_histories_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
 CONSTRAINT order_status_histories_actor_fk FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO platform_locales (code, native_name, english_name, is_active, is_default, sort_order, created_at, updated_at)
VALUES ('en', 'English', 'English', 1, 1, 0, NOW(), NOW());

INSERT INTO platform_currencies (code, name, symbol, decimal_places, manual_rate_to_base, rate_source, rate_updated_at, is_active, is_default, sort_order, created_at, updated_at)
VALUES ('USD', 'US Dollar', '$', 2, '1.000000000000', 'base', NOW(), 1, 1, 0, NOW(), NOW());

INSERT INTO roles (name, slug, description, created_at, updated_at) VALUES
('Buyer', 'buyer', 'Standard marketplace customer', NOW(), NOW()),
('Vendor', 'vendor', 'Approved marketplace seller', NOW(), NOW()),
('Super Admin', 'super-admin', 'Platform-wide administrator', NOW(), NOW());

INSERT INTO migrations (migration, batch) VALUES
('2026_11_30_000001_create_users_table', 1),
('2026_11_30_000002_create_roles_table', 1),
('2026_11_30_000003_create_vendor_profiles_and_stores_tables', 1),
('2026_11_30_000004_create_audit_logs_table', 1),
('2026_11_30_000005_create_categories_table', 1),
('2026_11_30_000006_create_products_table', 1),
('2026_11_30_000007_create_product_prices_table', 1),
('2026_11_30_000008_create_product_images_table', 1),
('2026_11_30_000009_create_catalog_translations_table', 1),
('2026_11_30_000010_create_category_attribute_definitions_table', 1),
('2026_11_30_000011_create_platform_settings_table', 1),
('2026_11_30_000012_create_locales_and_currencies_tables', 1),
('2026_11_30_000013_create_cms_content_tables', 1),
('2026_11_30_000014_create_media_assets_table', 1),
('2026_11_30_000015_create_cart_and_order_tables', 1);

SET FOREIGN_KEY_CHECKS = 1;
