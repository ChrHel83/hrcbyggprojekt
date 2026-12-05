-- Körs en gång för befintliga installationer efter säkerhetskopiering.
ALTER TABLE site_visits
    ADD COLUMN control_plan_remark TEXT DEFAULT NULL;
