-- BuildCalc Accounts: MariaDB / MySQL 8, fresh database (does not modify legacy data).
CREATE DATABASE IF NOT EXISTS buildcalc_accounts CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE buildcalc_accounts;
CREATE TABLE IF NOT EXISTS user_account (
 user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL UNIQUE,
 password_hash VARCHAR(255) CHARACTER SET ascii NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS project (
 project_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 client_id VARCHAR(64) CHARACTER SET ascii NOT NULL,
 project_name VARCHAR(70) NOT NULL,
 budget_kzt DECIMAL(15,2) NOT NULL DEFAULT 0 CHECK (budget_kzt BETWEEN 0 AND 1000000000000),
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY owner_client (user_id,client_id),
 FOREIGN KEY (user_id) REFERENCES user_account(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS estimate_item (
 item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 project_id INT UNSIGNED NOT NULL,
 client_id VARCHAR(64) CHARACTER SET ascii NOT NULL,
 position_no SMALLINT UNSIGNED NOT NULL,
 material_type ENUM('paint','tile','brick') NOT NULL,
 label VARCHAR(70) NOT NULL,
 inputs_json JSON NOT NULL,
 pack_mode ENUM('cheapest','leastSurplus') NULL,
 pack_prices_json JSON NULL,
 UNIQUE KEY project_client (project_id,client_id),
 UNIQUE KEY project_position (project_id,position_no),
 FOREIGN KEY (project_id) REFERENCES project(project_id) ON DELETE CASCADE
) ENGINE=InnoDB;
