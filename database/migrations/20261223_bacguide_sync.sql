-- BacGuide synchronization support. Safe to run on existing databases.
ALTER TABLE schools
  ADD COLUMN IF NOT EXISTS institution_type VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS abbreviation VARCHAR(30) NULL;

CREATE TABLE IF NOT EXISTS school_external_sources (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  school_id INT UNSIGNED NOT NULL,
  provider VARCHAR(40) NOT NULL DEFAULT 'bacguide',
  external_id VARCHAR(100) NOT NULL,
  external_slug VARCHAR(190) NOT NULL,
  imported_by_provider TINYINT(1) NOT NULL DEFAULT 0,
  raw_record JSON NULL,
  first_seen_at DATETIME NOT NULL,
  last_seen_at DATETIME NOT NULL,
  manually_verified_at DATETIME NULL,
  UNIQUE KEY uq_school_source_external_id(provider, external_id),
  UNIQUE KEY uq_school_source_external_slug(provider, external_slug),
  KEY idx_school_source_school(school_id),
  CONSTRAINT fk_school_source_school FOREIGN KEY(school_id) REFERENCES schools(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_assets (
  school_id INT UNSIGNED PRIMARY KEY,
  image_path VARCHAR(255) NOT NULL,
  image_type ENUM('bacguide_logo','official_logo','official_photo','generated_icon','legacy_upload','fallback') NOT NULL,
  source_url VARCHAR(1000) NULL,
  sha256 CHAR(64) NULL,
  checked_at DATETIME NOT NULL,
  CONSTRAINT fk_school_asset_school FOREIGN KEY(school_id) REFERENCES schools(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_admission_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  school_id INT UNSIGNED NOT NULL,
  academic_year CHAR(9) NOT NULL,
  event_key VARCHAR(50) NOT NULL,
  event_title VARCHAR(160) NOT NULL,
  event_date DATE NOT NULL,
  description TEXT NULL,
  source_provider VARCHAR(40) NOT NULL DEFAULT 'bacguide',
  source_url VARCHAR(1000) NULL,
  source_verified_at DATE NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admission_event(school_id,academic_year,event_key),
  KEY idx_admission_year_date(academic_year,event_date),
  CONSTRAINT fk_admission_event_school FOREIGN KEY(school_id) REFERENCES schools(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bacguide_sync_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  started_at DATETIME NOT NULL,
  completed_at DATETIME NULL,
  status ENUM('complete','partial','failed') NOT NULL,
  source_generated_at DATETIME NULL,
  schools_received INT UNSIGNED NOT NULL DEFAULT 0,
  schools_imported INT UNSIGNED NOT NULL DEFAULT 0,
  schools_updated INT UNSIGNED NOT NULL DEFAULT 0,
  logos_downloaded INT UNSIGNED NOT NULL DEFAULT 0,
  photos_downloaded INT UNSIGNED NOT NULL DEFAULT 0,
  icons_generated INT UNSIGNED NOT NULL DEFAULT 0,
  invalid_images INT UNSIGNED NOT NULL DEFAULT 0,
  errors MEDIUMTEXT NULL,
  KEY idx_bacguide_sync_started(started_at)
) ENGINE=InnoDB;
