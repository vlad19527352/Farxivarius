<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;

$action = (string)($_GET['action'] ?? '');

try {
    switch ($action) {
        case 'hero':
            $settings = settings_all(true);
            $photo = null;
            if (!empty($settings['hero_photo_id'])) {
                $photo = Db::fetch(
                    "SELECT id, title, medium, width, height, year FROM photos WHERE id = ? AND status = 'ready'",
                    [(int)$settings['hero_photo_id']]
                );
            }
            json_out(['ok' => true, 'data' => [
                'url'      => $photo && !empty($photo['medium']) ? '/uploads/photos/medium/' . $photo['medium'] : null,
                'position' => site_setting('hero_position'),
                'width'    => $photo ? (int)$photo['width'] : 0,
                'height'   => $photo ? (int)$photo['height'] : 0,
                'title'    => $photo['title'] ?? '',
            ]]);
            break;

        case 'sections':
            $rows = Db::fetchAll(
                "SELECT s.id, s.slug, s.title,
                        (SELECT COUNT(*) FROM photos p WHERE p.section_id = s.id AND p.status = 'ready') AS count
                 FROM sections s
                 WHERE s.visible = 1
                 ORDER BY s.sort, s.id"
            );
            $data = array_map(static function (array $r): array {
                return [
                    'slug'  => $r['slug'],
                    'title' => $r['title'],
                    'count' => (int)$r['count'],
                ];
            }, $rows);
            json_out(['ok' => true, 'data' => $data]);
            break;

        case 'photos':
            $section = (string)($_GET['section'] ?? '');
            $year = (int)($_GET['year'] ?? 0);
            $after = (int)($_GET['after'] ?? 0);
            $limit = (int)($_GET['limit'] ?? 60);
            if ($limit < 1) {
                $limit = 60;
            }
            if ($limit > 120) {
                $limit = 120;
            }

            $sec = Db::fetch('SELECT id FROM sections WHERE slug = ?', [$section]);
            if (!$sec) {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Неизвестный раздел']], 400);
            }

            $sql = "SELECT id, title, thumb, medium, width, height, year, taken_at
                    FROM photos
                    WHERE section_id = ? AND status = 'ready'";
            $params = [(int)$sec['id']];

            if ($year > 0) {
                $sql .= ' AND year = ?';
                $params[] = $year;
            }
            if ($after > 0) {
                $sql .= ' AND id < ?';
                $params[] = $after;
            }

            $sql .= ' ORDER BY id DESC LIMIT ' . ($limit + 1);
            $rows = Db::fetchAll($sql, $params);

            $hasMore = count($rows) > $limit;
            if ($hasMore) {
                array_pop($rows);
            }

            $items = array_map(static function (array $r): array {
                return [
                    'id'       => (int)$r['id'],
                    'title'    => $r['title'],
                    'thumb'    => '/uploads/photos/thumbs/' . $r['thumb'],
                    'medium'   => '/uploads/photos/medium/' . $r['medium'],
                    'width'    => (int)$r['width'],
                    'height'   => (int)$r['height'],
                    'year'     => (int)$r['year'],
                    'taken_at' => $r['taken_at'],
                ];
            }, $rows);

            $nextAfter = ($hasMore && $items) ? $items[count($items) - 1]['id'] : null;

            json_out(['ok' => true, 'data' => [
                'items'      => $items,
                'has_more'   => $hasMore,
                'next_after' => $nextAfter,
            ]]);
            break;

        case 'original':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Доступно только администратору']], 403);
            }

            $id = (int)($_GET['id'] ?? 0);
            $p = Db::fetch('SELECT original, original_name, mime, storage, s3_key FROM photos WHERE id = ?', [$id]);
            if (!$p) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Файл не найден']], 404);
            }

            // Оригинал в S3 — отдаём временную подписанную ссылку
            if (($p['storage'] ?? '') === 's3' && !empty($p['s3_key'])) {
                try {
                    $s3 = new S3Client($GLOBALS['config']['storage']['s3'] ?? []);
                    $url = $s3->presignedUrl((string)$p['s3_key'], 600);
                    header('Location: ' . $url, true, 302);
                    exit;
                } catch (Throwable $e) {
                    error_log('api.php original S3: ' . $e->getMessage());
                    json_out(['ok' => false, 'error' => ['code' => 'server_error', 'message' => 'Не удалось получить ссылку на оригинал']], 500);
                }
            }

            if (empty($p['original'])) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Файл не найден']], 404);
            }

            $path = UPLOAD_ROOT . '/photos/original/' . basename((string)$p['original']);
            if (!is_file($path)) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Файл отсутствует']], 404);
            }

            $downloadName = $p['original_name'] !== '' ? $p['original_name'] : basename($path);

            header('Content-Type: ' . ($p['mime'] ?: 'application/octet-stream'));
            header('Content-Length: ' . filesize($path));
            header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"');
            readfile($path);
            exit;

        default:
            json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Неизвестное действие']], 400);
    }
} catch (Throwable $e) {
    error_log('api.php: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => ['code' => 'server_error', 'message' => 'Внутренняя ошибка сервера']], 500);
}
