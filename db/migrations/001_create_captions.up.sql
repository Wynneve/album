CREATE TABLE captions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    photo_id INT UNSIGNED NOT NULL,
    writer_id INT UNSIGNED NOT NULL,
    font VARCHAR(100) NULL,
    size INT NULL,
    position_x INT NULL,
    position_y INT NULL,
    text TEXT NOT NULL,
    PRIMARY KEY (id),
    FOREIGN KEY (photo_id) REFERENCES photos(id),
    FOREIGN KEY (writer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;