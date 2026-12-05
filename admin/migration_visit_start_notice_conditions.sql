-- Run once on an existing installation, with the application's database selected.
ALTER TABLE site_visits
    ADD COLUMN start_notice_condition_results LONGTEXT DEFAULT NULL;
