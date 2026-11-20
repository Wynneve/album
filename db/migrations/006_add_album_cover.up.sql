ALTER TABLE albums
    ADD COLUMN cover_id INT UNSIGNED NULL AFTER hash,
    ADD CONSTRAINT fk_albums_cover_photo
        FOREIGN KEY (cover_id) REFERENCES photos(id) ON DELETE SET NULL;
