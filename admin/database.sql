CREATE DATABASE IF NOT EXISTS hrcbyggprojekt CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hrcbyggprojekt;

CREATE TABLE IF NOT EXISTS projects (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    case_number VARCHAR(200) NOT NULL DEFAULT '',
    property VARCHAR(200) NOT NULL DEFAULT '',
    municipality VARCHAR(200) NOT NULL DEFAULT '',
    address VARCHAR(200) NOT NULL DEFAULT '',
    developer_name VARCHAR(200) NOT NULL DEFAULT '',
    developer_contact VARCHAR(200) NOT NULL DEFAULT '',
    developer_email VARCHAR(254) NOT NULL DEFAULT '',
    inspector_name VARCHAR(200) NOT NULL DEFAULT '',
    inspector_company VARCHAR(200) NOT NULL DEFAULT '',
    inspector_email VARCHAR(254) NOT NULL DEFAULT '',
    building_permit_date DATE DEFAULT NULL,
    technical_consultation_date DATE DEFAULT NULL,
    technical_consultation_not_required TINYINT(1) NOT NULL DEFAULT 0,
    start_notice_date DATE DEFAULT NULL,
    start_notice_conditions TINYINT(1) NOT NULL DEFAULT 0,
    start_notice_conditions_details TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS site_visits (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    visit_date DATE NOT NULL,
    notes TEXT NOT NULL,
    project_snapshot LONGTEXT DEFAULT NULL,
    additional_attendees TEXT DEFAULT NULL,
    structured_attendees LONGTEXT DEFAULT NULL,
    temperature SMALLINT DEFAULT NULL,
    wind VARCHAR(20) DEFAULT NULL,
    cloudiness VARCHAR(20) DEFAULT NULL,
    precipitation VARCHAR(20) DEFAULT NULL,
    start_notice_condition_results LONGTEXT DEFAULT NULL,
    work_environment_plan_status VARCHAR(10) DEFAULT NULL,
    work_environment_plan_date DATE DEFAULT NULL,
    bas_p_name VARCHAR(200) DEFAULT NULL,
    bas_p_handler VARCHAR(200) DEFAULT NULL,
    bas_u_name VARCHAR(200) DEFAULT NULL,
    bas_u_handler VARCHAR(200) DEFAULT NULL,
    work_environment_comment TEXT DEFAULT NULL,
    design_checks LONGTEXT DEFAULT NULL,
    production_checks LONGTEXT DEFAULT NULL,
    control_plan_date DATE DEFAULT NULL,
    control_plan_signing_status VARCHAR(10) DEFAULT NULL,
    control_plan_remark TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT site_visits_project_fk FOREIGN KEY (project_id) REFERENCES projects (id)
) ENGINE=InnoDB;
