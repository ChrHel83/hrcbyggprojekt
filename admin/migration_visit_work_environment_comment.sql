-- Run once on an existing installation, with the application's database selected.
ALTER TABLE site_visits
    ADD COLUMN work_environment_comment TEXT DEFAULT NULL;
