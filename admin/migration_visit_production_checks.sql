-- Körs en gång för befintliga installationer efter säkerhetskopiering.
ALTER TABLE site_visits
    ADD COLUMN production_checks LONGTEXT DEFAULT NULL;
