ALTER TABLE users
    ADD COLUMN `admin` BOOLEAN NOT NULL DEFAULT 0 AFTER name;

CREATE TABLE site_settings (
    setting_key VARCHAR(64) NOT NULL,
    setting_value VARCHAR(64) NOT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO site_settings (setting_key, setting_value) VALUES
    ('photo_upload_limit_mb', '32'),
    ('video_upload_limit_mb', '256');
