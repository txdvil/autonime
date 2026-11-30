/* Autonime – blok "Kartu Anime" untuk editor blok (Gutenberg) */
(function (wp) {
  if (!wp || !wp.blocks) return;
  var el = wp.element.createElement;
  var useState = wp.element.useState;
  var useEffect = wp.element.useEffect;
  var useRef = wp.element.useRef;
  var Fragment = wp.element.Fragment;
  var be = wp.blockEditor;
  var c = wp.components;
  var apiFetch = wp.apiFetch;
  var SSR = wp.serverSideRender;

  var box = { border: '1px solid #DCDCDE', borderRadius: 8, padding: 14, background: '#fff', fontFamily: '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif' };

  function Thumb(props) {
    var st = { width: 34, height: 48, objectFit: 'cover', borderRadius: 4, background: '#2A2E3D', flex: 'none' };
    return props.src ? el('img', { src: props.src, alt: '', style: st }) : el('span', { style: Object.assign({ display: 'inline-block' }, st) });
  }

  function Row(props) {
    var it = props.item;
    return el('div', { style: { display: 'flex', alignItems: 'center', gap: 10, padding: '6px 4px', borderBottom: '1px solid #F0F0F1' } },
      el(Thumb, { src: it.cover }),
      el('div', { style: { flex: 1, minWidth: 0 } },
        el('div', { style: { fontWeight: 600, fontSize: 13, lineHeight: 1.3 } }, it.title,
          it.status !== 'publish' ? el('span', { style: { marginLeft: 6, fontSize: 11, fontWeight: 500, color: '#B32D2E' } }, '(' + it.status + ' – belum tampil)') : null),
        it.alt ? el('div', { style: { fontSize: 11, color: '#757575', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' } }, it.alt) : null,
        it.meta ? el('div', { style: { fontSize: 11, color: '#757575' } }, it.meta) : null
      ),
      props.actions
    );
  }

  function Search(props) {
    var _q = useState(''), q = _q[0], setQ = _q[1];
    var _r = useState([]), results = _r[0], setResults = _r[1];
    var _l = useState(false), loading = _l[0], setLoading = _l[1];
    var timer = useRef(null);

    useEffect(function () {
      clearTimeout(timer.current);
      if (q.trim().length < 2) { setResults([]); return; }
      timer.current = setTimeout(function () {
        setLoading(true);
        apiFetch({ path: '/autonime/v1/cari?q=' + encodeURIComponent(q.trim()) })
          .then(function (r) { setResults(r || []); })
          .catch(function () { setResults([]); })
          .then(function () { setLoading(false); });
      }, 300);
    }, [q]);

    return el('div', null,
      el(c.TextControl, { label: 'Cari anime', value: q, onChange: setQ, placeholder: 'Ketik judul romaji, Inggris, atau Jepang…', __nextHasNoMarginBottom: true, __next40pxDefaultSize: true }),
      loading ? el('div', { style: { padding: 8 } }, el(c.Spinner)) : null,
      !loading && q.trim().length >= 2 && !results.length ? el('p', { style: { color: '#757575', fontSize: 12 } }, 'Tidak ditemukan. Anime harus sudah ada di database (Anime API).') : null,
      results.length ? el('div', { style: { maxHeight: 300, overflowY: 'auto', marginTop: 8 } }, results.map(function (it) {
        var picked = props.ids.indexOf(it.id) !== -1;
        return el(Row, { key: it.id, item: it, actions: el(c.Button, {
          variant: picked ? 'secondary' : 'primary', size: 'small',
          onClick: function () { picked ? props.onRemove(it.id) : props.onAdd(it); }
        }, picked ? '✓ Dipilih' : 'Tambah') });
      })) : null
    );
  }

  function Edit(props) {
    var a = props.attributes, set = props.setAttributes;
    var ids = a.ids || [];
    var _i = useState({}), info = _i[0], setInfo = _i[1];

    // data anime yang sudah dipilih (judul, cover) untuk daftar di panel
    useEffect(function () {
      var missing = ids.filter(function (id) { return !info[id]; });
      if (!missing.length) return;
      apiFetch({ path: '/autonime/v1/cari?ids=' + missing.join(',') }).then(function (r) {
        var n = Object.assign({}, info);
        (r || []).forEach(function (it) { n[it.id] = it; });
        setInfo(n);
      }).catch(function () {});
    }, [ids.join(',')]);

    function add(it) {
      if (ids.length >= 12) return;
      var n = Object.assign({}, info); n[it.id] = it; setInfo(n);
      set({ ids: ids.concat([it.id]) });
    }
    function remove(id) { set({ ids: ids.filter(function (x) { return x !== id; }) }); }
    function move(i, d) {
      var n = ids.slice(); var j = i + d; if (j < 0 || j >= n.length) return;
      var t = n[i]; n[i] = n[j]; n[j] = t; set({ ids: n });
    }

    var picked = el('div', null, ids.map(function (id, i) {
      var it = info[id] || { id: id, title: 'Anime #' + id, status: 'publish' };
      return el(Row, { key: id, item: it, actions: el('div', { style: { display: 'flex', gap: 2 } },
        el(c.Button, { icon: 'arrow-up-alt2', label: 'Naik', size: 'small', disabled: i === 0, onClick: function () { move(i, -1); } }),
        el(c.Button, { icon: 'arrow-down-alt2', label: 'Turun', size: 'small', disabled: i === ids.length - 1, onClick: function () { move(i, 1); } }),
        el(c.Button, { icon: 'no-alt', label: 'Hapus', size: 'small', isDestructive: true, onClick: function () { remove(id); } })
      ) });
    }));

    var inspector = el(be.InspectorControls, null,
      el(c.PanelBody, { title: 'Anime dipilih (' + ids.length + ')', initialOpen: true },
        ids.length ? picked : el('p', null, 'Belum ada.'),
        el('p', { style: { fontSize: 12, color: '#757575', marginTop: 8 } }, '1 anime = kartu lengkap · 2–3 = daftar bernomor · 4+ = baris geser. Maksimal 12.')
      ),
      el(c.PanelBody, { title: 'Label', initialOpen: false },
        el(c.TextControl, { label: 'Teks label (opsional)', value: a.label, onChange: function (v) { set({ label: v }); }, help: 'Kosongkan untuk otomatis: "Info Anime" atau "3 Anime".', __nextHasNoMarginBottom: true })
      )
    );

    var blockProps = be.useBlockProps();
    var showSearch = !ids.length || props.isSelected;

    return el(Fragment, null, inspector,
      el('div', blockProps,
        showSearch ? el('div', { style: Object.assign({ marginBottom: ids.length ? 12 : 0 }, box) },
          el('div', { style: { display: 'flex', alignItems: 'center', gap: 8, fontWeight: 600, marginBottom: 10 } },
            el(c.Icon, { icon: 'format-video' }), 'Kartu Anime',
            ids.length ? el('span', { style: { fontWeight: 400, color: '#757575', fontSize: 12 } }, '· ' + ids.length + ' dipilih (atur urutan di panel kanan)') : null),
          el(Search, { ids: ids, onAdd: add, onRemove: remove })
        ) : null,
        ids.length ? el('div', { style: { pointerEvents: 'none' } },
          el(SSR, { block: 'autonime/anime-card', attributes: { ids: ids, label: a.label }, skipBlockSupportAttributes: true })
        ) : null
      )
    );
  }

  wp.blocks.registerBlockType('autonime/anime-card', {
    apiVersion: 3,
    title: 'Kartu Anime',
    category: 'embed',
    icon: 'format-video',
    description: 'Cari anime dari database lalu tampilkan kartunya di dalam artikel.',
    keywords: ['anime', 'autonime', 'kartu'],
    attributes: { ids: { type: 'array', default: [] }, label: { type: 'string', default: '' } },
    supports: { html: false },
    edit: Edit,
    save: function () { return null; },
    transforms: {
      from: [{
        type: 'shortcode', tag: 'anime_card',
        attributes: {
          ids: { type: 'array', shortcode: function (s) { return String(s.named.id || '').split(',').map(function (x) { return parseInt(x, 10); }).filter(Boolean); } },
          label: { type: 'string', shortcode: function (s) { return s.named.judul || ''; } }
        }
      }]
    }
  });
})(window.wp);
