ALTER TABLE photos
    DROP FOREIGN KEY photos_ibfk_1,
    ADD CONSTRAINT fk_photos_uploader_user
        FOREIGN KEY (uploader_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE captions
    DROP FOREIGN KEY captions_ibfk_1,
    DROP FOREIGN KEY captions_ibfk_2,
    ADD CONSTRAINT fk_captions_photo
        FOREIGN KEY (photo_id) REFERENCES photos(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_captions_writer
        FOREIGN KEY (writer_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE albums
    DROP FOREIGN KEY albums_ibfk_1,
    ADD CONSTRAINT fk_albums_author
        FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE albums_photos
    DROP FOREIGN KEY albums_photos_ibfk_1,
    DROP FOREIGN KEY albums_photos_ibfk_2,
    ADD CONSTRAINT fk_albums_photos_album
        FOREIGN KEY (album_id) REFERENCES albums(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_albums_photos_photo
        FOREIGN KEY (photo_id) REFERENCES photos(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_albums_photos_author
        FOREIGN KEY (author) REFERENCES users(id) ON DELETE CASCADE;
