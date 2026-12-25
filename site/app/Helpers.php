<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function format_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', ' ') . ' МБ';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, ',', ' ') . ' КБ';
    }
    return $bytes . ' Б';
}

function settings_all(bool $refresh = false): array
{
    static $cache = null;

    if ($cache === null || $refresh) {
        $cache = [];
        try {
            foreach (Db::fetchAll('SELECT setting_key, setting_value FROM settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }

    return $cache;
}

function setting(string $key, ?string $default = null): ?string
{
    $all = settings_all();
    if (array_key_exists($key, $all) && $all[$key] !== null) {
        return (string)$all[$key];
    }
    return $default;
}

function setting_set(string $key, string $value): void
{
    Db::exec(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
        [$key, $value]
    );
    settings_all(true);
}

/**
 * Разделы архива (с parent_id). При $onlyVisible — только видимые.
 */
function sections_rows(bool $onlyVisible = false): array
{
    $sql = 'SELECT id, slug, title, parent_id, sort, visible FROM sections';
    if ($onlyVisible) {
        $sql .= ' WHERE visible = 1';
    }
    $sql .= ' ORDER BY sort, id';
    return Db::fetchAll($sql);
}

/**
 * Разделы для <select> в админке: родители, под ними подразделы с отступом.
 */
function sections_options(): array
{
    $rows = sections_rows();
    $byParent = [];
    foreach ($rows as $r) {
        $byParent[(int)$r['parent_id']][] = $r;
    }

    $out = [];
    $walk = static function (int $parent, int $depth) use (&$walk, &$out, $byParent): void {
        foreach ($byParent[$parent] ?? [] as $r) {
            $r['depth'] = $depth;
            $r['label'] = ($depth > 0 ? '— ' : '') . $r['title'];
            $out[] = $r;
            $walk((int)$r['id'], $depth + 1);
        }
    };
    $walk(0, 0);

    // Разделы с несуществующим родителем показываем как обычные
    $seen = array_column($out, 'id');
    foreach ($rows as $r) {
        if (!in_array($r['id'], $seen, true)) {
            $r['depth'] = 0;
            $r['label'] = $r['title'];
            $out[] = $r;
        }
    }

    return $out;
}

/**
 * Значения настроек сайта по умолчанию (если ключа нет в таблице settings).
 */
function site_defaults(): array
{
    return [
        'site_title'    => 'Фотоархивариус',
        'site_logo'     => 'АРХИВ',
        'hero_title'    => 'Мой фотоархив',
        'hero_subtitle' => 'Семья, дети, путешествия и друзья. Снимаю всё вокруг себя уже больше шестидесяти лет.',
        'hero_position' => 'center center',
    ];
}

/**
 * Настройка сайта с подстановкой значения по умолчанию.
 */
function site_setting(string $key): string
{
    $value = setting($key);
    if ($value === null || $value === '') {
        return site_defaults()[$key] ?? '';
    }
    return $value;
}

function flash(string $type, string $message): void
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_get(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($items) ? $items : [];
}

/**
 * Число слов в тексте (по пробелам).
 */
function word_count(string $text): int
{
    return (int)preg_match_all('/[^\s]+/u', $text);
}

/**
 * Дата по-русски: «12 марта 2026». Принимает YYYY-MM-DD или дату-время.
 */
function ru_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }
    $ts = strtotime($date);
    if (!$ts) {
        return $date;
    }
    $months = [
        1 => 'января', 2 => 'февраля', 3 => 'марта', 4 => 'апреля',
        5 => 'мая', 6 => 'июня', 7 => 'июля', 8 => 'августа',
        9 => 'сентября', 10 => 'октября', 11 => 'ноября', 12 => 'декабря',
    ];
    return (int)date('j', $ts) . ' ' . ($months[(int)date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
}

/**
 * Записка для JSON и шаблонов: id, текст, дата, число слов.
 */
function note_payload(array $row): array
{
    $body = (string)($row['body'] ?? '');
    $date = (string)($row['note_date'] ?? '');
    return [
        'id'        => (int)($row['id'] ?? 0),
        'body'      => $body,
        'note_date' => $date,
        'date_text' => ru_date($date),
        'words'     => word_count($body),
    ];
}

/**
 * Фото для JSON и шаблонов: ссылки на превью и среднюю версию, размеры и год.
 */
function photo_payload(array $row): array
{
    return [
        'id'       => (int)($row['id'] ?? 0),
        'title'    => (string)($row['title'] ?? ''),
        'thumb'    => '/uploads/photos/thumbs/' . (string)($row['thumb'] ?? ''),
        'medium'   => '/uploads/photos/medium/' . (string)($row['medium'] ?? ''),
        'width'    => (int)($row['width'] ?? 0),
        'height'   => (int)($row['height'] ?? 0),
        'year'     => (int)($row['year'] ?? 0),
        'taken_at' => $row['taken_at'] ?? null,
    ];
}

/**
 * Документ для JSON и шаблонов: ссылки на файл и превью, размер и дата.
 */
function doc_payload(array $row): array
{
    $file = (string)($row['file'] ?? '');
    $mime = (string)($row['mime'] ?? '');
    $isImage = Documents::isImageMime($mime);

    $thumbUrl = null;
    if ($isImage && $file !== '') {
        $thumbFile = Documents::thumbName($file);
        if (is_file(Documents::thumbsDir() . '/' . $thumbFile)) {
            $thumbUrl = '/uploads/docs/thumbs/' . rawurlencode($thumbFile);
        }
    }

    $created = (string)($row['created_at'] ?? '');
    $createdTs = $created !== '' ? strtotime($created) : false;
    $id = (int)($row['id'] ?? 0);

    return [
        'id'           => $id,
        'title'        => (string)($row['title'] ?? ''),
        'year'         => (int)($row['year'] ?? 0),
        'size'         => (int)($row['size'] ?? 0),
        'size_text'    => format_size((int)($row['size'] ?? 0)),
        'mime'         => $mime,
        'is_image'     => $isImage,
        'url'          => '/api.php?action=doc_file&id=' . $id,
        'download_url' => '/api.php?action=doc_file&id=' . $id . '&download=1',
        'thumb_url'    => $thumbUrl,
        'created'      => $createdTs ? date('d.m.Y', $createdTs) : '',
    ];
}
