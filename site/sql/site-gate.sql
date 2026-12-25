-- Режим «сайт закрыт»: попытки ввода кода доступа (защита от подбора).
-- Сами настройки (site_closed, gate_hash) создаются из админки:
-- «Настройки» → блок «Доступ к сайту». Этот файл нужен только для уже
-- работающего сайта. Файл можно импортировать повторно.

CREATE TABLE IF NOT EXISTS gate_attempts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip           VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_gate_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
