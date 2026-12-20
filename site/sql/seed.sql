SET NAMES utf8mb4;

INSERT IGNORE INTO sections (slug, title, sort) VALUES
  ('family',  'Семья',        10),
  ('kids',    'Дети',         20),
  ('travel',  'Путешествия',  30),
  ('friends', 'Друзья',       40);

INSERT IGNORE INTO pages (slug, title, body) VALUES
  ('about',    'Обо мне',  ''),
  ('contacts', 'Контакты', '');

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('site_title',      'Фотоархивариус'),
  ('site_logo',       'АРХИВ'),
  ('hero_title',      'Мой фотоархив'),
  ('hero_subtitle',   'Семья, дети и внуки, путешествия и друзья. Снимаю всё вокруг себя уже больше пятидесяти лет.'),
  ('hero_photo_id',   ''),
  ('hero_position',   'center center'),
  ('guest_code_hash', ''),
  ('allow_original_download', '0');
