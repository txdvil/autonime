<?php
namespace PXA\Application;

/**
 * Kartu anime di akhir artikel + widget "Anime Terkait".
 * Anime dideteksi dari: judul anime yang disebut di judul/isi artikel,
 * field manual "simple_link", dan tag yang sama (seperti widget lama).
 */
class ArticleCards {

	const OPT       = 'autonime_cards_settings';
	const PAGE_SLUG = 'autonime_cards';
	const META      = '_autonime_mentions';
	const INDEX     = 'autonime_title_index';

	private static $css_done = false;
	private static $debug = array();

	public static function defaults() {
		return array(
			'enabled'    => 1,
			'max'        => 12,
			'by_title'   => 1,
			'by_tag'     => 0,
			'min_len'    => 6,
			'heading'    => 'Anime di artikel ini',
			'layout_v'   => 2,
			'ignore'     => '',
			'min_count'  => 1,
			'cats_only'  => array(),
			'cats_skip'  => array(),
		);
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		$s = is_array( $s ) ? $s : array();
		if ( $s && empty( $s['layout_v'] ) ) {
			$s['max'] = 12; // tampilan baru (2–3 baris & geser) butuh batas lebih tinggi
		}
		return wp_parse_args( $s, self::defaults() );
	}

	public function initialize() {
		// dipasang paling akhir supaya tidak dibuang filter lain (tema/plugin yang mengolah ulang isi artikel)
		add_filter( 'the_content', array( $this, 'append_cards' ), PHP_INT_MAX - 100 );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );
		add_shortcode( 'gwigwi_anime_terkait', array( $this, 'shortcode' ) );
		add_action( 'save_post', array( $this, 'on_save' ), 20, 2 );
		add_action( 'add_meta_boxes_post', array( $this, 'add_box' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 24 );
		add_action( 'admin_post_autonime_cards_save', array( $this, 'handle_save' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front' ) );
		add_action( 'wp_footer', array( $this, 'debug_box' ), 999 );
		add_filter( 'the_content', array( $this, 'debug_end' ), PHP_INT_MAX );
	}

	private static function debugging() {
		return isset( $_GET['autonime_debug'] ) && is_user_logged_in() && current_user_can( 'manage_options' );
	}

	public static function dbg( $msg ) {
		if ( self::debugging() ) {
			self::$debug[] = $msg;
		}
	}

	private static function late_filters() {
		global $wp_filter;
		if ( empty( $wp_filter['the_content'] ) ) {
			return '-';
		}
		$out = array();
		foreach ( $wp_filter['the_content']->callbacks as $prio => $cbs ) {
			if ( $prio <= 20 || $prio >= PHP_INT_MAX - 100 ) {
				continue;
			}
			foreach ( $cbs as $cb ) {
				$f = $cb['function'];
				if ( is_array( $f ) ) {
					$name = ( is_object( $f[0] ) ? get_class( $f[0] ) : $f[0] ) . '::' . $f[1];
				} elseif ( is_string( $f ) ) {
					$name = $f;
				} else {
					$name = 'closure';
				}
				$out[] = $name . ' (' . $prio . ')';
			}
		}
		return $out ? implode( ', ', $out ) : 'tidak ada';
	}

	/** Cek di akhir rantai filter: kartu masih ada? */
	public function debug_end( $content ) {
		if ( self::debugging() && is_singular( 'post' ) && (int) get_the_ID() === (int) get_queried_object_id() && ! doing_filter( 'get_the_excerpt' ) ) {
			self::dbg( 'akhir filter the_content: kartu ' . ( false !== strpos( $content, 'gwc-end' ) ? 'MASIH ADA' : 'HILANG (dibuang filter lain)' ) );
		}
		return $content;
	}

	/** Kotak diagnosa: buka artikel dengan ?autonime_debug=1 saat login admin */
	public function debug_box() {
		if ( ! self::debugging() || ! is_singular() ) {
			return;
		}
		$qid = get_queried_object_id();
		$ids = is_singular( 'post' ) ? self::mentions( $qid ) : array();
		$s   = self::settings();
		$lines = array(
			'Versi plugin: ' . PXA_VERSION,
			'Artikel utama (queried id): ' . $qid . ' · tipe: ' . get_post_type( $qid ),
			'Fitur kartu aktif: ' . ( $s['enabled'] ? 'ya' : 'TIDAK' ),
			'Kartu disembunyikan di artikel ini: ' . ( get_post_meta( $qid, '_autonime_no_card', true ) ? 'YA' : 'tidak' ),
			'Anime terdeteksi: ' . ( $ids ? implode( ', ', array_map( 'get_the_title', array_slice( $ids, 0, 5 ) ) ) : 'TIDAK ADA' ),
			'Filter the_content dipanggil: ' . ( self::$debug ? count( self::$debug ) . ' kali' : 'TIDAK PERNAH (tema tidak memakai the_content untuk isi artikel)' ),
			'Filter lain di the_content (prioritas > 20): ' . self::late_filters(),
		);
		echo '<div style="position:fixed;z-index:999999;left:12px;bottom:12px;max-width:560px;max-height:60vh;overflow:auto;background:#0D0E12;color:#F2F3F7;border:2px solid #4FB6F0;border-radius:10px;padding:14px 16px;font:13px/1.5 monospace">';
		echo '<strong style="color:#4FB6F0">Autonime – diagnosa kartu anime</strong><br>';
		foreach ( $lines as $l ) { echo esc_html( $l ) . '<br>'; }
		foreach ( self::$debug as $i => $d ) { echo '#' . ( $i + 1 ) . ' ' . esc_html( $d ) . '<br>'; }
		echo '<span id="gwc-dbg-dom">Cek di halaman: …</span>';
		echo '</div>';
		echo "<script>(function(){var e=document.getElementById('gwc-dbg-dom');var c=document.querySelector('.gwc-end');if(!c){e.textContent='Cek di halaman: kartu TIDAK ADA di HTML halaman (dibuang tema setelah the_content)';return;}var st=getComputedStyle(c);var p=c.parentElement;var hidden=st.display==='none'||st.visibility==='hidden'||c.offsetHeight===0;e.textContent='Cek di halaman: kartu ADA di HTML · '+(hidden?'TERSEMBUNYI (display:'+st.display+', tinggi '+c.offsetHeight+'px)':'terlihat, tinggi '+c.offsetHeight+'px')+' · induk: <'+p.tagName.toLowerCase()+(p.id?' #'+p.id:'')+(p.className?' .'+String(p.className).split(' ').join('.'):'')+'>';})();</script>";
	}

	/** CSS kecil di artikel tunggal (untuk kartu & widget), dimuat di <head> */
	public function enqueue_front() {
		if ( is_singular( 'post' ) ) {
			self::enqueue_css();
		}
	}

	/* ================= indeks judul anime ================= */

	/** [ post_id => [ 'judul romaji', 'judul inggris' ] ] dari semua anime terbit (dicache) */
	public static function title_index() {
		$idx = get_transient( self::INDEX );
		if ( is_array( $idx ) ) {
			return $idx;
		}
		global $wpdb;
		$pt  = ContentTypes::post_type();
		$en  = AnimeFields::key( 'english', 'english' );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_title, m.meta_value AS en FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status = 'publish'",
			$en, $pt
		) );
		$idx = array();
		foreach ( $rows as $r ) {
			$titles = array_unique( array_filter( array( trim( $r->post_title ), trim( (string) $r->en ) ) ) );
			$idx[ (int) $r->ID ] = array_values( $titles );
		}
		set_transient( self::INDEX, $idx, DAY_IN_SECONDS );
		update_option( 'autonime_title_index_ver', time(), false );
		return $idx;
	}

