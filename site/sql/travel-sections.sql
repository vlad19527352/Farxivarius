-- Шаг 2: подразделы «Путешествий» (Училище, Турция, Египет, Кипр,
-- Германия, Португалия, Испания, Италия). Родитель — раздел travel.
-- Файл можно импортировать повторно.

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-school', 'Училище', 110, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-turkey', 'Турция', 120, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-egypt', 'Египет', 130, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-cyprus', 'Кипр', 140, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-germany', 'Германия', 150, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-portugal', 'Португалия', 160, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-spain', 'Испания', 170, id FROM sections WHERE slug = 'travel';

INSERT IGNORE INTO sections (slug, title, sort, parent_id)
SELECT 'travel-italy', 'Италия', 180, id FROM sections WHERE slug = 'travel';
