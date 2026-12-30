DROP DATABASE IF EXISTS cb_build;
CREATE DATABASE cb_build CHARACTER SET utf8mb4;
USE cb_build;


CREATE TABLE area (
  area_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  area_name        VARCHAR(80)  NOT NULL,
  city_zone        VARCHAR(80)  NOT NULL,
  center_latitude  DECIMAL(9,6) NOT NULL,
  center_longitude DECIMAL(9,6) NOT NULL,
  PRIMARY KEY (area_id),
  UNIQUE KEY uq_area_name (area_name)
);

-- Type of Problems
CREATE TABLE category (
  category_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_name VARCHAR(80)  NOT NULL,
  weight        DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  base_bounty   INT UNSIGNED NOT NULL DEFAULT 20,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_category_name (category_name)
);

-- Everyone who can sign in: citizens, officials, admins
CREATE TABLE `user` (
  user_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('Citizen','Official','Admin') NOT NULL DEFAULT 'Citizen',
  department    VARCHAR(100) NULL,
  joined_date   DATE NOT NULL,
  status        ENUM('Active','Suspended') NOT NULL DEFAULT 'Active',
  area_id       INT UNSIGNED NULL,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_user_email (email),
  FOREIGN KEY (area_id) REFERENCES area (area_id)
);

-- SAMPLE DATA
  INSERT INTO area (area_name, city_zone, center_latitude, center_longitude) VALUES
  ('Dhanmondi',   'South',      23.7461, 90.3742),
  ('Mirpur',      'North-West', 23.8069, 90.3687),
  ('Gulshan',     'North-East', 23.7925, 90.4078),
  ('Uttara',      'North',      23.8759, 90.3795),
  ('Banani',      'North-East', 23.7937, 90.4043),
  ('Mohammadpur', 'West',       23.7662, 90.3589),
  ('Shyamoli',    'West',       23.7747, 90.3654),
  ('Farmgate',    'Central',    23.7561, 90.3872),
  ('Tejgaon',     'Central',    23.7639, 90.3926),
  ('Mohakhali',   'Central',    23.7780, 90.4000),
  ('Motijheel',   'Central',    23.7330, 90.4172),
  ('Lalbagh',     'South',      23.7188, 90.3880),
  ('Wari',        'South',      23.7178, 90.4170),
  ('Malibagh',    'East',       23.7497, 90.4125),
  ('Rampura',     'East',       23.7614, 90.4247),
  ('Khilgaon',    'East',       23.7459, 90.4275),
  ('Badda',       'North-East', 23.7806, 90.4258),
  ('Bashundhara', 'North-East', 23.8193, 90.4526),
  ('Khilkhet',    'North',      23.8290, 90.4220),
  ('Jatrabari',   'South-East', 23.7100, 90.4350);

INSERT INTO category (category_name, weight, base_bounty) VALUES
  ('Open Manhole',            3.00, 50),
  ('Exposed Electric Wires',  3.00, 50),
  ('Gas Leakage',             3.00, 45),
  ('Damaged Footbridge',      2.50, 40),
  ('Pothole',                 2.00, 30),
  ('Waterlogging',            2.00, 35),
  ('Sewage Overflow',         2.00, 35),
  ('Broken Traffic Signal',   2.00, 30),
  ('Fallen Tree',             2.00, 30),
  ('Broken Footpath',         1.50, 25),
  ('Streetlight Not Working', 1.50, 20),
  ('Water Pipe Leakage',      1.50, 25),
  ('Stagnant Water',          1.50, 20),
  ('Footpath Encroachment',   1.00, 15),
  ('Overflowing Garbage Bin', 1.00, 15),
  ('Litter',                  0.50, 10),
  ('Vandalism',               0.50, 10);
-- Sample data ended








-- Start of step 6

