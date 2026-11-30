/* Autonime – tombol "Sisipkan Anime" di editor klasik & widget Text Editor Elementor */
(function () {
  var cfg = window.AutonimeInsert || {};
  var modal, input, list, alBox, chosenBox, picked = [], editorId = '', timer, busy = 0;

  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

  function css() {
    if (document.getElementById('ani-ins-css')) return;
    var s = document.createElement('style');
    s.id = 'ani-ins-css';
    s.textContent =
      '.ani-ins-bg{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1000000;display:flex;align-items:center;justify-content:center}' +
      '.ani-ins{background:#fff;width:min(560px,94vw);max-height:86vh;display:flex;flex-direction:column;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,.3);font:13px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327}' +
      '.ani-ins h2{margin:0;padding:14px 16px;font-size:15px;border-bottom:1px solid #dcdcde;display:flex;justify-content:space-between;align-items:center}' +
      '.ani-ins-x{background:none;border:0;font-size:22px;line-height:1;cursor:pointer;color:#50575e}' +
      '.ani-ins-body{padding:12px 16px;overflow:auto;flex:1}' +
      '.ani-ins input[type=search],.ani-ins input[type=text]{width:100%;padding:8px 10px;font-size:14px;border:1px solid #8c8f94;border-radius:4px;box-sizing:border-box}' +
      '.ani-ins-row{display:flex;gap:10px;align-items:center;padding:7px 2px;border-bottom:1px solid #f0f0f1}' +
      '.ani-ins-row img,.ani-ins-row .ph{width:34px;height:48px;object-fit:cover;border-radius:4px;background:#2A2E3D;flex:none}' +
      '.ani-ins-row .t{flex:1;min-width:0}.ani-ins-row b{display:block}.ani-ins-row small{color:#757575;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
      '.ani-ins-draft{color:#b32d2e;font-weight:400;font-size:11px}' +
      '.ani-ins-chosen{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 0}' +
      '.ani-ins-chip{background:#f0f6fc;border:1px solid #c5d9ed;border-radius:12px;padding:2px 4px 2px 10px;display:inline-flex;align-items:center;gap:4px}' +
      '.ani-ins-chip button{border:0;background:none;cursor:pointer;font-size:15px;line-height:1;color:#50575e}' +
      '.ani-ins-foot{padding:12px 16px;border-top:1px solid #dcdcde;display:flex;gap:8px;align-items:center;justify-content:flex-end}' +
      '.ani-ins-foot .hint{margin-right:auto;color:#757575;font-size:12px}' +
      '.ani-ins-al{margin-top:10px;padding-top:8px;border-top:1px dashed #dcdcde;font-size:12px;color:#50575e}.ani-ins-al:empty{display:none}' +
      '.ani-ins-al .lnk{background:none;border:0;color:#2271b1;text-decoration:underline;cursor:pointer;padding:0;font-size:12px}' +
      '.ani-ins-err{color:#b32d2e}';
    document.head.appendChild(s);
  }

  function build() {
    css();
    modal = document.createElement('div');
    modal.className = 'ani-ins-bg';
    modal.innerHTML =
      '<div class="ani-ins" role="dialog" aria-label="Sisipkan kartu anime">' +
      '<h2>Sisipkan Kartu Anime <button type="button" class="ani-ins-x" aria-label="Tutup">×</button></h2>' +
      '<div class="ani-ins-body">' +
      '<input type="search" placeholder="Cari judul anime (romaji, Inggris, Jepang)…" autocomplete="off">' +
      '<div class="ani-ins-chosen"></div>' +
      '<div class="ani-ins-list" style="margin-top:8px"></div>' +
      '<div class="ani-ins-al"></div>' +
      '<p style="margin:12px 0 4px"><label>Label (opsional)<br><input type="text" class="ani-ins-label" placeholder="Kosongkan: otomatis &quot;Info Anime&quot;"></label></p>' +
      '</div>' +
      '<div class="ani-ins-foot"><span class="hint">1 anime = kartu lengkap · 2–3 = daftar · 4+ = baris geser</span>' +
      '<button type="button" class="button ani-ins-cancel">Batal</button>' +
      '<button type="button" class="button button-primary ani-ins-ok" disabled>Sisipkan</button></div>' +
      '</div>';
    document.body.appendChild(modal);
    input = modal.querySelector('input[type=search]');
    list = modal.querySelector('.ani-ins-list');
    alBox = modal.querySelector('.ani-ins-al');
    chosenBox = modal.querySelector('.ani-ins-chosen');
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
    modal.querySelector('.ani-ins-x').onclick = close;
    modal.querySelector('.ani-ins-cancel').onclick = close;
    modal.querySelector('.ani-ins-ok').onclick = insert;
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 300); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.style.display !== 'none') close(); });
  }

  function pick(it) {
    if (picked.some(function (p) { return p.id === it.id; })) return;
    if (picked.length < 12) picked.push(it);
    chips();
  }

  function row(it, btn) {
    var r = document.createElement('div');
    r.className = 'ani-ins-row';
    r.innerHTML = (it.cover ? '<img src="' + esc(it.cover) + '" alt="">' : '<span class="ph"></span>') +
      '<span class="t"><b>' + esc(it.title) + (it.status && it.status !== 'publish' ? ' <span class="ani-ins-draft">(' + esc(it.status) + ' – belum tampil)</span>' : '') + '</b>' +
      (it.alt ? '<small>' + esc(it.alt) + '</small>' : '') + (it.meta ? '<small>' + esc(it.meta) + '</small>' : '') + '</span>';
    r.appendChild(btn);
    return r;
  }

  function search() {
    var q = input.value.trim();
    alBox.innerHTML = '';
    if (q.length < 2) { list.innerHTML = ''; return; }
    list.innerHTML = '<p style="color:#757575">Mencari…</p>';
    get(cfg.api, q)
      .then(function (items) {
        if (input.value.trim() !== q) return;
        list.innerHTML = '';
        if (!Array.isArray(items) || !items.length) {
          list.innerHTML = '<p style="color:#757575">Belum ada di database website.</p>';
          anilist(q);
        } else {
          items.forEach(function (it) {
            var b = document.createElement('button');
            b.type = 'button';
            function paint() { var on = picked.some(function (p) { return p.id === it.id; }); b.className = 'button button-small' + (on ? '' : ' button-primary'); b.textContent = on ? '✓ Dipilih' : 'Tambah'; }
            b.onclick = function () {
              var i = picked.findIndex(function (p) { return p.id === it.id; });
              if (i > -1) { picked.splice(i, 1); chips(); } else pick(it);
              paint();
            };
            paint();
            list.appendChild(row(it, b));
          });
          alBox.innerHTML = 'Tidak ketemu? <button type="button" class="lnk">Cari di AniList &amp; tambahkan ke database</button>';
          alBox.querySelector('.lnk').onclick = function () { anilist(q); };
        }
      })
      .catch(function () { list.innerHTML = '<p class="ani-ins-err">Gagal mencari. Coba muat ulang halaman.</p>'; });
  }

  function get(url, q) {
    return fetch(url + (url.indexOf('?') > -1 ? '&' : '?') + 'q=' + encodeURIComponent(q), { headers: { 'X-WP-Nonce': cfg.nonce }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j && j.message) || 'HTTP ' + r.status); return j; }); });
  }

  function publishPref() { try { return localStorage.getItem('autonime_publish') === '1'; } catch (e) { return false; } }

  function anilist(q) {
    alBox.innerHTML = '<b style="display:block;margin-bottom:4px;color:#1d2327">Hasil dari AniList</b>' +
      (cfg.canPublish ? '<label style="display:block;margin-bottom:6px"><input type="checkbox" class="ani-ins-pub"' + (publishPref() ? ' checked' : '') + '> Langsung terbitkan anime yang diimpor (kalau tidak, disimpan sebagai draft dan kartunya belum tampil)</label>' : '') +
      '<div class="ani-ins-alres">Mencari di AniList…</div><div class="ani-ins-msg"></div>';
    var pub = alBox.querySelector('.ani-ins-pub');
    if (pub) pub.onchange = function () { try { localStorage.setItem('autonime_publish', pub.checked ? '1' : '0'); } catch (e) {} };
    var res = alBox.querySelector('.ani-ins-alres');
    get(cfg.apiAnilist, q).then(function (items) {
      res.innerHTML = '';
      if (!items.length) { res.textContent = 'Di AniList juga tidak ditemukan.'; return; }
      items.forEach(function (r) {
        var b = document.createElement('button');
        b.type = 'button';
        function paint() {
          if (r.wp) { var on = picked.some(function (p) { return p.id === r.wp.id; }); b.className = 'button button-small'; b.textContent = on ? '✓ Dipilih' : 'Sudah ada · Pilih'; b.disabled = on; }
          else { b.className = 'button button-small button-primary'; b.textContent = 'Impor'; }
        }
        b.onclick = function () {
          if (r.wp) { pick(r.wp); paint(); return; }
          if (busy) return;
          busy = r.anilist; b.disabled = true; b.textContent = 'Mengimpor…';
          var msg = alBox.querySelector('.ani-ins-msg');
          msg.className = 'ani-ins-msg'; msg.textContent = 'Mengambil data, cover, dan menerjemahkan sinopsis… biasanya 10–30 detik.';
          fetch(cfg.apiImport, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify({ anilist: r.anilist, publish: !!(pub && pub.checked) }) })
            .then(function (x) { return x.json().then(function (j) { if (!x.ok) throw new Error((j && j.message) || 'HTTP ' + x.status); return j; }); })
            .then(function (it) { r.wp = it; pick(it); msg.textContent = '“' + it.title + '” ditambahkan ke database' + (it.status === 'publish' ? '.' : ' sebagai draft.'); })
            .catch(function (e) { msg.className = 'ani-ins-msg ani-ins-err'; msg.textContent = 'Import gagal: ' + e.message; })
            .then(function () { busy = 0; b.disabled = false; paint(); });
        };
        paint();
        res.appendChild(row({ title: r.title, alt: r.alt, meta: r.meta, cover: r.cover }, b));
      });
    }).catch(function (e) { res.innerHTML = '<span class="ani-ins-err">' + esc(e.message) + '</span>'; });
  }

  function chips() {
    chosenBox.innerHTML = '';
    picked.forEach(function (it, i) {
      var c = document.createElement('span');
      c.className = 'ani-ins-chip';
      c.innerHTML = esc((i + 1) + '. ' + it.title);
      var x = document.createElement('button');
      x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Hapus');
      x.onclick = function () { picked.splice(i, 1); chips(); };
      c.appendChild(x);
      chosenBox.appendChild(c);
    });
    modal.querySelector('.ani-ins-ok').disabled = !picked.length;
  }

  function insert() {
    if (!picked.length) return;
    var label = modal.querySelector('.ani-ins-label').value.trim().replace(/"/g, '');
    var sc = '[anime_card id="' + picked.map(function (p) { return p.id; }).join(',') + '"' + (label ? ' judul="' + label + '"' : '') + ']';
    var html = '\n' + sc + '\n';
    var done = false;
    try {
      if (window.tinymce && editorId) {
        var ed = window.tinymce.get(editorId);
        if (ed && !ed.isHidden()) { ed.execCommand('mceInsertContent', false, '<p>' + sc + '</p>'); done = true; }
      }
      if (!done && editorId) {
        var ta = document.getElementById(editorId);
        if (ta && ta.tagName === 'TEXTAREA') {
          var s = ta.selectionStart || 0, e = ta.selectionEnd || 0;
          ta.value = ta.value.slice(0, s) + html + ta.value.slice(e);
          ta.dispatchEvent(new Event('input', { bubbles: true })); ta.dispatchEvent(new Event('change', { bubbles: true }));
          done = true;
        }
      }
      if (!done && typeof window.send_to_editor === 'function') { window.send_to_editor(html); done = true; }
    } catch (err) { done = false; }
    if (!done) { window.prompt('Salin shortcode ini ke artikel:', sc); }
    close();
  }

  function open(id) {
    if (!modal) build();
    editorId = id || window.wpActiveEditor || 'content';
    picked = []; chips();
    input.value = ''; list.innerHTML = ''; alBox.innerHTML = '';
    modal.querySelector('.ani-ins-label').value = '';
    modal.style.display = 'flex';
    setTimeout(function () { input.focus(); }, 30);
  }

  function close() { if (modal) modal.style.display = 'none'; }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.autonime-insert-btn');
    if (!b) return;
    e.preventDefault();
    open(b.getAttribute('data-editor'));
  });
})();
