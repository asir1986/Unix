CREATE DATABASE IF NOT EXISTS uniks CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE uniks;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin','audio_partner','audio_partner_sales','advertiser','advertiser_sales','video_partner') NOT NULL,
    relationship_manager_id BIGINT UNSIGNED DEFAULT NULL,
    paid_ads_cycle_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active','suspended','pending') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_user_ad_cycle CHECK (paid_ads_cycle_count <= 2),
    CONSTRAINT fk_user_relationship_manager FOREIGN KEY (relationship_manager_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_users_role_status (role, status),
    INDEX idx_users_relationship_manager (relationship_manager_id)
) ENGINE=InnoDB;

CREATE TABLE platform_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE wallets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    total_earned DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    available_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    pending_payout DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tracks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED DEFAULT NULL,
    title VARCHAR(180) NOT NULL,
    artist VARCHAR(180) NOT NULL,
    genre VARCHAR(100) DEFAULT NULL,
    album VARCHAR(180) DEFAULT NULL,
    file_path VARCHAR(500) NOT NULL,
    cover_image VARCHAR(500) DEFAULT NULL,
    duration INT UNSIGNED NOT NULL DEFAULT 0,
    plays_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active','inactive','pending','rejected') NOT NULL DEFAULT 'pending',
    source ENUM('admin','partner') NOT NULL DEFAULT 'partner',
    submitted_by BIGINT UNSIGNED DEFAULT NULL,
    rights_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    review_note VARCHAR(1000) DEFAULT NULL,
    reviewed_by BIGINT UNSIGNED DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_track_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_track_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_track_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_tracks_partner_status (partner_id, status),
    INDEX idx_tracks_status_source (status, source, created_at)
) ENGINE=InnoDB;

CREATE TABLE routes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    route_name VARCHAR(180) NOT NULL UNIQUE,
    waypoints_json JSON NOT NULL,
    corridor_meters SMALLINT UNSIGNED NOT NULL DEFAULT 150,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_route_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_route_corridor CHECK (corridor_meters BETWEEN 25 AND 1000),
    INDEX idx_routes_status_name (status, route_name)
) ENGINE=InnoDB;

CREATE TABLE ads (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    advertiser_id BIGINT UNSIGNED DEFAULT NULL,
    title VARCHAR(180) NOT NULL,
    ad_type ENUM('campaign','default_uniks') NOT NULL,
    audio_file_path VARCHAR(500) NOT NULL,
    duration INT UNSIGNED NOT NULL DEFAULT 0,
    payout_rate DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
    impressions_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active','inactive','pending') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_advertiser FOREIGN KEY (advertiser_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_ads_type_status (ad_type, status)
) ENGINE=InnoDB;

CREATE TABLE ad_route_targets (
    ad_id BIGINT UNSIGNED NOT NULL,
    route_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ad_id, route_id),
    CONSTRAINT fk_ad_route_ad FOREIGN KEY (ad_id) REFERENCES ads(id) ON DELETE CASCADE,
    CONSTRAINT fk_ad_route_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    INDEX idx_ad_route_route (route_id, ad_id)
) ENGINE=InnoDB;

CREATE TABLE partner_routes (
    partner_id BIGINT UNSIGNED PRIMARY KEY,
    route_id BIGINT UNSIGNED NOT NULL,
    selected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_partner_route_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_partner_route_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    INDEX idx_partner_routes_route (route_id)
) ENGINE=InnoDB;

CREATE TABLE playback_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    track_id BIGINT UNSIGNED DEFAULT NULL,
    ad_id BIGINT UNSIGNED DEFAULT NULL,
    route_id BIGINT UNSIGNED DEFAULT NULL,
    ad_type ENUM('campaign','default_uniks') DEFAULT NULL,
    partner_id BIGINT UNSIGNED NOT NULL,
    listener_id BIGINT UNSIGNED NOT NULL,
    credited_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    completion_token CHAR(64) NOT NULL UNIQUE,
    played_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_track FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE SET NULL,
    CONSTRAINT fk_log_ad FOREIGN KEY (ad_id) REFERENCES ads(id) ON DELETE SET NULL,
    CONSTRAINT fk_log_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL,
    CONSTRAINT fk_log_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_log_listener FOREIGN KEY (listener_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_logs_partner_date (partner_id, played_at),
    INDEX idx_logs_listener_date (listener_id, played_at)
) ENGINE=InnoDB;

CREATE TABLE ad_playback_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    ad_id BIGINT UNSIGNED NOT NULL,
    partner_id BIGINT UNSIGNED NOT NULL,
    listener_id BIGINT UNSIGNED NOT NULL,
    track_id BIGINT UNSIGNED DEFAULT NULL,
    route_id BIGINT UNSIGNED DEFAULT NULL,
    expires_at DATETIME NOT NULL,
    completed_at DATETIME DEFAULT NULL,
    cancelled_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ad_session_ad FOREIGN KEY (ad_id) REFERENCES ads(id) ON DELETE CASCADE,
    CONSTRAINT fk_ad_session_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ad_session_listener FOREIGN KEY (listener_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ad_session_track FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE SET NULL,
    CONSTRAINT fk_ad_session_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL,
    INDEX idx_ad_session_expiry (expires_at, completed_at)
) ENGINE=InnoDB;

