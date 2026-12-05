-- Run once on an existing installation, with the application's database selected.
ALTER TABLE site_visits
    ADD COLUMN project_snapshot LONGTEXT DEFAULT NULL,
    ADD COLUMN additional_attendees TEXT DEFAULT NULL;
