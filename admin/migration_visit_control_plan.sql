-- Körs en gång för befintliga installationer efter säkerhetskopiering.
ALTER TABLE site_visits
    ADD COLUMN control_plan_date DATE DEFAULT NULL,
    ADD COLUMN control_plan_signing_status VARCHAR(10) DEFAULT NULL;
