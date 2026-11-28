/* Autonime – halaman single anime */
(function () {
  // Trailer YouTube: baru dimuat saat diklik (halaman lebih cepat)
  document.querySelectorAll('[data-gws-yt]').forEach(function (box) {
    var btn = box.querySelector('button');
    if (!btn) return;
    btn.addEventListener('click', function () {
      var id = box.getAttribute('data-gws-yt');
      var f = document.createElement('iframe');
      f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(id) + '?autoplay=1&rel=0';
      f.title = 'Trailer';
      f.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
      f.allowFullscreen = true;
      box.innerHTML = '';
      box.appendChild(f);
    });
  });
  // Tutup menu bagikan saat klik di luar
  document.addEventListener('click', function (e) {
    document.querySelectorAll('.gws-share[open]').forEach(function (d) {
      if (!d.contains(e.target)) d.removeAttribute('open');
    });
  });
})();
