<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// Поддерживаются две раскладки:
// 1) «плоская» (хостинг): index.php, admin/, assets/, uploads/ лежат в корне сайта,
//    а app/, config/, logs/, sql/, tmp/ — рядом с ними в том же корне;
// 2) «разделённая» (локальная): публичные файлы в public_html/, служебные — выше.
if (is_dir(APP_ROOT . '/public_html') && is_file(APP_ROOT . '/public_html/index.php')) {
    define('PUBLIC_ROOT', APP_ROOT . '/public_html');
} else {
    define('PUBLIC_ROOT', APP_ROOT);
}
define('UPLOAD_ROOT', PUBLIC_ROOT . '/uploads');

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Не найден config/config.php. Скопируйте config/config.example.php в config/config.php и заполните настройки.');
}

$GLOBALS['config'] = require $configFile;

$timezone = $GLOBALS['config']['timezone'] ?? 'Europe/Moscow';
date_default_timezone_set($timezone);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$logDir = APP_ROOT . '/logs';
if (is_dir($logDir) && is_writable($logDir)) {
    ini_set('error_log', $logDir . '/php-error.log');
}

require __DIR__ . '/Helpers.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/Csrf.php';
require __DIR__ . '/Gate.php';
require __DIR__ . '/ImageProcessor.php';
require __DIR__ . '/PhotoUploader.php';
require __DIR__ . '/Documents.php';
require __DIR__ . '/Storage/S3Client.php';

try {
    Db::init($GLOBALS['config']['db']);
} catch (Throwable $e) {
    // Страница сама покажет понятное сообщение, если БД ещё не настроена
    $GLOBALS['db_init_error'] = $e->getMessage();
    error_log('DB init: ' . $e->getMessage());
}

Auth::start();

// Режим «сайт закрыт»: посетители вводят общий код доступа (см. админку → Настройки).
// Админка (/admin/…) не блокируется — у неё свой вход.
Gate::enforce();
