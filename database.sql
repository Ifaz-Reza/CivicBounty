DROP DATABASE IF EXISTS cb_build;
CREATE DATABASE cb_build CHARACTER SET utf8mb4;
USE cb_build;

-- A neighbourhood or ward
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

-- Starting data
INSERT INTO area (area_name, city_zone, center_latitude, center_longitude) VALUES
  ('Dhanmondi', 'South', 23.7461, 90.3742),
  ('Mirpur', 'North-West', 23.8069, 90.3687),
  ('Gulshan', 'North-East', 23.7925, 90.4078);

INSERT INTO category (category_name, weight, base_bounty) VALUES
  ('Open Manhole', 3.00, 50),
  ('Pothole', 2.00, 30),
  ('Litter', 0.50, 10);