CREATE TABLE albums_photos (
    album_id INT UNSIGNED NOT NULL,
    photo_id INT UNSIGNED NOT NULL,
    author INT UNSIGNED NOT NULL,
    PRIMARY KEY (album_id, photo_id),
    FOREIGN KEY (album_id) REFERENCES albums(id),
    FOREIGN KEY (photo_id) REFERENCES photos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;