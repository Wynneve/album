ALTER TABLE photos
    ADD COLUMN is_document BOOLEAN NOT NULL DEFAULT 0 AFTER is_public,
    ADD COLUMN content TEXT NOT NULL DEFAULT '' AFTER is_document;
