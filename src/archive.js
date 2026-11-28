/* Autonime – Halaman Daftar Anime */
(function () {
  // Filter: terbuka kalau area lebar, tertutup (tombol "Filter") kalau sempit/HP
  var f = document.querySelector('[data-gwa-filter]');
  var box = f && f.closest('.gwa');
  if (f && box && box.clientWidth <= 1000) {
    f.removeAttribute('open');
  }
  // Panah geser baris "Musim Ini"
  var row = document.querySelector('[data-gwa-row]');
  document.querySelectorAll('[data-gwa-scroll]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!row) return;
      var dir = parseInt(btn.getAttribute('data-gwa-scroll'), 10);
      row.scrollBy({ left: dir * row.clientWidth * 0.8, behavior: 'smooth' });
    });
  });
  // Urutkan: langsung kirim saat dipilih
  document.querySelectorAll('[data-gwa-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { sel.form.submit(); });
  });
})();