	public function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ContentTypes::post_type() === $post->post_type ) {
			delete_transient( self::INDEX ); // ada anime baru/berubah
		}
		if ( 'post' === $post->post_type ) {
			delete_post_meta( $post_id, self::META );
			if ( isset( $_POST['autonime_card_nonce'] ) && wp_verify_nonce( $_POST['autonime_card_nonce'], 'autonime_card' ) && current_user_can( 'edit_post', $post_id ) ) {
				update_post_meta( $post_id, '_autonime_no_card', empty( $_POST['autonime_no_card'] ) ? '' : '1' );
				$manual = isset( $_POST['autonime_simple_link'] ) ? sanitize_text_field( wp_unslash( $_POST['autonime_simple_link'] ) ) : '';
				update_post_meta( $post_id, 'simple_link', $manual );
				$listed = isset( $_POST['autonime_card_listed'] ) ? array_map( 'intval', (array) $_POST['autonime_card_listed'] ) : array();
				$shown  = isset( $_POST['autonime_card_show'] ) ? array_map( 'intval', (array) $_POST['autonime_card_show'] ) : array();
				$keep   = array_diff( self::excluded( $post_id ), $listed ); // pengecualian lama yang tidak sedang ditampilkan
				update_post_meta( $post_id, '_autonime_card_exclude', array_values( array_unique( array_merge( $keep, array_diff( $listed, $shown ) ) ) ) );
			}
		}
	}

	/* ================= deteksi ================= */

	/** Kategori artikel lolos aturan "hanya di" / "jangan di"? */
	public static function category_allowed( $post_id ) {
		$s    = self::settings();
		$cats = wp_get_post_categories( $post_id );
		$only = array_map( 'intval', (array) $s['cats_only'] );
		$skip = array_map( 'intval', (array) $s['cats_skip'] );
		if ( $only && ! array_intersect( $cats, $only ) ) {
			return false;
		}
		if ( $skip && array_intersect( $cats, $skip ) ) {
			return false;
		}
		return true;
	}

	public static function excluded( $post_id ) {
		$x = get_post_meta( $post_id, '_autonime_card_exclude', true );
		return is_array( $x ) ? array_map( 'intval', $x ) : array();
	}

	/**
	 * ID anime untuk artikel (sudah memperhitungkan aturan kategori & pilihan per artikel).
	 * Anime yang diisi manual tetap tampil walau kategorinya dibatasi.
	 */
	public static function mentions( $post_id ) {
		$raw = self::detect( $post_id );
		$ids = self::category_allowed( $post_id ) ? $raw['ids'] : $raw['manual'];
		$ex  = self::excluded( $post_id );
		return array_values( array_diff( $ids, $ex ) );
	}

	/** Deteksi mentah (dicache): ['ids' => semua, 'manual' => yang diisi manual] */
	public static function detect( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array( 'ids' => array(), 'manual' => array() );
		}
		$s   = self::settings();
		$ver = get_option( 'autonime_title_index_ver', 0 ) . '|' . $post->post_modified_gmt . '|' . md5( wp_json_encode( array( $s['by_title'], $s['by_tag'], $s['min_len'], $s['ignore'], $s['min_count'], 3 ) ) );
		$cache = get_post_meta( $post_id, self::META, true );
		if ( is_array( $cache ) && isset( $cache['v'], $cache['manual'] ) && $cache['v'] === $ver ) {
			return array( 'ids' => $cache['ids'], 'manual' => $cache['manual'] );
		}

		$found  = array(); // id => posisi
		$ignore = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) $s['ignore'] ) ) ) );
		$idx    = self::title_index();

		// 1. field manual simple_link (paling diutamakan)
		$manual = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $post_id, 'simple_link', true ) ) ) );
		foreach ( $manual as $i => $title ) {
			foreach ( $idx as $aid => $titles ) {
				foreach ( $titles as $t ) {
					if ( 0 === strcasecmp( $t, $title ) ) {
						$found[ $aid ] = -1000 + $i;
						break 2;
					}
				}
			}
		}

		// 2. judul anime disebut di judul/isi artikel
		if ( $s['by_title'] ) {
			$text = ' ' . wp_strip_all_tags( $post->post_title . ' . ' . strip_shortcodes( $post->post_content ) ) . ' ';
			$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
			$min  = max( 3, (int) $s['min_len'] );
			foreach ( $idx as $aid => $titles ) {
				if ( isset( $found[ $aid ] ) ) {
					continue;
				}
				foreach ( $titles as $t ) {
					if ( mb_strlen( $t ) < $min || in_array( strtolower( $t ), $ignore, true ) ) {
						continue;
					}
					$pos = mb_stripos( $text, $t );
					if ( false === $pos ) {
						continue;
					}
					// harus kata utuh, bukan potongan kata lain; dan cukup sering disebut
					$hits = self::count_hits( $text, $t );
					$in_title = $hits && self::count_hits( ' ' . $post->post_title . ' ', $t ) > 0;
					if ( $hits && ( $in_title || $hits >= max( 1, (int) $s['min_count'] ) ) ) {
						$found[ $aid ] = $pos;
						break;
					}
				}
			}
		}

		// 3. tag yang sama (cara kerja widget lama)
		if ( $s['by_tag'] ) {
			$tags = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'ids' ) );
			if ( $tags && ! is_wp_error( $tags ) ) {
				$q = get_posts( array( 'post_type' => ContentTypes::post_type(), 'post_status' => 'publish', 'numberposts' => 6, 'fields' => 'ids', 'tag__in' => $tags ) );
				foreach ( $q as $i => $aid ) {
					if ( ! isset( $found[ $aid ] ) ) {
						$found[ $aid ] = 1000000 + $i;
					}
				}
			}
		}

		asort( $found );
		$ids = array_keys( $found );
		$manual_ids = array_keys( array_filter( $found, function ( $p ) { return $p < -500; } ) );
		update_post_meta( $post_id, self::META, array( 'v' => $ver, 'ids' => $ids, 'manual' => $manual_ids ) );
		return array( 'ids' => $ids, 'manual' => $manual_ids );
	}

	/** Kata umum di depan judul yang tidak membuat judul itu jadi bagian nama lain ("anime Rebirth", "Season 2"). */
	const LEAD_WORDS = array( 'anime', 'film', 'movie', 'serial', 'series', 'season', 'musim', 'judul', 'manga', 'donghua', 'ova', 'ona', 'tv', 'versi', 'adaptasi', 'the', 'a', 'an' );

	/**
	 * Jumlah kemunculan judul sebagai kata utuh. Judul satu kata (mis. "Rebirth", "Another", "Monster")
	 * tidak dihitung bila menempel pada kata berhuruf kapital/angka romawi/angka di depan atau di belakangnya,
	 * karena itu bagian nama lain (mis. "Final Fantasy VII Rebirth", "Resident Evil Requiem").
	 */
	public static function count_hits( $text, $t ) {
		if ( ! preg_match_all( '/(?<![\p{L}\p{N}])' . preg_quote( $t, '/' ) . '(?![\p{L}\p{N}])/iu', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return 0;
		}
		if ( preg_match( '/\s/u', trim( $t ) ) ) {
			return count( $m[0] ); // judul beberapa kata sudah cukup spesifik
		}
		$n = 0;
		foreach ( $m[0] as $hit ) {
			$off    = $hit[1];
			$before = substr( $text, max( 0, $off - 60 ), $off - max( 0, $off - 60 ) );
			$after  = substr( $text, $off + strlen( $hit[0] ), 60 );
			$part   = false;
			// kata tepat di depan (dipisah spasi/tanda hubung saja, bukan titik/koma)
			if ( preg_match( '/([\p{L}\p{N}][\p{L}\p{N}\'’]*)[ \x{00A0}\-:]+$/u', $before, $bm ) ) {
				$w = $bm[1];
				if ( preg_match( '/^([IVX]+|[0-9]+)$/', $w ) ) {
					$part = true; // "VII Rebirth", "2 Rebirth"
				} elseif ( preg_match( '/^\p{Lu}/u', $w ) && ! in_array( mb_strtolower( $w ), self::LEAD_WORDS, true ) ) {
					// Kata berkapital di depan = bagian nama, kecuali kata itu sekadar awal kalimat.
					$sentence_start = (bool) preg_match( '/(^\s*|[.!?…"“”»]\s+|\n\s*)' . preg_quote( $w, '/' ) . '[ \x{00A0}\-:]+$/u', $before );
					$part           = ! $sentence_start;
				}
			}
			// kata tepat di belakang berhuruf kapital (mis. "Rebirth Of The ...", "Monster Hunter")
			if ( ! $part && preg_match( '/^[ \x{00A0}\-:]+(\p{Lu}[\p{L}\p{N}]*|[IVX]+\b|[0-9]+)/u', $after, $am ) ) {
				$part = ! in_array( mb_strtolower( $am[1] ), array( 'season', 'musim' ), true );
			}
			if ( ! $part ) {
				$n++;
			}
		}
		return $n;
	}

	/** Anime terkait untuk widget: yang disebut dulu, lalu yang bertag sama. */
	public static function related_for_widget( $post_id, $number ) {
		$ids = self::mentions( $post_id );
		if ( count( $ids ) < $number ) {
			$tags = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'ids' ) );
			if ( $tags && ! is_wp_error( $tags ) ) {
				$more = get_posts( array( 'post_type' => ContentTypes::post_type(), 'post_status' => 'publish', 'numberposts' => $number, 'fields' => 'ids', 'tag__in' => $tags, 'post__not_in' => $ids ? $ids : array( 0 ) ) );
				$ids  = array_merge( $ids, $more );
			}
		}
		return array_slice( array_unique( $ids ), 0, $number );
	}

	/* ================= kartu di akhir artikel ================= */

	private static function enqueue_css() {
		if ( self::$css_done ) {
			return;
		}
		self::$css_done = true;
		wp_enqueue_script( 'gwc-cards', PXA_PLUGIN_URL . 'src/cards.js', array(), PXA_VERSION, true );
	}

	/**
	 * CSS kartu ditanam langsung (inline) bersama kartunya, sekali per halaman.
	 * Supaya tidak terpengaruh optimasi CSS LiteSpeed (UCSS/combine) atau cache file CSS lama.
	 */
	private static function inline_css() {
		static $printed = false;
		if ( $printed ) {
			return '';
		}
		$printed = true;
		$file = PXA_PLUGIN_DIR . 'src/cards.css';
		$css  = file_exists( $file ) ? file_get_contents( $file ) : '';
		$css  = preg_replace( '#/\*.*?\*/#s', '', $css );
		$css  = trim( preg_replace( '/\s+/', ' ', $css ) );
		return $css ? '<style id="gwc-css" data-no-optimize="1">' . $css . '</style>' : '';
	}

	public function append_cards( $content ) {
		$s = self::settings();
		if ( self::debugging() ) {
			$why = array();
			if ( doing_action( 'wp_head' ) ) { $why[] = 'dipanggil saat <head>'; }
			if ( false !== strpos( $content, 'gwc-end' ) ) { $why[] = 'kartu sudah ada'; }
			if ( ! is_singular( 'post' ) ) { $why[] = 'bukan artikel post'; }
			if ( doing_filter( 'get_the_excerpt' ) ) { $why[] = 'sedang membuat excerpt'; }
			$gid = get_the_ID();
			if ( (int) $gid !== (int) get_queried_object_id() ) { $why[] = 'post saat ini (' . $gid . ') bukan artikel utama'; }
			if ( get_post_meta( $gid, '_autonime_no_card', true ) ) { $why[] = 'disembunyikan per artikel'; }
			self::dbg( 'the_content: post ' . $gid . ' · ' . strlen( $content ) . ' karakter · ' . ( $why ? 'DILEWATI: ' . implode( ', ', $why ) : 'lolos pemeriksaan' ) );
		}
		// jangan saat <head> diproses (mis. pembuat deskripsi otomatis), dan tidak dobel
		if ( doing_action( 'wp_head' ) || false !== strpos( $content, 'gwc-end' ) || empty( $s['enabled'] ) || is_admin() || is_feed() || ! is_singular( 'post' ) || doing_filter( 'get_the_excerpt' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $content;
		}
		// Tema seperti Zox News kadang memanggil the_content di luar loop standar,
		// jadi cukup pastikan ini artikel utama halaman (bukan artikel lanjutan/infinite scroll).
		$post_id = get_the_ID();
		if ( ! $post_id || (int) $post_id !== (int) get_queried_object_id() ) {
			return $content;
		}
		if ( get_post_meta( $post_id, '_autonime_no_card', true ) ) {
			return $content;
		}
		// anime yang sudah disisipkan manual di tengah artikel tidak diulang di akhir artikel
		$inline_ids = array_unique( array_merge( InlineCards::ids_in( $content ), InlineCards::ids_in_post( $post_id ) ) );
		$ids = array_values( array_diff( self::mentions( $post_id ), $inline_ids ) );
		$ids = array_slice( $ids, 0, max( 1, (int) $s['max'] ) );
		if ( ! $ids ) {
			return $content;
		}
		self::enqueue_css();
		return $content . self::render_block( $ids, $s );
	}

	/* ================= tampilan kartu ================= */

	/** Data ringkas satu anime untuk kartu */
	private static function data( $aid ) {
		$k = function ( $opt, $def ) { return AnimeFields::key( $opt, $def ); };
		$term = function ( $opt, $def ) use ( $aid ) {
			$tax = get_option( $opt ) ? get_option( $opt ) : $def;
			$t = get_the_terms( $aid, $tax );
			return ( $t && ! is_wp_error( $t ) ) ? $t : array();
		};
		$fmt    = $term( 'anime_format', 'format' );
		$season = $term( 'anime_season', 'musim' );
		$year   = $term( 'anime_year', 'anime_year' );
		$studio = $term( 'anime_studio', 'studi_animasi' );
		$smap   = array( 'Musim Dingin' => array( 'Winter', 0 ), 'Musim Semi' => array( 'Spring', 1 ), 'Musim Panas' => array( 'Summer', 2 ), 'Musim Gugur' => array( 'Fall', 3 ) );
		$sname  = $season ? $season[0]->name : '';
		$yname  = $year ? $year[0]->name : '';
		$season_lbl = trim( ( isset( $smap[ $sname ] ) ? $smap[ $sname ][0] : $sname ) . ' ' . $yname );

		// status tayang: hanya "Sedang Tayang" / "Tayang Musim Depan" / "Segera Tayang" (yang pasti benar)
		$status = '';
		if ( isset( $smap[ $sname ] ) && ctype_digit( $yname ) ) {
			$cur  = Anilist::season( 0 );
			$idx  = array( 'WINTER' => 0, 'SPRING' => 1, 'SUMMER' => 2, 'FALL' => 3 );
			$a    = (int) $yname * 4 + $smap[ $sname ][1];
			$c    = (int) $cur['year'] * 4 + $idx[ $cur['season'] ];
			if ( $a === $c ) { $status = 'Sedang Tayang'; }
			elseif ( $a === $c + 1 ) { $status = 'Tayang Musim Depan'; }
			elseif ( $a > $c + 1 ) { $status = 'Segera Tayang'; }
		}

		$ep    = get_post_meta( $aid, $k( 'episode', 'episode' ), true );
		$rate  = get_post_meta( $aid, $k( 'rating', 'rating' ), true );
		$synop = get_post_meta( $aid, $k( 'sinopsis', 'sinopsis' ), true );
		$links = SinglePage::parse_links( get_post_meta( $aid, $k( 'streaming', 'streaming' ), true ) );
		$yt    = SinglePage::youtube_id( get_post_meta( $aid, $k( 'video_trailer', 'video_trailer' ), true ) );
		$fname = $fmt ? $fmt[0]->name : '';
		$short = array( 'TV Show' => 'TV', 'TV Short' => 'TV Short' );

		return array(
			'id'      => $aid,
			'title'   => get_the_title( $aid ),
			'link'    => get_permalink( $aid ),
			'jp'      => get_post_meta( $aid, $k( 'japanese', 'japanese' ), true ),
			'en'      => get_post_meta( $aid, $k( 'english', 'english' ), true ),
			'format'  => $fname,
			'fshort'  => isset( $short[ $fname ] ) ? $short[ $fname ] : $fname,
			'ep'      => ( $ep && '-' !== $ep ) ? $ep : '',
			'season'  => $season_lbl,
			'studio'  => $studio ? $studio[0]->name : '',
			'rating'  => ( '' !== (string) $rate && '0' !== (string) $rate ) ? $rate : '',
			'status'  => $status,
			'synop'   => wp_trim_words( wp_strip_all_tags( str_replace( array( '<br>', '<br/>', '<br />' ), ' ', (string) $synop ) ), 30, '…' ),
			'stream'  => $links ? $links[0] : null,
			'trailer' => $yt ? get_permalink( $aid ) . '#trailer' : '',
		);
	}

	private static function cover( $aid, $alt, $size = 'medium' ) {
		return has_post_thumbnail( $aid ) ? get_the_post_thumbnail( $aid, $size, array( 'loading' => 'lazy', 'alt' => $alt, 'class' => 'gwc-img' ) ) : '';
	}

	private static function arrow() {
		return '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
	}

	/**
	 * @param array $opts 'inline' => true untuk kartu yang disisipkan di tengah artikel,
	 *                    'label'  => label kustom (kosong = otomatis).
	 */
	public static function render_block( $ids, $s = null, $opts = array() ) {
		$s = $s ? $s : self::settings();
		$n = count( $ids );
		$inline = ! empty( $opts['inline'] );
		if ( ! empty( $opts['label'] ) ) {
			$label = $opts['label'];
		} elseif ( $inline ) {
			$label = $n > 1 ? $n . ' Anime' : 'Info Anime';
		} else {
			$label = $n > 1 ? $n . ' ' . $s['heading'] : $s['heading'];
		}
		$many  = $n >= 4;
		self::enqueue_css();
		ob_start();
		echo self::inline_css(); // phpcs:ignore
		?>
<aside class="gwc <?php echo $inline ? 'gwc-inline' : 'gwc-end'; ?><?php echo $many ? ' gwc-is-many' : ''; ?>" aria-label="<?php echo esc_attr( $label ); ?>">
	<div class="gwc-bar">
		<span class="gwc-label"><span><?php echo esc_html( $label ); ?></span></span>
		<span class="gwc-line"></span>
		<?php if ( $many ) : ?>
			<button type="button" class="gwc-nav" data-gwc-dir="-1" aria-label="Sebelumnya">‹</button>
			<button type="button" class="gwc-nav gwc-nav-dark" data-gwc-dir="1" aria-label="Berikutnya">›</button>
		<?php endif; ?>
	</div>
	<?php
	if ( 1 === $n ) {
		echo self::card_single( self::data( $ids[0] ) );
	} elseif ( ! $many ) {
		echo '<div class="gwc-panel">';
		foreach ( $ids as $i => $aid ) {
			echo self::card_row( self::data( $aid ), $i + 1 );
		}
		echo '</div>';
	} else {
		echo '<div class="gwc-strip" data-gwc-strip>';
		foreach ( $ids as $aid ) {
			echo self::card_tile( self::data( $aid ) );
		}
		echo '</div>';
	}
	?>
</aside>
<?php
		return ob_get_clean();
	}

	private static function card_single( $d ) {
		ob_start(); ?>
	<article class="gwc-one">
		<a class="gwc-one-cover" href="<?php echo esc_url( $d['link'] ); ?>" tabindex="-1" aria-hidden="true"><?php echo self::cover( $d['id'], 'Cover ' . $d['title'], 'medium_large' ); ?></a>
		<div class="gwc-one-body">
			<?php if ( $d['status'] ) : ?><span class="gwc-status"><i></i><?php echo esc_html( $d['status'] ); ?></span><?php endif; ?>
			<a class="gwc-one-title" href="<?php echo esc_url( $d['link'] ); ?>"><?php echo esc_html( $d['title'] ); ?></a>
			<?php if ( $d['jp'] || $d['en'] ) : ?><div class="gwc-alt"><?php echo esc_html( implode( ' · ', array_filter( array( $d['jp'], $d['en'] ) ) ) ); ?></div><?php endif; ?>
			<div class="gwc-facts">
				<?php if ( $d['rating'] ) : ?><span class="gwc-score">★ <?php echo esc_html( $d['rating'] ); ?>/10</span><?php endif; ?>
				<?php foreach ( array_filter( array( $d['format'], $d['ep'] ? $d['ep'] . ' Episode' : '', $d['season'], $d['studio'] ) ) as $f ) : ?><span class="gwc-fact"><?php echo esc_html( $f ); ?></span><?php endforeach; ?>
			</div>
			<?php if ( $d['synop'] ) : ?><p class="gwc-synop"><?php echo esc_html( $d['synop'] ); ?></p><?php endif; ?>
			<div class="gwc-actions">
				<a class="gwc-btn" href="<?php echo esc_url( $d['link'] ); ?>">Info lengkap anime <?php echo self::arrow(); ?></a>
				<?php if ( $d['trailer'] || $d['stream'] ) : ?>
				<div class="gwc-actions-sub">
					<?php if ( $d['trailer'] ) : ?><a class="gwc-btn-ghost" href="<?php echo esc_url( $d['trailer'] ); ?>"><svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>Trailer</a><?php endif; ?>
					<?php if ( $d['stream'] ) : ?><a class="gwc-btn-ghost" href="<?php echo esc_url( $d['stream']['url'] ); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html( $d['stream']['site'] ); ?> ↗</a><?php endif; ?>
				</div>
				<?php endif; ?>
			</div>
		</div>
	</article>
		<?php
		return ob_get_clean();
	}

	private static function card_row( $d, $num ) {
		$meta = implode( ' · ', array_filter( array( $d['format'], $d['ep'] ? $d['ep'] . ' Episode' : '', $d['season'], $d['studio'] ) ) );
		ob_start(); ?>
		<div class="gwc-row">
			<span class="gwc-num" aria-hidden="true"><?php echo (int) $num; ?></span>
			<a class="gwc-row-cover" href="<?php echo esc_url( $d['link'] ); ?>" tabindex="-1" aria-hidden="true"><?php echo self::cover( $d['id'], 'Cover ' . $d['title'] ); ?></a>
			<div class="gwc-row-body">
				<a class="gwc-row-title" href="<?php echo esc_url( $d['link'] ); ?>"><?php echo esc_html( $d['title'] ); ?></a>
				<div class="gwc-row-meta"><?php if ( $d['rating'] ) : ?><span class="gwc-score">★ <?php echo esc_html( $d['rating'] ); ?></span><?php endif; ?><span><?php echo esc_html( $meta ); ?></span></div>
				<?php if ( $d['synop'] ) : ?><p class="gwc-row-synop"><?php echo esc_html( $d['synop'] ); ?></p><?php endif; ?>
			</div>
			<a class="gwc-row-btn" href="<?php echo esc_url( $d['link'] ); ?>" aria-label="Info <?php echo esc_attr( $d['title'] ); ?>"><span>Info</span><?php echo self::arrow(); ?></a>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function card_tile( $d ) {
		ob_start(); ?>
		<a class="gwc-tile" href="<?php echo esc_url( $d['link'] ); ?>">
			<span class="gwc-tile-cover">
				<?php echo self::cover( $d['id'], 'Cover ' . $d['title'] ); ?>
				<?php if ( $d['fshort'] ) : ?><span class="gwc-tile-fmt"><?php echo esc_html( $d['fshort'] ); ?></span><?php endif; ?>
				<?php if ( $d['rating'] ) : ?><span class="gwc-tile-score">★ <?php echo esc_html( $d['rating'] ); ?></span><?php endif; ?>
			</span>
			<span class="gwc-tile-title"><?php echo esc_html( $d['title'] ); ?></span>
		</a>
		<?php
		return ob_get_clean();
	}

	/** dipertahankan untuk kompatibilitas */
	public static function card( $aid ) {
		return self::card_single( self::data( $aid ) );
	}

	/* ================= widget & shortcode ================= */

	public function register_widget() {
		register_widget( '\PXA\Application\AnimeRelatedWidget' );
	}

	public static function grid( $ids, $cols = 3 ) {
		if ( ! $ids ) {
			return '';
		}
		self::enqueue_css();
		$html = self::inline_css() . '<div class="gwc-grid" style="--gwc-cols:' . max( 1, min( 4, (int) $cols ) ) . '">';
		foreach ( $ids as $aid ) {
			$html .= '<a class="gwc-grid-item" href="' . esc_url( get_permalink( $aid ) ) . '">';
			$html .= '<span class="gwc-grid-cover">' . get_the_post_thumbnail( $aid, 'medium', array( 'loading' => 'lazy', 'alt' => get_the_title( $aid ) ) ) . '</span>';
			$html .= '<span class="gwc-grid-title">' . esc_html( get_the_title( $aid ) ) . '</span></a>';
		}
		return $html . '</div>';
	}

	/** [gwigwi_anime_terkait jumlah="6" kolom="3"] */
	public function shortcode( $atts ) {
		$a = shortcode_atts( array( 'jumlah' => 6, 'kolom' => 3 ), $atts );
		if ( ! is_singular() ) {
			return '';
		}
		return self::grid( self::related_for_widget( get_the_ID(), (int) $a['jumlah'] ), (int) $a['kolom'] );
	}

	/* ================= meta box di artikel ================= */

	public function add_box() {
		add_meta_box( 'autonime_card', 'Kartu Anime', array( $this, 'render_box' ), 'post', 'side', 'default' );
	}

	public function render_box( $post ) {
		wp_nonce_field( 'autonime_card', 'autonime_card_nonce' );
		$raw = self::detect( $post->ID );
		$ex  = self::excluded( $post->ID );
		$cat_ok = self::category_allowed( $post->ID );
		echo '<p><label><input type="checkbox" name="autonime_no_card" value="1" ' . checked( get_post_meta( $post->ID, '_autonime_no_card', true ), '1', false ) . '> Jangan tampilkan kartu anime</label></p>';
		echo '<p style="margin-bottom:4px"><strong>Anime terdeteksi</strong></p>';
		if ( ! $raw['ids'] ) {
			echo '<p class="description">Belum ada. Simpan/perbarui artikel untuk mendeteksi ulang.</p>';
		} else {
			if ( ! $cat_ok ) {
				echo '<p class="description" style="color:#b32d2e">Kategori artikel ini diatur tidak menampilkan kartu otomatis. Hanya anime yang diisi manual yang tampil.</p>';
			}
			echo '<div style="max-height:180px;overflow:auto">';
			foreach ( $raw['ids'] as $aid ) {
				$is_manual = in_array( $aid, $raw['manual'], true );
				echo '<input type="hidden" name="autonime_card_listed[]" value="' . (int) $aid . '">';
				echo '<label style="display:block;margin:2px 0"><input type="checkbox" name="autonime_card_show[]" value="' . (int) $aid . '" ' . checked( ! in_array( $aid, $ex, true ), true, false ) . '> ' . esc_html( get_the_title( $aid ) ) . ( $is_manual ? ' <em>(manual)</em>' : '' ) . '</label>';
			}
			echo '</div><p class="description">Hilangkan centang anime yang sebenarnya tidak dibahas di artikel ini.</p>';
		}
		echo '<p><label for="autonime_simple_link"><strong>Tambah anime manual</strong></label><br><input type="text" id="autonime_simple_link" name="autonime_simple_link" style="width:100%" value="' . esc_attr( get_post_meta( $post->ID, 'simple_link', true ) ) . '" placeholder="Judul anime, pisahkan koma"></p>';
	}

	/* ================= admin ================= */

	public function admin_menu() {
		add_submenu_page( 'view_anime', 'Kartu di Artikel', 'Kartu di Artikel', 'manage_options', self::PAGE_SLUG, array( $this, 'render_admin' ) );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_cards_save' );
		$in = wp_unslash( $_POST );
		update_option( self::OPT, array(
			'enabled'  => empty( $in['enabled'] ) ? 0 : 1,
			'max'      => max( 1, min( 12, (int) ( isset( $in['max'] ) ? $in['max'] : 12 ) ) ),
			'layout_v' => 2,
			'by_title' => empty( $in['by_title'] ) ? 0 : 1,
			'by_tag'   => empty( $in['by_tag'] ) ? 0 : 1,
			'min_len'  => max( 3, min( 30, (int) ( isset( $in['min_len'] ) ? $in['min_len'] : 6 ) ) ),
			'heading'  => sanitize_text_field( isset( $in['heading'] ) ? $in['heading'] : '' ),
			'ignore'   => sanitize_textarea_field( isset( $in['ignore'] ) ? $in['ignore'] : '' ),
			'min_count' => max( 1, min( 10, (int) ( isset( $in['min_count'] ) ? $in['min_count'] : 1 ) ) ),
			'cats_only' => array_map( 'intval', isset( $in['cats_only'] ) ? (array) $in['cats_only'] : array() ),
			'cats_skip' => array_map( 'intval', isset( $in['cats_skip'] ) ? (array) $in['cats_skip'] : array() ),
		) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&saved=1' ) );
		exit;
	}

	public function render_admin() {
		$s = self::settings();
		$sample = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 30, 'fields' => 'ids' ) );
		$hits = array();
		foreach ( $sample as $pid ) {
			$m = self::mentions( $pid );
			if ( $m ) {
				$hits[] = array( $pid, $m );
			}
			if ( count( $hits ) >= 8 ) {
				break;
			}
		}
		?>
		<div class="wrap">
			<h1>Kartu Anime di Artikel</h1>
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Disimpan.</p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="autonime_cards_save">
				<?php wp_nonce_field( 'autonime_cards_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Kartu di akhir artikel</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> Tampilkan kartu anime yang disebut di artikel</label></td></tr>
					<tr><th scope="row"><label for="gwc-heading">Judul blok</label></th><td><input id="gwc-heading" type="text" class="regular-text" name="heading" value="<?php echo esc_attr( $s['heading'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="gwc-max">Maksimal kartu</label></th><td><input id="gwc-max" type="number" min="1" max="12" class="small-text" name="max" value="<?php echo (int) $s['max']; ?>"><p class="description">1 anime = kartu lengkap · 2–3 = daftar bernomor · 4 atau lebih = baris cover yang bisa digeser.</p></td></tr>
					<tr><th scope="row">Cara mendeteksi</th><td>
						<label style="display:block"><input type="checkbox" name="by_title" value="1" <?php checked( $s['by_title'] ); ?>> Judul anime (romaji atau Inggris) disebut di judul/isi artikel</label>
						<label style="display:block"><input type="checkbox" name="by_tag" value="1" <?php checked( $s['by_tag'] ); ?>> Artikel dan anime memakai tag yang sama</label>
						<p class="description">Anime yang diisi manual di kotak "Kartu Anime" (layar edit artikel) selalu diutamakan.</p>
					</td></tr>
					<tr><th scope="row"><label for="gwc-min">Panjang judul minimal</label></th><td><input id="gwc-min" type="number" min="3" max="30" class="small-text" name="min_len" value="<?php echo (int) $s['min_len']; ?>"> huruf<p class="description">Judul yang lebih pendek diabaikan supaya kata umum (mis. "Blue") tidak salah terdeteksi.</p></td></tr>
					<tr><th scope="row"><label for="gwc-mincount">Minimal disebut</label></th><td><input id="gwc-mincount" type="number" min="1" max="10" class="small-text" name="min_count" value="<?php echo (int) $s['min_count']; ?>"> kali di isi artikel<p class="description">Contoh: isi 2 supaya anime yang hanya disebut sekilas satu kali tidak dibuatkan kartu. Kalau judul anime ada di <strong>judul artikel</strong>, selalu dihitung.</p></td></tr>
					<tr><th scope="row">Kategori</th><td>
						<?php $cats = get_categories( array( 'hide_empty' => false ) ); ?>
						<div style="display:flex;gap:32px;flex-wrap:wrap">
							<div><strong>Hanya tampil di kategori</strong><p class="description" style="margin:2px 0 6px">Kosongkan = semua kategori.</p>
								<div style="max-height:220px;overflow:auto;border:1px solid #dcdcde;padding:6px 10px;min-width:220px">
								<?php foreach ( $cats as $c ) : ?><label style="display:block"><input type="checkbox" name="cats_only[]" value="<?php echo (int) $c->term_id; ?>" <?php checked( in_array( (int) $c->term_id, array_map( 'intval', (array) $s['cats_only'] ), true ) ); ?>> <?php echo esc_html( $c->name ); ?></label><?php endforeach; ?>
								</div></div>
							<div><strong>Jangan tampil di kategori</strong><p class="description" style="margin:2px 0 6px">Mis. Gaming, Gadget, Music.</p>
								<div style="max-height:220px;overflow:auto;border:1px solid #dcdcde;padding:6px 10px;min-width:220px">
								<?php foreach ( $cats as $c ) : ?><label style="display:block"><input type="checkbox" name="cats_skip[]" value="<?php echo (int) $c->term_id; ?>" <?php checked( in_array( (int) $c->term_id, array_map( 'intval', (array) $s['cats_skip'] ), true ) ); ?>> <?php echo esc_html( $c->name ); ?></label><?php endforeach; ?>
								</div></div>
						</div>
						<p class="description">Anime yang diisi manual di layar edit artikel tetap tampil walau kategorinya dibatasi.</p>
					</td></tr>
					<tr><th scope="row"><label for="gwc-ignore">Abaikan judul</label></th><td><textarea id="gwc-ignore" class="large-text" rows="4" name="ignore" placeholder="Satu judul per baris"><?php echo esc_textarea( $s['ignore'] ); ?></textarea><p class="description">Judul anime yang sering salah terdeteksi karena mirip kata biasa.</p></td></tr>
				</table>
				<?php submit_button( 'Simpan' ); ?>
			</form>

			<h2>Widget sidebar</h2>
			<p>Di <strong>Appearance → Widgets</strong>, ganti widget "Related Posts By Taxonomy" dengan widget <strong>Autonime: Anime Terkait</strong>. Widget ini menampilkan anime yang disebut di artikel lebih dulu, lalu anime dengan tag yang sama. Bisa juga lewat shortcode <code>[gwigwi_anime_terkait jumlah="6" kolom="3"]</code>.</p>

			<h2>Contoh hasil deteksi (30 artikel terbaru)</h2>
			<?php if ( ! $hits ) : ?><p>Belum ada artikel terbaru yang menyebut anime di database.</p><?php else : ?>
			<table class="widefat striped"><thead><tr><th>Artikel</th><th>Anime terdeteksi</th></tr></thead><tbody>
			<?php foreach ( $hits as $h ) : ?>
				<tr><td><a href="<?php echo esc_url( get_edit_post_link( $h[0] ) ); ?>"><?php echo esc_html( get_the_title( $h[0] ) ); ?></a></td><td><?php echo esc_html( implode( ', ', array_map( 'get_the_title', array_slice( $h[1], 0, 4 ) ) ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<?php endif; ?>
		</div>
		<?php
	}
}

/**
 * Widget sidebar "Autonime: Anime Terkait" (pengganti Related Posts By Taxonomy).
 */
class AnimeRelatedWidget extends \WP_Widget {

	public function __construct() {
		parent::__construct( 'autonime_related', 'Autonime: Anime Terkait', array( 'description' => 'Anime yang disebut di artikel, lalu anime dengan tag yang sama.' ) );
	}

	public function widget( $args, $instance ) {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		$number = ! empty( $instance['number'] ) ? (int) $instance['number'] : 6;
		$cols   = ! empty( $instance['cols'] ) ? (int) $instance['cols'] : 3;
		$ids    = ArticleCards::related_for_widget( get_queried_object_id(), $number );
		if ( ! $ids ) {
			return;
		}
		echo $args['before_widget'];
		if ( ! empty( $instance['title'] ) ) {
			echo $args['before_title'] . esc_html( $instance['title'] ) . $args['after_title'];
		}
		echo ArticleCards::grid( $ids, $cols );
		echo $args['after_widget'];
	}

	public function form( $instance ) {
		$title  = isset( $instance['title'] ) ? $instance['title'] : 'Anime Gwipedia';
		$number = isset( $instance['number'] ) ? (int) $instance['number'] : 6;
		$cols   = isset( $instance['cols'] ) ? (int) $instance['cols'] : 3;
		?>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">Judul:</label>
		<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'number' ) ); ?>">Jumlah anime:</label>
		<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'number' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'number' ) ); ?>" type="number" min="1" max="12" value="<?php echo (int) $number; ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'cols' ) ); ?>">Kolom:</label>
		<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'cols' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'cols' ) ); ?>" type="number" min="1" max="4" value="<?php echo (int) $cols; ?>"></p>
		<?php
	}

	public function update( $new, $old ) {
		return array(
			'title'  => sanitize_text_field( isset( $new['title'] ) ? $new['title'] : '' ),
			'number' => max( 1, min( 12, (int) ( isset( $new['number'] ) ? $new['number'] : 6 ) ) ),
			'cols'   => max( 1, min( 4, (int) ( isset( $new['cols'] ) ? $new['cols'] : 3 ) ) ),
		);
	}
}
