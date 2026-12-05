-- Run once on an existing installation, with the application's database selected.
ALTER TABLE site_visits
    ADD COLUMN temperature SMALLINT DEFAULT NULL,
    ADD COLUMN wind VARCHAR(20) DEFAULT NULL,
    ADD COLUMN cloudiness VARCHAR(20) DEFAULT NULL,
    ADD COLUMN precipitation VARCHAR(20) DEFAULT NULL;
