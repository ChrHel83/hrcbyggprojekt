-- Run once on an existing installation, with the application's database selected.
ALTER TABLE site_visits
    ADD COLUMN design_checks LONGTEXT DEFAULT NULL;
