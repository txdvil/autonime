/* Autonime – geser baris kartu anime (4+ anime) */
(function () {
  document.querySelectorAll('.gwc-is-many').forEach(function (box) {
    var strip = box.querySelector('[data-gwc-strip]');
    if (!strip) return;
    box.querySelectorAll('[data-gwc-dir]').forEach(function (b) {
      b.addEventListener('click', function () {
        strip.scrollBy({ left: parseInt(b.getAttribute('data-gwc-dir'), 10) * strip.clientWidth * 0.8, behavior: 'smooth' });
      });
    });
  });
})();
