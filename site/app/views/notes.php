<?php
/** @var string $route */
/** @var string $pageTitle */

$activeTab = ($route === 'docs') ? 'docs' : 'notes';
$dbNotReady = !empty($GLOBALS['db_init_error']);

$notes = [];
$notesError = null;
try {
    $notes = Db::fetchAll('SELECT id, body, note_date, created_at FROM notes ORDER BY id DESC LIMIT 30');
} catch (Throwable $e) {
    error_log('notes.php: ' . $e->getMessage());
    $notesError = $dbNotReady
        ? 'Сайт ещё не настроен: проверьте config/config.php.'
        : 'Таблица записок ещё не создана. Импортируйте sql/notes-documents.sql в базу.';
}

$docs = [];
$docsError = null;
try {
    $docRows = Db::fetchAll('SELECT id, title, year, file, original_name, size, mime, created_at FROM documents ORDER BY year DESC, id DESC');
    $docs = array_map('doc_payload', $docRows);
} catch (Throwable $e) {
    error_log('notes.php docs: ' . $e->getMessage());
    $docsError = $dbNotReady
        ? 'Сайт ещё не настроен: проверьте config/config.php.'
        : 'Таблица документов ещё не создана. Импортируйте sql/notes-documents.sql в базу.';
}

$wordForm = static function (int $n): string {
    $n = abs($n) % 100;
    $n1 = $n % 10;
    if ($n > 10 && $n < 20) {
        return 'слов';
    }
    if ($n1 > 1 && $n1 < 5) {
        return 'слова';
    }
    if ($n1 === 1) {
        return 'слово';
    }
    return 'слов';
};

$isAdmin = Auth::check();
$csrf = Csrf::token();
?>
<main class="notes-page" data-admin="<?= $isAdmin ? '1' : '0' ?>" data-csrf="<?= e($csrf) ?>">
  <section class="notes-hero">
    <div class="container">
      <h1>Записки</h1>
      <p class="notes-lead">Короткие заметки на память и сканы документов.</p>
      <div class="notes-tabs" role="tablist">
        <button type="button" class="notes-tab<?= $activeTab === 'notes' ? ' is-active' : '' ?>" data-tab="notes" role="tab" aria-selected="<?= $activeTab === 'notes' ? 'true' : 'false' ?>">Записки</button>
        <button type="button" class="notes-tab<?= $activeTab === 'docs' ? ' is-active' : '' ?>" data-tab="docs" role="tab" aria-selected="<?= $activeTab === 'docs' ? 'true' : 'false' ?>">Документы</button>
      </div>
    </div>
  </section>

  <section class="notes-body">
    <div class="container">
      <div class="notes-pane" data-pane="notes"<?= $activeTab !== 'notes' ? ' hidden' : '' ?>>
        <?php if ($notesError): ?>
          <div class="notice"><?= e($notesError) ?></div>
        <?php else: ?>
          <div class="note-window">
            <span class="note-clip" aria-hidden="true"></span>
            <div class="note-stack" id="noteStack">
              <?php if (!$notes): ?>
                <div class="note-empty" id="noteEmpty">Пока ни одной записки. Начните с пары строк.</div>
              <?php endif; ?>
              <?php foreach ($notes as $note): ?>
                <?php $wc = word_count($note['body']); ?>
                <article class="note-card" data-id="<?= (int)$note['id'] ?>">
                  <p class="note-text"><?= e($note['body']) ?></p>
                  <div class="note-meta">
                    <span><?= e(ru_date($note['note_date'])) ?> · <?= $wc ?> <?= $wordForm($wc) ?></span>
                    <?php if ($isAdmin): ?>
                      <button type="button" class="note-del" aria-label="Удалить записку" title="Удалить">×</button>
                    <?php endif; ?>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
            <div class="note-fade" aria-hidden="true"></div>
          </div>

          <?php if ($isAdmin): ?>
            <form class="note-form" id="noteForm" autocomplete="off">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <label class="note-label" for="noteInput">Новая записка</label>
              <textarea id="noteInput" name="body" rows="2" maxlength="500" placeholder="Пара строк — не больше 10–30 слов"></textarea>
              <div class="note-form-row">
                <span class="note-counter" id="noteCounter">0 слов</span>
                <button class="btn note-submit" type="submit" id="noteSubmit">Записать</button>
              </div>
              <p class="note-hint" id="noteHint" role="status"></p>
            </form>
          <?php else: ?>
            <p class="notes-guest">Записки ведёт владелец архива. <a href="/admin/login.php">Войти</a></p>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <div class="notes-pane" data-pane="docs"<?= $activeTab !== 'docs' ? ' hidden' : '' ?>>
        <?php if ($docsError): ?>
          <div class="notice"><?= e($docsError) ?></div>
        <?php else: ?>
          <?php if ($isAdmin): ?>
            <form class="doc-form" id="docForm" autocomplete="off">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <div class="doc-form-fields">
                <label class="doc-field doc-field--file">Файлы (PDF, JPG, PNG, до <?= e(format_size(Documents::maxSize())) ?>)
                  <input type="file" name="documents[]" id="docFiles" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                </label>
                <label class="doc-field">Название
                  <input type="text" name="title" id="docTitle" maxlength="255" placeholder="Например: Диплом">
                </label>
                <label class="doc-field doc-field--year">Год
                  <input type="number" name="year" id="docYear" min="1900" max="2100" value="<?= date('Y') ?>">
                </label>
                <button class="btn" type="submit" id="docSubmit">Загрузить</button>
              </div>
              <p class="doc-status" id="docStatus" role="status"></p>
            </form>
          <?php endif; ?>

          <div class="doc-list" id="docList">
            <?php if (!$docs): ?>
              <p class="doc-empty" id="docEmpty">Документов пока нет.</p>
            <?php endif; ?>
            <?php foreach ($docs as $doc): ?>
              <article class="doc-card" data-id="<?= (int)$doc['id'] ?>">
                <a class="doc-preview" href="<?= e($doc['url']) ?>" target="_blank" rel="noopener">
                  <?php if (!empty($doc['thumb_url'])): ?>
                    <img src="<?= e($doc['thumb_url']) ?>" alt="<?= e($doc['title']) ?>" loading="lazy" decoding="async">
                  <?php else: ?>
                    <span class="doc-icon"><?= $doc['mime'] === 'application/pdf' ? 'PDF' : 'Файл' ?></span>
                  <?php endif; ?>
                </a>
                <div class="doc-info">
                  <h3><?= e($doc['title']) ?></h3>
                  <p class="doc-meta"><?= (int)$doc['year'] ?> · <?= e($doc['size_text']) ?><?= $doc['created'] !== '' ? ' · ' . e($doc['created']) : '' ?></p>
                  <div class="doc-actions">
                    <a href="<?= e($doc['url']) ?>" target="_blank" rel="noopener">Открыть</a>
                    <a href="<?= e($doc['download_url']) ?>">Скачать</a>
                    <?php if ($isAdmin): ?>
                      <button type="button" class="doc-rename">Переименовать</button>
                      <button type="button" class="doc-del">Удалить</button>
                    <?php endif; ?>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
</main>
<script src="/assets/js/notes.js" defer></script>
