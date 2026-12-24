(function () {
  var root = document.querySelector('.section-page');
  if (!root) {
    return;
  }

  var slug = root.getAttribute('data-section') || '';
  var isAdmin = root.getAttribute('data-admin') === '1';
  var grid = document.getElementById('photoGrid');
  var empty = document.getElementById('photoEmpty');
  var moreBtn = document.getElementById('photoMore');
  var yearBtns = Array.prototype.slice.call(root.querySelectorAll('.year-btn'));
  var lb = document.getElementById('lightbox');

  if (!grid || !empty || !moreBtn || !lb || !slug) {
    return;
  }

  var lbImage = document.getElementById('lbImage');
  var lbTitle = document.getElementById('lbTitle');
  var lbCount = document.getElementById('lbCount');
  var lbOriginal = document.getElementById('lbOriginal');
  var lbClose = lb.querySelector('[data-lb="close"]');
  var uploadForm = document.getElementById('photoUploadForm');
  var uploadInput = document.getElementById('photoUploadInput');
  var uploadStatus = document.getElementById('photoUploadStatus');

  var uploadDone = '';
  try {
    uploadDone = sessionStorage.getItem('photoUploadDone') || '';
    if (uploadDone) {
      sessionStorage.removeItem('photoUploadDone');
    }
  } catch (e) {
    uploadDone = '';
  }

  function setUploadStatus(text, isError) {
    if (!uploadStatus) {
      return;
    }
    if (!text) {
      uploadStatus.hidden = true;
      uploadStatus.textContent = '';
      uploadStatus.classList.remove('is-error');
      return;
    }
    uploadStatus.hidden = false;
    uploadStatus.textContent = text;
    uploadStatus.classList.toggle('is-error', !!isError);
  }

  if (uploadDone) {
    setUploadStatus(uploadDone, false);
  }

  var state = {
    year: 0,
    items: [],
    after: 0,
    hasMore: false,
    loading: false,
    index: -1,
    lastFocus: null
  };

  function photosUrl(after) {
    var url = '/api.php?action=photos&section=' + encodeURIComponent(slug) + '&limit=60';
    if (state.year > 0) {
      url += '&year=' + state.year;
    }
    if (after > 0) {
      url += '&after=' + after;
    }
    return url;
  }

  function showMessage(text) {
    empty.textContent = text;
    empty.hidden = false;
  }

  function makeCard(item, index) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'photo-tile';
    btn.setAttribute('aria-label', 'Открыть фото' + (item.year ? ' ' + item.year : ''));

    var img = document.createElement('img');
    img.src = item.thumb;
    img.alt = item.title || '';
    img.loading = 'lazy';
    img.decoding = 'async';
    btn.appendChild(img);

    btn.addEventListener('click', function () {
      openLightbox(index);
    });

    return btn;
  }

  function load(reset) {
    if (state.loading) {
      return Promise.resolve();
    }

    if (reset) {
      state.items = [];
      state.after = 0;
      state.hasMore = false;
      grid.innerHTML = '';
      empty.hidden = true;
      empty.textContent = '';
      moreBtn.hidden = true;
    }

    state.loading = true;
    moreBtn.disabled = true;

    return fetch(photosUrl(state.after), {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin'
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (res) {
        if (!res || !res.ok) {
          throw new Error(res && res.error && res.error.message ? res.error.message : 'Не удалось загрузить фотографии');
        }
        var data = res.data || {};
        var items = data.items || [];
        state.after = data.next_after || 0;
        state.hasMore = !!data.has_more;

        items.forEach(function (item) {
          state.items.push(item);
          grid.appendChild(makeCard(item, state.items.length - 1));
        });

        if (!state.items.length) {
          showMessage('В этом разделе пока нет фотографий.');
        } else {
          empty.hidden = true;
        }
        moreBtn.hidden = !state.hasMore;
      })
      .catch(function (err) {
        showMessage(err && err.message ? err.message : 'Не удалось загрузить фотографии');
      })
      .finally(function () {
        state.loading = false;
        moreBtn.disabled = false;
      });
  }

  /* ---------- Лайтбокс ---------- */

  function isOpen() {
    return !lb.hidden;
  }

  function preload(item) {
    if (item && item.medium) {
      var img = new Image();
      img.src = item.medium;
    }
  }

  function renderLightbox() {
    var item = state.items[state.index];
    if (!item) {
      return;
    }

    lbImage.src = item.medium || item.thumb;
    lbImage.alt = item.title || '';

    var caption = [];
    if (item.title) {
      caption.push(item.title);
    }
    if (item.year) {
      caption.push(String(item.year));
    }
    lbTitle.textContent = caption.join(' · ');
    lbCount.textContent = (state.index + 1) + ' / ' + state.items.length;

    if (isAdmin) {
      lbOriginal.href = '/api.php?action=original&id=' + encodeURIComponent(item.id);
      lbOriginal.hidden = false;
    } else {
      lbOriginal.hidden = true;
    }

    preload(state.items[state.index + 1]);
    preload(state.items[state.index - 1]);
  }

  function show(index) {
    if (index < 0 || index >= state.items.length) {
      return;
    }
    state.index = index;
    renderLightbox();
  }

  function openLightbox(index) {
    if (index < 0 || index >= state.items.length) {
      return;
    }
    state.lastFocus = document.activeElement;
    state.index = index;
    renderLightbox();
    lb.hidden = false;
    lb.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    if (lbClose) {
      lbClose.focus();
    }
  }

  function closeLightbox() {
    if (!isOpen()) {
      return;
    }
    lb.hidden = true;
    lb.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    state.index = -1;
    if (state.lastFocus && typeof state.lastFocus.focus === 'function') {
      state.lastFocus.focus();
    }
    state.lastFocus = null;
  }

  function step(dir) {
    if (!state.items.length) {
      return;
    }
    if (dir > 0) {
      if (state.index + 1 < state.items.length) {
        show(state.index + 1);
        return;
      }
      if (state.hasMore) {
        load(false).then(function () {
          if (state.index + 1 < state.items.length) {
            show(state.index + 1);
          }
        });
        return;
      }
      show(0);
    } else {
      if (state.index - 1 >= 0) {
        show(state.index - 1);
        return;
      }
      show(state.items.length - 1);
    }
  }

  /* ---------- События ---------- */

  yearBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var year = parseInt(btn.getAttribute('data-year') || '0', 10) || 0;
      if (year === state.year) {
        return;
      }
      yearBtns.forEach(function (b) {
        b.classList.remove('is-active');
      });
      btn.classList.add('is-active');
      state.year = year;
      closeLightbox();
      load(true);
    });
  });

  moreBtn.addEventListener('click', function () {
    load(false);
  });

  lb.addEventListener('click', function (event) {
    var target = event.target;
    if (target === lb) {
      closeLightbox();
      return;
    }
    var action = target && target.getAttribute ? target.getAttribute('data-lb') : null;
    if (action === 'close') {
      closeLightbox();
    } else if (action === 'prev') {
      step(-1);
    } else if (action === 'next') {
      step(1);
    }
  });

  document.addEventListener('keydown', function (event) {
    if (!isOpen()) {
      return;
    }
    if (event.key === 'Escape') {
      closeLightbox();
    } else if (event.key === 'ArrowLeft') {
      step(-1);
    } else if (event.key === 'ArrowRight') {
      step(1);
    }
  });

  var touchStartX = 0;
  var touchStartY = 0;

  lb.addEventListener('touchstart', function (event) {
    if (!event.changedTouches || !event.changedTouches.length) {
      return;
    }
    touchStartX = event.changedTouches[0].clientX;
    touchStartY = event.changedTouches[0].clientY;
  }, { passive: true });

  lb.addEventListener('touchend', function (event) {
    if (!event.changedTouches || !event.changedTouches.length) {
      return;
    }
    var dx = event.changedTouches[0].clientX - touchStartX;
    var dy = event.changedTouches[0].clientY - touchStartY;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) {
      step(dx < 0 ? 1 : -1);
    }
  }, { passive: true });

  /* ---------- Загрузка фото (администратор) ---------- */

  if (uploadForm && uploadInput) {
    uploadInput.addEventListener('change', function () {
      var files = Array.prototype.slice.call(uploadInput.files || []);
      if (!files.length) {
        return;
      }

      var csrfInput = uploadForm.querySelector('input[name="csrf"]');
      var sectionInput = uploadForm.querySelector('input[name="section"]');
      var titleInput = uploadForm.querySelector('input[name="title"]');
      var yearInput = uploadForm.querySelector('input[name="year"]');
      var csrf = csrfInput ? csrfInput.value : '';
      var sectionSlug = sectionInput ? sectionInput.value : slug;
      var title = titleInput ? titleInput.value.trim() : '';
      var year = yearInput ? yearInput.value.trim() : '';
      var label = uploadForm.querySelector('.section-upload');
      var total = files.length;
      var added = 0;
      var errors = [];

      if (label) {
        label.classList.add('is-busy');
      }

      function finish() {
        uploadInput.value = '';
        if (label) {
          label.classList.remove('is-busy');
        }
        if (added > 0) {
          var msg = 'Загружено: ' + added + ' из ' + total + (errors.length ? '. ' + errors.join('; ') : '');
          try {
            sessionStorage.setItem('photoUploadDone', msg);
          } catch (e) {
            /* приватный режим — сообщение не сохранится, не критично */
          }
          window.location.reload();
          return;
        }
        setUploadStatus(errors.length ? errors.join('; ') : 'Не удалось загрузить файлы', true);
      }

      function send(i) {
        if (i >= total) {
          finish();
          return;
        }

        setUploadStatus('Загружаю ' + (i + 1) + ' из ' + total + '…', false);

        var fd = new FormData();
        fd.append('csrf', csrf);
        fd.append('section', sectionSlug);
        if (title) {
          fd.append('title', title);
        }
        if (year) {
          fd.append('year', year);
        }
        fd.append('photos[]', files[i], files[i].name);

        fetch('/api.php?action=photo_upload', {
          method: 'POST',
          body: fd,
          credentials: 'same-origin'
        })
          .then(function (response) {
            return response.json();
          })
          .then(function (res) {
            if (!res || !res.ok) {
              throw new Error(res && res.error && res.error.message ? res.error.message : 'ошибка загрузки');
            }
            var data = res.data || {};
            added += (data.added || []).length;
            (data.errors || []).forEach(function (m) {
              errors.push(m);
            });
            (data.warnings || []).forEach(function (m) {
              errors.push(m);
            });
          })
          .catch(function (err) {
            errors.push(files[i].name + ': ' + (err && err.message ? err.message : 'ошибка загрузки'));
          })
          .then(function () {
            send(i + 1);
          });
      }

      send(0);
    });
  }

  load(true);
})();
