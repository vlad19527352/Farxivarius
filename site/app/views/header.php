<?php
/** @var string $siteTitle */
/** @var string $logo */
/** @var string $route */
/** @var string $pageTitle */
$isHome = ($route === 'home');
$isDark = in_array($route, ['about', 'notes', 'docs'], true);
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="Личный фотоархив: семья, дети, путешествия, друзья, записки и документы.">
  <meta name="robots" content="noindex, nofollow">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Jost:wght@200;300;400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css?v=<?= e((string)@filemtime(PUBLIC_ROOT . '/assets/css/style.css')) ?>">
</head>
<body class="page-<?= e($route) ?><?= $isHome ? ' is-home' : '' ?>">
<header class="site-header<?= $isHome ? '' : ($isDark ? ' is-dark' : ' is-solid') ?>" id="siteHeader">
  <a class="logo" href="/"><?= e($logo) ?></a>
  <button class="nav-toggle" id="navToggle" type="button" aria-expanded="false" aria-controls="nav">Меню</button>
  <nav class="nav" id="nav" aria-label="Основное меню">
    <a href="/"<?= $isHome ? ' class="active"' : '' ?>>Главная</a>
    <a href="/family">Семья</a>
    <a href="/kids">Дети</a>
    <a href="/travel">Путешествия</a>
    <a href="/friends">Друзья</a>
    <a href="/notes">Записки</a>
    <a href="/about">Обо мне</a>
    <a href="/contacts">Контакты</a>
    <a href="/admin/login.php" class="nav-login"><span aria-hidden="true">→</span> Войти</a>
  </nav>
</header>