CREATE TABLE transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wallet_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    type ENUM('ad_earning','withdrawal','adjustment') NOT NULL,
    description VARCHAR(255) NOT NULL,
    status ENUM('pending','completed','rejected') NOT NULL DEFAULT 'completed',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_transaction_wallet FOREIGN KEY (wallet_id) REFERENCES wallets(id) ON DELETE CASCADE,
    INDEX idx_transactions_wallet_date (wallet_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE partner_payout_profiles (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    bank_name VARCHAR(120) DEFAULT NULL,
    account_name VARCHAR(120) DEFAULT NULL,
    account_number VARCHAR(80) DEFAULT NULL,
    upi_id VARCHAR(120) DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_payout_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tickets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    subject VARCHAR(180) NOT NULL,
    category VARCHAR(80) NOT NULL,
    priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    message TEXT NOT NULL,
    attachment_path VARCHAR(500) DEFAULT NULL,
    status ENUM('open','in_progress','resolved') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ticket_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_tickets_user_date (user_id, created_at)
) ENGINE=InnoDB;

INSERT INTO platform_settings (setting_key, setting_value) VALUES
('ad_interval_seconds', '120'),
('payout_per_paid_ad', '0.14')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- Demo account password is "password" (change it immediately on a public installation).
INSERT INTO users (id, name, email, password_hash, role, status) VALUES
(1, 'Uniks Admin', 'admin@uniks.local', '$2y$10$8Rb78cT.0GuQ31XdxxoyauMbn0G5OKxKsCQesjwdECyi9dCrGWaoS', 'admin', 'active'),
(2, 'Rohan Mehta', 'partner@uniks.local', '$2y$10$8Rb78cT.0GuQ31XdxxoyauMbn0G5OKxKsCQesjwdECyi9dCrGWaoS', 'audio_partner', 'active'),
(3, 'Sample Advertiser', 'advertiser@uniks.local', '$2y$10$8Rb78cT.0GuQ31XdxxoyauMbn0G5OKxKsCQesjwdECyi9dCrGWaoS', 'advertiser', 'active')
ON DUPLICATE KEY UPDATE email = VALUES(email);

INSERT INTO wallets (user_id, total_earned, available_balance, pending_payout)
VALUES (2, 1240.00, 428.50, 0.00)
ON DUPLICATE KEY UPDATE user_id = VALUES(user_id);

INSERT INTO partner_payout_profiles (user_id, bank_name, account_name, account_number, upi_id)
VALUES (2, 'HDFC Bank', 'Rohan Mehta', '4821', 'rohan@upi')
ON DUPLICATE KEY UPDATE user_id = VALUES(user_id);

INSERT INTO tracks (partner_id, title, artist, file_path, cover_image, duration, status) VALUES
(2, 'Morning Espresso Jazz', 'Cafe Collective', 'uploads/tracks/morning-espresso-jazz.mp3', NULL, 196, 'active'),
(2, 'Peak Hour Indie', 'The Paper Planes', 'uploads/tracks/peak-hour-indie.mp3', NULL, 218, 'active'),
(2, 'Sunlit Lounge Acoustic', 'Mira Sol', 'uploads/tracks/sunlit-lounge-acoustic.mp3', NULL, 204, 'active'),
(2, 'Deep Focus Instrumental', 'Northbound', 'uploads/tracks/deep-focus-instrumental.mp3', NULL, 242, 'active');

INSERT INTO ads (advertiser_id, title, ad_type, audio_file_path, duration, payout_rate, status) VALUES
(3, 'FreshBrew Coffee — Morning Blend', 'campaign', 'uploads/ads/freshbrew-morning.mp3', 15, 0.1400, 'active'),
(3, 'CityRide — Your Next Stop', 'campaign', 'uploads/ads/cityride-next-stop.mp3', 20, 0.1800, 'active'),
(NULL, 'Discover more with Uniks', 'default_uniks', 'uploads/ads/uniks-promo.mp3', 12, 0.0000, 'active');

INSERT INTO transactions (wallet_id, amount, type, description, status)
SELECT id, 1.40, 'ad_earning', 'Campaign ad earnings — sample', 'completed'
FROM wallets WHERE user_id = 2;

INSERT INTO tickets (user_id, subject, category, priority, message, status) VALUES
(2, 'Audio volume dip after track transition', 'Playback', 'normal', 'Volume dips briefly when a new track begins on my speaker.', 'in_progress'),
(2, 'Speaker reconnection timeout', 'Bluetooth', 'low', 'The patio speaker sometimes takes a few seconds to reconnect.', 'resolved');

-- One-time partner audio-output registration with staff reset history.
CREATE TABLE IF NOT EXISTS partner_devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL UNIQUE,
    audio_output_device_id VARCHAR(255) NOT NULL UNIQUE,
    device_name VARCHAR(180) DEFAULT NULL,
    assigned_by BIGINT UNSIGNED NOT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_partner_device_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_partner_device_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id),
    INDEX idx_partner_devices_output_id (audio_output_device_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS partner_device_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL,
    previous_audio_output_device_id VARCHAR(255) DEFAULT NULL,
    new_audio_output_device_id VARCHAR(255) DEFAULT NULL,
    device_name VARCHAR(180) DEFAULT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    action ENUM('assigned','replaced','reset') NOT NULL DEFAULT 'assigned',
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_device_history_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_device_history_actor FOREIGN KEY (changed_by) REFERENCES users(id),
    INDEX idx_device_history_partner_date (partner_id, changed_at)
) ENGINE=InnoDB;
