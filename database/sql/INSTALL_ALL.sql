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


CREATE TABLE payment_methods (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(120) NOT NULL,
 driver VARCHAR(100) NOT NULL,
 connection_status VARCHAR(24) NOT NULL DEFAULT 'not_connected',
 is_active TINYINT(1) NOT NULL DEFAULT 0,
 credentials TEXT NULL,
 settings JSON NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY payment_methods_code_unique (code),
 KEY payment_methods_active_connection_index (is_active, connection_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_attempts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_id BIGINT UNSIGNED NOT NULL,
 payment_method_id BIGINT UNSIGNED NOT NULL,
 attempt_number VARCHAR(50) NOT NULL,
 provider_reference VARCHAR(190) NULL,
 checkout_url TEXT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'created',
 amount DECIMAL(24,9) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 idempotency_key VARCHAR(64) NOT NULL,
 failure_reason TEXT NULL,
 expires_at TIMESTAMP NULL,
 confirmed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY payment_attempts_attempt_number_unique (attempt_number),
 UNIQUE KEY payment_attempt_order_idempotency_unique (order_id, idempotency_key),
 KEY payment_attempts_provider_reference_index (provider_reference),
 KEY payment_attempts_order_status_index (order_id, status),
 CONSTRAINT payment_attempts_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
 CONSTRAINT payment_attempts_method_fk FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_webhook_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 payment_method_id BIGINT UNSIGNED NOT NULL,
 provider_event_id VARCHAR(190) NOT NULL,
 event_type VARCHAR(100) NOT NULL,
 processing_status VARCHAR(24) NOT NULL DEFAULT 'received',
 payment_attempt_id BIGINT UNSIGNED NULL,
 payload_hash CHAR(64) NOT NULL,
 failure_reason VARCHAR(500) NULL,
 processed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY payment_webhook_method_event_unique (payment_method_id, provider_event_id),
 KEY payment_webhook_status_created_index (processing_status, created_at),
 CONSTRAINT payment_webhook_method_fk FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
 CONSTRAINT payment_webhook_attempt_fk FOREIGN KEY (payment_attempt_id) REFERENCES payment_attempts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ledger_accounts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 account_type VARCHAR(24) NOT NULL,
 is_system TINYINT(1) NOT NULL DEFAULT 1,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY ledger_accounts_code_unique (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ledger_transactions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 transaction_number VARCHAR(50) NOT NULL,
 source_type VARCHAR(100) NOT NULL,
 source_id BIGINT UNSIGNED NOT NULL,
 description VARCHAR(255) NOT NULL,
 posted_at TIMESTAMP NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY ledger_transactions_number_unique (transaction_number),
 UNIQUE KEY ledger_source_unique (source_type, source_id),
 KEY ledger_transactions_posted_at_index (posted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ledger_entries (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 ledger_transaction_id BIGINT UNSIGNED NOT NULL,
 ledger_account_id BIGINT UNSIGNED NOT NULL,
 vendor_profile_id BIGINT UNSIGNED NULL,
 currency_code CHAR(3) NOT NULL,
 debit DECIMAL(24,9) NOT NULL DEFAULT 0,
 credit DECIMAL(24,9) NOT NULL DEFAULT 0,
 memo VARCHAR(255) NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY ledger_entries_account_currency_index (ledger_account_id, currency_code),
 KEY ledger_entries_vendor_currency_idx (vendor_profile_id, currency_code),
 CONSTRAINT ledger_entries_transaction_fk FOREIGN KEY (ledger_transaction_id) REFERENCES ledger_transactions(id) ON DELETE CASCADE,
 CONSTRAINT ledger_entries_account_fk FOREIGN KEY (ledger_account_id) REFERENCES ledger_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT ledger_entries_vendor_profile_fk FOREIGN KEY (vendor_profile_id) REFERENCES vendor_profiles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vendor_commission_rules (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 scope_key VARCHAR(80) NOT NULL,
 vendor_profile_id BIGINT UNSIGNED NULL,
 commission_bps SMALLINT UNSIGNED NOT NULL DEFAULT 1000,
 effective_from TIMESTAMP NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 updated_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY vendor_commission_scope_unique (scope_key),
 KEY vendor_commission_lookup_idx (vendor_profile_id, is_active, effective_from),
 CONSTRAINT vendor_commission_vendor_fk FOREIGN KEY (vendor_profile_id) REFERENCES vendor_profiles(id) ON DELETE CASCADE,
 CONSTRAINT vendor_commission_updated_by_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vendor_withdrawal_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 request_number VARCHAR(50) NOT NULL,
 vendor_profile_id BIGINT UNSIGNED NOT NULL,
 amount DECIMAL(24,9) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'requested',
 vendor_note VARCHAR(500) NULL,
 admin_note VARCHAR(500) NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at TIMESTAMP NULL,
 payout_reference VARCHAR(190) NULL,
 paid_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY vendor_withdrawal_request_number_unique (request_number),
 KEY vendor_withdrawal_balance_idx (vendor_profile_id, currency_code, status),
 KEY vendor_withdrawal_review_idx (status, created_at),
 CONSTRAINT vendor_withdrawal_vendor_fk FOREIGN KEY (vendor_profile_id) REFERENCES vendor_profiles(id) ON DELETE RESTRICT,
 CONSTRAINT vendor_withdrawal_reviewer_fk FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE vendor_fulfillments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'awaiting_shipment',
 carrier_name VARCHAR(120) NULL,
 tracking_code VARCHAR(190) NULL,
 shipment_note VARCHAR(500) NULL,
 delivery_note VARCHAR(500) NULL,
 shipped_by BIGINT UNSIGNED NULL,
 delivered_by BIGINT UNSIGNED NULL,
 shipped_at TIMESTAMP NULL,
 delivered_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY vendor_fulfillment_order_store_unique (order_id, store_id),
 KEY vendor_fulfillment_store_status_idx (store_id, status, created_at),
 KEY vendor_fulfillment_delivery_idx (status, delivered_at),
 CONSTRAINT vendor_fulfillment_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
 CONSTRAINT vendor_fulfillment_store_fk FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE RESTRICT,
 CONSTRAINT vendor_fulfillment_shipped_by_fk FOREIGN KEY (shipped_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT vendor_fulfillment_delivered_by_fk FOREIGN KEY (delivered_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE order_return_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 request_number VARCHAR(50) NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 order_item_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 quantity DECIMAL(14,3) NOT NULL,
 reason_code VARCHAR(40) NOT NULL,
 buyer_note VARCHAR(500) NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'requested',
 admin_note VARCHAR(500) NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at TIMESTAMP NULL,
 received_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY order_return_request_number_unique (request_number),
 KEY return_order_status_idx (order_id, status, created_at),
 KEY return_user_created_idx (user_id, created_at),
 KEY return_review_queue_idx (status, created_at),
 CONSTRAINT order_return_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
 CONSTRAINT order_return_item_fk FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE RESTRICT,
 CONSTRAINT order_return_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT order_return_reviewer_fk FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE refund_attempts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_return_request_id BIGINT UNSIGNED NOT NULL,
 payment_attempt_id BIGINT UNSIGNED NOT NULL,
 payment_method_id BIGINT UNSIGNED NOT NULL,
 attempt_number VARCHAR(50) NOT NULL,
 provider_reference VARCHAR(190) NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'created',
 amount DECIMAL(24,9) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 idempotency_key VARCHAR(64) NOT NULL,
 failure_reason VARCHAR(500) NULL,
 verified_at TIMESTAMP NULL,
 accounted_at TIMESTAMP NULL,
 ledger_transaction_id BIGINT UNSIGNED NULL,
 vendor_component DECIMAL(24,9) NULL,
 commission_component DECIMAL(24,9) NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY refund_attempts_ledger_transaction_unique (ledger_transaction_id),
 UNIQUE KEY refund_attempts_attempt_number_unique (attempt_number),
 UNIQUE KEY refund_return_idempotency_unique (order_return_request_id, idempotency_key),
 UNIQUE KEY refund_method_reference_unique (payment_method_id, provider_reference),
 KEY refund_attempts_return_status_index (order_return_request_id, status),
 KEY refund_attempts_payment_status_index (payment_attempt_id, status),
 CONSTRAINT refund_attempts_return_fk FOREIGN KEY (order_return_request_id) REFERENCES order_return_requests(id) ON DELETE RESTRICT,
 CONSTRAINT refund_attempts_payment_fk FOREIGN KEY (payment_attempt_id) REFERENCES payment_attempts(id) ON DELETE RESTRICT,
 CONSTRAINT refund_attempts_method_fk FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
 CONSTRAINT refund_attempts_ledger_fk FOREIGN KEY (ledger_transaction_id) REFERENCES ledger_transactions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refund_webhook_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 payment_method_id BIGINT UNSIGNED NOT NULL,
 refund_attempt_id BIGINT UNSIGNED NULL,
 provider_event_id VARCHAR(190) NOT NULL,
 event_type VARCHAR(100) NOT NULL,
 processing_status VARCHAR(32) NOT NULL DEFAULT 'received',
 payload_hash CHAR(64) NOT NULL,
 failure_reason VARCHAR(500) NULL,
 processed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY refund_webhook_method_event_unique (payment_method_id, provider_event_id),
 KEY refund_webhook_status_created_index (processing_status, created_at),
 CONSTRAINT refund_webhook_method_fk FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
 CONSTRAINT refund_webhook_attempt_fk FOREIGN KEY (refund_attempt_id) REFERENCES refund_attempts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_fiscal_years (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, code VARCHAR(30) NOT NULL, name VARCHAR(120) NOT NULL,
 base_currency_code CHAR(3) NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'open',
 closed_at TIMESTAMP NULL, closed_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY (id), UNIQUE KEY accounting_fiscal_year_code_unique (code),
 KEY accounting_fiscal_year_status_dates_idx (status, starts_on, ends_on),
 CONSTRAINT accounting_fiscal_year_closed_by_fk FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_periods (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, fiscal_year_id BIGINT UNSIGNED NOT NULL, code VARCHAR(30) NOT NULL,
 name VARCHAR(100) NOT NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'open',
 closed_at TIMESTAMP NULL, closed_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY (id), UNIQUE KEY accounting_period_year_code_unique (fiscal_year_id, code),
 KEY accounting_period_status_dates_idx (status, starts_on, ends_on),
 CONSTRAINT accounting_period_year_fk FOREIGN KEY (fiscal_year_id) REFERENCES accounting_fiscal_years(id) ON DELETE RESTRICT,
 CONSTRAINT accounting_period_closed_by_fk FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_accounts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, parent_id BIGINT UNSIGNED NULL, code VARCHAR(40) NOT NULL,
 name VARCHAR(160) NOT NULL, account_class VARCHAR(24) NOT NULL, normal_balance VARCHAR(8) NOT NULL,
 level SMALLINT UNSIGNED NOT NULL DEFAULT 1, allows_posting TINYINT(1) NOT NULL DEFAULT 1,
 is_system TINYINT(1) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY (id), UNIQUE KEY accounting_account_code_unique (code),
 KEY accounting_account_parent_active_code_idx (parent_id, is_active, code),
 KEY accounting_account_class_balance_idx (account_class, normal_balance),
 CONSTRAINT accounting_account_parent_fk FOREIGN KEY (parent_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_cash_flow_mappings (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 account_id BIGINT UNSIGNED NOT NULL,
 cash_flow_role VARCHAR(20) NOT NULL,
 updated_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY accounting_cash_flow_account_unique (account_id),
 KEY accounting_cash_flow_role_idx (cash_flow_role),
 CONSTRAINT accounting_cash_flow_account_fk FOREIGN KEY (account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT accounting_cash_flow_updated_by_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_journals (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, fiscal_year_id BIGINT UNSIGNED NOT NULL, period_id BIGINT UNSIGNED NOT NULL,
 journal_number VARCHAR(50) NOT NULL, document_date DATE NOT NULL, accounting_date DATE NOT NULL,
 source_type VARCHAR(100) NULL, source_id BIGINT UNSIGNED NULL, description VARCHAR(255) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', created_by BIGINT UNSIGNED NULL, posted_by BIGINT UNSIGNED NULL,
 posted_at TIMESTAMP NULL, reversed_by_journal_id BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY (id), UNIQUE KEY accounting_journal_number_unique (journal_number),
 UNIQUE KEY accounting_journal_source_unique (source_type, source_id),
 KEY accounting_journal_period_status_date_idx (fiscal_year_id, period_id, status, accounting_date),
 CONSTRAINT accounting_journal_year_fk FOREIGN KEY (fiscal_year_id) REFERENCES accounting_fiscal_years(id) ON DELETE RESTRICT,
 CONSTRAINT accounting_journal_period_fk FOREIGN KEY (period_id) REFERENCES accounting_periods(id) ON DELETE RESTRICT,
 CONSTRAINT accounting_journal_created_by_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT accounting_journal_posted_by_fk FOREIGN KEY (posted_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT accounting_journal_reversal_fk FOREIGN KEY (reversed_by_journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_journal_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, journal_id BIGINT UNSIGNED NOT NULL, account_id BIGINT UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL, debit DECIMAL(24,9) NOT NULL DEFAULT 0, credit DECIMAL(24,9) NOT NULL DEFAULT 0,
 base_debit DECIMAL(24,9) NOT NULL DEFAULT 0, base_credit DECIMAL(24,9) NOT NULL DEFAULT 0,
 exchange_rate DECIMAL(24,12) NOT NULL DEFAULT 1, description VARCHAR(255) NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY (id),
 KEY accounting_line_account_currency_idx (account_id, currency_code), KEY accounting_line_journal_account_idx (journal_id, account_id),
 CONSTRAINT accounting_line_journal_fk FOREIGN KEY (journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT,
 CONSTRAINT accounting_line_account_fk FOREIGN KEY (account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE accounting_journal_lines
 ADD COLUMN party_type VARCHAR(24) NULL AFTER description,
 ADD COLUMN party_id BIGINT UNSIGNED NULL AFTER party_type,
 ADD KEY acct_lines_party_account_idx (party_type, party_id, account_id);

CREATE TABLE accounting_bank_accounts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 accounting_account_id BIGINT UNSIGNED NOT NULL,
 bank_name VARCHAR(120) NOT NULL,
 account_name VARCHAR(120) NOT NULL,
 account_reference VARCHAR(80) NULL,
 currency_code CHAR(3) NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY accounting_bank_accounts_account_unique (accounting_account_id),
 KEY accounting_bank_accounts_active_bank_idx (is_active, bank_name),
 CONSTRAINT accounting_bank_accounts_ledger_fk FOREIGN KEY (accounting_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT accounting_bank_accounts_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bank_reconciliations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 bank_account_id BIGINT UNSIGNED NOT NULL,
 statement_date DATE NOT NULL,
 statement_ending_balance DECIMAL(24,9) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft',
 created_by BIGINT UNSIGNED NULL,
 completed_by BIGINT UNSIGNED NULL,
 completed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY bank_recon_account_date_status_idx (bank_account_id, statement_date, status),
 CONSTRAINT bank_recon_account_fk FOREIGN KEY (bank_account_id) REFERENCES accounting_bank_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT bank_recon_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT bank_recon_completer_fk FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bank_statement_imports (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 bank_reconciliation_id BIGINT UNSIGNED NOT NULL,
 original_filename VARCHAR(255) NOT NULL,
 file_format VARCHAR(8) NOT NULL,
 file_sha256 CHAR(64) NOT NULL,
 rows_seen INT UNSIGNED NOT NULL DEFAULT 0,
 rows_imported INT UNSIGNED NOT NULL DEFAULT 0,
 rows_duplicated INT UNSIGNED NOT NULL DEFAULT 0,
 imported_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY bank_statement_import_recon_created_idx (bank_reconciliation_id, created_at),
 CONSTRAINT bank_statement_import_reconciliation_fk FOREIGN KEY (bank_reconciliation_id) REFERENCES bank_reconciliations(id) ON DELETE RESTRICT,
 CONSTRAINT bank_statement_import_user_fk FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bank_statement_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 bank_reconciliation_id BIGINT UNSIGNED NOT NULL,
 import_batch_id BIGINT UNSIGNED NULL,
 transaction_date DATE NOT NULL,
 bank_reference VARCHAR(120) NULL,
 description VARCHAR(255) NOT NULL,
 signed_amount DECIMAL(24,9) NOT NULL,
 source_fingerprint CHAR(64) NULL,
 matched_journal_line_id BIGINT UNSIGNED NULL,
 matched_by BIGINT UNSIGNED NULL,
 matched_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY bank_statement_lines_journal_line_unique (matched_journal_line_id),
 UNIQUE KEY bank_statement_line_source_unique (bank_reconciliation_id, source_fingerprint),
 KEY bank_statement_lines_reconciliation_date_idx (bank_reconciliation_id, transaction_date),
 CONSTRAINT bank_statement_lines_reconciliation_fk FOREIGN KEY (bank_reconciliation_id) REFERENCES bank_reconciliations(id) ON DELETE RESTRICT,
 CONSTRAINT bank_statement_lines_import_fk FOREIGN KEY (import_batch_id) REFERENCES bank_statement_imports(id) ON DELETE RESTRICT,
 CONSTRAINT bank_statement_lines_journal_line_fk FOREIGN KEY (matched_journal_line_id) REFERENCES accounting_journal_lines(id) ON DELETE RESTRICT,
 CONSTRAINT bank_statement_lines_matcher_fk FOREIGN KEY (matched_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_folders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 owner_user_id BIGINT UNSIGNED NULL,
 parent_id BIGINT UNSIGNED NULL,
 created_by BIGINT UNSIGNED NULL,
 name VARCHAR(160) NOT NULL,
 description VARCHAR(500) NULL,
 access_scope VARCHAR(20) NOT NULL DEFAULT 'private',
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY document_folders_owner_parent_idx (owner_user_id, parent_id, name),
 CONSTRAINT document_folders_owner_fk FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT document_folders_parent_fk FOREIGN KEY (parent_id) REFERENCES document_folders(id) ON DELETE RESTRICT,
 CONSTRAINT document_folders_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 folder_id BIGINT UNSIGNED NULL,
 documentable_type VARCHAR(60) NOT NULL,
 documentable_id BIGINT UNSIGNED NOT NULL,
 uploaded_by BIGINT UNSIGNED NULL,
 title VARCHAR(190) NOT NULL,
 original_name VARCHAR(255) NOT NULL,
 storage_disk VARCHAR(40) NOT NULL DEFAULT 'local',
 storage_path VARCHAR(500) NOT NULL,
 mime_type VARCHAR(120) NOT NULL,
 extension VARCHAR(12) NOT NULL,
 size_bytes BIGINT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 category VARCHAR(60) NOT NULL DEFAULT 'general',
 description TEXT NULL,
 document_date DATE NULL,
 visibility VARCHAR(20) NOT NULL DEFAULT 'private',
 metadata JSON NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY documents_storage_path_unique (storage_path),
 KEY documents_entity_created_idx (documentable_type, documentable_id, created_at),
 KEY documents_category_date_idx (category, document_date),
 KEY documents_uploader_created_idx (uploaded_by, created_at),
 CONSTRAINT documents_folder_fk FOREIGN KEY (folder_id) REFERENCES document_folders(id) ON DELETE SET NULL,
 CONSTRAINT documents_uploader_fk FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE workflow_definitions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 code VARCHAR(80) NOT NULL,
 name VARCHAR(160) NOT NULL,
 entity_type VARCHAR(60) NOT NULL,
 description TEXT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY workflow_definitions_code_unique (code),
 KEY workflow_entity_active_idx (entity_type, is_active),
 CONSTRAINT workflow_definitions_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE workflow_statuses (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 workflow_definition_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(80) NOT NULL,
 label VARCHAR(120) NOT NULL,
 color VARCHAR(24) NOT NULL DEFAULT 'gray',
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 is_initial TINYINT(1) NOT NULL DEFAULT 0,
 is_terminal TINYINT(1) NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 metadata JSON NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY workflow_status_workflow_code_unique (workflow_definition_id, code),
 KEY workflow_status_order_idx (workflow_definition_id, is_active, sort_order),
 CONSTRAINT workflow_statuses_workflow_fk FOREIGN KEY (workflow_definition_id) REFERENCES workflow_definitions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE workflow_transitions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 workflow_definition_id BIGINT UNSIGNED NOT NULL,
 from_status_id BIGINT UNSIGNED NOT NULL,
 to_status_id BIGINT UNSIGNED NOT NULL,
 label VARCHAR(120) NULL,
 allowed_role VARCHAR(80) NULL,
 requires_note TINYINT(1) NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY workflow_transition_path_unique (workflow_definition_id, from_status_id, to_status_id),
 KEY workflow_transitions_active_idx (workflow_definition_id, is_active),
 CONSTRAINT workflow_transitions_workflow_fk FOREIGN KEY (workflow_definition_id) REFERENCES workflow_definitions(id) ON DELETE CASCADE,
 CONSTRAINT workflow_transitions_from_fk FOREIGN KEY (from_status_id) REFERENCES workflow_statuses(id) ON DELETE CASCADE,
 CONSTRAINT workflow_transitions_to_fk FOREIGN KEY (to_status_id) REFERENCES workflow_statuses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE workflow_instances (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 workflow_definition_id BIGINT UNSIGNED NOT NULL,
 entity_type VARCHAR(60) NOT NULL,
 entity_id BIGINT UNSIGNED NOT NULL,
 current_status_id BIGINT UNSIGNED NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 started_by BIGINT UNSIGNED NULL,
 started_at TIMESTAMP NOT NULL,
 completed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY workflow_instance_entity_unique (workflow_definition_id, entity_type, entity_id),
 KEY workflow_instance_entity_idx (entity_type, entity_id),
 KEY workflow_instance_status_updated_idx (current_status_id, updated_at),
 CONSTRAINT workflow_instances_workflow_fk FOREIGN KEY (workflow_definition_id) REFERENCES workflow_definitions(id) ON DELETE RESTRICT,
 CONSTRAINT workflow_instances_status_fk FOREIGN KEY (current_status_id) REFERENCES workflow_statuses(id) ON DELETE RESTRICT,
 CONSTRAINT workflow_instances_started_by_fk FOREIGN KEY (started_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE workflow_transition_logs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 workflow_instance_id BIGINT UNSIGNED NOT NULL,
 from_status_id BIGINT UNSIGNED NULL,
 to_status_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 transition_label VARCHAR(120) NULL,
 note VARCHAR(500) NULL,
 metadata JSON NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (id),
 KEY workflow_log_instance_created_idx (workflow_instance_id, created_at),
 CONSTRAINT workflow_logs_instance_fk FOREIGN KEY (workflow_instance_id) REFERENCES workflow_instances(id) ON DELETE RESTRICT,
 CONSTRAINT workflow_logs_from_status_fk FOREIGN KEY (from_status_id) REFERENCES workflow_statuses(id) ON DELETE RESTRICT,
 CONSTRAINT workflow_logs_to_status_fk FOREIGN KEY (to_status_id) REFERENCES workflow_statuses(id) ON DELETE RESTRICT,
 CONSTRAINT workflow_logs_actor_fk FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_tickets (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 ticket_number VARCHAR(40) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 assigned_to BIGINT UNSIGNED NULL,
 subject VARCHAR(190) NOT NULL,
 category VARCHAR(60) NOT NULL DEFAULT 'general',
 priority VARCHAR(16) NOT NULL DEFAULT 'normal',
 status VARCHAR(24) NOT NULL DEFAULT 'open',
 last_reply_at TIMESTAMP NULL,
 resolved_at TIMESTAMP NULL,
 closed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY support_tickets_ticket_number_unique (ticket_number),
 KEY support_tickets_user_status_idx (user_id, status, updated_at),
 KEY support_tickets_queue_idx (status, priority, updated_at),
 KEY support_tickets_assignee_idx (assigned_to, status),
 CONSTRAINT support_tickets_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT support_tickets_assignee_fk FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_ticket_messages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 ticket_id BIGINT UNSIGNED NOT NULL,
 sender_user_id BIGINT UNSIGNED NULL,
 body TEXT NOT NULL,
 is_internal TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 KEY support_ticket_messages_timeline_idx (ticket_id, created_at),
 CONSTRAINT support_ticket_messages_ticket_fk FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE RESTRICT,
 CONSTRAINT support_ticket_messages_sender_fk FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE credit_products (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 code VARCHAR(40) NOT NULL,
 name VARCHAR(160) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 minimum_principal DECIMAL(24,9) NOT NULL,
 maximum_principal DECIMAL(24,9) NOT NULL,
 monthly_interest_bps SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 maximum_term_months SMALLINT UNSIGNED NOT NULL,
 loan_receivable_account_id BIGINT UNSIGNED NOT NULL,
 cash_account_id BIGINT UNSIGNED NOT NULL,
 interest_income_account_id BIGINT UNSIGNED NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 terms TEXT NULL,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY credit_products_code_unique (code),
 KEY credit_products_active_currency_idx (is_active,currency_code),
 CONSTRAINT credit_products_receivable_fk FOREIGN KEY (loan_receivable_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT credit_products_cash_fk FOREIGN KEY (cash_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT credit_products_income_fk FOREIGN KEY (interest_income_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT credit_products_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE credit_applications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 application_number VARCHAR(48) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 credit_product_id BIGINT UNSIGNED NOT NULL,
 requested_principal DECIMAL(24,9) NOT NULL,
 requested_term_months SMALLINT UNSIGNED NOT NULL,
 purpose VARCHAR(500) NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'submitted',
 review_note TEXT NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY credit_applications_number_unique (application_number),
 KEY credit_apps_user_status_idx (user_id,status,created_at),
 KEY credit_apps_queue_idx (status,created_at),
 CONSTRAINT credit_apps_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT credit_apps_product_fk FOREIGN KEY (credit_product_id) REFERENCES credit_products(id) ON DELETE RESTRICT,
 CONSTRAINT credit_apps_reviewer_fk FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE credit_contracts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 contract_number VARCHAR(48) NOT NULL,
 credit_application_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 credit_product_id BIGINT UNSIGNED NOT NULL,
 loan_receivable_account_id BIGINT UNSIGNED NOT NULL,
 cash_account_id BIGINT UNSIGNED NOT NULL,
 interest_income_account_id BIGINT UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 principal_amount DECIMAL(24,9) NOT NULL,
 monthly_interest_bps_snapshot DECIMAL(12,4) NOT NULL,
 total_interest DECIMAL(24,9) NOT NULL,
 total_due DECIMAL(24,9) NOT NULL,
 term_months SMALLINT UNSIGNED NOT NULL,
 first_due_date DATE NOT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'approved_pending_disbursement',
 approved_by BIGINT UNSIGNED NULL,
 approved_at TIMESTAMP NULL,
 disbursed_by BIGINT UNSIGNED NULL,
 disbursed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY credit_contracts_number_unique (contract_number),
 UNIQUE KEY credit_contracts_application_unique (credit_application_id),
 KEY credit_contracts_user_status_idx (user_id,status,created_at),
 CONSTRAINT credit_contracts_application_fk FOREIGN KEY (credit_application_id) REFERENCES credit_applications(id) ON DELETE RESTRICT,
 CONSTRAINT credit_contracts_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT credit_contracts_product_fk FOREIGN KEY (credit_product_id) REFERENCES credit_products(id) ON DELETE RESTRICT,
 CONSTRAINT credit_contracts_receivable_fk FOREIGN KEY (loan_receivable_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT credit_contracts_cash_fk FOREIGN KEY (cash_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT credit_contracts_income_fk FOREIGN KEY (interest_income_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT credit_contracts_approver_fk FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT credit_contracts_disburser_fk FOREIGN KEY (disbursed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE credit_installments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 credit_contract_id BIGINT UNSIGNED NOT NULL,
 installment_number SMALLINT UNSIGNED NOT NULL,
 due_date DATE NOT NULL,
 principal_due DECIMAL(24,9) NOT NULL,
 interest_due DECIMAL(24,9) NOT NULL,
 total_due DECIMAL(24,9) NOT NULL,
 principal_paid DECIMAL(24,9) NOT NULL DEFAULT 0,
 interest_paid DECIMAL(24,9) NOT NULL DEFAULT 0,
 status VARCHAR(16) NOT NULL DEFAULT 'scheduled',
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY credit_installment_number_unique (credit_contract_id,installment_number),
 KEY credit_installments_due_status_idx (due_date,status),
 CONSTRAINT credit_installments_contract_fk FOREIGN KEY (credit_contract_id) REFERENCES credit_contracts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE credit_transactions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 transaction_number VARCHAR(48) NOT NULL,
 credit_contract_id BIGINT UNSIGNED NOT NULL,
 credit_installment_id BIGINT UNSIGNED NULL,
 transaction_type VARCHAR(20) NOT NULL,
 amount DECIMAL(24,9) NOT NULL,
 principal_component DECIMAL(24,9) NOT NULL DEFAULT 0,
 interest_component DECIMAL(24,9) NOT NULL DEFAULT 0,
 exchange_rate DECIMAL(24,12) NOT NULL DEFAULT 1,
 accounting_journal_id BIGINT UNSIGNED NULL,
 currency_code CHAR(3) NOT NULL,
 external_reference VARCHAR(120) NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending_verification',
 note TEXT NULL,
 recorded_by BIGINT UNSIGNED NULL,
 verified_by BIGINT UNSIGNED NULL,
 verified_at TIMESTAMP NULL,
 extracted_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY credit_transactions_number_unique (transaction_number),
 KEY credit_tx_contract_status_idx (credit_contract_id,status,created_at),
 KEY credit_tx_type_status_idx (transaction_type,status),
 CONSTRAINT credit_tx_contract_fk FOREIGN KEY (credit_contract_id) REFERENCES credit_contracts(id) ON DELETE RESTRICT,
 CONSTRAINT credit_tx_installment_fk FOREIGN KEY (credit_installment_id) REFERENCES credit_installments(id) ON DELETE RESTRICT,
 CONSTRAINT credit_tx_journal_fk FOREIGN KEY (accounting_journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT,
 CONSTRAINT credit_tx_recorder_fk FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT credit_tx_verifier_fk FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO ledger_accounts (code, name, account_type, is_system, is_active, created_at, updated_at) VALUES
('PAYMENT_CLEARING', 'Payment processor clearing', 'asset', 1, 1, NOW(), NOW()),
('CUSTOMER_ORDER_LIABILITY', 'Customer order funds held', 'liability', 1, 1, NOW(), NOW()),
('VENDOR_PAYABLE', 'Amounts payable to vendors', 'liability', 1, 1, NOW(), NOW()),
('VENDOR_WITHDRAWAL_PAYABLE', 'Approved vendor withdrawals payable', 'liability', 1, 1, NOW(), NOW()),
('PLATFORM_COMMISSION_REVENUE', 'Platform commission revenue', 'revenue', 1, 1, NOW(), NOW()),
('VENDOR_RECOVERY_RECEIVABLE', 'Amounts recoverable from vendors', 'asset', 1, 1, NOW(), NOW());

INSERT INTO vendor_commission_rules (scope_key, vendor_profile_id, commission_bps, effective_from, is_active, created_at, updated_at) VALUES ('platform', NULL, 1000, NOW(), 1, NOW(), NOW());

INSERT INTO platform_locales (code, native_name, english_name, is_active, is_default, sort_order, created_at, updated_at) VALUES
('fa', 'فارسی', 'Persian', 1, 1, 0, NOW(), NOW()),
('en', 'English', 'English', 1, 0, 10, NOW(), NOW());

INSERT INTO platform_currencies (code, name, symbol, decimal_places, manual_rate_to_base, rate_source, rate_updated_at, is_active, is_default, sort_order, created_at, updated_at)
VALUES ('USD', 'US Dollar', '$', 2, '1.000000000000', 'base', NOW(), 1, 1, 0, NOW(), NOW());

INSERT INTO roles (name, slug, description, created_at, updated_at) VALUES
('Buyer', 'buyer', 'Standard marketplace customer', NOW(), NOW()),
('Vendor', 'vendor', 'Approved marketplace seller', NOW(), NOW()),
('Super Admin', 'super-admin', 'Platform-wide administrator', NOW(), NOW());

CREATE TABLE inventory_movements (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 product_id BIGINT UNSIGNED NOT NULL,
 movement_type VARCHAR(32) NOT NULL,
 quantity_change BIGINT NOT NULL,
 quantity_before BIGINT UNSIGNED NOT NULL,
 quantity_after BIGINT UNSIGNED NOT NULL,
 reference_type VARCHAR(80) NULL,
 reference_id BIGINT UNSIGNED NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 note VARCHAR(255) NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY inventory_movements_source_unique (product_id,movement_type,reference_type,reference_id),
 KEY inventory_movements_product_created_idx (product_id,created_at),
 KEY inventory_movements_reference_idx (reference_type,reference_id),
 CONSTRAINT inventory_movements_product_fk FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_movements_actor_fk FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_variants (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 product_id BIGINT UNSIGNED NOT NULL,
 sku VARCHAR(100) NOT NULL,
 name VARCHAR(190) NOT NULL,
 options JSON NOT NULL,
 stock_quantity BIGINT UNSIGNED NOT NULL DEFAULT 0,
 price_adjustment DECIMAL(20,6) NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY (id),
 UNIQUE KEY product_variants_product_sku_unique (product_id,sku),
 KEY product_variants_product_active_idx (product_id,is_active),
 CONSTRAINT product_variants_product_fk FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE cart_items
 ADD product_variant_id BIGINT UNSIGNED NULL AFTER product_id,
 ADD UNIQUE KEY cart_variant_price_unique (cart_id,product_price_id,product_variant_id),
 DROP INDEX cart_items_cart_price_unique,
 ADD CONSTRAINT cart_items_variant_fk FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE SET NULL;

ALTER TABLE order_items
 ADD product_variant_id BIGINT UNSIGNED NULL AFTER product_id,
 ADD variant_name VARCHAR(190) NULL AFTER product_name,
 ADD variant_options JSON NULL AFTER variant_name,
 ADD CONSTRAINT order_items_variant_fk FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE SET NULL;

ALTER TABLE inventory_movements
 ADD product_variant_id BIGINT UNSIGNED NULL AFTER product_id,
 ADD KEY inventory_variant_created_idx (product_variant_id,created_at),
 ADD CONSTRAINT inventory_movements_variant_fk FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE SET NULL;

CREATE TABLE warehouses (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, store_id BIGINT UNSIGNED NOT NULL, code VARCHAR(40) NOT NULL, name VARCHAR(160) NOT NULL,
 country_code CHAR(2) NULL, city VARCHAR(100) NULL, address VARCHAR(255) NULL, timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
 is_default TINYINT(1) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY(id), UNIQUE KEY warehouses_store_code_unique(store_id,code), KEY warehouses_store_active_idx(store_id,is_active),
 CONSTRAINT warehouses_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouse_stocks (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, warehouse_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL,
 product_variant_id BIGINT UNSIGNED NULL, stock_key VARCHAR(100) NOT NULL, quantity BIGINT UNSIGNED NOT NULL DEFAULT 0, reserved_quantity BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id), UNIQUE KEY warehouse_stock_key_unique(warehouse_id,stock_key),
 KEY warehouse_stocks_product_variant_idx(product_id,product_variant_id),
 CONSTRAINT warehouse_stocks_warehouse_fk FOREIGN KEY(warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE,
 CONSTRAINT warehouse_stocks_product_fk FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_stocks_variant_fk FOREIGN KEY(product_variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouse_transfers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, store_id BIGINT UNSIGNED NOT NULL, source_warehouse_id BIGINT UNSIGNED NOT NULL,
 destination_warehouse_id BIGINT UNSIGNED NOT NULL, reference VARCHAR(50) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft', note TEXT NULL,
 created_by BIGINT UNSIGNED NULL, dispatched_by BIGINT UNSIGNED NULL, received_by BIGINT UNSIGNED NULL, dispatched_at TIMESTAMP NULL,
 received_at TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id), UNIQUE KEY warehouse_transfers_store_reference_unique(store_id,reference),
 KEY warehouse_transfers_store_status_idx(store_id,status,created_at),
 CONSTRAINT warehouse_transfers_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT warehouse_transfers_source_fk FOREIGN KEY(source_warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_transfers_destination_fk FOREIGN KEY(destination_warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_transfers_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT warehouse_transfers_dispatched_by_fk FOREIGN KEY(dispatched_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT warehouse_transfers_received_by_fk FOREIGN KEY(received_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouse_transfer_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, transfer_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL,
 product_variant_id BIGINT UNSIGNED NULL, stock_key VARCHAR(100) NOT NULL, quantity BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id), UNIQUE KEY warehouse_transfer_line_stock_unique(transfer_id,stock_key),
 CONSTRAINT warehouse_transfer_lines_transfer_fk FOREIGN KEY(transfer_id) REFERENCES warehouse_transfers(id) ON DELETE CASCADE,
 CONSTRAINT warehouse_transfer_lines_product_fk FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_transfer_lines_variant_fk FOREIGN KEY(product_variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouse_stock_movements (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, warehouse_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL,
 product_variant_id BIGINT UNSIGNED NULL, transfer_id BIGINT UNSIGNED NULL, movement_type VARCHAR(24) NOT NULL,
 quantity_change BIGINT NOT NULL, reserved_change BIGINT NOT NULL DEFAULT 0, quantity_before BIGINT UNSIGNED NOT NULL, reserved_before BIGINT UNSIGNED NOT NULL DEFAULT 0, quantity_after BIGINT UNSIGNED NOT NULL, reserved_after BIGINT UNSIGNED NOT NULL DEFAULT 0,
 actor_user_id BIGINT UNSIGNED NULL, note VARCHAR(255) NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id),
 KEY warehouse_stock_movement_lookup_idx(warehouse_id,product_id,created_at), KEY warehouse_stock_movements_transfer_type_idx(transfer_id,movement_type),
 CONSTRAINT warehouse_stock_movements_warehouse_fk FOREIGN KEY(warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_stock_movements_product_fk FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_stock_movements_variant_fk FOREIGN KEY(product_variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_stock_movements_transfer_fk FOREIGN KEY(transfer_id) REFERENCES warehouse_transfers(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_stock_movements_actor_fk FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_item_warehouse_allocations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, order_item_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 quantity BIGINT UNSIGNED NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'reserved', reserved_at TIMESTAMP NULL, shipped_at TIMESTAMP NULL,
 released_at TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id),
 UNIQUE KEY order_item_warehouse_unique(order_item_id,warehouse_id), KEY order_item_warehouse_status_idx(warehouse_id,status),
 CONSTRAINT order_item_warehouse_order_item_fk FOREIGN KEY(order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
 CONSTRAINT order_item_warehouse_warehouse_fk FOREIGN KEY(warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouse_cycle_counts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, store_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 reference VARCHAR(50) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft', note TEXT NULL, created_by BIGINT UNSIGNED NULL,
 completed_by BIGINT UNSIGNED NULL, completed_at TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY(id), UNIQUE KEY warehouse_cycle_counts_store_reference_unique(store_id,reference), KEY warehouse_cycle_counts_store_status_idx(store_id,status,created_at),
 CONSTRAINT warehouse_cycle_counts_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT warehouse_cycle_counts_warehouse_fk FOREIGN KEY(warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_cycle_counts_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT warehouse_cycle_counts_completed_by_fk FOREIGN KEY(completed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouse_cycle_count_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, cycle_count_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL,
 product_variant_id BIGINT UNSIGNED NULL, stock_key VARCHAR(100) NOT NULL, expected_quantity BIGINT UNSIGNED NOT NULL,
 counted_quantity BIGINT UNSIGNED NOT NULL, variance BIGINT NOT NULL DEFAULT 0, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY(id), UNIQUE KEY warehouse_cycle_count_line_stock_unique(cycle_count_id,stock_key), KEY warehouse_cycle_count_lines_product_idx(product_id,product_variant_id),
 CONSTRAINT warehouse_cycle_count_lines_count_fk FOREIGN KEY(cycle_count_id) REFERENCES warehouse_cycle_counts(id) ON DELETE CASCADE,
 CONSTRAINT warehouse_cycle_count_lines_product_fk FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT warehouse_cycle_count_lines_variant_fk FOREIGN KEY(product_variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE suppliers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, store_id BIGINT UNSIGNED NOT NULL, name VARCHAR(180) NOT NULL, code VARCHAR(50) NOT NULL,
 email VARCHAR(190) NULL, phone VARCHAR(50) NULL, tax_reference VARCHAR(100) NULL, currency_code CHAR(3) NOT NULL DEFAULT 'USD',
 address TEXT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY(id), UNIQUE KEY suppliers_store_code_unique(store_id,code), KEY suppliers_store_active_idx(store_id,is_active),
 CONSTRAINT suppliers_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_orders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, store_id BIGINT UNSIGNED NOT NULL, supplier_id BIGINT UNSIGNED NOT NULL,
 reference VARCHAR(50) NOT NULL, status VARCHAR(24) NOT NULL DEFAULT 'draft', currency_code CHAR(3) NOT NULL,
 ordered_at DATE NOT NULL, expected_at DATE NULL, note TEXT NULL, created_by BIGINT UNSIGNED NULL, approved_by BIGINT UNSIGNED NULL,
 approved_at TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id),
 UNIQUE KEY purchase_orders_store_reference_unique(store_id,reference), KEY purchase_orders_store_status_idx(store_id,status,ordered_at),
 CONSTRAINT purchase_orders_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT purchase_orders_supplier_fk FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
 CONSTRAINT purchase_orders_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT purchase_orders_approved_by_fk FOREIGN KEY(approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_order_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, purchase_order_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL,
 product_variant_id BIGINT UNSIGNED NULL, stock_key VARCHAR(100) NOT NULL, ordered_quantity BIGINT UNSIGNED NOT NULL,
 received_quantity BIGINT UNSIGNED NOT NULL DEFAULT 0, unit_cost DECIMAL(20,6) NOT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id),
 UNIQUE KEY purchase_order_line_stock_unique(purchase_order_id,stock_key),
 CONSTRAINT purchase_order_lines_order_fk FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
 CONSTRAINT purchase_order_lines_product_fk FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT purchase_order_lines_variant_fk FOREIGN KEY(product_variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_receipts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, store_id BIGINT UNSIGNED NOT NULL, purchase_order_id BIGINT UNSIGNED NOT NULL,
 warehouse_id BIGINT UNSIGNED NOT NULL, reference VARCHAR(50) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft',
 received_at DATE NOT NULL, note TEXT NULL, created_by BIGINT UNSIGNED NULL, posted_by BIGINT UNSIGNED NULL, posted_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id),
 UNIQUE KEY purchase_receipts_store_reference_unique(store_id,reference), KEY purchase_receipts_store_status_idx(store_id,status,received_at),
 CONSTRAINT purchase_receipts_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT purchase_receipts_order_fk FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
 CONSTRAINT purchase_receipts_warehouse_fk FOREIGN KEY(warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT purchase_receipts_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT purchase_receipts_posted_by_fk FOREIGN KEY(posted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_receipt_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, purchase_receipt_id BIGINT UNSIGNED NOT NULL, purchase_order_line_id BIGINT UNSIGNED NOT NULL,
 received_quantity BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id),
 UNIQUE KEY purchase_receipt_line_unique(purchase_receipt_id,purchase_order_line_id),
 CONSTRAINT purchase_receipt_lines_receipt_fk FOREIGN KEY(purchase_receipt_id) REFERENCES purchase_receipts(id) ON DELETE CASCADE,
 CONSTRAINT purchase_receipt_lines_order_line_fk FOREIGN KEY(purchase_order_line_id) REFERENCES purchase_order_lines(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE purchase_orders
 ADD base_currency_code CHAR(3) NULL AFTER currency_code,
 ADD exchange_rate_to_base DECIMAL(24,12) NULL AFTER base_currency_code;

ALTER TABLE warehouse_stocks
 ADD valuation_currency_code CHAR(3) NULL AFTER reserved_quantity,
 ADD average_unit_cost DECIMAL(24,9) NOT NULL DEFAULT 0 AFTER valuation_currency_code,
 ADD inventory_value DECIMAL(24,9) NOT NULL DEFAULT 0 AFTER average_unit_cost;

ALTER TABLE purchase_receipt_lines
 ADD currency_code CHAR(3) NULL AFTER received_quantity,
 ADD unit_cost DECIMAL(24,9) NULL AFTER currency_code,
 ADD exchange_rate_to_base DECIMAL(24,12) NULL AFTER unit_cost,
 ADD base_unit_cost DECIMAL(24,9) NULL AFTER exchange_rate_to_base,
 ADD base_line_value DECIMAL(24,9) NULL AFTER base_unit_cost;

CREATE TABLE inventory_valuation_layers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 warehouse_stock_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 product_variant_id BIGINT UNSIGNED NULL,
 purchase_receipt_id BIGINT UNSIGNED NOT NULL,
 purchase_receipt_line_id BIGINT UNSIGNED NOT NULL,
 movement_type VARCHAR(30) NOT NULL,
 quantity BIGINT UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 transaction_unit_cost DECIMAL(24,9) NOT NULL,
 exchange_rate_to_base DECIMAL(24,12) NOT NULL,
 base_currency_code CHAR(3) NOT NULL,
 base_unit_cost DECIMAL(24,9) NOT NULL,
 base_total_cost DECIMAL(24,9) NOT NULL,
 quantity_before BIGINT UNSIGNED NOT NULL,
 quantity_after BIGINT UNSIGNED NOT NULL,
 value_before DECIMAL(24,9) NOT NULL,
 value_after DECIMAL(24,9) NOT NULL,
 average_unit_cost_after DECIMAL(24,9) NOT NULL,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY inventory_valuation_receipt_line_unique(purchase_receipt_line_id),
 KEY inv_valuation_wh_product_idx(warehouse_id,product_id,product_variant_id),
 CONSTRAINT inventory_valuation_warehouse_fk FOREIGN KEY(warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_valuation_stock_fk FOREIGN KEY(warehouse_stock_id) REFERENCES warehouse_stocks(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_valuation_product_fk FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_valuation_variant_fk FOREIGN KEY(product_variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_valuation_receipt_fk FOREIGN KEY(purchase_receipt_id) REFERENCES purchase_receipts(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_valuation_receipt_line_fk FOREIGN KEY(purchase_receipt_line_id) REFERENCES purchase_receipt_lines(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_valuation_actor_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_account_mappings (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 store_id BIGINT UNSIGNED NOT NULL,
 inventory_account_id BIGINT UNSIGNED NOT NULL,
 grni_account_id BIGINT UNSIGNED NOT NULL,
 created_by BIGINT UNSIGNED NULL,
 updated_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY inventory_account_mappings_store_unique(store_id),
 KEY inventory_account_mappings_accounts_idx(inventory_account_id,grni_account_id),
 CONSTRAINT inventory_account_mappings_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT inventory_account_mappings_inventory_fk FOREIGN KEY(inventory_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_account_mappings_grni_fk FOREIGN KEY(grni_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT inventory_account_mappings_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT inventory_account_mappings_updated_by_fk FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_profiles (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 store_id BIGINT UNSIGNED NOT NULL,
 country_code CHAR(2) NULL,
 legal_name VARCHAR(190) NULL,
 tax_number VARCHAR(100) NULL,
 registered_address TEXT NULL,
 invoice_prefix VARCHAR(24) NOT NULL DEFAULT 'INV',
 next_invoice_number BIGINT UNSIGNED NOT NULL DEFAULT 1,
 official_enabled TINYINT(1) NOT NULL DEFAULT 0,
 tax_regime_reference VARCHAR(120) NULL,
 updated_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY invoice_profiles_store_unique(store_id),
 CONSTRAINT invoice_profiles_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT invoice_profiles_updated_by_fk FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_invoices (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 store_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NULL,
 customer_id BIGINT UNSIGNED NULL,
 document_type VARCHAR(20) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft',
 invoice_number VARCHAR(60) NULL,
 currency_code CHAR(3) NOT NULL,
 buyer_name VARCHAR(190) NOT NULL,
 buyer_email VARCHAR(190) NULL,
 buyer_address TEXT NULL,
 buyer_tax_number VARCHAR(100) NULL,
 seller_legal_name VARCHAR(190) NULL,
 seller_tax_number VARCHAR(100) NULL,
 seller_country_code CHAR(2) NULL,
 seller_address TEXT NULL,
 subtotal DECIMAL(24,9) NOT NULL DEFAULT 0,
 tax_total DECIMAL(24,9) NOT NULL DEFAULT 0,
 grand_total DECIMAL(24,9) NOT NULL DEFAULT 0,
 tax_status VARCHAR(30) NOT NULL DEFAULT 'not_configured',
 issue_date DATE NULL,
 due_date DATE NULL,
 valid_until DATE NULL,
 issued_at TIMESTAMP NULL,
 created_by BIGINT UNSIGNED NULL,
 issued_by BIGINT UNSIGNED NULL,
 voided_by BIGINT UNSIGNED NULL,
 voided_at TIMESTAMP NULL,
 notes TEXT NULL,
 void_reason TEXT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY sales_invoice_store_number_unique(store_id,invoice_number),
 UNIQUE KEY sales_invoice_order_type_unique(store_id,order_id,document_type),
 KEY sales_invoice_store_status_date_idx(store_id,status,issue_date),
 KEY sales_invoice_customer_created_idx(customer_id,created_at),
 CONSTRAINT sales_invoices_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE RESTRICT,
 CONSTRAINT sales_invoices_order_fk FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE RESTRICT,
 CONSTRAINT sales_invoices_customer_fk FOREIGN KEY(customer_id) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT sales_invoices_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT sales_invoices_issued_by_fk FOREIGN KEY(issued_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT sales_invoices_voided_by_fk FOREIGN KEY(voided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_invoice_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 sales_invoice_id BIGINT UNSIGNED NOT NULL,
 order_item_id BIGINT UNSIGNED NULL,
 description VARCHAR(190) NOT NULL,
 sku VARCHAR(100) NULL,
 quantity DECIMAL(14,3) NOT NULL,
 unit_price DECIMAL(24,9) NOT NULL,
 line_subtotal DECIMAL(24,9) NOT NULL,
 tax_rate DECIMAL(12,6) NULL,
 tax_amount DECIMAL(24,9) NOT NULL DEFAULT 0,
 line_total DECIMAL(24,9) NOT NULL,
 tax_code VARCHAR(80) NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 KEY sales_invoice_lines_invoice_id_index(sales_invoice_id),
 CONSTRAINT sales_invoice_lines_invoice_fk FOREIGN KEY(sales_invoice_id) REFERENCES sales_invoices(id) ON DELETE CASCADE,
 CONSTRAINT sales_invoice_lines_order_item_fk FOREIGN KEY(order_item_id) REFERENCES order_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE supplier_invoice_account_mappings (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 store_id BIGINT UNSIGNED NOT NULL,
 accounts_payable_account_id BIGINT UNSIGNED NOT NULL,
 purchase_price_variance_account_id BIGINT UNSIGNED NULL,
 created_by BIGINT UNSIGNED NULL,
 updated_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY supplier_invoice_account_mappings_store_unique(store_id),
 CONSTRAINT sup_inv_map_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT sup_inv_map_ap_fk FOREIGN KEY(accounts_payable_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT sup_inv_map_variance_fk FOREIGN KEY(purchase_price_variance_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_invoice_account_mappings_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT supplier_invoice_account_mappings_updated_by_fk FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_invoices (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 store_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 purchase_order_id BIGINT UNSIGNED NOT NULL,
 supplier_invoice_number VARCHAR(80) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft',
 currency_code CHAR(3) NOT NULL,
 invoice_date DATE NOT NULL,
 due_date DATE NULL,
 exchange_rate_to_base DECIMAL(24,12) NOT NULL,
 subtotal DECIMAL(24,9) NOT NULL DEFAULT 0,
 tax_total DECIMAL(24,9) NOT NULL DEFAULT 0,
 grand_total DECIMAL(24,9) NOT NULL DEFAULT 0,
 matched_grni_base_total DECIMAL(24,9) NULL,
 invoice_base_total DECIMAL(24,9) NULL,
 price_variance_base_total DECIMAL(24,9) NULL,
 tax_status VARCHAR(30) NOT NULL DEFAULT 'not_assessed',
 accounting_journal_id BIGINT UNSIGNED NULL,
 created_by BIGINT UNSIGNED NULL,
 matched_by BIGINT UNSIGNED NULL,
 matched_at TIMESTAMP NULL,
 posted_by BIGINT UNSIGNED NULL,
 posted_at TIMESTAMP NULL,
 void_reason TEXT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY supplier_invoice_vendor_number_unique(store_id,supplier_id,supplier_invoice_number),
 KEY supplier_invoice_status_date_idx(store_id,status,invoice_date),
 CONSTRAINT supplier_invoices_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_invoices_supplier_fk FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_invoices_order_fk FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_invoices_journal_fk FOREIGN KEY(accounting_journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_invoices_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT supplier_invoices_matched_by_fk FOREIGN KEY(matched_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT supplier_invoices_posted_by_fk FOREIGN KEY(posted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_invoice_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 supplier_invoice_id BIGINT UNSIGNED NOT NULL,
 purchase_order_line_id BIGINT UNSIGNED NOT NULL,
 invoiced_quantity BIGINT UNSIGNED NOT NULL,
 unit_cost DECIMAL(24,9) NOT NULL,
 line_subtotal DECIMAL(24,9) NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY supplier_invoice_po_line_unique(supplier_invoice_id,purchase_order_line_id),
 CONSTRAINT supplier_invoice_lines_invoice_fk FOREIGN KEY(supplier_invoice_id) REFERENCES supplier_invoices(id) ON DELETE CASCADE,
 CONSTRAINT supplier_invoice_lines_po_line_fk FOREIGN KEY(purchase_order_line_id) REFERENCES purchase_order_lines(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_invoice_receipt_allocations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 supplier_invoice_line_id BIGINT UNSIGNED NOT NULL,
 purchase_receipt_line_id BIGINT UNSIGNED NOT NULL,
 matched_quantity BIGINT UNSIGNED NOT NULL,
 grni_base_value DECIMAL(24,9) NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY supplier_invoice_receipt_alloc_unique(supplier_invoice_line_id,purchase_receipt_line_id),
 KEY supplier_invoice_receipt_line_idx(purchase_receipt_line_id),
 CONSTRAINT sup_inv_alloc_line_fk FOREIGN KEY(supplier_invoice_line_id) REFERENCES supplier_invoice_lines(id) ON DELETE CASCADE,
 CONSTRAINT sup_inv_alloc_receipt_fk FOREIGN KEY(purchase_receipt_line_id) REFERENCES purchase_receipt_lines(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_invoice_payments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 supplier_invoice_id BIGINT UNSIGNED NOT NULL,
 bank_account_id BIGINT UNSIGNED NOT NULL,
 accounting_journal_id BIGINT UNSIGNED NULL,
 payment_reference VARCHAR(100) NOT NULL,
 payment_method VARCHAR(24) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 amount DECIMAL(24,9) NOT NULL,
 exchange_rate_to_base DECIMAL(24,12) NOT NULL,
 base_amount DECIMAL(24,9) NOT NULL,
 payment_date DATE NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'posted',
 recorded_by BIGINT UNSIGNED NULL,
 posted_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY sup_inv_payment_reference_unique(supplier_invoice_id,payment_reference),
 KEY sup_inv_payment_date_status_idx(payment_date,status),
 CONSTRAINT sup_inv_pay_invoice_fk FOREIGN KEY(supplier_invoice_id) REFERENCES supplier_invoices(id) ON DELETE RESTRICT,
 CONSTRAINT sup_inv_pay_bank_fk FOREIGN KEY(bank_account_id) REFERENCES accounting_bank_accounts(id) ON DELETE RESTRICT,
 CONSTRAINT sup_inv_pay_journal_fk FOREIGN KEY(accounting_journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_invoice_payments_recorded_by_fk FOREIGN KEY(recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_statements (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 supplier_id BIGINT UNSIGNED NOT NULL,
 statement_reference VARCHAR(100) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 period_start DATE NOT NULL,
 period_end DATE NOT NULL,
 opening_balance DECIMAL(24,9) NOT NULL,
 closing_balance DECIMAL(24,9) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft',
 created_by BIGINT UNSIGNED NULL,
 completed_by BIGINT UNSIGNED NULL,
 completed_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY sup_stmt_supplier_ref_unique(supplier_id,statement_reference),
 KEY sup_stmt_supplier_period_idx(supplier_id,period_start,period_end),
 CONSTRAINT sup_stmt_supplier_fk FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_statements_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT supplier_statements_completed_by_fk FOREIGN KEY(completed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_statement_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 supplier_statement_id BIGINT UNSIGNED NOT NULL,
 entry_type VARCHAR(16) NOT NULL,
 transaction_date DATE NOT NULL,
 external_reference VARCHAR(100) NOT NULL,
 description VARCHAR(500) NULL,
 signed_amount DECIMAL(24,9) NOT NULL,
 matched_supplier_invoice_id BIGINT UNSIGNED NULL,
 matched_supplier_invoice_payment_id BIGINT UNSIGNED NULL,
 matched_by BIGINT UNSIGNED NULL,
 matched_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY sup_stmt_line_invoice_unique(matched_supplier_invoice_id),
 UNIQUE KEY sup_stmt_line_payment_unique(matched_supplier_invoice_payment_id),
 KEY sup_stmt_line_date_idx(supplier_statement_id,transaction_date),
 CONSTRAINT sup_stmt_line_statement_fk FOREIGN KEY(supplier_statement_id) REFERENCES supplier_statements(id) ON DELETE CASCADE,
 CONSTRAINT sup_stmt_line_invoice_fk FOREIGN KEY(matched_supplier_invoice_id) REFERENCES supplier_invoices(id) ON DELETE RESTRICT,
 CONSTRAINT sup_stmt_line_payment_fk FOREIGN KEY(matched_supplier_invoice_payment_id) REFERENCES supplier_invoice_payments(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_statement_lines_matched_by_fk FOREIGN KEY(matched_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_statement_imports (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 supplier_id BIGINT UNSIGNED NOT NULL,
 supplier_statement_id BIGINT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 original_name VARCHAR(255) NOT NULL,
 mime_type VARCHAR(120) NULL,
 file_size BIGINT UNSIGNED NOT NULL,
 storage_path VARCHAR(500) NOT NULL,
 imported_rows INT UNSIGNED NOT NULL,
 imported_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY sup_stmt_import_supplier_hash_unique(supplier_id,sha256),
 UNIQUE KEY sup_stmt_import_statement_unique(supplier_statement_id),
 CONSTRAINT sup_stmt_import_supplier_fk FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
 CONSTRAINT sup_stmt_import_statement_fk FOREIGN KEY(supplier_statement_id) REFERENCES supplier_statements(id) ON DELETE RESTRICT,
 CONSTRAINT supplier_statement_imports_imported_by_fk FOREIGN KEY(imported_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE release_uploads (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 upload_uuid CHAR(36) NOT NULL,
 uploaded_by BIGINT UNSIGNED NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'uploading',
 original_name VARCHAR(255) NOT NULL,
 total_bytes BIGINT UNSIGNED NOT NULL,
 chunk_bytes INT UNSIGNED NOT NULL,
 chunk_count INT UNSIGNED NOT NULL,
 received_chunks INT UNSIGNED NOT NULL DEFAULT 0,
 received_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
 expected_sha256 CHAR(64) NOT NULL,
 archive_path VARCHAR(500) NULL,
 extraction_path VARCHAR(500) NULL,
 verified_manifest JSON NULL,
 expires_at TIMESTAMP NOT NULL,
 verified_at TIMESTAMP NULL,
 extracted_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY release_uploads_uuid_unique(upload_uuid),
 KEY release_uploads_status_expiry_idx(status,expires_at),
 CONSTRAINT release_uploads_uploaded_by_fk FOREIGN KEY(uploaded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE release_upload_chunks (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 release_upload_id BIGINT UNSIGNED NOT NULL,
 chunk_index INT UNSIGNED NOT NULL,
 chunk_bytes INT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 storage_path VARCHAR(500) NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY release_upload_chunks_index_unique(release_upload_id,chunk_index),
 CONSTRAINT release_upload_chunks_upload_fk FOREIGN KEY(release_upload_id) REFERENCES release_uploads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE release_update_plans (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 plan_uuid CHAR(36) NOT NULL,
 release_upload_id BIGINT UNSIGNED NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'prepared',
 release_id VARCHAR(80) NOT NULL,
 release_version VARCHAR(64) NOT NULL,
 manifest_sha256 CHAR(64) NOT NULL,
 preview_sha256 CHAR(64) NOT NULL,
 summary JSON NOT NULL,
 expires_at TIMESTAMP NOT NULL,
 validated_at TIMESTAMP NULL,
 stale_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY release_update_plans_uuid_unique(plan_uuid),
 KEY release_update_plans_status_expiry_idx(status,expires_at),
 CONSTRAINT release_update_plans_upload_fk FOREIGN KEY(release_upload_id) REFERENCES release_uploads(id) ON DELETE RESTRICT,
 CONSTRAINT release_update_plans_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE release_backups (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 backup_uuid CHAR(36) NOT NULL,
 release_update_plan_id BIGINT UNSIGNED NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'verified',
 storage_path VARCHAR(500) NOT NULL,
 archive_sha256 CHAR(64) NOT NULL,
 archive_bytes BIGINT UNSIGNED NOT NULL,
 file_count INT UNSIGNED NOT NULL,
 manifest JSON NOT NULL,
 verified_at TIMESTAMP NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY release_backups_uuid_unique(backup_uuid),
 UNIQUE KEY release_backups_plan_unique(release_update_plan_id),
 KEY release_backups_status_verified_idx(status,verified_at),
 CONSTRAINT release_backups_plan_fk FOREIGN KEY(release_update_plan_id) REFERENCES release_update_plans(id) ON DELETE RESTRICT,
 CONSTRAINT release_backups_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE release_database_backups (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 backup_uuid CHAR(36) NOT NULL,
 release_update_plan_id BIGINT UNSIGNED NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'verified',
 storage_path VARCHAR(500) NOT NULL,
 archive_sha256 CHAR(64) NOT NULL,
 content_sha256 CHAR(64) NOT NULL,
 archive_bytes BIGINT UNSIGNED NOT NULL,
 content_bytes BIGINT UNSIGNED NOT NULL,
 table_count INT UNSIGNED NOT NULL,
 row_count BIGINT UNSIGNED NOT NULL,
 manifest JSON NOT NULL,
 verified_at TIMESTAMP NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY release_database_backups_uuid_unique(backup_uuid),
 UNIQUE KEY release_database_backups_plan_unique(release_update_plan_id),
 KEY release_db_backups_status_verified_idx(status,verified_at),
 CONSTRAINT release_database_backups_plan_fk FOREIGN KEY(release_update_plan_id) REFERENCES release_update_plans(id) ON DELETE RESTRICT,
 CONSTRAINT release_database_backups_created_by_fk FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE release_backup_pair_verifications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 verification_uuid CHAR(36) NOT NULL,
 release_update_plan_id BIGINT UNSIGNED NOT NULL,
 file_backup_id BIGINT UNSIGNED NOT NULL,
 database_backup_id BIGINT UNSIGNED NOT NULL,
 verified_by BIGINT UNSIGNED NOT NULL,
 release_id VARCHAR(80) NOT NULL,
 release_version VARCHAR(64) NOT NULL,
 file_archive_sha256 CHAR(64) NOT NULL,
 file_archive_bytes BIGINT UNSIGNED NOT NULL,
 database_archive_sha256 CHAR(64) NOT NULL,
 database_archive_bytes BIGINT UNSIGNED NOT NULL,
 database_content_sha256 CHAR(64) NOT NULL,
 database_content_bytes BIGINT UNSIGNED NOT NULL,
 verification_sha256 CHAR(64) NOT NULL,
 verifier_version VARCHAR(24) NOT NULL,
 verified_at TIMESTAMP NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY release_pair_verifications_uuid_unique(verification_uuid),
 UNIQUE KEY release_pair_verifications_plan_unique(release_update_plan_id),
 KEY release_pair_verifications_file_backup_idx(file_backup_id),
 KEY release_pair_verifications_db_backup_idx(database_backup_id),
 CONSTRAINT release_pair_verifications_plan_fk FOREIGN KEY(release_update_plan_id) REFERENCES release_update_plans(id) ON DELETE RESTRICT,
 CONSTRAINT release_pair_verifications_file_fk FOREIGN KEY(file_backup_id) REFERENCES release_backups(id) ON DELETE RESTRICT,
 CONSTRAINT release_pair_verifications_db_fk FOREIGN KEY(database_backup_id) REFERENCES release_database_backups(id) ON DELETE RESTRICT,
 CONSTRAINT release_pair_verifications_user_fk FOREIGN KEY(verified_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Post-baseline inventory controls and valuation-accounting additions.
ALTER TABLE warehouse_stocks
 ADD quarantined_quantity BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER reserved_quantity;

ALTER TABLE warehouse_stocks
 ADD last_valued_movement_id BIGINT UNSIGNED NULL AFTER inventory_value;

ALTER TABLE warehouse_stock_movements
 ADD quarantine_change BIGINT NOT NULL DEFAULT 0 AFTER reserved_change,
 ADD quarantine_before BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER reserved_after,
 ADD quarantine_after BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER quarantine_before;

ALTER TABLE order_return_requests
 ADD inventory_disposition VARCHAR(24) NULL AFTER received_at,
 ADD inventory_warehouse_id BIGINT UNSIGNED NULL AFTER inventory_disposition,
 ADD inventory_processed_at TIMESTAMP NULL AFTER inventory_warehouse_id,
 ADD inventory_note VARCHAR(500) NULL AFTER inventory_processed_at,
 ADD CONSTRAINT order_return_inventory_warehouse_fk FOREIGN KEY(inventory_warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL;

CREATE TABLE inventory_adjustment_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 store_id BIGINT UNSIGNED NOT NULL,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 product_variant_id BIGINT UNSIGNED NULL,
 expected_quantity BIGINT UNSIGNED NOT NULL,
 requested_quantity BIGINT UNSIGNED NOT NULL,
 reason TEXT NOT NULL,
 evidence_path VARCHAR(255) NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending',
 requested_by BIGINT UNSIGNED NOT NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 review_note TEXT NULL,
 reviewed_at TIMESTAMP NULL,
 applied_at TIMESTAMP NULL,
 accounting_journal_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 KEY inventory_adjustment_review_idx(store_id,status,created_at),
 KEY inventory_adjustment_stock_idx(warehouse_id,product_id,product_variant_id),
 CONSTRAINT inv_adj_store_fk FOREIGN KEY(store_id) REFERENCES stores(id) ON DELETE CASCADE,
 CONSTRAINT inv_adj_warehouse_fk FOREIGN KEY(warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT inv_adj_product_fk FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CONSTRAINT inv_adj_variant_fk FOREIGN KEY(product_variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT,
 CONSTRAINT inv_adj_requester_fk FOREIGN KEY(requested_by) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT inv_adj_reviewer_fk FOREIGN KEY(reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE inventory_account_mappings
 ADD adjustment_gain_account_id BIGINT UNSIGNED NULL AFTER grni_account_id,
 ADD adjustment_loss_account_id BIGINT UNSIGNED NULL AFTER adjustment_gain_account_id,
 ADD cogs_account_id BIGINT UNSIGNED NULL AFTER adjustment_loss_account_id,
 ADD CONSTRAINT inv_acct_adj_gain_fk FOREIGN KEY(adjustment_gain_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 ADD CONSTRAINT inv_acct_adj_loss_fk FOREIGN KEY(adjustment_loss_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT,
 ADD CONSTRAINT inv_acct_cogs_fk FOREIGN KEY(cogs_account_id) REFERENCES accounting_accounts(id) ON DELETE RESTRICT;

ALTER TABLE inventory_adjustment_requests
 ADD CONSTRAINT inv_adj_journal_fk FOREIGN KEY(accounting_journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT;

CREATE TABLE inventory_cost_movements (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 warehouse_stock_movement_id BIGINT UNSIGNED NOT NULL,
 warehouse_stock_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 order_item_id BIGINT UNSIGNED NOT NULL,
 accounting_journal_id BIGINT UNSIGNED NOT NULL,
 base_currency_code CHAR(3) NOT NULL,
 quantity BIGINT UNSIGNED NOT NULL,
 average_unit_cost DECIMAL(24,9) NOT NULL,
 cost_of_goods_sold DECIMAL(24,9) NOT NULL,
 quantity_before BIGINT UNSIGNED NOT NULL,
 quantity_after BIGINT UNSIGNED NOT NULL,
 value_before DECIMAL(24,9) NOT NULL,
 value_after DECIMAL(24,9) NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY inv_cost_move_stock_movement_unique(warehouse_stock_movement_id),
 UNIQUE KEY inv_cost_move_journal_unique(accounting_journal_id),
 KEY inv_cost_move_order_item_idx(order_id,order_item_id),
 CONSTRAINT inv_cost_move_stock_movement_fk FOREIGN KEY(warehouse_stock_movement_id) REFERENCES warehouse_stock_movements(id) ON DELETE RESTRICT,
 CONSTRAINT inv_cost_move_stock_fk FOREIGN KEY(warehouse_stock_id) REFERENCES warehouse_stocks(id) ON DELETE RESTRICT,
 CONSTRAINT inv_cost_move_order_fk FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE RESTRICT,
 CONSTRAINT inv_cost_move_order_item_fk FOREIGN KEY(order_item_id) REFERENCES order_items(id) ON DELETE RESTRICT,
 CONSTRAINT inv_cost_move_journal_fk FOREIGN KEY(accounting_journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_adjustment_valuations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 inventory_adjustment_request_id BIGINT UNSIGNED NOT NULL,
 warehouse_stock_id BIGINT UNSIGNED NOT NULL,
 accounting_journal_id BIGINT UNSIGNED NOT NULL,
 base_currency_code CHAR(3) NOT NULL,
 average_unit_cost DECIMAL(24,9) NOT NULL,
 quantity_before BIGINT UNSIGNED NOT NULL,
 quantity_after BIGINT UNSIGNED NOT NULL,
 value_before DECIMAL(24,9) NOT NULL,
 value_change DECIMAL(24,9) NOT NULL,
 value_after DECIMAL(24,9) NOT NULL,
 created_at TIMESTAMP NULL,
 updated_at TIMESTAMP NULL,
 PRIMARY KEY(id),
 UNIQUE KEY inv_adj_val_request_unique(inventory_adjustment_request_id),
 UNIQUE KEY inv_adj_val_journal_unique(accounting_journal_id),
 CONSTRAINT inv_adj_val_request_fk FOREIGN KEY(inventory_adjustment_request_id) REFERENCES inventory_adjustment_requests(id) ON DELETE RESTRICT,
 CONSTRAINT inv_adj_val_stock_fk FOREIGN KEY(warehouse_stock_id) REFERENCES warehouse_stocks(id) ON DELETE RESTRICT,
 CONSTRAINT inv_adj_val_journal_fk FOREIGN KEY(accounting_journal_id) REFERENCES accounting_journals(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
('2026_11_30_000015_create_cart_and_order_tables', 1),
('2026_11_30_000016_create_payment_and_ledger_tables', 1),
('2026_11_30_000017_create_vendor_finance_tables', 1),
('2026_11_30_000018_create_vendor_fulfillments_table', 1),
('2026_11_30_000019_create_order_return_requests_table', 1),
('2026_11_30_000020_create_workflow_engine_tables', 1),
('2026_11_30_000021_create_refund_processing_tables', 1),
('2026_11_30_000022_add_settlement_aware_refund_accounting', 1),
('2026_12_01_000024_create_native_accounting_core_tables', 1),
('2026_12_01_000025_create_digital_archive_and_accounting_parties', 1),
('2026_12_01_000026_create_support_ticket_tables', 1),
('2026_12_01_000027_create_credit_and_installment_tables', 1),
('2026_12_01_000028_create_bank_reconciliation_tables', 1),
('2026_12_01_000029_add_fiscal_year_base_currency_snapshot', 1),
('2026_12_01_000030_create_accounting_cash_flow_mappings_table', 1),
('2026_12_01_000031_create_bank_statement_imports_table', 1),
('2026_12_01_000032_create_inventory_movements_table', 1),
('2026_12_01_000033_create_product_variants_table', 1),
('2026_12_01_000034_create_multi_warehouse_inventory_tables', 1),
('2026_12_01_000035_add_order_warehouse_reservations', 1),
('2026_12_01_000036_create_warehouse_cycle_count_tables', 1),
('2026_12_01_000037_create_procurement_and_receiving_tables', 1),
('2026_12_01_000038_add_weighted_average_inventory_valuation', 1),
('2026_12_01_000039_create_inventory_account_mappings_table', 1),
('2026_12_01_000040_create_sales_invoice_tables', 1),
('2026_12_01_000041_create_supplier_invoice_matching_tables', 1),
('2026_12_01_000042_create_supplier_invoice_payments_table', 1),
('2026_12_01_000044_create_supplier_statement_reconciliation_tables', 1),
('2026_12_01_000045_create_supplier_statement_imports_table', 1),
('2026_12_01_000049_create_release_chunk_upload_tables', 1),
('2026_12_01_000054_create_release_update_plans_table', 1),
('2026_12_01_000055_create_release_backups_table', 1),
('2026_12_01_000056_create_release_database_backups_table', 1),
('2026_12_01_000058_create_release_backup_pair_verifications_table', 1),
('2026_12_01_000050_add_private_extraction_metadata_to_release_uploads', 1),
('2026_12_02_000001_add_image_path_to_product_variants_table', 1),
('2026_12_02_000003_add_return_inventory_disposition_and_quarantine', 1),
('2026_12_02_000004_create_inventory_adjustment_requests_table', 1),
('2026_12_02_000005_add_inventory_adjustment_accounting', 1),
('2026_12_02_000006_add_last_valued_stock_movement_pointer', 1),
('2026_12_02_000007_add_inventory_cogs_accounting', 1);

SET FOREIGN_KEY_CHECKS = 1;
