<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/../app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;
Auth::require();

$adminTitle = 'Настройки';

// Допустимые значения CSS background-position для фонового фото
$heroPositions = [
    'center center' => 'По центру',
    'center top'    => 'Сверху по центру',
    'center bottom' => 'Снизу по центру',
    'left center'   => 'Слева по центру',
    'right center'  => 'Справа по центру',
    'left top'      => 'Слева сверху',
    'right top'     => 'Справа сверху',
    'left bottom'   => 'Слева снизу',
    'right bottom'  => 'Справа снизу',
];

// Текстовые настройки: ключ => максимальная длина
$fields = [
    'site_title'    => 100,
    'site_logo'     => 50,
    'hero_title'    => 200,
    'hero_subtitle' => 500,
];

$defaults = site_defaults();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::require();

    $contactEmail = trim((string)($_POST['contact_email'] ?? ''));
    $contactEmailValid = $contactEmail === ''
        || (mb_strlen($contactEmail) <= 190 && filter_var($contactEmail, FILTER_VALIDATE_EMAIL) !== false);

    $siteClosed = !empty($_POST['site_closed']);
    $gateCode = trim((string)($_POST['gate_code'] ?? ''));
    $gateHashExists = (string)(setting('gate_hash') ?? '') !== '';

    if (!$contactEmailValid) {
        $error = 'Адрес почты выглядит некорректно — проверьте его.';
    } elseif ($gateCode !== '' && (mb_strlen($gateCode) < 4 || mb_strlen($gateCode) > 64)) {
        $error = 'Код доступа должен быть от 4 до 64 символов.';
    } elseif ($siteClosed && $gateCode === '' && !$gateHashExists) {
        $error = 'Чтобы закрыть сайт, задайте код доступа.';
    } else {
        try {
            foreach ($fields as $key => $maxLen) {
                $value = trim((string)($_POST[$key] ?? ''));
                if ($value === '') {
                    $value = $defaults[$key] ?? '';
                }
                if (mb_strlen($value) > $maxLen) {
                    $value = mb_substr($value, 0, $maxLen);
                }
                setting_set($key, $value);
            }

            $position = (string)($_POST['hero_position'] ?? '');
            if (!isset($heroPositions[$position])) {
                $position = $defaults['hero_position'] ?? 'center center';
            }
            setting_set('hero_position', $position);

            setting_set('contact_email', $contactEmail);

            // Доступ к сайту: закрытие и общий код. Храним только хеш кода.
            if ($gateCode !== '') {
                setting_set('gate_hash', password_hash($gateCode, PASSWORD_DEFAULT));
            }
            setting_set('site_closed', $siteClosed ? '1' : '0');

            flash('success', 'Настройки сохранены.');
            redirect('/admin/settings.php');
        } catch (Throwable $e) {
            error_log('admin/settings.php: ' . $e->getMessage());
            $error = 'Не удалось сохранить настройки: проверьте подключение к базе данных.';
        }
    }
}

$values = [];
foreach ($fields as $key => $maxLen) {
    $values[$key] = site_setting($key);
}

$heroPosition = site_setting('hero_position');
if (!isset($heroPositions[$heroPosition])) {
    $heroPosition = 'center center';
}

$contactEmailValue = trim((string)(setting('contact_email', '') ?? ''));

$siteClosed = (string)(setting('site_closed') ?? '0') === '1';
$hasGateCode = (string)(setting('gate_hash') ?? '') !== '';

$heroPhoto = null;
$heroId = (int)(setting('hero_photo_id') ?? 0);
if ($heroId > 0) {
    try {
        $heroPhoto = Db::fetch(
            "SELECT id, title FROM photos WHERE id = ? AND status = 'ready'",
            [$heroId]
        );
    } catch (Throwable $e) {
        error_log('admin/settings.php: ' . $e->getMessage());
    }
}

$flashes = flash_get();

require __DIR__ . '/_top.php';
?>

<?php foreach ($flashes as $f): ?>
  <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>

<?php if ($error !== ''): ?>
  <div class="flash flash-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="panel">
  <h1>Текст на главной</h1>

  <form method="post" action="/admin/settings.php" class="edit-form settings-form">
    <?= Csrf::field() ?>

    <label>Название сайта
      <input type="text" name="site_title" maxlength="100" value="<?= e($values['site_title']) ?>">
    </label>

    <label>Логотип в шапке
      <input type="text" name="site_logo" maxlength="50" value="<?= e($values['site_logo']) ?>">
    </label>

    <label>Заголовок на главной
      <input type="text" name="hero_title" maxlength="200" value="<?= e($values['hero_title']) ?>">
    </label>

    <label>Подзаголовок на главной
      <textarea name="hero_subtitle" maxlength="500" rows="3"><?= e($values['hero_subtitle']) ?></textarea>
    </label>

    <label>Положение фонового фото
      <select name="hero_position">
        <?php foreach ($heroPositions as $pos => $label): ?>
          <option value="<?= e($pos) ?>"<?= $pos === $heroPosition ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>Почта для страницы «Контакты»
      <input type="email" name="contact_email" maxlength="190" value="<?= e($contactEmailValue) ?>" placeholder="name@example.com">
    </label>

    <div class="gate-settings">
      <h2>Доступ к сайту</h2>

      <label class="gate-check">
        <input type="checkbox" name="site_closed" value="1"<?= $siteClosed ? ' checked' : '' ?>>
        <span>Закрыть сайт для посетителей (вход только по коду)</span>
      </label>

      <label>Код доступа (новый)
        <input type="text" name="gate_code" maxlength="64" value="" autocomplete="off" spellcheck="false" placeholder="минимум 4 символа">
      </label>

      <p class="hint">
        <?php if ($siteClosed): ?>
          <strong>Сейчас сайт закрыт.</strong> Посетители видят страницу ввода кода, пока не введут верный код.
        <?php else: ?>
          Сейчас сайт открыт для всех.
        <?php endif; ?>
        <?php if ($hasGateCode): ?>
          Код доступа задан; чтобы сменить его, введите новый. Пустое поле оставит прежний код.
        <?php else: ?>
          Код доступа ещё не задан — без него закрыть сайт нельзя.
        <?php endif; ?>
        Код хранится в базе только в виде хеша, поэтому посмотрите его перед сохранением: восстановить прежний код нельзя, можно только задать новый.
        Сообщайте код посетителям сами — по почте, в мессенджере или голосом.
        Админка при закрытом сайте продолжает работать по вашему логину и паролю.
        Прямые ссылки на файлы в <code>/uploads/</code> (превью и средние версии фото) закрытие не блокирует.
      </p>
    </div>

    <button type="submit" class="btn">Сохранить</button>
  </form>

  <p class="hint">
    Пустые поля заменяются значениями по умолчанию.
    Почта показывается на странице <a href="/contacts">Контакты</a>; если оставить поле пустым, страница скажет, что почта не указана.
    Фоновое фото обложки меняется на странице <a href="/admin/">Фото</a> (кнопка «На обложку»).
    <?php if ($heroPhoto): ?>
      Сейчас на обложке: «<?= e($heroPhoto['title'] !== '' ? $heroPhoto['title'] : 'Без подписи') ?>»
      (<a href="/admin/photo.php?id=<?= (int)$heroPhoto['id'] ?>">изменить</a>).
    <?php else: ?>
      Сейчас обложка не выбрана.
    <?php endif; ?>
  </p>
</section>

<?php require __DIR__ . '/_bottom.php'; ?>
