<?php
/**
 * Временный скрипт: выставляет права на uploads/ (папки 755, файлы 644).
 * Залить в корень сайта, открыть в браузере, затем УДАЛИТЬ.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

$root = __DIR__ . '/uploads';
if (!is_dir($root)) {
    exit("Папка uploads не найдена: $root\n");
}

$dirs = 0;
$files = 0;
$errors = [];

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

if (!@chmod($root, 0755)) {
    $errors[] = "не удалось chmod $root";
}
$dirs++;

foreach ($it as $path => $info) {
    $isDir = $info->isDir();
    $ok = @chmod($path, $isDir ? 0755 : 0644);
    if ($ok) {
        $isDir ? $dirs++ : $files++;
    } else {
        $errors[] = "не удалось chmod $path";
    }
}

echo "Готово. Папок: $dirs, файлов: $files\n";
if ($errors) {
    echo "Ошибки:\n" . implode("\n", array_slice($errors, 0, 20)) . "\n";
}
