SET NAMES utf8mb4;

-- Разделы
CREATE TABLE IF NOT EXISTS sections (
  id        TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug      VARCHAR(32)  NOT NULL,
  title     VARCHAR(64)  NOT NULL,
  parent_id TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- 0 = верхний уровень
  sort      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  visible   TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sections_slug (slug),
  KEY idx_sections_parent (parent_id, sort, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Фотографии
CREATE TABLE IF NOT EXISTS photos (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  section_id    TINYINT UNSIGNED NOT NULL,
  year          SMALLINT UNSIGNED NOT NULL,
  title         VARCHAR(255) NOT NULL DEFAULT '',
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  original      VARCHAR(255) NOT NULL DEFAULT '',   -- имя оригинала локально (storage = local)
  thumb         VARCHAR(255) NOT NULL DEFAULT '',   -- имя эскиза в /uploads/photos/thumbs
  medium        VARCHAR(255) NOT NULL DEFAULT '',   -- имя средней версии в /uploads/photos/medium
  width         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  height        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  size          INT UNSIGNED NOT NULL DEFAULT 0,
  mime          VARCHAR(64) NOT NULL DEFAULT '',
  hash          CHAR(40) NOT NULL,
  storage       ENUM('s3','local') NOT NULL DEFAULT 'local',
  s3_key        VARCHAR(255) NOT NULL DEFAULT '',
  status        ENUM('pending','processing','ready','error') NOT NULL DEFAULT 'pending',
  error         VARCHAR(255) NOT NULL DEFAULT '',
  taken_at      DATE NULL,
  sort          INT NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_photos_hash (hash),
  KEY idx_photos_section_year (section_id, year, id),
  KEY idx_photos_status (status, id),
  KEY idx_photos_year (year),
  CONSTRAINT fk_photos_section FOREIGN KEY (section_id) REFERENCES sections (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Очередь обработки (используется на следующем этапе)
CREATE TABLE IF NOT EXISTS jobs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  type       ENUM('process_photo','reprocess_photo','delete_original') NOT NULL,
  photo_id   INT UNSIGNED NULL,
  payload    TEXT NULL,
  status     ENUM('queued','running','done','error') NOT NULL DEFAULT 'queued',
  attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  error      TEXT NULL,
  locked_at  DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_jobs_status (status, id),
  KEY idx_jobs_photo (photo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Записки
CREATE TABLE IF NOT EXISTS notes (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title      VARCHAR(255) NOT NULL,
  body       MEDIUMTEXT NOT NULL,
  note_date  DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notes_date (note_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Документы
CREATE TABLE IF NOT EXISTS documents (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title         VARCHAR(255) NOT NULL,
  year          SMALLINT UNSIGNED NOT NULL,
  file          VARCHAR(255) NOT NULL,
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  size          INT UNSIGNED NOT NULL DEFAULT 0,
  mime          VARCHAR(64) NOT NULL DEFAULT '',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_documents_year (year, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Редактируемые страницы (таблица пока не используется в коде)
CREATE TABLE IF NOT EXISTS pages (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug       VARCHAR(32) NOT NULL,
  title      VARCHAR(255) NOT NULL,
  body       MEDIUMTEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pages_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Настройки сайта
CREATE TABLE IF NOT EXISTS settings (
  setting_key   VARCHAR(64) NOT NULL,
  setting_value TEXT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Администраторы
CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  login         VARCHAR(64) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_login (login)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Защита от подбора пароля
CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip           VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Защита от подбора кода доступа (режим «сайт закрыт»)
CREATE TABLE IF NOT EXISTS gate_attempts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip           VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_gate_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
