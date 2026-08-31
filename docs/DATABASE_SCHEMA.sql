-- =====================================================================
-- Web-Based Census Record Management System with E-Services Portal
-- Database schema — derived from the approved Data Dictionaries
-- (Tables 1-10 in the proposal) + the Paste-Ready Revisions (BHW role,
-- 4-document list, Household vs Revenue split, Activity Logs,
-- Backup & Restore).
--
-- "-- FROM THESIS" = matches a data dictionary table in the proposal.
-- "-- PROPOSED ADDITION" = fills a gap the revisions created, or
--   defines something the dictionary referenced as a foreign key but
--   never gave its own table (user_access, payment_type,
--   document_request_status). CONFIRM these with your adviser before
--   the defense if the panel expects the ERD/data dictionary to match
--   the code 1:1 — you may want to add these tables/figures to the
--   written proposal too.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- Lookup tables -- PROPOSED ADDITION
-- ---------------------------------------------------------------------

CREATE TABLE user_access (
  id INT AUTO_INCREMENT PRIMARY KEY,
  access_name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT INTO user_access (access_name) VALUES
  ('System Administrator'),
  ('Barangay Secretary'),
  ('Barangay Chairman'),
  ('Barangay Health Worker');

CREATE TABLE document_request_status (
  id INT AUTO_INCREMENT PRIMARY KEY,
  status_name VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT INTO document_request_status (status_name) VALUES
  ('Submitted'), ('Evaluation'), ('Completed');

CREATE TABLE payment_type (
  id INT AUTO_INCREMENT PRIMARY KEY,
  type_name VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT INTO payment_type (type_name) VALUES
  ('E-Wallet'), ('Bank Transfer'), ('PayMongo (Test Mode)');

-- ---------------------------------------------------------------------
-- Table 6: document_type -- FROM THESIS
-- Seeded with the CANONICAL 4-document list (revision #10).
-- ---------------------------------------------------------------------
CREATE TABLE document_type (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doctype_name VARCHAR(50) NOT NULL,
  doc_filename LONGTEXT
) ENGINE=InnoDB;

INSERT INTO document_type (doctype_name) VALUES
  ('Barangay Clearance'),
  ('Certificate of Indigency'),
  ('Certificate of Residency'),
  ('Barangay ID');

-- ---------------------------------------------------------------------
-- households -- PROPOSED ADDITION
-- Needed because revision #9 splits "Household Records" into its own
-- module. resident_records gets a household_id FK to belong to one.
-- ---------------------------------------------------------------------
CREATE TABLE households (
  id INT AUTO_INCREMENT PRIMARY KEY,
  household_number VARCHAR(20) NOT NULL UNIQUE,
  address VARCHAR(150),
  sitio VARCHAR(50),
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 2: resident_records -- FROM THESIS (+ household_id FK added)
-- username/password -- PROPOSED ADDITION (Phase 2, confirm with adviser):
-- the original dictionary's `users` table is for STAFF logins only
-- (its user_access FK only seeds the 4 staff roles - System
-- Administrator/Secretary/Chairman/BHW - there is no "Resident" row).
-- Residents self-register per MODULE_SPEC.md's Registration section
-- ("name/contact/email/username/password"), so their login credentials
-- live here instead, on the record the portal account actually
-- represents. Nullable because BHW/Secretary-encoded offline residents
-- (no portal account) won't have a username/password.
--
-- verification_status / id_document_* / gps_* / verified_* / rejection_reason
-- -- PROPOSED ADDITION (Phase 6B, confirm with adviser): supports the
-- Registration verification step in MODULE_SPEC.md ("must verify via
-- GPS location check + uploaded valid government ID... only after
-- verification does the resident get full e-services access"). Kept on
-- THIS table, not `users` -- same reasoning as username/password above:
-- residents aren't staff. verification_status defaults to NULL (not
-- 'Pending') because it's only meaningful for self-registered accounts;
-- a BHW/Secretary-encoded resident with no username has no registration
-- to verify. register.php sets it to 'Pending' explicitly on insert.
-- verified_by is nullable and points at the STAFF `users` row (Admin or
-- Secretary) who approved/rejected, for audit purposes -- mirrors the
-- verified_by pattern already used on survey_submissions.
-- ---------------------------------------------------------------------
CREATE TABLE resident_records (
  id INT AUTO_INCREMENT PRIMARY KEY,
  household_id INT NULL,
  firstname VARCHAR(50) NOT NULL,
  midname VARCHAR(50),
  lastname VARCHAR(50) NOT NULL,
  dob DATE,
  gender VARCHAR(10),
  civil_status VARCHAR(20),
  religion VARCHAR(50),
  nationality VARCHAR(50),
  pob TEXT,
  email VARCHAR(50),
  username VARCHAR(30) NULL UNIQUE,
  password VARCHAR(255) NULL,
  contact_no VARCHAR(20),
  national_id_no VARCHAR(50),
  sitio VARCHAR(50),
  vaccination_status INT,
  occupation LONGTEXT,
  house_no VARCHAR(50),
  image LONGTEXT,
  voter_status VARCHAR(20),
  precinct_no VARCHAR(50),
  verification_status ENUM('Pending','Verified','Rejected') NULL DEFAULT NULL,
  id_document_type VARCHAR(50) NULL,
  id_document_path VARCHAR(255) NULL,
  gps_lat DECIMAL(10,7) NULL,
  gps_lng DECIMAL(10,7) NULL,
  verified_by INT NULL,
  verified_date DATETIME NULL,
  rejection_reason TEXT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_resident_household FOREIGN KEY (household_id) REFERENCES households(id),
  CONSTRAINT fk_resident_verified_by FOREIGN KEY (verified_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 1: users -- FROM THESIS
-- password widened to fit a real password_hash() output (60-255 chars,
-- not the varchar(50) in the original dictionary).
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  fname VARCHAR(50) NOT NULL,
  lname VARCHAR(50) NOT NULL,
  mname VARCHAR(50),
  email VARCHAR(50) UNIQUE,
  username VARCHAR(30) NOT NULL UNIQUE,
  contact_no VARCHAR(50),
  password VARCHAR(255) NOT NULL,
  user_access INT NOT NULL,
  profile_pic TEXT,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  added_by INT NULL,
  date_modified DATETIME NULL,
  modified_by INT NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_users_access FOREIGN KEY (user_access) REFERENCES user_access(id),
  CONSTRAINT fk_users_added_by FOREIGN KEY (added_by) REFERENCES users(id),
  CONSTRAINT fk_users_modified_by FOREIGN KEY (modified_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 3: announcements -- FROM THESIS
-- ---------------------------------------------------------------------
CREATE TABLE announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  announcement_title VARCHAR(100) NOT NULL,
  announcement_desc LONGTEXT,
  file_name LONGTEXT,
  posted_by INT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_announcement_poster FOREIGN KEY (posted_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 4: blotters -- FROM THESIS
-- ---------------------------------------------------------------------
CREATE TABLE blotters (
  id INT AUTO_INCREMENT PRIMARY KEY,
  blotter_to VARCHAR(255),        -- complainee
  blotter_owner VARCHAR(255),     -- complainant
  blotter_title VARCHAR(255),
  blotter_desc LONGTEXT,
  status VARCHAR(20) DEFAULT 'Scheduled',   -- Active / Settled / Scheduled
  date_filed DATE,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 5: document_request -- FROM THESIS (+ optional resident_id,
-- + qr_code_value for the printed-document verification flow, Fig. 26)
-- ---------------------------------------------------------------------
CREATE TABLE document_request (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref_code VARCHAR(6) NOT NULL UNIQUE,
  resident_id INT NULL,                -- NULL for staff-encoded walk-ins
  doc_type INT NOT NULL,
  payment_type INT NULL,
  firstname VARCHAR(50) NOT NULL,
  midname VARCHAR(50),
  lastname VARCHAR(50) NOT NULL,
  dob DATE,
  pob TEXT,
  email VARCHAR(50),
  contactno VARCHAR(50),
  docreq_status INT NOT NULL,
  docreq_purpose LONGTEXT,
  transac_status VARCHAR(20) DEFAULT 'Pending',   -- Success / Failed / Pending
  qr_code_value VARCHAR(64) NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_docreq_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_docreq_doctype FOREIGN KEY (doc_type) REFERENCES document_type(id),
  CONSTRAINT fk_docreq_paytype FOREIGN KEY (payment_type) REFERENCES payment_type(id),
  CONSTRAINT fk_docreq_status FOREIGN KEY (docreq_status) REFERENCES document_request_status(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 7: officials_staffs -- FROM THESIS
-- ---------------------------------------------------------------------
CREATE TABLE officials_staffs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  firstname VARCHAR(50) NOT NULL,
  midname VARCHAR(50),
  lastname VARCHAR(50) NOT NULL,
  dob DATE,
  gender VARCHAR(10),
  civil_status VARCHAR(20),
  religion VARCHAR(50),
  nationality VARCHAR(50),
  pob TEXT,
  email VARCHAR(50),
  contact_no VARCHAR(20),
  national_id_no VARCHAR(50),
  sitio LONGTEXT,
  vaccination_status INT,
  occupation LONGTEXT,
  position VARCHAR(50),
  status TINYINT(1) DEFAULT 1,     -- 1 = active, 0 = inactive
  start_term YEAR,
  end_term YEAR,
  house_no VARCHAR(12),
  image LONGTEXT,
  voter_status VARCHAR(20),
  precinct_no VARCHAR(50),
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 8: transactions -- FROM THESIS (Revenue Records module, 2.6)
-- ---------------------------------------------------------------------
CREATE TABLE transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  docreq_id INT NOT NULL,
  payment_type INT,
  resident_name VARCHAR(50),
  amount DECIMAL(10,2) NOT NULL,
  transac_date DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_transac_docreq FOREIGN KEY (docreq_id) REFERENCES document_request(id),
  CONSTRAINT fk_transac_paytype FOREIGN KEY (payment_type) REFERENCES payment_type(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 9: user_logs -- FROM THESIS
-- This IS the Activity Logs module (2.8.2, added by the revisions).
-- ---------------------------------------------------------------------
CREATE TABLE user_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  description TEXT NOT NULL,
  log_date DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 10: court_reservations -- FROM THESIS
-- ---------------------------------------------------------------------
CREATE TABLE court_reservations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  resident_id INT NOT NULL,
  purpose LONGTEXT,
  reservation_date DATE NOT NULL,
  time_start DATETIME NOT NULL,
  time_end DATETIME NOT NULL,
  status VARCHAR(20) DEFAULT 'Pending',   -- Pending / Approved / Rejected
  date_created DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_court_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- survey_submissions -- PROPOSED ADDITION
-- Needed for revision #8: online survey answers must be checked for
-- duplicates/fraud against resident_records, then reviewed and
-- verified by the Secretary or an assigned BHW before being finalized.
-- ---------------------------------------------------------------------
CREATE TABLE survey_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  resident_id INT NULL,                 -- filled once matched/merged
  submitted_via VARCHAR(20) NOT NULL DEFAULT 'Online',  -- 'Online' | 'BHW-Assisted'
  submitted_data JSON NOT NULL,          -- raw survey answers pre-verification
  duplicate_flag TINYINT(1) DEFAULT 0,
  verification_status VARCHAR(20) DEFAULT 'Pending',    -- Pending | Verified | Rejected
  verified_by INT NULL,
  verified_date DATETIME NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_survey_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_survey_verifier FOREIGN KEY (verified_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- backup_logs -- PROPOSED ADDITION
-- Supports 2.8.3 Backup and Restore with its own audit trail, separate
-- from user_logs, so admins can see backup history at a glance.
-- ---------------------------------------------------------------------
CREATE TABLE backup_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  file_name VARCHAR(255) NOT NULL,
  created_by INT NOT NULL,
  date_created DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_backup_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;
