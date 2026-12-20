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

$adminCount = (int)(Db::fetch('SELECT COUNT(*) AS c FROM admins')['c'] ?? 0);
$done = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $adminCount === 0) {
    Csrf::require();

    $login = trim((string)($_POST['login'] ?? ''));
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');

    if ($login === '' || mb_strlen($login) > 64) {
        $error = 'Укажите логин (до 64 символов).';
    } elseif (strlen($p1) < 8) {
        $error = 'Пароль должен быть не короче 8 символов.';
    } elseif ($p1 !== $p2) {
        $error = 'Пароли не совпадают.';
    } else {
        $hash = password_hash($p1, PASSWORD_DEFAULT);
        Db::exec('INSERT INTO admins (login, password_hash) VALUES (?, ?)', [$login, $hash]);
        $done = true;
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Создание администратора — <?= e(site_setting('site_title')) ?></title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="stylesheet" href="/admin/admin.css">
</head>
<body class="admin">
<div class="login-wrap">
  <div class="login-box">
    <h1>Первый запуск</h1>

    <?php if ($adminCount > 0): ?>
      <p>Администратор уже создан. Удалите файл <code>admin/setup.php</code> с хостинга.</p>
      <a class="btn" href="/admin/login.php">Перейти к входу</a>
    <?php elseif ($done): ?>
      <p>Администратор создан. Теперь удалите файл <code>admin/setup.php</code> с хостинга.</p>
      <a class="btn" href="/admin/login.php">Перейти к входу</a>
    <?php else: ?>
      <p>Создайте учётную запись администратора. Файл setup.php после этого нужно удалить.</p>

      <?php if ($error !== ''): ?>
        <div class="flash flash-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="/admin/setup.php">
        <?= Csrf::field() ?>
        <label>Логин
          <input type="text" name="login" maxlength="64" required autocomplete="username">
        </label>
        <label>Пароль (не короче 8 символов)
          <input type="password" name="password" minlength="8" required autocomplete="new-password">
        </label>
        <label>Пароль ещё раз
          <input type="password" name="password2" minlength="8" required autocomplete="new-password">
        </label>
        <button type="submit" class="btn">Создать администратора</button>
      </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
