SET NAMES utf8mb4;

INSERT IGNORE INTO sections (slug, title, sort) VALUES
  ('family',  'Семья',        10),
  ('kids',    'Дети',         20),
  ('travel',  'Путешествия',  30),
  ('friends', 'Друзья',       40);

-- Подразделы «Путешествий»
INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-school',   'Училище',      110, id FROM sections WHERE slug = 'travel';
INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-turkey',   'Турция',       120, id FROM sections WHERE slug = 'travel';
INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-egypt',    'Египет',       130, id FROM sections WHERE slug = 'travel';
INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-cyprus',   'Кипр',         140, id FROM sections WHERE slug = 'travel';
INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-germany',  'Германия',     150, id FROM sections WHERE slug = 'travel';
INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-portugal', 'Португалия',   160, id FROM sections WHERE slug = 'travel';
INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-spain',    'Испания',      170, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO pages (slug, title, body) VALUES
  ('about', 'Обо мне', '');

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('site_title',      'Фотоархивариус'),
  ('site_logo',       'АРХИВ'),
  ('hero_title',      'Мой фотоархив'),
  ('hero_subtitle',   'Семья, дети, путешествия и друзья. Снимаю всё вокруг себя уже больше шестидесяти лет.'),
  ('hero_photo_id',   ''),
  ('hero_position',   'center center'),
  ('contact_email',   ''),
  ('guest_code_hash', ''),
  ('allow_original_download', '0');
