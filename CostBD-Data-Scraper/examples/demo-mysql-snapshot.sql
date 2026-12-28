-- CostBD scraper catalog snapshot
-- Import into an EMPTY staging database. Do not use --force.
-- Contains no DROP, TRUNCATE, database selection or server credentials.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET @costbd_saved_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

CREATE TABLE `scraper_sources` (id BIGINT UNSIGNED PRIMARY KEY,
 name VARCHAR(150) NOT NULL,
 created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_brands` (id BIGINT UNSIGNED PRIMARY KEY,
 name VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_categories` (id BIGINT UNSIGNED PRIMARY KEY,
 parent_id BIGINT UNSIGNED NULL,
 name VARCHAR(255) NOT NULL,
 full_path VARCHAR(1024) NOT NULL,
 FOREIGN KEY (parent_id) REFERENCES scraper_categories(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_stores` (id BIGINT UNSIGNED PRIMARY KEY,
 name VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_products` (id BIGINT UNSIGNED PRIMARY KEY,
 identity CHAR(64) NOT NULL UNIQUE,
 brand_id BIGINT UNSIGNED NULL,
 category_id BIGINT UNSIGNED NULL,
 name VARCHAR(500) NOT NULL,
 model VARCHAR(255) NOT NULL,
 gtin VARCHAR(14) NOT NULL,
 FOREIGN KEY (brand_id) REFERENCES scraper_brands(id),
 FOREIGN KEY (category_id) REFERENCES scraper_categories(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_product_variants` (id BIGINT UNSIGNED PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 attributes JSON NOT NULL,
 FOREIGN KEY (product_id) REFERENCES scraper_products(id),
 UNIQUE KEY variant_product (id,product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_variant_attributes` (id BIGINT UNSIGNED PRIMARY KEY,
 variant_id BIGINT UNSIGNED NOT NULL,
 attribute_key TEXT NOT NULL,
 attribute_value LONGTEXT NOT NULL,
 FOREIGN KEY (variant_id) REFERENCES scraper_product_variants(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_product_specifications` (id BIGINT UNSIGNED PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 spec_name TEXT NOT NULL,
 spec_value LONGTEXT NOT NULL,
 FOREIGN KEY (product_id) REFERENCES scraper_products(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_offers` (id BIGINT UNSIGNED PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NULL,
 source_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(1000) NOT NULL,
 retailer_url TEXT NOT NULL,
 image_url TEXT NOT NULL,
 price DECIMAL(14,4) NOT NULL,
 currency CHAR(3) NOT NULL,
 availability VARCHAR(100) NOT NULL,
 updated_at DATETIME NOT NULL,
 FOREIGN KEY (product_id) REFERENCES scraper_products(id),
 FOREIGN KEY (variant_id,product_id) REFERENCES scraper_product_variants(id,product_id),
 FOREIGN KEY (source_id) REFERENCES scraper_sources(id),
 FOREIGN KEY (store_id) REFERENCES scraper_stores(id),
 INDEX product_store (product_id,store_id),
 INDEX source_id_idx (source_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scraper_price_history` (id BIGINT UNSIGNED PRIMARY KEY,
 offer_id BIGINT UNSIGNED NOT NULL,
 price DECIMAL(14,4) NOT NULL,
 currency CHAR(3) NOT NULL,
 observed_at DATETIME NOT NULL,
 FOREIGN KEY (offer_id) REFERENCES scraper_offers(id),
 INDEX offer_time (offer_id,observed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;
INSERT INTO `scraper_sources` (`id`, `name`, `created_at`) VALUES
(1, 'Synthetic demo', '2026-12-26 05:55:41');
INSERT INTO `scraper_brands` (`id`, `name`) VALUES
(1, 'Demo');
INSERT INTO `scraper_categories` (`id`, `parent_id`, `name`, `full_path`) VALUES
(1, NULL, 'Kitchen', 'Kitchen'),
(2, 1, 'Kettles', 'Kitchen > Kettles');
INSERT INTO `scraper_stores` (`id`, `name`) VALUES
(1, 'Demo Store A'),
(2, 'Demo Store B');
INSERT INTO `scraper_products` (`id`, `identity`, `brand_id`, `category_id`, `name`, `model`, `gtin`) VALUES
(1, 'fc803e2ee15e6d1b32df3fba47e39151e28a6650254872d882ed4592509f3dd9', 1, 2, 'Demo Kettle 2L', 'K2', '');
INSERT INTO `scraper_product_variants` (`id`, `product_id`, `attributes`) VALUES
(1, 1, '{"capacity": "2 l"}');
INSERT INTO `scraper_variant_attributes` (`id`, `variant_id`, `attribute_key`, `attribute_value`) VALUES
(1, 1, 'capacity', '2 l');
INSERT INTO `scraper_product_specifications` (`id`, `product_id`, `spec_name`, `spec_value`) VALUES
(1, 1, 'Note', 'Owner''s manual — বাংলা'),
(2, 1, 'Power', '1500 W');
INSERT INTO `scraper_offers` (`id`, `product_id`, `variant_id`, `source_id`, `store_id`, `external_id`, `retailer_url`, `image_url`, `price`, `currency`, `availability`, `updated_at`) VALUES
(1, 1, 1, 1, 1, 'a-1', 'https://store-a.example/kettle', '', 1850.0000, 'BDT', 'in_stock', '2026-12-26 05:55:41'),
(2, 1, 1, 1, 2, 'b-1', 'https://store-b.example/kettle', '', 1900.0000, 'BDT', 'in_stock', '2026-12-26 05:55:41');
INSERT INTO `scraper_price_history` (`id`, `offer_id`, `price`, `currency`, `observed_at`) VALUES
(1, 1, 1850.0000, 'BDT', '2026-12-26 05:55:41'),
(2, 2, 1900.0000, 'BDT', '2026-12-26 05:55:41');
COMMIT;
SET SESSION sql_mode = @costbd_saved_sql_mode;
