-- Run this once against the existing `uniks` database.
CREATE TABLE IF NOT EXISTS partner_devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL UNIQUE,
    bluetooth_device_id VARCHAR(255) NOT NULL UNIQUE,
    device_name VARCHAR(180) DEFAULT NULL,
    assigned_by BIGINT UNSIGNED NOT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_partner_device_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_partner_device_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id),
    INDEX idx_partner_devices_bluetooth_id (bluetooth_device_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS partner_device_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL,
    previous_bluetooth_device_id VARCHAR(255) DEFAULT NULL,
    new_bluetooth_device_id VARCHAR(255) NOT NULL,
    device_name VARCHAR(180) DEFAULT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_device_history_partner FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_device_history_actor FOREIGN KEY (changed_by) REFERENCES users(id),
    INDEX idx_device_history_partner_date (partner_id, changed_at)
) ENGINE=InnoDB;
