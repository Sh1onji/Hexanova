-- Hexanova Agency / Teyvat Travel Services - database schema
-- Based on: System Design paper v1.0 (Section C data dictionary) + the team ERD (Tranche 4 update).
-- Run order: schema.sql, then seed.sql
CREATE DATABASE IF NOT EXISTS hexanova CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hexanova;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS booking_item, payment, booking_traveler, booking, package_schedule, `package`, nation, inquiry, admin, traveler;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE nation (
    nation_id   INT AUTO_INCREMENT PRIMARY KEY,
    nation_name VARCHAR(50)  NOT NULL UNIQUE,
    tagline     VARCHAR(100) NULL,
    description TEXT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE `package` (
    package_id     INT AUTO_INCREMENT PRIMARY KEY,
    nation_id      INT NOT NULL,
    package_name   VARCHAR(100) NOT NULL,
    description    TEXT NOT NULL,
    image_path     VARCHAR(255) NULL,                            -- card picture, relative to the project root (e.g. images/Liyue_Harbour.png)
    rate_per_night DECIMAL(10,2) NOT NULL,                       -- per person, per night (PHP)
    max_group_size TINYINT UNSIGNED NOT NULL,
    package_status ENUM('active','inactive') NOT NULL DEFAULT 'active',   -- ERD: inactive packages are hidden from the site
    deleted_at     DATETIME NULL,                                -- set = archived: a package with booking history is archived, never hard-deleted
    CONSTRAINT fk_package_nation FOREIGN KEY (nation_id) REFERENCES nation(nation_id)
) ENGINE=InnoDB;

CREATE TABLE package_schedule (
    schedule_id     INT AUTO_INCREMENT PRIMARY KEY,
    package_id      INT NOT NULL,
    departure_date  DATE NOT NULL,
    return_date     DATE NOT NULL,
    available_slots TINYINT UNSIGNED NOT NULL,
    schedule_status ENUM('open','full','closed','cancelled') NOT NULL DEFAULT 'open',
    CONSTRAINT fk_schedule_package FOREIGN KEY (package_id) REFERENCES `package`(package_id) ON DELETE CASCADE,
    CONSTRAINT uq_schedule UNIQUE (package_id, departure_date),
    CONSTRAINT chk_schedule_dates CHECK (return_date > departure_date)
) ENGINE=InnoDB;

-- Lead bookers AND the other people travelling. password_hash is NOT NULL only for people who made an account.
CREATE TABLE traveler (
    traveler_id   INT AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(100) NOT NULL,
    email         VARCHAR(100) NULL UNIQUE,
    phone_number  VARCHAR(15)  NULL,
    password_hash VARCHAR(255) NULL                              -- ERD (Tranche 4): customer login
) ENGINE=InnoDB;

CREATE TABLE admin (
    admin_id      INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE inquiry (
    inquiry_id       INT AUTO_INCREMENT PRIMARY KEY,
    name             VARCHAR(100) NOT NULL,
    email            VARCHAR(100) NOT NULL,
    message          TEXT NOT NULL,
    inquiry_date     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    inquiry_status   ENUM('Pending','Responded','Closed') NOT NULL DEFAULT 'Pending',
    response_message TEXT NULL
) ENGINE=InnoDB;

CREATE TABLE booking (
    booking_id          INT AUTO_INCREMENT PRIMARY KEY,
    traveler_id         INT NOT NULL,                            -- lead booker
    schedule_id         INT NOT NULL,
    booking_reference   VARCHAR(12) NOT NULL UNIQUE,             -- e.g. HXN-TMCX17 (also the invoice reference)
    booking_date        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    number_of_travelers TINYINT UNSIGNED NOT NULL,               -- must equal the number of booking_traveler rows
    total_amount        DECIMAL(10,2) NOT NULL,                  -- rate_per_night x number_of_travelers x nights
    booking_status      ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
    payment_deadline    DATETIME NOT NULL,                       -- ERD (Tranche 4): drives the countdown
    CONSTRAINT fk_booking_traveler FOREIGN KEY (traveler_id) REFERENCES traveler(traveler_id),
    CONSTRAINT fk_booking_schedule FOREIGN KEY (schedule_id) REFERENCES package_schedule(schedule_id)
) ENGINE=InnoDB;

CREATE TABLE booking_traveler (
    booking_traveler_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id          INT NOT NULL,
    traveler_id         INT NOT NULL,
    traveler_type       ENUM('adult','child','infant') NOT NULL,
    passenger_status    ENUM('confirmed','cancelled','no_show') NOT NULL DEFAULT 'confirmed',
    CONSTRAINT fk_bt_booking  FOREIGN KEY (booking_id)  REFERENCES booking(booking_id) ON DELETE CASCADE,
    CONSTRAINT fk_bt_traveler FOREIGN KEY (traveler_id) REFERENCES traveler(traveler_id),
    CONSTRAINT uq_bt UNIQUE (booking_id, traveler_id)
) ENGINE=InnoDB;

-- Card numbers, expiry dates and CVV codes are NEVER stored (design paper, Table 7)
CREATE TABLE payment (
    payment_id     INT AUTO_INCREMENT PRIMARY KEY,
    booking_id     INT NOT NULL,
    payment_date   DATETIME NOT NULL,
    amount         DECIMAL(10,2) NOT NULL,
    payment_method ENUM('card','gcash','maya') NOT NULL,
    payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
    CONSTRAINT fk_payment_booking FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- PROPOSED ADDITION (not in the current ERD): itemized invoice lines requested in Tranche 4.
-- Drop this table if the Systems Analyst decides invoices are derived from booking.total_amount only.
CREATE TABLE booking_item (
    item_id     INT AUTO_INCREMENT PRIMARY KEY,
    booking_id  INT NOT NULL,
    description VARCHAR(150) NOT NULL,
    quantity    INT UNSIGNED NOT NULL DEFAULT 1,
    unit_price  DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_item_booking FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE INDEX idx_traveler_name  ON traveler(full_name);
CREATE INDEX idx_package_catalog ON `package`(package_status, deleted_at, nation_id);
CREATE INDEX idx_booking_status ON booking(booking_status);
CREATE INDEX idx_payment_status ON payment(payment_status);
