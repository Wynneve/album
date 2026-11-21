ALTER TABLE photos
    DROP INDEX index_photos_hash,
    ADD UNIQUE KEY unique_photos_hash (hash);
