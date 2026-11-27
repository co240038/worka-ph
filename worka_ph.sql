CREATE DATABASE IF NOT EXISTS worka_ph
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE worka_ph;

-- ------------------------------------------------------------
-- EMPLOYERS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS employers (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_name  VARCHAR(120)  NOT NULL,
    email         VARCHAR(180)  NOT NULL UNIQUE,
    phone         VARCHAR(20)   NOT NULL DEFAULT '',
    password_hash VARCHAR(255)  NOT NULL,
    location      VARCHAR(120)  NOT NULL DEFAULT 'Zamboanga City',
    barangay      VARCHAR(100)  NOT NULL DEFAULT '',
    created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE employers ADD COLUMN IF NOT EXISTS barangay VARCHAR(100) NOT NULL DEFAULT '' AFTER location;
ALTER TABLE employers ADD COLUMN IF NOT EXISTS phone VARCHAR(20) NOT NULL DEFAULT '' AFTER email;

-- ------------------------------------------------------------
-- JOB SEEKERS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS job_seekers (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(120)  NOT NULL,
    email         VARCHAR(180)  NOT NULL UNIQUE,
    phone         VARCHAR(20)   NOT NULL DEFAULT '',
    password_hash VARCHAR(255)  NOT NULL,
    location      VARCHAR(120)  NOT NULL DEFAULT 'Zamboanga City',
    barangay      VARCHAR(100)  NOT NULL DEFAULT '',
    skills        TEXT,
    about_me      TEXT,
    avg_rating    DECIMAL(3,2)  NOT NULL DEFAULT 0.00,
    total_ratings INT UNSIGNED  NOT NULL DEFAULT 0,
    created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE job_seekers ADD COLUMN IF NOT EXISTS barangay VARCHAR(100) NOT NULL DEFAULT '' AFTER location;
ALTER TABLE job_seekers ADD COLUMN IF NOT EXISTS phone VARCHAR(20) NOT NULL DEFAULT '' AFTER email;

-- ------------------------------------------------------------
-- JOB CATEGORIES
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS job_categories (
    id    TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT IGNORE INTO job_categories (name) VALUES
    ('Carpentry'),
    ('Plumbing'),
    ('Electrical'),
    ('Painting'),
    ('Masonry'),
    ('Welding'),
    ('Landscaping'),
    ('Cleaning'),
    ('General Labor'),
    ('Other');

-- ------------------------------------------------------------
-- JOBS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS jobs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_id   INT UNSIGNED     NOT NULL,
    category_id   TINYINT UNSIGNED NOT NULL,
    title         VARCHAR(160)     NOT NULL,
    description   TEXT             NOT NULL,
    location      VARCHAR(120)     NOT NULL DEFAULT 'Zamboanga City',
    barangay      VARCHAR(100)     NOT NULL DEFAULT '',
    pay_amount    DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
    positions_needed INT UNSIGNED  NOT NULL DEFAULT 1,
    status        ENUM('active','closed','deleted') NOT NULL DEFAULT 'active',
    expires_at    DATE             NULL DEFAULT NULL,
    created_at    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES job_categories(id),
    INDEX idx_barangay (barangay),
    INDEX idx_status_barangay (status, barangay)
) ENGINE=InnoDB;

ALTER TABLE jobs ADD COLUMN IF NOT EXISTS barangay   VARCHAR(100) NOT NULL DEFAULT '' AFTER location;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS expires_at DATE NULL DEFAULT NULL AFTER status;
ALTER TABLE jobs ADD COLUMN IF NOT EXISTS positions_needed INT UNSIGNED NOT NULL DEFAULT 1 AFTER expires_at;

-- ------------------------------------------------------------
-- JOB HISTORY  (snapshot before every edit — data integrity)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS job_history (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id        INT UNSIGNED     NOT NULL,
    employer_id   INT UNSIGNED     NOT NULL,
    title         VARCHAR(160)     NOT NULL,
    description   TEXT             NOT NULL,
    location      VARCHAR(120)     NOT NULL,
    barangay      VARCHAR(100)     NOT NULL DEFAULT '',
    category_id   TINYINT UNSIGNED NOT NULL,
    pay_amount    DECIMAL(10,2)    NOT NULL,
    positions_needed INT UNSIGNED  NOT NULL DEFAULT 1,
    expires_at    DATE             NULL,
    status        VARCHAR(20)      NOT NULL,
    saved_at      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (job_id)      REFERENCES jobs(id)      ON DELETE CASCADE,
    FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE job_history ADD COLUMN IF NOT EXISTS positions_needed INT UNSIGNED NOT NULL DEFAULT 1 AFTER pay_amount;

-- ------------------------------------------------------------
-- APPLICATIONS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS applications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id     INT UNSIGNED NOT NULL,
    worker_id  INT UNSIGNED NOT NULL,
    status     ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_job_worker (job_id, worker_id),
    FOREIGN KEY (job_id)    REFERENCES jobs(id)    ON DELETE CASCADE,
    FOREIGN KEY (worker_id) REFERENCES job_seekers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- RATINGS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ratings (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id      INT UNSIGNED     NOT NULL,
    employer_id INT UNSIGNED     NOT NULL,
    worker_id   INT UNSIGNED     NOT NULL,
    stars       TINYINT UNSIGNED NOT NULL CHECK (stars BETWEEN 1 AND 5),
    review      TEXT,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_rating (job_id, employer_id, worker_id),
    FOREIGN KEY (job_id)      REFERENCES jobs(id)      ON DELETE CASCADE,
    FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE,
    FOREIGN KEY (worker_id)   REFERENCES job_seekers(id)   ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- TRIGGER — keep job_seekers.avg_rating in sync after each rating
-- ------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_update_worker_rating;

DELIMITER $
CREATE TRIGGER trg_update_worker_rating
AFTER INSERT ON ratings
FOR EACH ROW
BEGIN
    UPDATE job_seekers
    SET
        avg_rating    = (SELECT AVG(stars) FROM ratings WHERE worker_id = NEW.worker_id),
        total_ratings = (SELECT COUNT(*)   FROM ratings WHERE worker_id = NEW.worker_id)
    WHERE id = NEW.worker_id;
END$
DELIMITER ;
