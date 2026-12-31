(function () {
  'use strict';

  function scrollToSection(id) {
    var tries = 0;
    var timer = setInterval(function () {
      var target = document.getElementById(id);
      tries += 1;

      if (target) {
        clearInterval(timer);
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      } else if (id === 'accueil' && tries > 2) {
        clearInterval(timer);
        document.querySelector('app-root').scrollIntoView({ behavior: 'smooth' });
      } else if (tries > 40) {
        clearInterval(timer);
      }
    }, 100);
  }

  document.addEventListener('click', function (event) {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey) return;

    var link = event.target.closest('a[href*="#"]');
    if (!link) return;

    var url = new URL(link.href, document.baseURI);
    var id = decodeURIComponent(url.hash.slice(1));
    if (id && url.origin === location.origin) scrollToSection(id);
  }, true);

  if (location.hash.length > 1) {
    scrollToSection(decodeURIComponent(location.hash.slice(1)));
  }
})();