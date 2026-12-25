-- Шаг 1: колонка parent_id в таблице sections (0 = верхний уровень).
-- Если при импорте появится ошибка «Duplicate column name 'parent_id'» —
-- колонка уже есть, просто переходите к файлу travel-sections.sql.

ALTER TABLE sections
  ADD COLUMN parent_id TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER title,
  ADD KEY idx_sections_parent (parent_id, sort, id);
