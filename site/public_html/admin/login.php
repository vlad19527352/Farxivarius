<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/../app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;

if (!empty($GLOBALS['db_init_error'])) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Нет подключения к базе данных. Проверьте в config/config.php поля db.host, db.name, db.user, db.pass. Ошибка: ' . $GLOBALS['db_init_error']);
}

if (Auth::check()) {
    redirect('/admin/');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::require();

    $login = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

    if (Auth::tooManyAttempts($ip)) {
        $error = 'Слишком много попыток входа. Попробуйте через 15 минут.';
    } elseif ($login === '' || $password === '') {
        $error = 'Введите логин и пароль.';
    } elseif (Auth::login($login, $password)) {
        Auth::clearAttempts($ip);
        redirect('/admin/');
    } else {
        Auth::logAttempt($ip);
        $error = 'Неверный логин или пароль.';
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Вход — <?= e(site_setting('site_title')) ?></title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="stylesheet" href="/admin/admin.css?v=<?= e((string)@filemtime(PUBLIC_ROOT . '/admin/admin.css')) ?>">
</head>
<body class="admin">
<div class="login-wrap">
  <div class="login-box">
    <h1>Вход</h1>
    <p>Только для администратора архива.</p>

    <?php if ($error !== ''): ?>
      <div class="flash flash-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/admin/login.php">
      <?= Csrf::field() ?>
      <label>Логин
        <input type="text" name="login" maxlength="64" required autocomplete="username" autofocus>
      </label>
      <label>Пароль
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <button type="submit" class="btn">Войти</button>
    </form>
  </div>
</div>
</body>
</html>
