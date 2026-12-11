-- Apply once to an existing Uniks database after migration 001.
ALTER TABLE partner_devices
    CHANGE COLUMN bluetooth_device_id audio_output_device_id VARCHAR(255) NOT NULL;

ALTER TABLE partner_device_history
    CHANGE COLUMN previous_bluetooth_device_id previous_audio_output_device_id VARCHAR(255) DEFAULT NULL,
    CHANGE COLUMN new_bluetooth_device_id new_audio_output_device_id VARCHAR(255) DEFAULT NULL,
    ADD COLUMN action ENUM('assigned','replaced','reset') NOT NULL DEFAULT 'assigned';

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

ALTER TABLE playback_logs
    ADD COLUMN route_id BIGINT UNSIGNED DEFAULT NULL AFTER ad_id,
    ADD CONSTRAINT fk_log_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL;

ALTER TABLE ad_playback_sessions
    ADD COLUMN route_id BIGINT UNSIGNED DEFAULT NULL AFTER track_id,
    ADD CONSTRAINT fk_ad_session_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL;
