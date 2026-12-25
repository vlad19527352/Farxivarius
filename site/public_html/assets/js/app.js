(function () {
  var header = document.getElementById('siteHeader');
  var nav = document.getElementById('nav');
  var toggle = document.getElementById('navToggle');
  var isHome = document.body.classList.contains('is-home');

  function onScroll() {
    if (!header || !isHome) {
      return;
    }
    if (window.scrollY > 60) {
      header.classList.add('is-solid');
    } else {
      header.classList.remove('is-solid');
    }
  }

  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.style.overflow = open ? 'hidden' : '';
    });

    // Подменю «Путешествия»: клик по пункту открывает/закрывает список
    var drop = nav.querySelector('.nav-drop');
    var dropLink = drop ? drop.querySelector('.nav-drop-link') : null;
    if (drop && dropLink) {
      dropLink.addEventListener('click', function (event) {
        event.preventDefault();
        var open = drop.classList.toggle('is-open');
        dropLink.setAttribute('aria-expanded', open ? 'true' : 'false');
      });

      document.addEventListener('click', function (event) {
        if (!drop.contains(event.target)) {
          drop.classList.remove('is-open');
          dropLink.setAttribute('aria-expanded', 'false');
        }
      });

      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
          drop.classList.remove('is-open');
          dropLink.setAttribute('aria-expanded', 'false');
        }
      });
    }

    nav.querySelectorAll('a:not(.nav-drop-link)').forEach(function (link) {
      link.addEventListener('click', function () {
        nav.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
        if (drop && dropLink) {
          drop.classList.remove('is-open');
          dropLink.setAttribute('aria-expanded', 'false');
        }
      });
    });
  }
})();
