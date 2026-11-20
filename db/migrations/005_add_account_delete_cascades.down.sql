ALTER TABLE albums_photos
    DROP FOREIGN KEY fk_albums_photos_album,
    DROP FOREIGN KEY fk_albums_photos_photo,
    DROP FOREIGN KEY fk_albums_photos_author,
    ADD CONSTRAINT albums_photos_ibfk_1
        FOREIGN KEY (album_id) REFERENCES albums(id),
    ADD CONSTRAINT albums_photos_ibfk_2
        FOREIGN KEY (photo_id) REFERENCES photos(id);

ALTER TABLE albums
    DROP FOREIGN KEY fk_albums_author,
    ADD CONSTRAINT albums_ibfk_1
        FOREIGN KEY (author_id) REFERENCES users(id);

ALTER TABLE captions
    DROP FOREIGN KEY fk_captions_photo,
    DROP FOREIGN KEY fk_captions_writer,
    ADD CONSTRAINT captions_ibfk_1
        FOREIGN KEY (photo_id) REFERENCES photos(id),
    ADD CONSTRAINT captions_ibfk_2
        FOREIGN KEY (writer_id) REFERENCES users(id);

ALTER TABLE photos
    DROP FOREIGN KEY fk_photos_uploader_user,
    ADD CONSTRAINT photos_ibfk_1
        FOREIGN KEY (uploader_id) REFERENCES users(id);
