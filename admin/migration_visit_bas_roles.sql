-- Run once on an existing installation, with the application's database selected.
ALTER TABLE site_visits
    ADD COLUMN bas_p_name VARCHAR(200) DEFAULT NULL,
    ADD COLUMN bas_p_handler VARCHAR(200) DEFAULT NULL,
    ADD COLUMN bas_u_name VARCHAR(200) DEFAULT NULL,
    ADD COLUMN bas_u_handler VARCHAR(200) DEFAULT NULL;
