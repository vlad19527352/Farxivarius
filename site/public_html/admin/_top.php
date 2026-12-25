<?php
/** @var string $adminTitle */
$adminSiteTitle = site_setting('site_title');
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($adminTitle ?? 'Админка') ?> — <?= e($adminSiteTitle) ?></title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="stylesheet" href="/admin/admin.css?v=<?= e((string)@filemtime(PUBLIC_ROOT . '/admin/admin.css')) ?>">
</head>
<body class="admin">
<header class="admin-header">
  <a class="admin-logo" href="/admin/"><?= e($adminSiteTitle) ?> · админка</a>
  <nav class="admin-nav">
    <a href="/admin/">Фото</a>
    <a href="/admin/settings.php">Настройки</a>
    <a href="/" target="_blank" rel="noopener">Сайт</a>
    <a href="/admin/logout.php">Выйти</a>
  </nav>
</header>
<main class="admin-main">
