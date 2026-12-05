-- Run once on an existing installation, with the application's database selected.
ALTER TABLE projects
    ADD COLUMN case_number VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN property VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN municipality VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN address VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN developer_name VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN developer_contact VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN developer_email VARCHAR(254) NOT NULL DEFAULT '',
    ADD COLUMN inspector_name VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN inspector_company VARCHAR(200) NOT NULL DEFAULT '',
    ADD COLUMN inspector_email VARCHAR(254) NOT NULL DEFAULT '',
    ADD COLUMN building_permit_date DATE DEFAULT NULL,
    ADD COLUMN technical_consultation_date DATE DEFAULT NULL,
    ADD COLUMN technical_consultation_not_required TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN start_notice_date DATE DEFAULT NULL,
    ADD COLUMN start_notice_conditions TINYINT(1) NOT NULL DEFAULT 0;
