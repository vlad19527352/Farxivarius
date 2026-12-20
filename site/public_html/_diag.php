<?php
/**
 * Временная диагностика. Залить в корень сайта, открыть в браузере,
 * затем удалить. Секреты не выводит — только факты и текст ошибок.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

echo "PHP: " . PHP_VERSION . "\n";
echo "SAPI: " . PHP_SAPI . "\n\n";

$root = __DIR__;
$checks = [
    'app/bootstrap.php'        => $root . '/app/bootstrap.php',
    'config/config.php'        => $root . '/config/config.php',
    'app/Storage/S3Client.php' => $root . '/app/Storage/S3Client.php',
    'app/Db.php'               => $root . '/app/Db.php',
    'uploads/'                 => $root . '/uploads',
    'logs/'                    => $root . '/logs',
];
foreach ($checks as $label => $path) {
    echo str_pad($label, 28) . (file_exists($path) ? 'OK' : 'НЕТ') . "\n";
}

foreach (['pdo_mysql', 'gd', 'exif', 'fileinfo', 'curl', 'mbstring'] as $ext) {
    echo str_pad('ext ' . $ext, 28) . (extension_loaded($ext) ? 'OK' : 'НЕТ') . "\n";
}

echo "\n--- проверка config/config.php ---\n";
$cfgFile = $root . '/config/config.php';
if (is_file($cfgFile)) {
    try {
        $cfg = require $cfgFile;
        echo "config загружен, ключи верхнего уровня: " . implode(', ', array_keys((array)$cfg)) . "\n";
        echo "db.name: " . (($cfg['db']['name'] ?? '') !== '' ? 'задано' : 'ПУСТО') . "\n";
        echo "db.pass: " . (($cfg['db']['pass'] ?? '') !== '' && ($cfg['db']['pass'] ?? '') !== 'CHANGE_ME' ? 'задано' : 'ПУСТО/CHANGE_ME') . "\n";
        $p = (string)($cfg['db']['pass'] ?? '');
        echo "db.pass длина: " . strlen($p) . ", пробелы по краям: " . ($p !== trim($p) ? 'ЕСТЬ' : 'нет') . "\n";
        echo "db.user: " . (($cfg['db']['user'] ?? '') !== '' ? 'задано (длина ' . strlen((string)$cfg['db']['user']) . ')' : 'ПУСТО') . "\n";
        echo "db.host: " . ($cfg['db']['host'] ?? '(пусто)') . "\n";
        echo "db.name: " . ($cfg['db']['name'] ?? '(пусто)') . "\n";
        echo "s3.key: " . (($cfg['storage']['s3']['key'] ?? '') !== '' ? 'задано' : 'ПУСТО') . "\n";
        echo "s3.secret: " . (($cfg['storage']['s3']['secret'] ?? '') !== '' ? 'задано' : 'ПУСТО') . "\n";
        echo "storage.driver: " . ($cfg['storage']['driver'] ?? '(не задан)') . "\n";
    } catch (Throwable $e) {
        echo "ОШИБКА config: " . $e->getMessage() . "\n";
    }
} else {
    echo "config/config.php отсутствует\n";
}

echo "\n--- проверка bootstrap ---\n";
if (is_file($root . '/app/bootstrap.php')) {
    try {
        require $root . '/app/bootstrap.php';
        echo "bootstrap OK\n";
        echo "APP_ROOT: " . APP_ROOT . "\n";
        echo "PUBLIC_ROOT: " . PUBLIC_ROOT . "\n";
        echo "UPLOAD_ROOT: " . UPLOAD_ROOT . "\n";
        echo "db_init_error: " . ($GLOBALS['db_init_error'] ?? '(нет)') . "\n";
        if (empty($GLOBALS['db_init_error'])) {
            $c = Db::fetch('SELECT COUNT(*) AS c FROM sections');
            echo "sections: " . (int)($c['c'] ?? 0) . "\n";
            $c = Db::fetch('SELECT COUNT(*) AS c FROM settings');
            echo "settings: " . (int)($c['c'] ?? 0) . "\n";
            $c = Db::fetch('SELECT COUNT(*) AS c FROM admins');
            echo "admins: " . (int)($c['c'] ?? 0) . "\n";
        }
    } catch (Throwable $e) {
        echo "ОШИБКА bootstrap: " . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n";
    }
} else {
    echo "app/bootstrap.php отсутствует\n";
}
