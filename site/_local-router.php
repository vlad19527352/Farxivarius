<?php
/**
 * Роутер для локальной проверки сайта через встроенный сервер PHP:
 *   php -S 127.0.0.1:8765 -t public_html _local-router.php
 *
 * Повторяет правила public_html/.htaccess (ЧПУ разделов + статика).
 * На хостинг не загружается — нужен только для разработки.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

// Статические файлы (картинки, css, js) отдаём как есть.
$file = __DIR__ . '/public_html' . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}

// ЧПУ разделов: /about -> index.php?route=about
if (preg_match('~^/(family|kids|travel|friends|notes|docs|about|contacts)/?$~', $path, $m)) {
    $_GET['route'] = $m[1];
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/public_html/index.php';
