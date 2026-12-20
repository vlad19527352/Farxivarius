<?php
/**
 * Временная диагностика превью. Залить в корень сайта, открыть, затем удалить.
 * Секретов не выводит: только имена файлов, права и размеры.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

$root = __DIR__;

foreach (['thumbs', 'medium', 'original'] as $sub) {
    $dir = $root . '/uploads/photos/' . $sub;
    echo "=== $sub ($dir) ===\n";
    if (!is_dir($dir)) {
        echo "  папки нет\n\n";
        continue;
    }
    echo '  права папки: ' . decoct(fileperms($dir) & 0777) . "\n";
    $files = @scandir($dir) ?: [];
    foreach ($files as $f) {
        if ($f === '.' || $f === '..' || $f === '.gitkeep' || $f === '.htaccess') {
            continue;
        }
        $p = $dir . '/' . $f;
        echo '  ' . $f . '  ' . decoct(fileperms($p) & 0777) . '  ' . filesize($p) . " байт\n";
    }
    echo "\n";
}

echo "=== uploads/.htaccess ===\n";
$ht = $root . '/uploads/.htaccess';
echo is_file($ht) ? file_get_contents($ht) : "(нет)\n";

echo "\n=== ссылки ===\n";
foreach (['thumbs', 'medium'] as $sub) {
    $dir = $root . '/uploads/photos/' . $sub;
    $files = @scandir($dir) ?: [];
    foreach ($files as $f) {
        if (str_starts_with($f, '.')) {
            continue;
        }
        echo '/' . 'uploads/photos/' . $sub . '/' . $f . "\n";
        break;
    }
}