CREATE TABLE issue (
  issue_id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title                 VARCHAR(150) NOT NULL,
  description           TEXT NOT NULL,
  landmark              VARCHAR(150) NOT NULL,
  latitude              DECIMAL(9,6) NOT NULL,
  longitude             DECIMAL(9,6) NOT NULL,
  status                ENUM('Open','Acknowledged','In Progress','Fixed (Pending Proof)','Verified Fixed','Reopened','Removed') NOT NULL DEFAULT 'Open',
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at             DATETIME NULL,
  duplicate_of_issue_id INT UNSIGNED NULL,
  reporter_user_id      INT UNSIGNED NOT NULL,
  area_id               INT UNSIGNED NOT NULL,
  category_id           INT UNSIGNED NOT NULL,
  PRIMARY KEY (issue_id),
  KEY idx_issue_status (status),
  FOREIGN KEY (duplicate_of_issue_id) REFERENCES issue (issue_id) ON DELETE SET NULL,
  FOREIGN KEY (reporter_user_id) REFERENCES `user` (user_id),
  FOREIGN KEY (area_id) REFERENCES area (area_id),
  FOREIGN KEY (category_id) REFERENCES category (category_id)
);


CREATE TABLE issue_photo (
  photo_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  file_path   VARCHAR(255) NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  issue_id    INT UNSIGNED NOT NULL,
  PRIMARY KEY (photo_id),
  FOREIGN KEY (issue_id) REFERENCES issue (issue_id) ON DELETE CASCADE
);


CREATE TABLE status_history (
  history_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  old_status         VARCHAR(30) NULL,
  new_status         VARCHAR(30) NOT NULL,
  note               VARCHAR(255) NULL,
  changed_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  changed_by_user_id INT UNSIGNED NOT NULL,
  issue_id           INT UNSIGNED NOT NULL,
  PRIMARY KEY (history_id),
  FOREIGN KEY (changed_by_user_id) REFERENCES `user` (user_id),
  FOREIGN KEY (issue_id) REFERENCES issue (issue_id) ON DELETE CASCADE
);

-- Rule: history can never be edited or deleted
CREATE TRIGGER trg_history_no_update BEFORE UPDATE ON status_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'status_history rows cannot be edited';
CREATE TRIGGER trg_history_no_delete BEFORE DELETE ON status_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'status_history rows cannot be deleted';

-- End of step 6

-- Start of step 7
CREATE TABLE votes_on (
  user_id        INT UNSIGNED NOT NULL,
  issue_id       INT UNSIGNED NOT NULL,
  severity_score TINYINT UNSIGNED NOT NULL,
  voted_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, issue_id),
  KEY idx_votes_issue (issue_id),
  CONSTRAINT chk_severity_score CHECK (severity_score BETWEEN 1 AND 5),
  FOREIGN KEY (user_id)  REFERENCES `user` (user_id),
  FOREIGN KEY (issue_id) REFERENCES issue (issue_id) ON DELETE CASCADE
);
-- End of step 7





-- Start of step 8: official account
INSERT INTO `user` (name, email, password_hash, role, department, joined_date, status, area_id)
VALUES (
  'Test Official',
  'official@civicbounty.gov',
  '$2y$10$.kZSlzH6eK5yhoursT77NuOw/eK8GmBFSSGW/ch1bFC9oRdo2EbVC',
  'Official',
  'Roads',
  CURDATE(),
  'Active',
  (SELECT area_id FROM area ORDER BY area_id LIMIT 1)
);
-- End of step 8

-- Feature 5: points ledger
CREATE TABLE point_transaction (
  txn_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  points     INT NOT NULL,
  reason     ENUM('Report','Verified Fix','Confirmation') NOT NULL,
  status     ENUM('Awarded','Held') NOT NULL DEFAULT 'Awarded',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  user_id    INT UNSIGNED NOT NULL,
  issue_id   INT UNSIGNED NOT NULL,
  PRIMARY KEY (txn_id),
  UNIQUE KEY uq_award (user_id, issue_id, reason),
  FOREIGN KEY (user_id) REFERENCES `user` (user_id),
  FOREIGN KEY (issue_id) REFERENCES issue (issue_id)
);


-- Start of step 11
CREATE TABLE follows (
  user_id       INT UNSIGNED NOT NULL,
  issue_id      INT UNSIGNED NOT NULL,
  followed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, issue_id),
  KEY idx_follows_issue (issue_id),
  FOREIGN KEY (user_id)  REFERENCES `user` (user_id),
  FOREIGN KEY (issue_id) REFERENCES issue (issue_id) ON DELETE CASCADE
);
-- End of step 11



-- Fix Proof and abuse detection check STARTs

