CREATE TABLE photos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    file VARCHAR(200) NOT NULL,
    uploader_id INT UNSIGNED NOT NULL,
    hash VARCHAR(100) NOT NULL,
    is_public BOOLEAN NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY unique_photos_hash (hash),
    FOREIGN KEY (uploader_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;