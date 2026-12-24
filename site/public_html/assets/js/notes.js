(function () {
  'use strict';

  var root = document.querySelector('.notes-page');
  if (!root) {
    return;
  }

  var isAdmin = root.getAttribute('data-admin') === '1';
  var csrf = root.getAttribute('data-csrf') || '';

  /* ---------- Вкладки: Записки / Документы ---------- */

  var tabs = Array.prototype.slice.call(document.querySelectorAll('.notes-tab'));
  var panes = Array.prototype.slice.call(document.querySelectorAll('.notes-pane'));

  function showTab(name) {
    tabs.forEach(function (tab) {
      var on = tab.getAttribute('data-tab') === name;
      tab.classList.toggle('is-active', on);
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    panes.forEach(function (pane) {
      if (pane.getAttribute('data-pane') === name) {
        pane.removeAttribute('hidden');
      } else {
        pane.setAttribute('hidden', '');
      }
    });
  }

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      var name = tab.getAttribute('data-tab');
      showTab(name);
      try {
        history.replaceState(null, '', name === 'docs' ? '#docs' : '#notes');
      } catch (e) { /* игнорируем */ }
    });
  });

  if (location.hash === '#docs') {
    showTab('docs');
  }

  /* ---------- Записки ---------- */

  function countWords(text) {
    var m = String(text).trim().match(/[^\s]+/g);
    return m ? m.length : 0;
  }

  function wordForm(n) {
    var n10 = n % 10;
    var n100 = n % 100;
    if (n100 > 10 && n100 < 20) {
      return 'слов';
    }
    if (n10 > 1 && n10 < 5) {
      return 'слова';
    }
    if (n10 === 1) {
      return 'слово';
    }
    return 'слов';
  }

  var noteForm = document.getElementById('noteForm');
  var noteInput = document.getElementById('noteInput');
  var noteCounter = document.getElementById('noteCounter');
  var noteHint = document.getElementById('noteHint');
  var noteSubmit = document.getElementById('noteSubmit');
  var noteStack = document.getElementById('noteStack');

  function setHint(text, kind) {
    if (!noteHint) {
      return;
    }
    noteHint.textContent = text || '';
    noteHint.className = 'note-hint' + (kind === 'ok' ? ' is-ok' : (kind === 'error' ? ' is-error' : ''));
  }

  function updateCounter() {
    if (!noteInput || !noteCounter) {
      return;
    }
    var n = countWords(noteInput.value);
    noteCounter.textContent = n + ' ' + wordForm(n);
    noteCounter.className = 'note-counter';

    if (n === 0) {
      setHint('Пара строк — от 10 до 30 слов.', 'ok');
    } else if (n < 10) {
      noteCounter.className = 'note-counter is-warn';
      setHint('Пока мало: ' + n + ' ' + wordForm(n) + '. Лучше 10–30.', '');
    } else if (n > 30) {
      noteCounter.className = 'note-counter is-warn';
      setHint('Длинновато: ' + n + ' ' + wordForm(n) + '. Лучше до 30.', '');
    } else {
      noteCounter.className = 'note-counter is-ok';
      setHint('Хорошо: ' + n + ' ' + wordForm(n) + '.', 'ok');
    }

    if (noteSubmit) {
      noteSubmit.disabled = n === 0;
    }
  }

  function buildNoteCard(note) {
    var card = document.createElement('article');
    card.className = 'note-card';
    card.setAttribute('data-id', String(note.id));

    var text = document.createElement('p');
    text.className = 'note-text';
    text.textContent = note.body;

    var meta = document.createElement('div');
    meta.className = 'note-meta';

    var date = document.createElement('span');
    date.textContent = note.date_text + ' · ' + note.words + ' ' + wordForm(note.words);
    meta.appendChild(date);

    if (isAdmin) {
      var del = document.createElement('button');
      del.type = 'button';
      del.className = 'note-del';
      del.setAttribute('aria-label', 'Удалить записку');
      del.title = 'Удалить';
      del.textContent = '×';
      meta.appendChild(del);
    }

    card.appendChild(text);
    card.appendChild(meta);
    return card;
  }

  /* Новый лист кладём сверху; старые плавно сдвигаются вниз и уходят за край окна */
  function prependNote(card) {
    if (!noteStack) {
      return;
    }

    var empty = document.getElementById('noteEmpty');
    if (empty && empty.parentNode) {
      empty.parentNode.removeChild(empty);
    }

    var oldCards = Array.prototype.slice.call(noteStack.querySelectorAll('.note-card'));
    var before = oldCards.map(function (c) {
      return c.getBoundingClientRect().top;
    });

    noteStack.insertBefore(card, noteStack.firstChild);

    var after = oldCards.map(function (c) {
      return c.getBoundingClientRect().top;
    });

    oldCards.forEach(function (c, i) {
      var dy = before[i] - after[i];
      if (dy) {
        c.style.transition = 'none';
        c.style.transform = 'translateY(' + dy + 'px)';
      }
    });

    // Форсируем перерасчёт, затем отпускаем к прежнему положению
    void noteStack.offsetHeight;

    oldCards.forEach(function (c, i) {
      var dy = before[i] - after[i];
      if (dy) {
        c.style.transition = 'transform 0.45s ease';
        c.style.transform = 'translateY(0)';
      }
    });
  }

  if (noteInput) {
    noteInput.addEventListener('input', updateCounter);
    updateCounter();
  }

  if (noteForm && noteInput) {
    noteForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var body = noteInput.value.trim();
      if (!body) {
        setHint('Пустая записка.', 'error');
        return;
      }

      if (noteSubmit) {
        noteSubmit.disabled = true;
      }
      setHint('Сохраняю…', 'ok');

      var fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('body', body);

      fetch('/api.php?action=note_add', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.ok) {
            setHint((res && res.error && res.error.message) || 'Не удалось сохранить записку.', 'error');
            return;
          }
          prependNote(buildNoteCard(res.data.note));
          noteInput.value = '';
          updateCounter();
          setHint('Записано.', 'ok');
        })
        .catch(function () {
          setHint('Ошибка сети. Попробуйте ещё раз.', 'error');
        })
        .then(function () {
          if (noteSubmit) {
            noteSubmit.disabled = countWords(noteInput.value) === 0;
          }
        });
    });
  }

  if (noteStack) {
    noteStack.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('.note-del') : null;
      if (!btn) {
        return;
      }
      var card = btn.closest('.note-card');
      if (!card) {
        return;
      }
      if (!window.confirm('Удалить записку?')) {
        return;
      }

      var fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('id', card.getAttribute('data-id') || '0');

      fetch('/api.php?action=note_delete', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.ok) {
            if (card.parentNode) {
              card.parentNode.removeChild(card);
            }
            if (noteStack.querySelectorAll('.note-card').length === 0) {
              var empty = document.createElement('div');
              empty.className = 'note-empty';
              empty.id = 'noteEmpty';
              empty.textContent = 'Пока ни одной записки. Начните с пары строк.';
              noteStack.appendChild(empty);
            }
          } else {
            window.alert((res && res.error && res.error.message) || 'Не удалось удалить записку.');
          }
        })
        .catch(function () {
          window.alert('Ошибка сети. Попробуйте ещё раз.');
        });
    });
  }

  /* ---------- Документы ---------- */

  var docForm = document.getElementById('docForm');
  var docFiles = document.getElementById('docFiles');
  var docSubmit = document.getElementById('docSubmit');
  var docStatus = document.getElementById('docStatus');
  var docList = document.getElementById('docList');

  function setDocStatus(text, isError) {
    if (!docStatus) {
      return;
    }
    docStatus.textContent = text || '';
    docStatus.className = 'doc-status' + (isError ? ' is-error' : '');
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function docCardHtml(d) {
    var preview = d.thumb_url
      ? '<img src="' + esc(d.thumb_url) + '" alt="' + esc(d.title) + '" loading="lazy" decoding="async">'
      : '<span class="doc-icon">' + (d.mime === 'application/pdf' ? 'PDF' : 'Файл') + '</span>';

    var meta = esc(String(d.year)) + ' · ' + esc(d.size_text) + (d.created ? ' · ' + esc(d.created) : '');

    return '<article class="doc-card" data-id="' + esc(d.id) + '">' +
      '<a class="doc-preview" href="' + esc(d.url) + '" target="_blank" rel="noopener">' + preview + '</a>' +
      '<div class="doc-info">' +
        '<h3>' + esc(d.title) + '</h3>' +
        '<p class="doc-meta">' + meta + '</p>' +
        '<div class="doc-actions">' +
          '<a href="' + esc(d.url) + '" target="_blank" rel="noopener">Открыть</a>' +
          '<a href="' + esc(d.download_url) + '">Скачать</a>' +
          (isAdmin ? '<button type="button" class="doc-rename">Переименовать</button><button type="button" class="doc-del">Удалить</button>' : '') +
        '</div>' +
      '</div>' +
    '</article>';
  }

  function renderDocs(items) {
    if (!docList) {
      return;
    }
    if (!items || !items.length) {
      docList.innerHTML = '<p class="doc-empty" id="docEmpty">Документов пока нет.</p>';
      return;
    }
    docList.innerHTML = items.map(docCardHtml).join('');
  }

  function refreshDocs() {
    fetch('/api.php?action=docs_list', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res && res.ok) {
          renderDocs(res.data.items);
        }
      })
      .catch(function () { /* тихо */ });
  }

  if (docForm) {
    docForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!docFiles || !docFiles.files || !docFiles.files.length) {
        setDocStatus('Выберите файлы.', true);
        return;
      }

      if (docSubmit) {
        docSubmit.disabled = true;
      }
      setDocStatus('Загружаю…', false);

      var fd = new FormData(docForm);

      fetch('/api.php?action=doc_upload', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.ok) {
            setDocStatus((res && res.error && res.error.message) || 'Не удалось загрузить документы.', true);
            return;
          }
          var added = res.data.added || [];
          var errors = res.data.errors || [];
          var parts = [];
          if (added.length) {
            parts.push('Загружено: ' + added.length);
          }
          if (errors.length) {
            parts.push(errors.join('; '));
          }
          setDocStatus(parts.join('. '), errors.length > 0);

          if (added.length) {
            docForm.reset();
            var yearInput = document.getElementById('docYear');
            if (yearInput) {
              yearInput.value = String(new Date().getFullYear());
            }
            refreshDocs();
          }
        })
        .catch(function () {
          setDocStatus('Ошибка сети. Попробуйте ещё раз.', true);
        })
        .then(function () {
          if (docSubmit) {
            docSubmit.disabled = false;
          }
        });
    });
  }

  if (docList) {
    docList.addEventListener('click', function (e) {
      var renameBtn = e.target.closest ? e.target.closest('.doc-rename') : null;
      if (renameBtn) {
        var renameCard = renameBtn.closest('.doc-card');
        if (!renameCard) {
          return;
        }
        var heading = renameCard.querySelector('.doc-info h3');
        var current = heading ? heading.textContent : '';
        var next = window.prompt('Новое название документа', current);
        if (next === null) {
          return;
        }
        next = next.replace(/\s+/g, ' ').trim();
        if (!next || next === current) {
          return;
        }

        var rfd = new FormData();
        rfd.append('csrf', csrf);
        rfd.append('id', renameCard.getAttribute('data-id') || '0');
        rfd.append('title', next);

        fetch('/api.php?action=doc_rename', {
          method: 'POST',
          body: rfd,
          credentials: 'same-origin'
        })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res && res.ok && res.data && res.data.doc) {
              var d = res.data.doc;
              if (heading) {
                heading.textContent = d.title;
              }
              var previewLink = renameCard.querySelector('.doc-preview');
              var previewImg = renameCard.querySelector('.doc-preview img');
              if (previewImg) {
                previewImg.alt = d.title;
              } else if (previewLink) {
                previewLink.setAttribute('aria-label', d.title);
              }
            } else {
              window.alert((res && res.error && res.error.message) || 'Не удалось переименовать документ.');
            }
          })
          .catch(function () {
            window.alert('Ошибка сети. Попробуйте ещё раз.');
          });
        return;
      }

      var btn = e.target.closest ? e.target.closest('.doc-del') : null;
      if (!btn) {
        return;
      }
      var card = btn.closest('.doc-card');
      if (!card) {
        return;
      }
      if (!window.confirm('Удалить документ?')) {
        return;
      }

      var fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('id', card.getAttribute('data-id') || '0');

      fetch('/api.php?action=doc_delete', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.ok) {
            refreshDocs();
          } else {
            window.alert((res && res.error && res.error.message) || 'Не удалось удалить документ.');
          }
        })
        .catch(function () {
          window.alert('Ошибка сети. Попробуйте ещё раз.');
        });
    });
  }
})();
