ALTER TABLE photos
    DROP INDEX unique_photos_hash,
    ADD INDEX index_photos_hash (hash);
