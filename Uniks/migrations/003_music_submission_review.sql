-- Apply once to an existing Uniks database.
-- MySQL/MariaDB compatible; back up your database first.
ALTER TABLE users
    ADD COLUMN relationship_manager_id BIGINT UNSIGNED DEFAULT NULL AFTER role,
    ADD CONSTRAINT fk_user_relationship_manager FOREIGN KEY (relationship_manager_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD INDEX idx_users_relationship_manager (relationship_manager_id);

ALTER TABLE tracks
    MODIFY partner_id BIGINT UNSIGNED NULL,
    MODIFY status ENUM('active','inactive','pending','rejected') NOT NULL DEFAULT 'pending',
    ADD COLUMN genre VARCHAR(100) DEFAULT NULL AFTER artist,
    ADD COLUMN album VARCHAR(180) DEFAULT NULL AFTER genre,
    ADD COLUMN source ENUM('admin','partner') NOT NULL DEFAULT 'partner' AFTER status,
    ADD COLUMN submitted_by BIGINT UNSIGNED DEFAULT NULL AFTER source,
    ADD COLUMN rights_confirmed TINYINT(1) NOT NULL DEFAULT 0 AFTER submitted_by,
    ADD COLUMN review_note VARCHAR(1000) DEFAULT NULL AFTER rights_confirmed,
    ADD COLUMN reviewed_by BIGINT UNSIGNED DEFAULT NULL AFTER review_note,
    ADD COLUMN reviewed_at DATETIME DEFAULT NULL AFTER reviewed_by,
    ADD CONSTRAINT fk_track_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_track_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL;

CREATE INDEX idx_tracks_status_source ON tracks(status, source, created_at);
