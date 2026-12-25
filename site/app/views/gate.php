<?php
/** @var string $error */
$gateTitle = site_setting('site_title');
$gateLogo = site_setting('site_logo');
$gateAction = (string)($_SERVER['REQUEST_URI'] ?? '/');
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Доступ по коду — <?= e($gateTitle) ?></title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Jost:wght@200;300;400&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      font-family: 'Jost', system-ui, -apple-system, 'Segoe UI', sans-serif;
      font-weight: 300;
      line-height: 1.7;
      letter-spacing: 0.02em;
      color: #fff;
      background: #111;
      -webkit-font-smoothing: antialiased;
    }
    .gate-box {
      width: min(420px, 100%);
    }
    .gate-logo {
      font-size: 13px;
      letter-spacing: 0.32em;
      text-transform: uppercase;
      color: rgba(255, 255, 255, 0.55);
      margin-bottom: 28px;
    }
    .gate-box h1 {
      font-size: clamp(26px, 5vw, 38px);
      font-weight: 200;
      letter-spacing: 0.04em;
      line-height: 1.15;
      margin-bottom: 14px;
    }
    .gate-lead {
      color: rgba(255, 255, 255, 0.62);
      font-size: 15px;
      margin-bottom: 28px;
    }
    .gate-error {
      border: 1px solid rgba(224, 120, 120, 0.55);
      background: rgba(224, 120, 120, 0.12);
      color: #f3c6c6;
      padding: 12px 16px;
      font-size: 14px;
      margin-bottom: 20px;
    }
    .gate-box form {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .gate-box label {
      font-size: 12px;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: rgba(255, 255, 255, 0.5);
    }
    .gate-box input[type="text"] {
      width: 100%;
      padding: 14px 16px;
      font: inherit;
      font-size: 18px;
      letter-spacing: 0.08em;
      color: #fff;
      background: rgba(255, 255, 255, 0.06);
      border: 1px solid rgba(255, 255, 255, 0.22);
      outline: none;
    }
    .gate-box input[type="text"]:focus {
      border-color: rgba(255, 255, 255, 0.7);
      background: rgba(255, 255, 255, 0.1);
    }
    .gate-box button {
      margin-top: 8px;
      padding: 15px 24px;
      font: inherit;
      font-size: 13px;
      letter-spacing: 0.16em;
      text-transform: uppercase;
      color: #111;
      background: #fff;
      border: 0;
      cursor: pointer;
      transition: opacity 0.25s ease;
    }
    .gate-box button:hover { opacity: 0.85; }
  </style>
</head>
<body>
  <main class="gate-box">
    <p class="gate-logo"><?= e($gateLogo) ?></p>
    <h1>Сайт закрыт</h1>
    <p class="gate-lead">Чтобы посмотреть архив, введите код доступа. Код сообщает владелец архива.</p>

    <?php if ($error !== ''): ?>
      <div class="gate-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e($gateAction) ?>">
      <?= Csrf::field() ?>
      <label for="gateCode">Код доступа</label>
      <input id="gateCode" type="text" name="gate_code" maxlength="64" required autocomplete="off" autocapitalize="off" spellcheck="false" autofocus>
      <button type="submit">Открыть архив</button>
    </form>
  </main>
</body>
</html>
