-- Run once on an existing installation, with the application's database selected.
ALTER TABLE site_visits
    ADD COLUMN work_environment_plan_status VARCHAR(10) DEFAULT NULL,
    ADD COLUMN work_environment_plan_date DATE DEFAULT NULL;
