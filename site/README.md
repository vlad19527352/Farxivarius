# «Фотоархивариус» — пробный запуск главной

Первый рабочий срез: главная страница по референсу, вход администратора, загрузка фото, изменение фото (подпись, раздел, год, сортировка), выбор обложки, удаление.

Оригиналы хранятся в S3 на Reg.ru (бакет `fotoushakov`, endpoint `https://s3.regru.cloud`, регион `ru-1`). При недоступности S3 фото сохраняется локально в `uploads/photos/original` (закрыты `.htaccess`), а в админке выводится предупреждение.

## Подключение S3

1. В `config/config.php` заполните блок `storage`:

```php
'storage' => [
    'driver' => 's3',
    's3' => [
        'endpoint'   => 'https://s3.regru.cloud',
        'region'     => 'ru-1',
        'bucket'     => 'fotoushakov',
        'key'        => 'ACCESS_KEY_ИЗ_ПАНЕЛИ',
        'secret'     => 'SECRET_KEY_ИЗ_ПАНЕЛИ',
        'prefix'     => 'original',
        'path_style' => true,
        'timeout'    => 60,
    ],
],
```

2. Войдите в админку и откройте `/admin/s3-check.php` — нажмите «Проверить S3».
   Должно появиться «Соединение с S3 работает: HEAD 200». Проверяются HEAD бакета, PUT, подписанная ссылка и DELETE.
3. После проверки файл `admin/s3-check.php` можно удалить.

Ключи храните только в `config/config.php` вне `public_html` — не в переписке и не в репозитории.

Схема ключей: `original/YYYY/<ab>/<hash>.<ext>` (ab — первые 2 символа SHA-1).
Скачивание оригинала: `api.php?action=original&id=…` → 302 на presigned-ссылку (10 минут), только для администратора.
Удаление фото удаляет и объект в S3.

## Что уже есть

- Главная: hero на весь экран (ч/б, оверлей, заголовок, подзаголовок, кнопка «Открыть архив», ссылка «Обо мне»), превью четырёх разделов.
- Шапка: прозрачная поверх hero, светлая при скролле, мобильное меню.
- Меню: Главная · Семья · Дети · Путешествия · Друзья · Записки · Обо мне · Контакты · Войти.
- Страницы разделов пока заглушки.
- Админка: `setup.php`, `login.php`, список фото, загрузка нескольких файлов, редактирование, обложка, удаление.
- Обработка: GD, EXIF-дата, авто-ориентация, `thumb` 400 px WebP, `medium` 1920 px WebP, дедупликация по SHA-1.
- API: `hero`, `sections`, `photos` (пагинация), `original` (только админ).

## Структура

```
site/
├── config/
│   └── config.example.php      → скопировать в config/config.php
├── app/                        → код вне public_html
├── logs/                       → журнал ошибок PHP
├── tmp/
├── sql/
│   ├── schema.sql
│   └── seed.sql
└── public_html/
    ├── index.php
    ├── api.php
    ├── assets/css/style.css
    ├── assets/js/app.js
    ├── admin/
    │   ├── setup.php           → удалить после создания администратора
    │   ├── login.php
    │   ├── logout.php
    │   ├── index.php
    │   ├── upload.php
    │   └── photo.php
    └── uploads/
        ├── photos/original/    → закрыта .htaccess
        ├── photos/thumbs/
        ├── photos/medium/
        ├── docs/
        └── incoming/
```

## Развёртывание на Reg.ru

Поддерживаются две раскладки — код определяет нужную сам:

**А. Плоская (как на хостинге Reg.ru — всё в корне сайта):**

```
корень сайта/
├── app/
├── config/
├── logs/
├── sql/
├── tmp/
├── admin/
├── assets/
├── uploads/
├── .htaccess
├── index.php
├── api.php
└── robots.txt
```

**Б. Разделённая (локальная разработка):** публичные файлы в `public_html/`, служебные папки — рядом с ней.

1. Создайте базу MySQL в панели хостинга.
2. Загрузите файлы в корень сайта: содержимое `public_html/` и папки `config/`, `app/`, `logs/`, `tmp/`, `sql/`.
3. Импортируйте через phpMyAdmin: `sql/schema.sql`, затем `sql/seed.sql`.
4. Скопируйте `config/config.example.php` в `config/config.php`, заполните `db`, `site.url` и ключи S3.
5. Права: `uploads/`, `logs/`, `tmp/` — запись для PHP (обычно 755 или 775 на Reg.ru); `config/config.php` — только чтение.
6. Откройте `https://ваш-сайт/admin/setup.php`, создайте администратора.
7. Удалите файл `admin/setup.php` с хостинга.
8. Войдите: `https://ваш-сайт/admin/login.php`.
9. Загрузите фото (можно несколько), затем нажмите «На обложку» у нужного.
10. Откройте главную — фото должно появиться в hero.

## Проверка

- Главная: `/`
- Админка: `/admin/`
- API: `/api.php?action=hero`, `/api.php?action=sections`
- Если раздел не открывается по ЧПУ — проверьте, что в `public_html/.htaccess` включён `mod_rewrite`.

## Что учесть

- На хостинге должны быть включены `gd`, `exif`, `fileinfo`, `pdo_mysql`. Обычно они есть на Reg.ru; если нет — включите в панели.
- `memory_limit` для крупных снимков лучше 256–512 МБ.
- `upload_max_filesize` / `post_max_size` — не меньше 25 МБ, если загружаете большие файлы (или уменьшите `max_file_size` в конфиге).
- HTTPS-редирект в `.htaccess` закомментирован — включите после подключения SSL.
- Папка `uploads/photos/original` закрыта от прямого доступа; превью (`thumbs`, `medium`) отдаются напрямую.
- На этом этапе загружаются JPEG, PNG, WebP, GIF, BMP. RAW (NEF/CR2/DNG) и TIFF — на следующем этапе через очередь.
