-- =====================================================================
-- Web-Based Census Record Management System with E-Services Portal
-- Database schema, derived from the approved Data Dictionaries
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
--   the code 1:1, you may want to add these tables/figures to the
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

-- 'Awaiting Payment' and 'Revoked' are 2026-10 additions (adviser, not
-- in the original data dictionary -- confirm; docs/plans/DOCREQ_REVISION_PLAN.md
-- §4). 'Completed' is shown to users as "Issued". 'Submitted' and
-- 'Evaluation' are retired once the revision's Phase 5 lands (kept as
-- rows so old FKs stay valid).
INSERT INTO document_request_status (status_name) VALUES
  ('Submitted'), ('Evaluation'), ('Completed'), ('Awaiting Payment'), ('Revoked');

CREATE TABLE payment_type (
  id INT AUTO_INCREMENT PRIMARY KEY,
  type_name VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- 'Cash' is a 2026-10 addition (adviser, not in the original data
-- dictionary -- confirm): payment at the counter for walk-in issuance
-- (docs/plans/DOCREQ_REVISION_PLAN.md D12).
INSERT INTO payment_type (type_name) VALUES
  ('E-Wallet'), ('Bank Transfer'), ('PayMongo'), ('Cash'), ('Credit/Debit Card');

-- ---------------------------------------------------------------------
-- Table 6: document_type -- FROM THESIS
-- Seeded with the CANONICAL 4-document list (revision #10).
--
-- fee_amount (2026-09, proposed addition, not in the original data
-- dictionary): the peso fee residents pay for this document, editable
-- by the Chairman/Secretary through 2.6.1 Document Fee Settings
-- (docs/MODULE_SPEC.md) instead of the old includes/document-fees.php
-- hardcoded constant. Same demo values as that constant carried
-- (Certificate of Indigency bumped to 100 for a working PayMongo demo 
-- see docs/testing/TESTING_GUIDE.md; it's normally free) so migrating an
-- existing database changes no behavior until staff actually edit a fee.
-- ---------------------------------------------------------------------
CREATE TABLE document_type (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doctype_name VARCHAR(50) NOT NULL,
  doc_filename LONGTEXT,
  fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  -- 2026-10 (adviser, not in the original data dictionary -- confirm):
  -- how many months an ISSUED document stays valid for its purpose,
  -- counted from its release date -- a policy/legal question, distinct
  -- from data retention (how long WE keep the request's personal data;
  -- see includes/data-retention.php). 0 = never expires. Editable by
  -- Chairman/Secretary alongside fee_amount on the Fees & Validity page
  -- (modules/admin/document-settings/); see includes/document-validity.php.
  -- This is the CURRENT policy applied to newly-released documents --
  -- see document_request.validity_months_at_release below for why a
  -- released document does not simply re-read this column forever.
  validity_months INT NOT NULL DEFAULT 6
) ENGINE=InnoDB;

INSERT INTO document_type (doctype_name, fee_amount, validity_months) VALUES
  ('Barangay Clearance', 50.00, 6),
  ('Certificate of Indigency', 50.00, 6),
  ('Certificate of Residency', 50.00, 6),
  ('Barangay ID', 50.00, 36);

-- ---------------------------------------------------------------------
-- document_purpose -- 2026-10 PROPOSED ADDITION (adviser, not in the
-- original data dictionary -- confirm). The predefined purposes offered
-- for each document, editable by Chairman/Secretary (Settings ->
-- Document Purposes). "Other" is NOT a row: it is purpose_id NULL plus
-- free text in document_request.docreq_purpose. A request snapshots the
-- label into docreq_purpose, so renaming/archiving a purpose never
-- changes an issued document. See docs/plans/DOCREQ_REVISION_PLAN.md §8.
-- ---------------------------------------------------------------------
CREATE TABLE document_purpose (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doc_type INT NOT NULL,
  label VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_docpurpose_doctype FOREIGN KEY (doc_type) REFERENCES document_type(id)
) ENGINE=InnoDB;

INSERT INTO document_purpose (doc_type, label, sort_order)
SELECT dt.id, p.label, p.sort_order
FROM document_type dt
JOIN (
            SELECT 'Barangay Clearance' doc, 'Employment / Job application' label, 10 sort_order
  UNION ALL SELECT 'Barangay Clearance', 'Business permit', 20
  UNION ALL SELECT 'Barangay Clearance', 'Police clearance', 30
  UNION ALL SELECT 'Barangay Clearance', 'NBI clearance', 40
  UNION ALL SELECT 'Barangay Clearance', 'Loan application', 50
  UNION ALL SELECT 'Barangay Clearance', 'Travel / Passport', 60
  UNION ALL SELECT 'Barangay Clearance', 'Firearm license', 70
  UNION ALL SELECT 'Certificate of Indigency', 'Medical / Hospital assistance', 10
  UNION ALL SELECT 'Certificate of Indigency', 'Burial assistance', 20
  UNION ALL SELECT 'Certificate of Indigency', 'Scholarship / Educational assistance', 30
  UNION ALL SELECT 'Certificate of Indigency', 'Financial assistance (DSWD / AICS)', 40
  UNION ALL SELECT 'Certificate of Indigency', 'PAO legal assistance', 50
  UNION ALL SELECT 'Certificate of Indigency', 'PhilHealth', 60
  UNION ALL SELECT 'Certificate of Residency', 'School enrollment', 10
  UNION ALL SELECT 'Certificate of Residency', 'Scholarship', 20
  UNION ALL SELECT 'Certificate of Residency', 'Bank account opening', 30
  UNION ALL SELECT 'Certificate of Residency', 'Postal ID / Government ID', 40
  UNION ALL SELECT 'Certificate of Residency', 'Voter registration', 50
  UNION ALL SELECT 'Certificate of Residency', 'Proof of address', 60
  UNION ALL SELECT 'Barangay ID', 'Identification', 10
  UNION ALL SELECT 'Barangay ID', 'Proof of residency', 20
) p ON p.doc = dt.doctype_name
ORDER BY dt.id, p.sort_order;

-- ---------------------------------------------------------------------
-- Table 1: users -- FROM THESIS
-- password widened to fit a real password_hash() output (60-255 chars,
-- not the varchar(50) in the original dictionary).
--
-- Moved ahead of Table 2 (resident_records) below: resident_records has
-- an FK to users(id) (verified_by), and MariaDB's InnoDB -- unlike
-- MySQL -- still requires the referenced table to exist at CREATE TABLE
-- time even with FOREIGN_KEY_CHECKS=0. Creating it out of order here
-- fails an import on stock XAMPP (MariaDB) with "#1824 - Failed to open
-- the referenced table 'users'".
-- ---------------------------------------------------------------------
-- Holds one non-person row as well: the archived `system` account
-- (includes/system-actor.php) that the data-retention job and scheduled
-- backups attribute their user_logs rows to. Created automatically on
-- first use; archived, so it can never log in. Confirm with the adviser.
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
  email_verified_at DATETIME NULL,   -- PROPOSED ADDITION (2026-10): email confirmed by a login code (docs/plans/OTP_PLAN.md)
  is_head_bhw TINYINT(1) NOT NULL DEFAULT 0,   -- PROPOSED ADDITION (2026-10-12): the Head BHW, who assigns a Health Worker to each sitio
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,        -- PROPOSED ADDITION (2026-10-12): a password the administrator set is temporary
  notice_version SMALLINT UNSIGNED NOT NULL DEFAULT 0,       -- PROPOSED ADDITION (2026-10-12): staff responsibilities notice agreed to
  notice_acknowledged_at DATETIME NULL,
  CONSTRAINT fk_users_access FOREIGN KEY (user_access) REFERENCES user_access(id),
  CONSTRAINT fk_users_added_by FOREIGN KEY (added_by) REFERENCES users(id),
  CONSTRAINT fk_users_modified_by FOREIGN KEY (modified_by) REFERENCES users(id)
) ENGINE=InnoDB;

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
  usual_residents TINYINT UNSIGNED NULL,     -- PROPOSED ADDITION (2026-11, defense panel C5): how many people usually live here (migrate-usual-residents.php)
  toilet_type VARCHAR(30) NULL,              -- PROPOSED ADDITION (2026-10-09, docs/plans/CENSUS_FIELDS_PLAN.md 7.5): CBMR household facts.
  water_source VARCHAR(30) NULL,             --   Option lists live in PHP, so they can change without a migration.
  garbage_disposal VARCHAR(30) NULL,         --   Applied via scripts/migrations/migrate-roster-fields.php --apply.
  facilities_updated_at DATETIME NULL,       --   When a BHW last confirmed the three facts above.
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
-- verification_status / id_document_* / verified_* / rejection_reason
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
--
-- last_seen_announcements -- PROPOSED ADDITION (Phase 9A, confirm with
-- adviser): timestamp of the last time this resident opened the
-- announcements notification bell / list. The resident portal's unread
-- badge counts announcements posted after this. Kept on THIS table, not
-- `users` -- residents aren't staff (same reasoning as username/password
-- and the verification_* columns above); the notification bell is
-- resident-only.
--
-- residency_status / date_of_death / place_of_death / cause_of_death /
-- moved_out_date / moved_out_to / status_remarks / status_updated_by /
-- status_updated_at -- PROPOSED ADDITION (Resident "weeding", confirm with
-- adviser): records a real-world life event -- a resident died or
-- permanently moved away -- WITHOUT archiving them. `residency_status` is
-- orthogonal to `archive`: `archive` stays a soft-delete for mistakes
-- (duplicates / encoding errors), `residency_status` marks a still-valid
-- historical record that must drop out of the current population, the
-- resident reports, and household member counts (every such query adds
-- `AND residency_status = 'Active'`). Fully reversible from the Resident
-- Records list. Only the columns relevant to the chosen status are
-- populated; a restore to 'Active' clears them all. status_updated_by /
-- _at are the audit stamp for the last change (mirrors verified_by /
-- verified_date above). Staff-facing label: "residency status".
--
-- email UNIQUE -- PROPOSED CHANGE (2026-09, confirm with adviser): the
-- original data dictionary didn't mark this unique. Added so resident
-- portal login can accept email as an alternative to username (see
-- get_resident_from_db() in includes/auth-helpers.php) without a lookup
-- ever matching more than one account. Applied via
-- scripts/migrations/migrate-resident-email-unique.php --apply, NOT by re-importing
-- this file -- that script also refuses to run (and lists the offending
-- rows) if any existing residents already share a non-blank email,
-- since only a human can decide which record should keep it.
--
-- notify_document_requests / notify_court_reservations /
-- notify_announcements -- PROPOSED ADDITION (Phase 17, confirm with
-- adviser): per-resident SMS opt-out flags, edited from the resident
-- Profile page ("Notification Preferences") and read by
-- includes/sms-helper.php's resident_wants_sms() before each of the
-- app's three SMS triggers (document request status change, court
-- reservation approve/reject, announcement broadcast). Applied via
-- scripts/migrations/migrate-notification-preferences.php --apply.
--
-- notify_document_requests / notify_court_reservations default to 1
-- (opted in) -- these are one-resident-at-a-time sends, and staff
-- flagged them as the notifications worth the SMS cost.
--
-- notify_announcements defaults to 0 (2026-09, SMS-credit instruction)
-- -- an announcement broadcasts to every opted-in resident at once
-- (includes/sms-helper.php's send_sms_broadcast_to_residents()), by far
-- the biggest driver of SMS spend, so new residents start opted OUT of
-- it and can turn it on themselves in Profile if they want it. Existing
-- residents were back-filled to opted out the same way, one time, by
-- scripts/migrations/migrate-announcements-optout-default.php --apply -- see that
-- script's header for why it's careful to never do this more than once.
--
-- notify_announcements_email -- PROPOSED ADDITION (2026-10, confirm with
-- adviser): the email counterpart of notify_announcements (which stays the
-- SMS flag). Staff choose per announcement whether to email and/or SMS
-- residents (portal is always on); a resident only gets a channel they
-- have turned ON in Profile. Defaults to 0 (opt-in, like the SMS flag; a
-- database that briefly had DEFAULT 1 is flipped and back-filled once).
-- Applied via scripts/migrations/migrate-announcement-channels.php --apply.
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
  pob_city VARCHAR(100) NULL,      -- 2026-10 (adviser): place of birth split into City/Municipality +
  pob_province VARCHAR(100) NULL,  --   Province (one of PH_PROVINCES); replaces `pob TEXT` (scripts/migrations/migrate-split-place-of-birth.php)
  email VARCHAR(50) UNIQUE,
  username VARCHAR(30) NULL UNIQUE,
  password VARCHAR(255) NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,  -- PROPOSED ADDITION (2026-11, defense panel G7): 1 = registered in person with a temporary password (migrate-resident-walkin.php)
  contact_no VARCHAR(20),
  national_id_no VARCHAR(50),
  sitio VARCHAR(50),
  vaccination_status INT,
  vaccine_date DATE NULL,                 -- PROPOSED ADDITION (2026-11, defense panel): latest dose (migrate-vaccine-details.php)
  vaccine_brand VARCHAR(50) NULL,         -- PROPOSED ADDITION (2026-11): brand of the latest dose
  occupation LONGTEXT,
  employment_status VARCHAR(20) NULL,        -- PROPOSED ADDITION (2026-10, not in the approved data dictionary: confirm with adviser).
  educational_attainment VARCHAR(40) NULL,   --   Census details the paper promises (unemployed list, education, sectors); option lists in includes/census-fields.php. Widened 30 -> 40 on 2026-10-09 for the refined levels.
  is_pwd TINYINT(1) NOT NULL DEFAULT 0,      --   Sector flags are yes/no markers only. is_pwd is sensitive personal information (RA 10173):
  is_solo_parent TINYINT(1) NOT NULL DEFAULT 0,  -- staff-only, never printed or shown on the resident portal.
  is_ofw TINYINT(1) NOT NULL DEFAULT 0,
  is_osy TINYINT(1) NOT NULL DEFAULT 0,      --   Applied via scripts/migrations/migrate-census-fields.php --apply.
  position_in_family VARCHAR(20) NULL,       -- PROPOSED ADDITION (2026-10-09, docs/plans/CENSUS_FIELDS_PLAN.md 7.2): Head / Spouse / Partner / Son / Daughter /
  family_no TINYINT UNSIGNED NOT NULL DEFAULT 1, --   Parent / Other relative ("Other" removed 2026-11, migrate-position-other.php). One Head per household (checked in PHP). family_no = which family in the
                                             --   household (2 = a second family); families are counted from it. scripts/migrations/migrate-roster-fields.php --apply.
  house_no VARCHAR(50),
  postal_code VARCHAR(10) NULL,           -- PROPOSED ADDITION (2026-11, defense panel): 4 digits, 4216 for Lian, Batangas (migrate-postal-code.php)
  image LONGTEXT,
  voter_status VARCHAR(20),
  precinct_no VARCHAR(50),
  verification_status ENUM('Pending','Verified','Rejected') NULL DEFAULT NULL,
  id_document_type VARCHAR(50) NULL,
  id_document_path VARCHAR(255) NULL,
  verified_by INT NULL,
  verified_date DATETIME NULL,
  rejection_reason TEXT NULL,
  last_seen_announcements DATETIME NULL,   -- Phase 9A: unread-announcements bell
  residency_status ENUM('Active','Deceased','Moved Out') NOT NULL DEFAULT 'Active',  -- "weeding": orthogonal to archive
  date_of_death DATE NULL,
  place_of_death VARCHAR(150) NULL,
  cause_of_death VARCHAR(255) NULL,
  moved_out_date DATE NULL,
  moved_out_to VARCHAR(255) NULL,
  status_remarks TEXT NULL,
  status_updated_by INT NULL,
  status_updated_at DATETIME NULL,
  notify_document_requests TINYINT(1) NOT NULL DEFAULT 1,   -- Phase 17: SMS opt-in, Profile page
  notify_court_reservations TINYINT(1) NOT NULL DEFAULT 1,  -- Phase 17: SMS opt-in, Profile page
  notify_announcements TINYINT(1) NOT NULL DEFAULT 0,       -- Phase 17: SMS opt-OUT by default (2026-09), Profile page
  notify_announcements_email TINYINT(1) NOT NULL DEFAULT 0, -- 2026-10: email opt-IN for announcements, Profile page
  email_verified_at DATETIME NULL,                          -- PROPOSED ADDITION (2026-10): email confirmed by a one-time code (docs/plans/OTP_PLAN.md)
  consent_version SMALLINT UNSIGNED NULL,                   -- PROPOSED ADDITION (2026-10-12): Terms/Privacy Policy version agreed to at registration (POLICY_VERSION)
  consent_at DATETIME NULL,                                 -- when; NULL = registered before consent tracking
  guardian_consent_name VARCHAR(100) NULL,                  -- PROPOSED ADDITION (2026-11, census account setup): the parent or guardian who agreed for a child (migrate-resident-walkin.php)
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_resident_household FOREIGN KEY (household_id) REFERENCES households(id),
  CONSTRAINT fk_resident_verified_by FOREIGN KEY (verified_by) REFERENCES users(id),
  CONSTRAINT fk_resident_status_updated_by FOREIGN KEY (status_updated_by) REFERENCES users(id),
  KEY idx_resident_name_dob (lastname, firstname, dob),  -- 2026-11 database review (migrate-indexes.php)
  KEY idx_resident_natid (national_id_no),
  KEY idx_resident_dob (dob)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 3: announcements -- FROM THESIS
-- ---------------------------------------------------------------------
CREATE TABLE announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  announcement_title VARCHAR(100) NOT NULL,
  announcement_desc LONGTEXT,
  file_name LONGTEXT,                  -- image path ('announcements/x.jpg'), or since 2026-10 a JSON array of up to 6 paths (first = cover); see includes/announcement-images.php. No schema change.
  posted_by INT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_announcement_poster FOREIGN KEY (posted_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- civil_statuses -- PROPOSED ADDITION (2026-11, defense panel; not in the
-- approved data dictionary -- confirm with the adviser). The civil status drop-down list,
-- edited under Settings > Civil Statuses. Records store the label itself (resident_records,
-- officials_staffs, document_request), so renaming a status renames it on those rows.
-- scripts/migrations/migrate-civil-statuses.php (also turns Divorced into Annulled).
-- ---------------------------------------------------------------------
CREATE TABLE civil_statuses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(20) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

INSERT INTO civil_statuses (label, sort_order) VALUES
  ('Single', 10),
  ('Married', 20),
  ('Widowed', 30),
  ('Separated', 40),
  ('Annulled', 50);

-- ---------------------------------------------------------------------
-- religions -- PROPOSED ADDITION (2026-11, census review; not in the
-- approved data dictionary -- confirm with the adviser). The religion drop-down list,
-- edited under Settings > Religions. Records store the label itself (resident_records,
-- officials_staffs), so renaming a religion renames it on those rows.
-- scripts/migrations/migrate-religions.php. See docs/plans/RELIGION_SETTINGS_PLAN.md.
-- ---------------------------------------------------------------------
CREATE TABLE religions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(50) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

INSERT INTO religions (label, sort_order) VALUES
  ('Roman Catholic', 10),
  ('Iglesia ni Cristo', 20),
  ('Islam', 30),
  ('Born Again Christian', 40),
  ('Aglipayan', 50),
  ('Seventh-day Adventist', 60),
  ('Baptist', 70),
  ('Jehovah''s Witnesses', 80),
  ('Latter-day Saints', 90),
  ('None', 100);

-- ---------------------------------------------------------------------
-- rejection_reasons -- PROPOSED ADDITION (2026-11, defense panel; not in the
-- approved data dictionary -- confirm with the adviser). The quick reasons offered
-- when rejecting a self-registration, edited under Settings > Rejection Reasons.
-- resident_records.rejection_reason keeps the wording, so there is no foreign key.
-- scripts/migrations/migrate-rejection-reasons.php (also seeds three reasons).
-- ---------------------------------------------------------------------
CREATE TABLE rejection_reasons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(200) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

INSERT INTO rejection_reasons (label, sort_order) VALUES
  ('Your ID photo is unreadable.', 10),
  ('The name on your ID does not match your registration.', 20),
  ('Your ID is expired or not accepted.', 30);

-- ---------------------------------------------------------------------
-- blotter_reasons -- PROPOSED ADDITION (2026-10-12, per adviser; not in the
-- approved data dictionary -- confirm with the adviser). The predefined reasons a
-- blotter is filed under, edited under Settings > Blotter Reasons. "Other" is not a
-- row (blotters.reason_id NULL plus the typed wording in blotter_title). Created before
-- blotters because blotters.reason_id references it.
-- scripts/migrations/migrate-blotter-reasons.php (also seeds twelve reasons).
-- ---------------------------------------------------------------------
CREATE TABLE blotter_reasons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

INSERT INTO blotter_reasons (label, sort_order) VALUES
  ('Noise complaint', 10),
  ('Physical altercation', 20),
  ('Verbal abuse or threats', 30),
  ('Harassment', 40),
  ('Theft', 50),
  ('Vandalism or damage to property', 60),
  ('Property or boundary dispute', 70),
  ('Debt or unpaid obligation', 80),
  ('Family or domestic dispute', 90),
  ('Animal-related complaint', 100),
  ('Trespassing', 110),
  ('Public disturbance', 120);

-- ---------------------------------------------------------------------
-- Table 4: blotters -- FROM THESIS
--
-- blotter_to / blotter_owner split into *_firstname/*_midname/*_lastname
-- -- PROPOSED ADDITION (2026-09, confirm with adviser): the original
-- data dictionary had each party as one free-text VARCHAR(255). Split to
-- match the firstname/midname/lastname shape used everywhere else a
-- person's name is stored (resident_records, document_request,
-- officials_staffs). Neither party is a resident_records FK, a blotter
-- can name someone outside the system (a visitor, a business, "unknown
-- person"), so only *_firstname is required; *_midname/*_lastname stay
-- nullable and a non-person entry (e.g. "Purok 5 Residents Association")
-- just goes entirely in *_firstname. scripts/migrations/migrate-name-split.php
-- migrates an existing database (best-effort word split on the old
-- combined value, see that script's header for the exact heuristic and
-- its limits on compound surnames).
-- ---------------------------------------------------------------------
CREATE TABLE blotters (
  id INT AUTO_INCREMENT PRIMARY KEY,
  blotter_to_firstname VARCHAR(50),         -- complainee
  blotter_to_midname VARCHAR(50),
  blotter_to_lastname VARCHAR(50),
  blotter_owner_firstname VARCHAR(50),      -- complainant
  blotter_owner_midname VARCHAR(50),
  blotter_owner_lastname VARCHAR(50),
  blotter_title VARCHAR(255),
  blotter_desc LONGTEXT,
  reason_id INT NULL,                       -- 2026-10-12: the chosen blotter_reasons row (NULL = "Other" or an older blotter); blotter_title keeps the wording
  status VARCHAR(20) DEFAULT 'Scheduled',   -- Active / Settled / Scheduled
  date_filed DATE,
  fee_amount DECIMAL(10,2) NULL,            -- PROPOSED ADDITION (2026-11, defense panel G10): the filing fee the complainant paid at the counter; NULL = none collected
  fee_paid_at DATETIME NULL,                --   when it was recorded (migrate-blotter-fee.php); counted in Revenue Records
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  INDEX idx_blotter_reason (reason_id),
  CONSTRAINT fk_blotter_reason FOREIGN KEY (reason_id) REFERENCES blotter_reasons(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- dispute_settlements -- 2026-10 PROPOSED ADDITION (not in the approved
-- data dictionary -- confirm with the adviser). Disputes recorded without
-- a full blotter case (module 2.4.1), same layout as blotters.
-- scripts/migrations/migrate-dispute-settlements.php.
-- ---------------------------------------------------------------------
CREATE TABLE dispute_settlements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  complainee_firstname VARCHAR(50),
  complainee_midname VARCHAR(50),
  complainee_lastname VARCHAR(50),
  complainant_firstname VARCHAR(50),
  complainant_midname VARCHAR(50),
  complainant_lastname VARCHAR(50),
  dispute_title VARCHAR(255),
  dispute_desc LONGTEXT,
  status VARCHAR(20) DEFAULT 'Scheduled',   -- Scheduled / Active / Settled
  date_filed DATE,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- document_signatories -- 2026-10 PROPOSED ADDITION (not in the approved
-- data dictionary -- confirm with the adviser). Every Punong Barangay
-- name + uploaded signature image ever used on issued documents, so a
-- document keeps the signatory it was issued under (document_request.
-- signatory_id) even after an election changes the current one. Exactly
-- one row has archive IS NULL: the CURRENT signatory, set on Barangay
-- Settings. Changing the name or the signature archives that row (here
-- archive means "superseded", not "deleted") and inserts a new one; old
-- rows and their image files are never removed. signature_path is
-- relative to /uploads/ (uploads/document-images/, deny-all .htaccess),
-- NULL = name only. Replaces the barangay_settings key
-- punong_barangay_name. scripts/migrations/migrate-signatories.php.
-- ---------------------------------------------------------------------
CREATE TABLE document_signatories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  signatory_name VARCHAR(150) NOT NULL DEFAULT '',  -- blank = signature line with no name, as before
  signature_path VARCHAR(255) NULL,
  added_by INT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_signatory_added_by FOREIGN KEY (added_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO document_signatories (signatory_name) VALUES ('');

-- ---------------------------------------------------------------------
-- Table 5: document_request -- FROM THESIS (+ optional resident_id,
-- + qr_code_value for the printed-document verification flow, Fig. 26)
--
-- + paymongo_link_id / paymongo_checkout_url -- PROPOSED ADDITION,
--   Phase 10: when a resident chooses "PayMongo" we create a
--   PayMongo payment link and store its id (so the webhook can match the
--   payment back to this request) and its checkout URL (so the resident
--   can be re-sent to it if they close the tab before paying). Both NULL
--   for walk-in / E-Wallet / Bank Transfer requests. transac_status
--   moves Pending -> Success (webhook: link.payment.paid) or
--   Pending -> Failed (webhook: link.payment.failed).
--
-- + resident_seen -- PROPOSED ADDITION (Phase 18, confirm with adviser):
--   the resident portal's notification bell "have I seen this status
--   change" flag, reset to 0 by notify_resident_of_docreq() (modules/
--   admin/document-requests/controller.php) on every real status
--   transition and back to 1 once the resident opens the Request
--   Tracker or this request's own detail page. Deliberately a plain
--   per-row flag, not a separate notifications table, see
--   scripts/migrations/migrate-request-notifications.php.
-- ---------------------------------------------------------------------
CREATE TABLE document_request (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref_code VARCHAR(6) NOT NULL UNIQUE,
  resident_id INT NULL,                -- the resident it was issued to; NULL for a walk-in typed in manually
  -- 2026-10 (adviser, not in the original data dictionary -- confirm):
  -- how the request came in. Walk-ins can now be linked to the resident
  -- they were autofilled from, so resident_id IS NULL no longer means
  -- "walk-in" -- read this column instead. docs/plans/DOCREQ_REVISION_PLAN.md S1.
  channel ENUM('online','walkin') NOT NULL DEFAULT 'online',
  doc_type INT NOT NULL,
  payment_type INT NULL,
  firstname VARCHAR(50) NOT NULL,
  midname VARCHAR(50),
  lastname VARCHAR(50) NOT NULL,
  dob DATE,
  pob_city VARCHAR(100) NULL,      -- 2026-10 (adviser): place of birth split into City/Municipality +
  pob_province VARCHAR(100) NULL,  --   Province (one of PH_PROVINCES); replaces `pob TEXT` (scripts/migrations/migrate-split-place-of-birth.php)
  -- 2026-10 PROPOSED ADDITIONS (printed-document redesign, not in the
  -- approved data dictionary -- confirm with the adviser): details the
  -- certificate wording and the Barangay ID card print, saved when the
  -- request is made, like dob/pob above. Erased by the docreq_released
  -- retention rule. scripts/migrations/migrate-document-details.php.
  address VARCHAR(150) NULL,             -- house no. + sitio
  postal_code VARCHAR(10) NULL,          -- 2026-11: printed after the place on the Barangay ID (migrate-postal-code.php)
  sex VARCHAR(10) NULL,
  civil_status VARCHAR(20) NULL,
  photo_path VARCHAR(255) NULL,          -- Barangay ID: the Resident Records photo at the time (uploads/resident-ids/...)
  emergency_name VARCHAR(100) NULL,      -- Barangay ID only
  emergency_contact VARCHAR(20) NULL,    -- Barangay ID only
  email VARCHAR(50),
  contactno VARCHAR(50),
  docreq_status INT NOT NULL,
  docreq_purpose LONGTEXT,             -- the purpose label as issued (snapshot), or the custom "Other" text
  purpose_id INT NULL,                 -- 2026-10 PROPOSED ADDITION: FK -> document_purpose; NULL = "Other" (S2)
  transac_status VARCHAR(20) DEFAULT 'Pending',   -- Pending / Success / Failed / Paid
  qr_code_value VARCHAR(64) NULL,
  -- 2026-10 PROPOSED ADDITIONS (adviser, not in the original data
  -- dictionary -- confirm). docs/plans/DOCREQ_REVISION_PLAN.md S3-S7.
  issued_at DATETIME NULL,             -- when the document was issued; validity counts from here (not date_modified, which later updates would shift)
  fee_charged DECIMAL(10,2) NULL,      -- PROPOSED ADDITION: fee frozen when requested (migrate-money-columns.php)
  copies_allowed INT NULL,             -- online: 0 = numbered-copy printing with no limit; NULL = pre-revision single download
  copies_granted INT NOT NULL DEFAULT 0,  -- unused since the print limit was removed
  issued_by INT NULL,                  -- staff who issued a walk-in
  revoked_at DATETIME NULL,
  revoked_by INT NULL,
  revoke_reason TEXT NULL,
  fee_note VARCHAR(255) NULL,          -- no longer filled: walk-in fees cannot be waived (f34d372)
  -- 2026-10 (adviser, not in the original data dictionary -- confirm):
  -- document_type.validity_months FROZEN at the moment this request was
  -- released (set once, in the same UPDATE that sets docreq_status to
  -- Completed -- see handle_advance() in modules/admin/document-requests/
  -- controller.php). NULL until released. Deliberately NOT re-read live
  -- from document_type at display/verify time: if the Chairman later
  -- shortens the Barangay Clearance's validity from 6 to 3 months, a
  -- Clearance already in someone's hands keeps the 6 months it was
  -- promised when issued -- only documents released AFTER the change get
  -- the new period. See includes/document-validity.php.
  validity_months_at_release INT NULL,
  -- 2026-10 PROPOSED ADDITION (confirm with the adviser): the Punong
  -- Barangay name + signature this document was issued under, frozen at
  -- issue like validity_months_at_release. NULL until issued.
  signatory_id INT NULL,
  paymongo_link_id VARCHAR(64) NULL,              -- PROPOSED ADDITION, Phase 10
  paymongo_checkout_url VARCHAR(512) NULL,        -- PROPOSED ADDITION, Phase 10
  resident_seen TINYINT(1) NOT NULL DEFAULT 1,    -- PROPOSED ADDITION, Phase 18: notification bell
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_docreq_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_docreq_doctype FOREIGN KEY (doc_type) REFERENCES document_type(id),
  CONSTRAINT fk_docreq_paytype FOREIGN KEY (payment_type) REFERENCES payment_type(id),
  CONSTRAINT fk_docreq_status FOREIGN KEY (docreq_status) REFERENCES document_request_status(id),
  CONSTRAINT fk_docreq_purpose FOREIGN KEY (purpose_id) REFERENCES document_purpose(id),
  CONSTRAINT fk_docreq_issued_by FOREIGN KEY (issued_by) REFERENCES users(id),
  CONSTRAINT fk_docreq_revoked_by FOREIGN KEY (revoked_by) REFERENCES users(id),
  CONSTRAINT fk_docreq_signatory FOREIGN KEY (signatory_id) REFERENCES document_signatories(id),
  UNIQUE KEY uq_docreq_qr (qr_code_value),              -- 2026-11 database review (migrate-indexes.php)
  KEY idx_docreq_paymongo (paymongo_link_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- document_copies -- 2026-10 PROPOSED ADDITION (adviser, not in the
-- original data dictionary -- confirm). One row per numbered copy the
-- system printed ("Copy 2 of 3"), each with its own QR token so the
-- verify page can say which copy it is and when it was printed. Exactly
-- one of printed_by_user (staff: walk-in issue/reprint) or
-- printed_by_resident (online "Print a copy") is set. Pre-revision
-- documents have no rows here and verify by document_request.qr_code_value.
-- docs/plans/DOCREQ_REVISION_PLAN.md S8, §6.
-- ---------------------------------------------------------------------
CREATE TABLE document_copies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  docreq_id INT NOT NULL,
  copy_no INT NOT NULL,
  kind ENUM('original','reprint','granted') NOT NULL DEFAULT 'original',
  qr_token CHAR(32) NOT NULL,
  printed_by_user INT NULL,
  printed_by_resident INT NULL,
  printed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_doccopy_token (qr_token),
  UNIQUE KEY uq_doccopy_number (docreq_id, copy_no),
  CONSTRAINT fk_doccopy_docreq FOREIGN KEY (docreq_id) REFERENCES document_request(id),
  CONSTRAINT fk_doccopy_user FOREIGN KEY (printed_by_user) REFERENCES users(id),
  CONSTRAINT fk_doccopy_resident FOREIGN KEY (printed_by_resident) REFERENCES resident_records(id) ON DELETE SET NULL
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
  pob_city VARCHAR(100) NULL,      -- 2026-10 (adviser): place of birth split into City/Municipality +
  pob_province VARCHAR(100) NULL,  --   Province (one of PH_PROVINCES); replaces `pob TEXT` (scripts/migrations/migrate-split-place-of-birth.php)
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
--
-- resident_name split into firstname/midname/lastname -- PROPOSED
-- ADDITION (2026-09, confirm with adviser): the original data dictionary
-- had one combined VARCHAR(50). Split to mirror resident_records, since
-- this is always copied from an actual resident's document_request row
-- at release/payment time (document-requests/controller.php,
-- webhooks/paymongo-webhook.php), which already has the three fields
-- separately. scripts/migrations/migrate-name-split.php migrates an existing
-- database (best-effort word split on the old combined value).
-- ---------------------------------------------------------------------
CREATE TABLE transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  docreq_id INT NOT NULL,
  payment_type INT,
  firstname VARCHAR(50),
  midname VARCHAR(50),
  lastname VARCHAR(50),
  amount DECIMAL(10,2) NOT NULL,
  transac_date DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_transac_docreq FOREIGN KEY (docreq_id) REFERENCES document_request(id),
  CONSTRAINT fk_transac_paytype FOREIGN KEY (payment_type) REFERENCES payment_type(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 9: user_logs -- FROM THESIS
-- The system audit log. Written by log_activity() (includes/activity-
-- logger.php) on every state change; viewed through the Audit Trail
-- report (modules/admin/reports/audit-trail.php, Admin/Chairman only).
-- The revision's separate Utilities "Activity Logs" viewer was dropped
-- in 2026-09 as a duplicate of that report.
--
-- 2026-10 (adviser, not in the original data dictionary -- confirm):
-- resident_id added and user_id made nullable, so resident-initiated
-- actions (written by log_resident_activity()) reach the Audit Trail
-- too. The logger always sets exactly one actor (no CHECK: MariaDB refuses a
-- CHECK on a column with ON DELETE SET NULL). Both NULL happens only when the retention job deletes a
-- resident (ON DELETE SET NULL) -- the description still names
-- "Resident #id". This table itself is never purged.
-- docs/plans/DOCREQ_REVISION_PLAN.md S12, §10.
-- ---------------------------------------------------------------------
CREATE TABLE user_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,                    -- staff actor (incl. the archived `system` account)
  resident_id INT NULL,                -- resident actor
  description TEXT NOT NULL,
  log_date DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_logs_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id) ON DELETE SET NULL,
  KEY idx_logs_date (log_date)                            -- 2026-11 database review (migrate-indexes.php)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table 10: court_reservations -- FROM THESIS
--
-- + rejection_reason -- PROPOSED ADDITION, Phase 8B: when staff reject a
--   request they must give a reason (same as the resident registration
--   flow, resident_records.rejection_reason), and the resident needs to
--   see it in "My Reservations" -- user_logs isn't resident-visible, so
--   the reason lives on the row.
--
-- + slot_lock / uq_court_active_slot -- PROPOSED ADDITION, Phase 8A:
--    a DB-level guarantee that two residents can't both end up holding
--    the exact same date + time_start + time_end. slot_lock is a STORED
--    generated column: NULL when status='Rejected' (a rejected request
--    frees its slot), otherwise a composite key of the three slot
--    columns. The UNIQUE index on it means a concurrent double-submit
--    of an identical slot fails at the database with a duplicate-key
--    error no matter how the two requests interleave -- see
--    modules/resident/court-reservation/controller.php for how that
--    error is turned into a "just booked, pick another" message.
--    Partial/time-range OVERLAP (not exact match) against an already-
--    Approved reservation is checked in that controller's transaction,
--    and re-checked with SELECT ... FOR UPDATE when staff approve, in
--    modules/admin/court-reservations/controller.php -- a UNIQUE index
--    can't express a range overlap.
--
-- + ref_code / paymongo_link_id / paymongo_checkout_url / payment_expires_at
--    -- PROPOSED ADDITION, Phase 13 (mandatory payment, confirm with
--    adviser). Mirrors document_request's PayMongo columns. A reservation
--    is created as status='Pending Payment' (still holds the slot via
--    slot_lock below) with payment_expires_at = NOW() + a fixed window;
--    if unpaid by then it's lazily flipped to 'Expired' (see
--    court_expire_stale_pending_payments() in includes/court-reservations.php
--    -- there's no cron, so this is checked on page load). Only once
--    PayMongo's webhook confirms payment does it become 'Pending' (now
--    meaning "paid, awaiting staff decision" -- see includes/constants.php).
--    ref_code is NULL for any row that predates this feature.
--
-- + resident_seen -- PROPOSED ADDITION (Phase 18, confirm with adviser):
--    same resident-portal-bell flag as document_request.resident_seen
--    above, reset to 0 by notify_resident_of_reservation() (modules/
--    admin/court-reservations/controller.php) on approve/reject, back
--    to 1 once the resident opens the Court Reservation page's My
--    Reservations section. See scripts/migrations/migrate-request-notifications.php.
--
-- 2026-10 ADVISER REVISION (docs/plans/COURT_REVISION_PLAN.md, confirm with
-- adviser -- NOT in the approved data dictionary): staff approval is
-- removed. Paid = 'Confirmed' (replaces 'Pending' + 'Approved'); staff can
-- cancel ('Cancelled', frees the slot) or reschedule; refunds happen
-- outside the system and are tracked here. Statuses:
-- 'Pending Payment' | 'Confirmed' | 'Cancelled' | 'Expired', plus legacy
-- 'Pending' / 'Rejected' on rows from before the revision.
-- + confirmed_at        -- when payment confirmed it
-- + policy_accepted_at  -- resident ticked the reservation policy (no refunds at the resident's request)
-- + cancel_reason / cancelled_by / cancelled_at -- staff cancellation
-- + refund_status ('Due' | 'Refunded') / refunded_at / refunded_by / refund_note
--    -- manual refund tracking
-- Existing databases: scripts/migrations/migrate-court-revision.php --apply.
-- ---------------------------------------------------------------------
CREATE TABLE court_reservations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  resident_id INT NOT NULL,
  purpose LONGTEXT,
  reservation_date DATE NOT NULL,
  time_start DATETIME NOT NULL,
  time_end DATETIME NOT NULL,
  status VARCHAR(20) DEFAULT 'Pending Payment',  -- Pending Payment / Confirmed / Cancelled / Expired (+ legacy Pending / Rejected)
  confirmed_at DATETIME NULL,             -- 2026-10 revision
  policy_accepted_at DATETIME NULL,       -- 2026-10 revision
  rejection_reason TEXT NULL,             -- legacy: set by staff when status -> Rejected (Phase 8B)
  cancel_reason TEXT NULL,                -- 2026-10 revision
  cancelled_by INT NULL,                  -- 2026-10 revision
  cancelled_at DATETIME NULL,             -- 2026-10 revision
  refund_status VARCHAR(10) NULL,         -- 2026-10 revision: 'Due' | 'Refunded'
  refunded_at DATETIME NULL,              -- 2026-10 revision
  refunded_by INT NULL,                   -- 2026-10 revision
  refund_note VARCHAR(255) NULL,          -- 2026-10 revision
  refund_amount DECIMAL(10,2) NULL,       -- PROPOSED ADDITION: pesos refunded (migrate-money-columns.php)
  fee_charged DECIMAL(10,2) NULL,         -- PROPOSED ADDITION: fee frozen when booked
  ref_code VARCHAR(6) NULL,
  resident_seen TINYINT(1) NOT NULL DEFAULT 1,  -- PROPOSED ADDITION, Phase 18: notification bell
  paymongo_link_id VARCHAR(64) NULL,
  paymongo_checkout_url VARCHAR(512) NULL,
  payment_expires_at DATETIME NULL,
  date_created DATETIME DEFAULT CURRENT_TIMESTAMP,
  slot_lock VARCHAR(80)
    GENERATED ALWAYS AS (
      IF(status IN ('Rejected', 'Expired', 'Cancelled'), NULL,
         CONCAT(reservation_date, '|', time_start, '|', time_end))
    ) STORED,
  CONSTRAINT fk_court_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_court_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id),
  CONSTRAINT fk_court_refunded_by FOREIGN KEY (refunded_by) REFERENCES users(id),
  UNIQUE KEY uq_court_active_slot (slot_lock),
  UNIQUE KEY uq_court_ref_code (ref_code),
  KEY idx_court_paymongo (paymongo_link_id)              -- 2026-11 database review (migrate-indexes.php)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- court_reservation_transactions -- PROPOSED ADDITION, Phase 13 (confirm
-- with adviser). Same shape as `transactions` (Table 8, FROM THESIS), but
-- a separate table rather than an extension of it: transactions.docreq_id
-- is NOT NULL and FK'd to document_request, so pointing a row at a court
-- reservation instead would mean loosening that NOT NULL/FK on a
-- FROM-THESIS table. A parallel table keeps it untouched. Revenue Records
-- (modules/admin/revenue/index.php) reads both via a UNION.
-- ---------------------------------------------------------------------
CREATE TABLE court_reservation_transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  payment_type INT,
  firstname VARCHAR(50),
  midname VARCHAR(50),
  lastname VARCHAR(50),
  amount DECIMAL(10,2) NOT NULL,
  transac_date DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_crt_reservation FOREIGN KEY (reservation_id) REFERENCES court_reservations(id),
  CONSTRAINT fk_crt_paytype FOREIGN KEY (payment_type) REFERENCES payment_type(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- court_reservation_reschedules -- PROPOSED ADDITION, 2026-10 adviser
-- revision (docs/plans/COURT_REVISION_PLAN.md §9, confirm with adviser). One row
-- per staff reschedule of a confirmed reservation: old and new times, who
-- asked ('Barangay' | 'Resident' -- a resident request counts toward the
-- one-free-reschedule policy), whether staff made a valid-reason exception,
-- and the reason. The user_logs line only says "Rescheduled court
-- reservation #id" (audit message convention), so the details live here.
-- ---------------------------------------------------------------------
CREATE TABLE court_reservation_reschedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  old_time_start DATETIME NOT NULL,
  old_time_end DATETIME NOT NULL,
  new_time_start DATETIME NOT NULL,
  new_time_end DATETIME NOT NULL,
  requested_by VARCHAR(10) NOT NULL,          -- 'Barangay' | 'Resident'
  is_exception TINYINT(1) NOT NULL DEFAULT 0, -- resident request outside the policy
  reason TEXT NOT NULL,
  staff_id INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_crr_reservation FOREIGN KEY (reservation_id) REFERENCES court_reservations(id),
  CONSTRAINT fk_crr_staff FOREIGN KEY (staff_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- survey_submissions -- PROPOSED ADDITION
-- Needed for revision #8: online census answers must be checked for
-- duplicates/fraud against resident_records, then reviewed and
-- verified by the Secretary or an assigned BHW before being finalized.
--
-- submitted_by_resident_id -- PROPOSED ADDITION (2026-10, confirm with
-- adviser): the resident who filed an ONLINE census (NULL for
-- BHW-assisted ones). Lets the resident see where their census stands and
-- makes a second submission while one is pending update it instead of
-- filing a duplicate. Kept separate from resident_id on purpose: that is
-- the record it was MERGED into, set only by a reviewer. Applied via
-- scripts/migrations/migrate-survey-submitter.php --apply.
-- ---------------------------------------------------------------------
CREATE TABLE survey_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  resident_id INT NULL,                 -- filled once matched/merged
  submitted_by_resident_id INT NULL,    -- 2026-10: who filed an online census (see above)
  submitted_via VARCHAR(20) NOT NULL DEFAULT 'Online',  -- 'Online' | 'BHW-Assisted' | 'Household' (2026-10-09: a verified resident reporting a member of their own household)
  submitted_data JSON NOT NULL,          -- raw census answers pre-verification
  verification_status VARCHAR(20) DEFAULT 'Pending',    -- Pending | Verified | Rejected
  verified_by INT NULL,
  verified_date DATETIME NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_survey_submitter (submitted_by_resident_id),
  INDEX idx_survey_status (verification_status),          -- 2026-11 database review (migrate-indexes.php)
  CONSTRAINT fk_survey_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_survey_submitter FOREIGN KEY (submitted_by_resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_survey_verifier FOREIGN KEY (verified_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- survey_duplicates -- PROPOSED ADDITION (2026-10-12, per adviser; not in the
-- approved data dictionary -- confirm with the adviser). The temporary table that holds a
-- census entry that looks like a duplicate (same name and birth date or ID as a resident,
-- a close match, or close to an entry already waiting) until the Secretary decides. It
-- replaces survey_submissions.duplicate_flag, which was dropped. A decided row keeps no
-- answers (submitted_data is cleared) and is deleted on the retention schedule.
-- scripts/migrations/migrate-survey-duplicates.php.
-- ---------------------------------------------------------------------
CREATE TABLE survey_duplicates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  submitted_by_resident_id INT NULL,
  submitted_via VARCHAR(20) NOT NULL DEFAULT 'Online',
  submitted_data LONGTEXT NOT NULL,
  match_kind VARCHAR(20) NOT NULL,           -- Exact | Similar | Similar waiting
  match_resident_id INT NULL,                -- the resident it looks like
  match_note VARCHAR(255) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Waiting',   -- Waiting | Resolved
  resolution VARCHAR(60) NULL,               -- Not a duplicate | Merged into an existing resident | Rejected as a duplicate
  resolved_by INT NULL,
  resolved_date DATETIME NULL,
  released_submission_id INT NULL,           -- the survey_submissions row it became
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_dup_status (status),
  INDEX idx_dup_submitter (submitted_by_resident_id),
  CONSTRAINT fk_dup_submitter FOREIGN KEY (submitted_by_resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_dup_match FOREIGN KEY (match_resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_dup_resolver FOREIGN KEY (resolved_by) REFERENCES users(id),
  CONSTRAINT chk_dup_json CHECK (JSON_VALID(submitted_data))  -- 2026-11 database review (migrate-indexes.php)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- cbmr_reports -- PROPOSED ADDITION (2026-10-09, not in the approved data
-- dictionary: confirm with adviser). The quarterly Community Based
-- Monitoring Report (docs/plans/CENSUS_FIELDS_PLAN.md 7.5, includes/cbmr.php):
-- one row per quarter. typed_data = the totals the BHW types; frozen_data =
-- the figures counted from the roster plus the typed ones, fixed at submit.
-- Health items are TOTALS ONLY: no resident is named against a health
-- condition (RA 10173). Applied via scripts/migrations/migrate-cbmr.php --apply.
-- ---------------------------------------------------------------------
-- ---------------------------------------------------------------------
-- sitios (PROPOSED ADDITION, 2026-10: not in the approved data dictionary,
-- confirm with the adviser). The barangay's list of sitios, managed under
-- Settings, Sitios. households / resident_records / officials_staffs keep
-- storing the sitio NAME as text; this table decides what forms offer and
-- accept (includes/sitios.php). Applied via scripts/migrations/migrate-sitios.php --apply.
-- ---------------------------------------------------------------------
CREATE TABLE sitios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  bhw_user_id INT NULL,   -- PROPOSED ADDITION (2026-10-12): the Health Worker who covers this sitio (scripts/migrations/migrate-sitio-bhw.php)
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  UNIQUE KEY uq_sitio_name (name),
  CONSTRAINT fk_sitios_bhw FOREIGN KEY (bhw_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE cbmr_reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  report_year SMALLINT UNSIGNED NOT NULL,
  report_quarter TINYINT UNSIGNED NOT NULL,           -- 1..4 (Q1 Jan-Mar ... Q4 Oct-Dec)
  status VARCHAR(20) NOT NULL DEFAULT 'Draft',        -- Draft | Submitted
  typed_data JSON NULL,
  frozen_data JSON NULL,
  submitted_by INT NULL,
  submitted_at DATETIME NULL,
  was_late TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  UNIQUE KEY uq_cbmr_period (report_year, report_quarter),
  CONSTRAINT fk_cbmr_submitter FOREIGN KEY (submitted_by) REFERENCES users(id),
  CONSTRAINT fk_cbmr_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- survey_rounds + survey_round_households -- PROPOSED ADDITIONS
-- (2026-10-09, not in the approved data dictionary: confirm with adviser).
-- The one-time household sweep a DILG request triggers
-- (docs/plans/CENSUS_FIELDS_PLAN.md 7.8, includes/survey-rounds.php). A round has
-- a name, dates and Open / Closed; while open, households are MARKED
-- counted one by one (survey_round_households); closing freezes the
-- per-sitio totals into frozen_data (aggregates only, no personal data).
-- Applied via scripts/migrations/migrate-survey-rounds.php --apply.
-- ---------------------------------------------------------------------
CREATE TABLE survey_rounds (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  start_date DATE NOT NULL,
  target_end_date DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Open',        -- Open | Closed (one Open round at a time, enforced in PHP)
  frozen_data JSON NULL,
  closed_by INT NULL,
  closed_at DATETIME NULL,
  created_by INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_round_closer FOREIGN KEY (closed_by) REFERENCES users(id),
  CONSTRAINT fk_round_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE survey_round_households (
  id INT AUTO_INCREMENT PRIMARY KEY,
  round_id INT NOT NULL,
  household_id INT NOT NULL,
  surveyed_by INT NOT NULL,
  surveyed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_round_household (round_id, household_id),
  CONSTRAINT fk_srh_round FOREIGN KEY (round_id) REFERENCES survey_rounds(id),
  CONSTRAINT fk_srh_household FOREIGN KEY (household_id) REFERENCES households(id),
  CONSTRAINT fk_srh_user FOREIGN KEY (surveyed_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- court_blocked_dates -- PROPOSED ADDITION
-- MODULE_SPEC.md 1.1.4 distinguishes THREE calendar states: open,
-- already-booked (a court_reservations row), and "blocked for barangay
-- events/holidays". court_reservations only covers the first two -- it
-- has no way to say "the whole of Dec 25 is off the table, nobody
-- booked it, staff just closed it". This table fills that gap: staff
-- add a row per blocked day; the resident calendar renders those days
-- red and non-bookable, and the booking controller rejects them.
-- Not in the original data dictionary -- confirm with the adviser if
-- the panel expects the written ERD to match the code 1:1.
-- ---------------------------------------------------------------------
CREATE TABLE court_blocked_dates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  blocked_date DATE NOT NULL UNIQUE,
  reason VARCHAR(255),
  added_by INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_blocked_user FOREIGN KEY (added_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- backup_logs -- PROPOSED ADDITION
-- Supports 2.8.3 Backup and Restore with its own audit trail, separate
-- from user_logs, so admins can see backup history at a glance.
--
-- + action / method -- PROPOSED ADDITION, Phase 12B: this table went
--   unused until Phase 12B actually built the module (2.8.3 was a
--   placeholder page before then). MODULE_SPEC.md 1.1 covers both a
--   backup AND a restore action, so `action` ('Backup'|'Restore')
--   distinguishes which one a row records -- restore is by far the more
--   consequential of the two and deserves its own visible history, not
--   just a mixed-in row that looks like every other backup. `method`
--   ('mysqldump'|'PHP-native') records which backend actually ran:
--   includes/backup-helper.php falls back to a pure-PDO implementation
--   whenever shell_exec() is disabled or the mysqldump/mysql binaries
--   aren't reachable -- both routine on shared PHP hosting (CLAUDE.md's
--   deployment target) -- and an admin reading this history later
--   needs to know which one produced (or restored) a given file, not
--   just that "a backup happened".
-- ---------------------------------------------------------------------
CREATE TABLE backup_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  file_name VARCHAR(255) NOT NULL,
  action VARCHAR(10) NOT NULL DEFAULT 'Backup',   -- 'Backup' | 'Restore' -- PROPOSED ADDITION, Phase 12B
  method VARCHAR(20) NOT NULL DEFAULT 'mysqldump', -- 'mysqldump' | 'PHP-native' -- PROPOSED ADDITION, Phase 12B
  created_by INT NOT NULL,
  date_created DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_backup_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- sms_log -- PROPOSED ADDITION
-- Phase 9A. MODULE_SPEC.md 1.2/1.3 call for an "SMS fallback" when a
-- resident is offline (announcements, court reservation approve/reject).
-- No real SMS gateway is wired up for the capstone demo -- instead
-- includes/sms-helper.php's send_sms_notification() writes one row here
-- per message it WOULD have sent, so the hook is real and testable. A
-- production provider (Semaphore, Twilio, ...) would be swapped in
-- inside that one function, leaving this audit table as-is.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE sms_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  contact_no VARCHAR(50),
  message TEXT NOT NULL,
  date_sent DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- email_log -- PROPOSED ADDITION (2026-10, per adviser)
-- Outbox + history for system emails. Today that is only the Electronic
-- Payment Acknowledgement emailed after a PayMongo payment
-- (includes/payment-acknowledgement.php). The PayMongo webhook only
-- QUEUES a row here (status 'Pending'), inside the same DB transaction
-- that records the payment; a separate sender does the slow SMTP work
-- (scripts/cron/send-queued-emails.php from cron, plus staff/resident page
-- loads as a fallback), so PayMongo never waits on the mail server.
-- Exactly one of transaction_id / court_transaction_id / announcement_id is
-- set. announcement_id (2026-10, migrate-announcement-channels.php): an
-- announcement email staff chose to send; one row per resident, dedupe_key
-- 'announcement:<announcement id>:<resident id>', email_type 'announcement'.
-- dedupe_key ('docreq:<txn id>' / 'court:<txn id>') is set only on the
-- automatic acknowledgement, so a retried webhook can't queue it twice;
-- staff resends leave it NULL (requested_by = who resent it).
-- status: Pending | Sending | Sent | Failed | Skipped (no email on file)
--         | Logged (mail not configured -- written to a preview file).
-- A log like sms_log, so no archive column; rows are deleted by the
-- data retention schedule. The acknowledgement itself stays viewable in
-- the portal because it is rebuilt from the payment record.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE email_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email_type VARCHAR(30) NOT NULL DEFAULT 'payment_ack',
  transaction_id INT NULL,
  court_transaction_id INT NULL,
  announcement_id INT NULL,
  recipient VARCHAR(100) NULL,
  subject VARCHAR(255) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'Pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  dedupe_key VARCHAR(50) NULL,
  requested_by INT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  date_sent DATETIME NULL,
  UNIQUE KEY uq_email_log_dedupe (dedupe_key),
  INDEX idx_email_log_status (status, date_modified),
  CONSTRAINT fk_email_txn FOREIGN KEY (transaction_id) REFERENCES transactions(id),
  CONSTRAINT fk_email_court_txn FOREIGN KEY (court_transaction_id) REFERENCES court_reservation_transactions(id),
  CONSTRAINT fk_email_announcement FOREIGN KEY (announcement_id) REFERENCES announcements(id),
  CONSTRAINT fk_email_requested_by FOREIGN KEY (requested_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- id_screenings -- PROPOSED ADDITION (defense panel A3, 2026-11)
-- One row per registration: the server-side check of the uploaded ID photo.
-- Holds the verdict, a score and each check's short result. It never holds the
-- text read from the ID or the ID number (only a salted hash, for the
-- duplicate check). staff_checked_* records that a Secretary checked the PhilSys
-- QR or the voter record by hand. Erased with the ID photo by the data retention job.
-- Plan: docs/plans/ID_VALIDATION_PLAN.md.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE id_screenings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  resident_id INT NOT NULL,
  verdict ENUM('Looks valid','Needs attention','Not screened') NOT NULL DEFAULT 'Not screened',
  score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  checks JSON NULL,
  image_hash CHAR(64) NULL,
  idnum_hash CHAR(64) NULL,
  engine VARCHAR(40) NOT NULL DEFAULT 'none',
  staff_checked_by INT NULL,
  staff_checked_at DATETIME NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  UNIQUE KEY uq_id_screenings_resident (resident_id),
  INDEX idx_id_screenings_image (image_hash),
  INDEX idx_id_screenings_idnum (idnum_hash),
  CONSTRAINT fk_id_screenings_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id),
  CONSTRAINT fk_id_screenings_staff FOREIGN KEY (staff_checked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- login_attempts -- PROPOSED ADDITION
-- Phase 11 (security hardening). Rate-limits both logins (staff
-- modules/admin/login.php and resident modules/resident/login.php):
-- includes/auth-helpers.php records one row per FAILED attempt keyed by
-- username + client IP, and blocks further attempts for that pair once
-- LOGIN_LOCKOUT_THRESHOLD failures land inside LOGIN_LOCKOUT_WINDOW.
-- A successful login clears the pair's rows. This is a transient
-- security log, not a business record, so it deliberately does NOT
-- carry the usual date_added/date_modified/archive columns.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,      -- fits an IPv6 address
  attempt_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts_lookup (username, ip_address, attempt_time),
  INDEX idx_login_attempts_ip (ip_address, attempt_time)  -- 2026-11 database review (migrate-indexes.php)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- otp_codes -- PROPOSED ADDITION (2026-10, per adviser)
-- One-time codes for resident registration (confirm the email) and for
-- resident + staff login (includes/otp.php, docs/plans/OTP_PLAN.md). Only a
-- password_hash() of the code is stored. account_key groups a person's
-- codes for rate limiting and lookup ('user:3', 'resident:151', or
-- 'register:<email>' before an account exists); user_id / resident_id
-- are the real FKs when there is an account. A replaced or used code is
-- closed by setting expires_at / consumed_at, never deleted on the spot;
-- the data retention schedule deletes rows after a day. ON DELETE
-- CASCADE: a transient security table must never block deleting an
-- account (e.g. retention's rejected-registration rule).
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE otp_codes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  purpose VARCHAR(10) NOT NULL,          -- 'register' | 'login'
  account_key VARCHAR(120) NOT NULL,
  user_id INT NULL,
  resident_id INT NULL,
  channel VARCHAR(5) NOT NULL,           -- 'email' | 'sms'
  destination VARCHAR(100) NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  send_failed TINYINT(1) NOT NULL DEFAULT 0,  -- the email/SMS couldn't be sent; doesn't hold up the "send by SMS instead" fallback
  expires_at DATETIME NOT NULL,
  consumed_at DATETIME NULL,
  ip_address VARCHAR(45) NOT NULL,
  date_added DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_otp_account (account_key, date_added),
  INDEX idx_otp_ip (ip_address, date_added),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_otp_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- trusted_devices -- PROPOSED ADDITION (2026-10, per adviser)
-- "Remember this device": a browser that passed a login code skips the
-- code for 30 days (includes/trusted-devices.php). The cookie holds a
-- random token; only its SHA-256 is stored. Signing a device out sets
-- expires_at = NOW(); the data retention schedule deletes expired rows.
-- Exactly one of user_id / resident_id is set.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE trusted_devices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  resident_id INT NULL,
  token_hash CHAR(64) NOT NULL,
  label VARCHAR(100) NOT NULL,           -- e.g. 'Chrome on Windows', for the "remembered devices" list
  expires_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  date_added DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_trusted_token (token_hash),
  CONSTRAINT fk_trusted_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_trusted_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- document_verify_attempts -- PROPOSED ADDITION
-- Rate-limits modules/verify-document.php's manual reference-code
-- lookup (a 6-char code is far more guessable than the QR's 128-bit
-- token) the same way login_attempts rate-limits both logins: one row
-- per failed lookup, keyed by IP, checked before the DB is queried.
-- Transient security log, not a business record -- no date_added/
-- date_modified/archive columns, same as login_attempts.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE document_verify_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  attempt_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_document_verify_attempts_lookup (ip_address, attempt_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- role_permissions -- PROPOSED ADDITION
-- Module 2.8.4 (Role Permissions), 2026-09. Data-driven RBAC: instead
-- of a hardcoded require_role([...]) list per page, each staff role's
-- access to each module/action is a row here that the System
-- Administrator edits in a matrix UI.
--
--   permission_key = "<module>.<action>" (e.g. 'residents.edit') -- the
--     canonical list lives in includes/permissions-catalog.php, not a
--     lookup table (it only changes when a developer adds a module).
--   user_access    -- FK to the STAFF role. The System Administrator is
--     deliberately NOT represented here: its access is fixed in code
--     (includes/permissions.php ADMIN_FIXED_PERMISSIONS), which is what
--     keeps the 2026-09 "Admin is not a super-user" rule enforceable --
--     it cannot grant itself record access because there is no row to
--     write. 'Resident' also has no rows (not a staff role).
--
-- Seeded from permission_default_grants() by
-- scripts/migrations/migrate-permissions.php, which reproduces the exact
-- require_role() matrix as of the 2026-09 RBAC revision so turning this
-- on is a no-op until the Admin changes something.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE role_permissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_access INT NOT NULL,
  permission_key VARCHAR(60) NOT NULL,
  can_access TINYINT(1) NOT NULL DEFAULT 0,
  date_modified DATETIME NULL,
  modified_by INT NULL,
  UNIQUE KEY uq_role_perm (user_access, permission_key),
  CONSTRAINT fk_rp_access FOREIGN KEY (user_access) REFERENCES user_access(id),
  CONSTRAINT fk_rp_modby FOREIGN KEY (modified_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- feature_flags -- PROPOSED ADDITION
-- Module 2.8.4, 2026-09. Global on/off switches for the resident-facing
-- e-services (Document Request, Court Reservation, Census), toggled by
-- the System Administrator. This is a feature flag, not RBAC -- a
-- disabled service is off for every resident. Unknown / missing flags
-- default to ON in includes/permissions.php so the portal works before
-- scripts/migrations/migrate-permissions.php runs.
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE feature_flags (
  flag_key VARCHAR(40) PRIMARY KEY,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  date_modified DATETIME NULL,
  modified_by INT NULL,
  CONSTRAINT fk_ff_modby FOREIGN KEY (modified_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- barangay_settings -- PROPOSED ADDITION
-- Module 2.8.5, 2026-09. A small key/value table for barangay-wide
-- values that were previously hardcoded PHP constants nobody but a
-- developer could change: the public contact block (about.php,
-- privacy-policy.php, terms-of-service.php, the chatbot) and the court
-- reservation booking window (includes/court-reservations.php). Not a
-- generic app-wide settings framework -- see includes/barangay-
-- settings.php's catalog for the fixed, small list of keys this
-- actually holds. Unknown / missing keys fall back to the catalog's
-- default, same convention as feature_flags falling back to "on".
-- Not in the original data dictionary -- confirm with the adviser.
-- ---------------------------------------------------------------------
CREATE TABLE barangay_settings (
  setting_key VARCHAR(50) PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  date_modified DATETIME NULL,
  modified_by INT NULL,
  CONSTRAINT fk_bs_modby FOREIGN KEY (modified_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO barangay_settings (setting_key, setting_value) VALUES
  ('contact_phone', '(043) 000-0000'),
  ('contact_email', 'barangaybalibago.lian@gmail.com'),
  ('contact_address', 'Barangay Hall, Barangay Balibago, Lian, Batangas'),
  ('court_hour_open', '05:00'),
  ('court_hour_close', '23:00'),
  -- PROPOSED ADDITION, Phase 13: placeholder flat fee for a court
  -- reservation -- confirm the real amount with the barangay/adviser.
  -- Must be >= PAYMONGO_MIN_AMOUNT_CENTAVOS/100 (PHP 100) to be payable
  -- at all (see includes/paymongo-helper.php).
  ('court_reservation_fee', '300.00');

SET FOREIGN_KEY_CHECKS = 1;
