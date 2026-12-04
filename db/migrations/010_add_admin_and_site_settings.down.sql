DROP TABLE IF EXISTS site_settings;

ALTER TABLE users
    DROP COLUMN `admin`;
