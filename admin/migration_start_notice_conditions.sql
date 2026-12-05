-- Run once on an existing installation, with the application's database selected.
ALTER TABLE projects
    ADD COLUMN start_notice_conditions_details TEXT DEFAULT NULL;