-- Feature 4: the after fixing photo that claims an issue is fixed
CREATE TABLE fix_proof (
  proof_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  file_path         VARCHAR(255) NOT NULL,
  uploaded_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status            ENUM('Pending','Verified','Rejected') NOT NULL DEFAULT 'Pending',
  issue_id          INT UNSIGNED NOT NULL,
  submitter_user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (proof_id),
  KEY idx_proof_issue (issue_id, status),
  FOREIGN KEY (issue_id) REFERENCES issue (issue_id) ON DELETE CASCADE,
  FOREIGN KEY (submitter_user_id) REFERENCES `user` (user_id)
);

-- Feature 4: each user's verdict on a proof
CREATE TABLE proof_review (
  proof_id    INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  verdict     ENUM('Confirm','Dispute') NOT NULL,
  reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (proof_id, user_id),
  FOREIGN KEY (proof_id) REFERENCES fix_proof (proof_id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)  REFERENCES `user` (user_id)
);

-- Feature 8: users the system flagged, waiting for an admin decision
CREATE TABLE abuse_flag (
  flag_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id             INT UNSIGNED NOT NULL,
  reason              ENUM('Confirm Pattern','Removed Reports') NOT NULL,
  detail              VARCHAR(255) NOT NULL,
  flagged_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status              ENUM('Open','Cleared','Points Held') NOT NULL DEFAULT 'Open',
  reviewed_by_user_id INT UNSIGNED NULL,
  reviewed_at         DATETIME NULL,
  PRIMARY KEY (flag_id),
  KEY idx_flag_status (status),
  FOREIGN KEY (user_id) REFERENCES `user` (user_id),
  FOREIGN KEY (reviewed_by_user_id) REFERENCES `user` (user_id)
);

-- Fix Proof and abuse detection check ENDS
-- ENDS 
-- Feature 6: badges
CREATE TABLE badge (
  badge_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  badge_name      VARCHAR(80)  NOT NULL,
  description     VARCHAR(255) NOT NULL,
  threshold_type  VARCHAR(50)  NOT NULL,
  threshold_value INT UNSIGNED NOT NULL,
  PRIMARY KEY (badge_id)
);

CREATE TABLE earns_badge (
  user_id   INT UNSIGNED NOT NULL,
  badge_id  INT UNSIGNED NOT NULL,
  earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, badge_id),
  FOREIGN KEY (user_id)  REFERENCES `user` (user_id),
  FOREIGN KEY (badge_id) REFERENCES badge (badge_id)
);

INSERT INTO badge (badge_name, description, threshold_type, threshold_value) VALUES
  ('First Fix',         'Get your first fix verified',           'Verified Fixes',  1),
  ('Street Fixer',      'Get 5 fixes verified',                  'Verified Fixes',  5),
  ('Spiderman',         'Get 20 fixes verified',                 'Verified Fixes',  20),
  ('Batman',            'Get 35 fixes verified',                 'Verified Fixes',  35),
  ('Satoru Gojo',       'Get 50 fixes verified',                 'Verified Fixes',  50),
  ('Apprentice',        'Get your first report acknowledged',    'Valid Reports',   1),
  ('Warden',            'Get 5 reports acknowledged',            'Valid Reports',   5),
  ('Paragon',           'Get 20 reports acknowledged',           'Valid Reports',   20),
  ('Ruler of the Void', 'Get 35 reports acknowledged',           'Valid Reports',   35),
  ('Six Eyes',          'Get 50 reports acknowledged',           'Valid Reports',   50),
  ('Pothole Hunter',    'Get 5 pothole fixes verified',          'Pothole Fixes',   5),
  ('Manhole Guardian',  'Get 5 open manhole fixes verified',     'Manhole Fixes',   5),
  ('Light Bringer',     'Get 5 streetlight fixes verified',      'Light Fixes',     5),
  ('Trash Buster',      'Get 5 garbage bin fixes verified',      'Garbage Fixes',   5),
  ('Flood Fighter',     'Get 5 waterlogging fixes verified',     'Waterlog Fixes',  5);


  ALTER TABLE fix_proof
  ADD ai_verdict VARCHAR(20)  NULL,
  ADD ai_reason  VARCHAR(255) NULL;
