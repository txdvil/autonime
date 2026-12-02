<?php
namespace PXA\Application;

/**
 * Kelengkapan data anime.
 *  1. Peringatan data kosong di layar edit (kotak samping + notice) dan kolom "Data" di daftar anime.
 *  2. Isi data kosong dari AniList (tarik ulang, misalnya skor/episode/trailer yang baru keluar setelah import).
 *  3. Lalu isi sisanya dari MyAnimeList lewat Jikan API.
 * Hanya kolom yang KOSONG yang diisi; data yang sudah ada / sudah Anda edit tidak pernah ditimpa.
 */
class Completeness {

	const OPT       = 'autonime_fill_settings';
	const HOOK      = 'autonime_fill_cron';
	const PAGE_SLUG = 'autonime-kelengkapan';
	const META_TS   = '_autonime_fill_checked';
	const META_MAL  = '_autonime_mal_id';
	const JIKAN     = 'https://api.jikan.moe/v4/anime/';

	private static $months = array( 1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember' );

	public function initialize() {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'admin_notices', array( $this, 'classic_notice' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_notice' ) );
		add_action( 'admin_post_autonime_fill', array( $this, 'handle_fill' ) );
		add_action( 'admin_post_autonime_fill_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_autonime_fill_batch', array( $this, 'handle_batch' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 24 );
		add_action( self::HOOK, array( $this, 'cron' ) );
		add_action( 'init', array( $this, 'ensure_schedule' ) );
		add_action( 'init', array( $this, 'list_columns' ), 20 );
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), array(
			'auto'      => 1, // isi otomatis draft secara terjadwal
			'published' => 0, // ikut cek anime yang sudah terbit
			'jikan'     => 1,
		) );
	}

	/* ================= cek kelengkapan ================= */

	private static function k( $opt, $def ) {
		return AnimeFields::key( $opt, $def );
	}

	private static function tax( $opt, $def ) {
		$t = get_option( $opt );
		return $t ? $t : $def;
	}

	private static function taxes() {
		return array(
			'genre'  => self::tax( 'anime_genre', 'anime_genres' ),
			'format' => self::tax( 'anime_format', 'format' ),
			'season' => self::tax( 'anime_season', 'musim' ),
			'year'   => self::tax( 'anime_year', 'anime_year' ),
			'studio' => self::tax( 'anime_studio', 'studi_animasi' ),
		);
	}

	private static function has_terms( $id, $tax ) {
		if ( ! taxonomy_exists( $tax ) ) {
			return true; // taksonomi tidak terdaftar: jangan dianggap kosong
		}
		$t = get_the_terms( $id, $tax );
		return $t && ! is_wp_error( $t );
	}

	private static function blank( $v ) {
		$v = is_string( $v ) ? trim( wp_strip_all_tags( $v ) ) : $v;
		return '' === $v || null === $v || false === $v || '-' === $v || '0' === (string) $v;
	}

	private static function image_ok( $att_id, $default_opt ) {
		$att_id = (int) $att_id;
		if ( ! $att_id || $att_id === (int) get_option( $default_opt ) ) {
			return false;
		}
		$f = get_attached_file( $att_id );
		return $f && file_exists( $f ) && filesize( $f ) > 0;
	}

	/**
	 * @return array key => [label, level (penting|opsional), ok, catatan]
	 */
	public static function check( $id ) {
		$m  = function ( $opt, $def ) use ( $id ) { return get_post_meta( $id, self::k( $opt, $def ), true ); };
		$tx = self::taxes();
		$sin   = $m( 'sinopsis', 'sinopsis' );
		$date  = (string) $m( 'start_date', 'start_date' );
		$out = array(
			'cover'     => array( 'Cover', 'penting', self::image_ok( get_post_thumbnail_id( $id ), 'd_feature' ), '' ),
			'sinopsis'  => array( 'Sinopsis', 'penting', ! self::blank( $sin ) && ! Translator::looks_english( $sin ), ( ! self::blank( $sin ) && Translator::looks_english( $sin ) ) ? 'masih bahasa Inggris' : '' ),
			'episode'   => array( 'Jumlah episode', 'penting', ! self::blank( $m( 'episode', 'episode' ) ), '' ),
			'tanggal'   => array( 'Tanggal tayang', 'penting', ! self::blank( $date ) && ! preg_match( '/\s0?1$/', $date ), '' ),
			'studio'    => array( 'Studio', 'penting', self::has_terms( $id, $tx['studio'] ), '' ),
			'genre'     => array( 'Genre', 'penting', self::has_terms( $id, $tx['genre'] ), '' ),
			'musim'     => array( 'Format / musim / tahun', 'penting', self::has_terms( $id, $tx['format'] ) && self::has_terms( $id, $tx['season'] ) && self::has_terms( $id, $tx['year'] ), '' ),
			'banner'    => array( 'Banner', 'opsional', self::image_ok( $m( 'banner', 'header' ), 'd_banner' ), '' ),
			'skor'      => array( 'Skor', 'opsional', ! self::blank( $m( 'rating', 'rating' ) ), '' ),
			'sutradara' => array( 'Sutradara', 'opsional', ! self::blank( $m( 'sutradara', 'sutradara' ) ), '' ),
			'trailer'   => array( 'Trailer', 'opsional', ! self::blank( $m( 'video_trailer', 'video_trailer' ) ), '' ),
			'streaming' => array( 'Link resmi & streaming', 'opsional', ! self::blank( $m( 'streaming', 'streaming' ) ), '' ),
			'judul'     => array( 'Judul Jepang / Inggris', 'opsional', ! self::blank( $m( 'japanese', 'japanese' ) ) && ! self::blank( $m( 'english', 'english' ) ), '' ),
			'karakter'  => array( 'Karakter & pengisi suara', 'opsional', false !== strpos( (string) $m( 'character', 'karakter' ), '<h3' ), '' ),
			'staf'      => array( 'Staf', 'opsional', false !== strpos( (string) $m( 'staff', 'staff' ), '<strong' ), '' ),
			'copyright' => array( 'Copyright', 'opsional', ! self::blank( get_post_meta( $id, 'copyright', true ) ), 'diisi manual' ),
		);
		return $out;
	}

	public static function summary( $id ) {
		$c = self::check( $id );
		$ok = 0; $miss_p = array(); $miss_o = array();
		foreach ( $c as $key => $f ) {
			if ( $f[2] ) {
				$ok++;
			} elseif ( 'penting' === $f[1] ) {
				$miss_p[ $key ] = $f[0] . ( $f[3] ? ' (' . $f[3] . ')' : '' );
			} else {
				$miss_o[ $key ] = $f[0];
			}
		}
		return array( 'ok' => $ok, 'total' => count( $c ), 'penting' => $miss_p, 'opsional' => $miss_o );
	}

	/* ================= isi data kosong ================= */

	private static function set_meta( $id, $opt, $def, $val ) {
		update_post_meta( $id, self::k( $opt, $def ), $val );
	}

	private static function add_term( $id, $tax, $name ) {
		$name = trim( (string) $name );
		if ( '' === $name || ! taxonomy_exists( $tax ) ) {
			return false;
		}
		$slug = sanitize_title( $name );
		$t = get_term_by( 'slug', $slug, $tax );
		if ( ! $t ) {
			$t = get_term_by( 'name', $name, $tax );
		}
		if ( ! $t ) {
			$r = wp_insert_term( $name, $tax, array( 'slug' => $slug ) );
			if ( is_wp_error( $r ) ) {
				return false;
			}
			$tid = (int) $r['term_id'];
		} else {
			$tid = (int) $t->term_id;
		}
		wp_set_object_terms( $id, array( $tid ), $tax, true );
		return true;
	}

	/** Unduh gambar ke Media Library (gagal → tidak ada file kosong yang disimpan) */
	private static function sideload( $url, $id, $type ) {
		if ( ! $url ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
		if ( ! filesize( $tmp ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		$ext = pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION );
		$ext = $ext ? strtolower( $ext ) : 'jpg';
		$name = ( 'cover' === $type ? 'cover-' : 'banner-' ) . sanitize_title( get_the_title( $id ) ) . '.' . $ext;
		$att = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), $id, ( 'cover' === $type ? 'Cover ' : 'Banner ' ) . get_the_title( $id ) );
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		if ( 'cover' === $type ) {
			set_post_thumbnail( $id, $att );
		} else {
			$key = self::k( 'banner', 'header' );
			update_post_meta( $id, $key, $att );
			update_post_meta( $id, '_pods_' . $key, array( $att ) );
		}
		return $att;
	}

	private static function staff_html( $pairs ) {
		$h = '';
		foreach ( $pairs as $p ) {
			$h .= '<div><strong>' . esc_html( $p[0] ) . '</strong><span class="sepa_rator"> : </span><span>' . esc_html( $p[1] ) . '</span></div>';
		}
		return $h ? '<div class="staff_anime">' . $h . '</div>' : '';
	}

	private static function chars_html( $chars ) {
		$h = '';
		foreach ( $chars as $c ) {
			$h .= '<div><h3>' . esc_html( $c['seiyuu'] ) . ' <span class="sepa_rator">sebagai</span> <span class="seiyuu">' . esc_html( $c['name'] ) . '</span></h3></br><img src="' . esc_url( $c['image'] ) . '" alt="' . esc_attr( $c['name'] ) . '"/></div>';
		}
		return $h ? '<div class="character_anime">' . $h . '</div>' : '';
	}

	private static function date_label( $y, $mo, $d ) {
		if ( ! $y || ! $mo || ! isset( self::$months[ (int) $mo ] ) ) {
			return '';
		}
		return ( $d ? (int) $d . ' ' : '' ) . self::$months[ (int) $mo ] . ' ' . (int) $y;
	}

	/**
	 * Isi kolom kosong anime $id. Hanya kolom yang kosong yang diisi.
	 * @return array [ 'filled' => [label => sumber], 'notes' => [pesan] ]
	 */
	public static function fill( $id, $use_jikan = null ) {
		$use_jikan = null === $use_jikan ? (bool) self::settings()['jikan'] : $use_jikan;
		$filled = array();
		$notes  = array();
		$tx     = self::taxes();
		$c      = self::check( $id );
		$need   = function ( $key ) use ( &$c ) { return isset( $c[ $key ] ) && ! $c[ $key ][2]; };
		$mark   = function ( $key, $src ) use ( &$c, &$filled ) { $filled[ $c[ $key ][0] ] = $src; $c[ $key ][2] = true; };
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 );
		}

		/* ---------- 2. AniList ---------- */
		$aid = (int) get_post_meta( $id, 'animeID', true );
		$mal = (int) get_post_meta( $id, self::META_MAL, true );
		if ( $aid ) {
			$d = Anilist::get_import_data( $aid );
			if ( ! $d ) {
				$notes[] = 'AniList: ' . ( Anilist::$last_error ? Anilist::$last_error : 'tidak ada data' );
			} else {
				if ( ! empty( $d['idMal'] ) ) {
					$mal = (int) $d['idMal'];
					update_post_meta( $id, self::META_MAL, $mal );
				}
				$src = 'AniList';
				if ( $need( 'cover' ) && self::sideload( $d['imageCover'], $id, 'cover' ) ) { $mark( 'cover', $src ); }
				if ( $need( 'banner' ) && self::sideload( $d['imageBanner'], $id, 'banner' ) ) { $mark( 'banner', $src ); }
				if ( $need( 'episode' ) && ! self::blank( $d['episode'] ) ) { self::set_meta( $id, 'episode', 'episode', $d['episode'] ); $mark( 'episode', $src ); }
				if ( $need( 'tanggal' ) && ! preg_match( '/\s0?1$/', $d['startDate'] ) ) { self::set_meta( $id, 'start_date', 'start_date', $d['startDate'] ); $mark( 'tanggal', $src ); }
				if ( $need( 'skor' ) && (int) $d['rating'] > 0 ) { self::set_meta( $id, 'rating', 'rating', $d['rating'] ); $mark( 'skor', $src ); }
				if ( $need( 'sutradara' ) && ! self::blank( $d['sutradara'] ) ) { self::set_meta( $id, 'sutradara', 'sutradara', $d['sutradara'] ); $mark( 'sutradara', $src ); }
				if ( $need( 'trailer' ) && $d['trailer'] ) { self::set_meta( $id, 'video_trailer', 'video_trailer', $d['trailer'] ); $mark( 'trailer', $src ); }
				if ( $need( 'streaming' ) && $d['eksternal_link'] ) {
					$lines = array();
					foreach ( $d['eksternal_link'] as $l ) { $lines[] = $l['site'] . '|' . $l['url']; }
					self::set_meta( $id, 'streaming', 'streaming', implode( ',', $lines ) );
					$mark( 'streaming', $src );
				}
				if ( $need( 'judul' ) ) {
					$any = false;
					if ( self::blank( get_post_meta( $id, self::k( 'japanese', 'japanese' ), true ) ) && $d['native'] ) { self::set_meta( $id, 'japanese', 'japanese', $d['native'] ); $any = true; }
					if ( self::blank( get_post_meta( $id, self::k( 'english', 'english' ), true ) ) && $d['english'] ) { self::set_meta( $id, 'english', 'english', $d['english'] ); $any = true; }
					if ( $any ) { $mark( 'judul', $src ); }
				}
				if ( $need( 'studio' ) && $d['studio'] && self::add_term( $id, $tx['studio'], $d['studio'] ) ) { $mark( 'studio', $src ); }
				if ( $need( 'genre' ) && $d['genres'] ) {
					foreach ( explode( ',', $d['genres'] ) as $g ) { self::add_term( $id, $tx['genre'], $g ); }
					$mark( 'genre', $src );
				}
				if ( $need( 'musim' ) ) {
					if ( ! self::has_terms( $id, $tx['format'] ) ) { self::add_term( $id, $tx['format'], $d['format'] ); }
					if ( $d['year'] ) {
						if ( ! self::has_terms( $id, $tx['season'] ) ) { self::add_term( $id, $tx['season'], $d['season'] ); }
						if ( ! self::has_terms( $id, $tx['year'] ) ) { self::add_term( $id, $tx['year'], $d['year'] ); }
					}
					if ( self::has_terms( $id, $tx['format'] ) && self::has_terms( $id, $tx['season'] ) && self::has_terms( $id, $tx['year'] ) ) { $mark( 'musim', $src ); }
				}
				if ( $need( 'karakter' ) && $d['character'] ) {
					$h = self::chars_html( $d['character'] );
					if ( $h ) { self::set_meta( $id, 'character', 'karakter', $h ); $mark( 'karakter', $src ); }
				}
				if ( $need( 'staf' ) && $d['staff'] ) {
					$pairs = array();
					foreach ( explode( '|', $d['staff'] ) as $s ) { $e = explode( ':', $s, 2 ); $pairs[] = array( $e[0], isset( $e[1] ) ? $e[1] : '' ); }
					$h = self::staff_html( $pairs );
					if ( $h ) { self::set_meta( $id, 'staff', 'staff', $h ); $mark( 'staf', $src ); }
				}
				if ( $need( 'sinopsis' ) ) {
					$cur = get_post_meta( $id, self::k( 'sinopsis', 'sinopsis' ), true );
					$txt = self::blank( $cur ) ? (string) $d['sinopsis'] : $cur;
					if ( ! self::blank( $txt ) ) {
						$tr = self::translate_note( $txt, $notes );
						if ( ! self::blank( $tr ) && ( self::blank( $cur ) || $tr !== $cur ) ) {
							self::set_meta( $id, 'sinopsis', 'sinopsis', $tr );
							if ( ! Translator::looks_english( $tr ) ) { $mark( 'sinopsis', self::blank( $cur ) ? $src : 'terjemahan' ); }
							else { $filled['Sinopsis (bahasa Inggris, belum diterjemahkan)'] = $src; }
						}
					}
				}
			}
		} else {
			$notes[] = 'Anime ini tidak punya ID AniList, jadi tidak bisa ditarik ulang.';
		}

		// sinopsis sudah ada tapi masih bahasa Inggris, dan belum sempat diterjemahkan lewat jalur AniList
		$cur_sin = get_post_meta( $id, self::k( 'sinopsis', 'sinopsis' ), true );
		if ( $need( 'sinopsis' ) && ! self::blank( $cur_sin ) && Translator::looks_english( $cur_sin ) && ! preg_grep( '/^(Sinopsis|Terjemahan)/', $notes ) ) {
			$tr = self::translate_note( $cur_sin, $notes );
			if ( $tr !== $cur_sin && ! Translator::looks_english( $tr ) ) {
				self::set_meta( $id, 'sinopsis', 'sinopsis', $tr );
				$mark( 'sinopsis', 'terjemahan' );
			}
		}

		/* ---------- 3. MyAnimeList (Jikan) ---------- */
		$left = array_filter( $c, function ( $f, $k ) { return ! $f[2] && 'copyright' !== $k; }, ARRAY_FILTER_USE_BOTH );
		if ( $use_jikan && $left ) {
			if ( ! $mal ) {
				$notes[] = 'MyAnimeList: anime ini tidak punya ID MAL di AniList.';
			} else {
				$r = self::jikan_get( $mal );
				$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
				$j = 200 === $code ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
				if ( empty( $j['data'] ) ) {
					if ( is_wp_error( $r ) ) {
						$notes[] = 'MyAnimeList (Jikan) sedang tidak bisa dihubungi (' . $r->get_error_message() . '). Data dari AniList tetap diisi. Jadwal otomatis akan mencoba lagi nanti, atau klik Isi otomatis lagi beberapa saat lagi.';
					} elseif ( 429 === $code ) {
						$notes[] = 'MyAnimeList (Jikan): batas request tercapai, coba lagi sebentar.';
					} elseif ( 404 === $code ) {
						$notes[] = 'MyAnimeList: anime dengan ID MAL ' . $mal . ' tidak ditemukan.';
					} else {
						$notes[] = 'MyAnimeList (Jikan) sedang bermasalah (HTTP ' . $code . '), coba lagi nanti.';
					}
				} else {
					$a = $j['data'];
					$src = 'MyAnimeList';
					if ( $need( 'cover' ) && ! empty( $a['images']['jpg']['large_image_url'] ) && self::sideload( $a['images']['jpg']['large_image_url'], $id, 'cover' ) ) { $mark( 'cover', $src ); }
					if ( $need( 'episode' ) && ! empty( $a['episodes'] ) ) { self::set_meta( $id, 'episode', 'episode', (int) $a['episodes'] ); $mark( 'episode', $src ); }
					if ( $need( 'skor' ) && ! empty( $a['score'] ) ) { self::set_meta( $id, 'rating', 'rating', round( (float) $a['score'] ) ); $mark( 'skor', $src ); }
					if ( $need( 'tanggal' ) && ! empty( $a['aired']['prop']['from'] ) ) {
						$f = $a['aired']['prop']['from'];
						$lbl = self::date_label( $f['year'], $f['month'], $f['day'] );
						if ( $lbl ) { self::set_meta( $id, 'start_date', 'start_date', $lbl ); $mark( 'tanggal', $src ); }
					}
					if ( $need( 'trailer' ) && ! empty( $a['trailer']['youtube_id'] ) ) { self::set_meta( $id, 'video_trailer', 'video_trailer', 'https://www.youtube.com/embed/' . $a['trailer']['youtube_id'] ); $mark( 'trailer', $src ); }
					if ( $need( 'studio' ) && ! empty( $a['studios'][0]['name'] ) && self::add_term( $id, $tx['studio'], $a['studios'][0]['name'] ) ) { $mark( 'studio', $src ); }
					if ( $need( 'genre' ) && ! empty( $a['genres'] ) ) {
						foreach ( $a['genres'] as $g ) { self::add_term( $id, $tx['genre'], $g['name'] ); }
						$mark( 'genre', $src );
					}
					if ( $need( 'sutradara' ) && ! empty( $a['staff'] ) ) {
						foreach ( (array) $a['staff'] as $st ) {
							if ( in_array( 'Director', (array) $st['positions'], true ) ) {
								$n = explode( ', ', $st['person']['name'] );
								self::set_meta( $id, 'sutradara', 'sutradara', count( $n ) > 1 ? $n[0] . ' ' . $n[1] : $n[0] );
								$mark( 'sutradara', $src );
								break;
							}
						}
					}
					if ( $need( 'streaming' ) ) {
						$lines = array();
						foreach ( array_merge( (array) ( isset( $a['external'] ) ? $a['external'] : array() ), (array) ( isset( $a['streaming'] ) ? $a['streaming'] : array() ) ) as $l ) {
							if ( ! empty( $l['url'] ) && ! empty( $l['name'] ) && false === stripos( $l['name'], 'wikipedia' ) && false === stripos( $l['url'], 'myanimelist' ) ) {
								$lines[] = ( 'Official Site' === $l['name'] ? 'Official Site' : $l['name'] ) . '|' . $l['url'];
							}
						}
						if ( $lines ) { self::set_meta( $id, 'streaming', 'streaming', implode( ',', $lines ) ); $mark( 'streaming', $src ); }
					}
					if ( $need( 'judul' ) ) {
						$any = false;
						if ( self::blank( get_post_meta( $id, self::k( 'japanese', 'japanese' ), true ) ) && ! empty( $a['title_japanese'] ) ) { self::set_meta( $id, 'japanese', 'japanese', $a['title_japanese'] ); $any = true; }
						if ( self::blank( get_post_meta( $id, self::k( 'english', 'english' ), true ) ) && ! empty( $a['title_english'] ) ) { self::set_meta( $id, 'english', 'english', $a['title_english'] ); $any = true; }
						if ( $any ) { $mark( 'judul', $src ); }
					}
					if ( $need( 'musim' ) ) {
						$fm = array( 'TV' => 'TV Show', 'Movie' => 'Movie', 'ONA' => 'ONA', 'OVA' => 'OVA', 'Special' => 'Special', 'TV Special' => 'Special', 'Music' => 'Music' );
						$sm = array( 'spring' => 'Musim Semi', 'summer' => 'Musim Panas', 'fall' => 'Musim Gugur', 'winter' => 'Musim Dingin' );
						if ( ! self::has_terms( $id, $tx['format'] ) && ! empty( $a['type'] ) && isset( $fm[ $a['type'] ] ) ) { self::add_term( $id, $tx['format'], $fm[ $a['type'] ] ); }
						if ( ! self::has_terms( $id, $tx['season'] ) && ! empty( $a['season'] ) && isset( $sm[ $a['season'] ] ) ) { self::add_term( $id, $tx['season'], $sm[ $a['season'] ] ); }
						if ( ! self::has_terms( $id, $tx['year'] ) && ! empty( $a['year'] ) ) { self::add_term( $id, $tx['year'], $a['year'] ); }
						if ( self::has_terms( $id, $tx['format'] ) && self::has_terms( $id, $tx['season'] ) && self::has_terms( $id, $tx['year'] ) ) { $mark( 'musim', $src ); }
					}
					if ( $need( 'sinopsis' ) && self::blank( get_post_meta( $id, self::k( 'sinopsis', 'sinopsis' ), true ) ) && ! empty( $a['synopsis'] ) ) {
						$tr = self::translate_note( $a['synopsis'], $notes );
						self::set_meta( $id, 'sinopsis', 'sinopsis', $tr );
						if ( ! Translator::looks_english( $tr ) ) { $mark( 'sinopsis', $src ); }
						else { $filled['Sinopsis (bahasa Inggris, belum diterjemahkan)'] = $src; }
					}
				}
			}
		}

		update_post_meta( $id, self::META_TS, time() );
		clean_post_cache( $id );
		return array( 'filled' => $filled, 'notes' => $notes );
	}

	/** Jikan: paksa IPv4 (rute IPv6 VPS sering bermasalah), connect timeout lebih longgar, 1× ulang */
	private static function jikan_get( $mal ) {
		$force_v4 = function ( $h, $args, $url ) {
			if ( false !== strpos( $url, 'api.jikan.moe' ) && defined( 'CURL_IPRESOLVE_V4' ) ) {
				curl_setopt( $h, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 );
				curl_setopt( $h, CURLOPT_CONNECTTIMEOUT, 20 );
			}
		};
		add_action( 'http_api_curl', $force_v4, 10, 3 );
		$args = array( 'timeout' => 30, 'headers' => array( 'Accept' => 'application/json' ), 'user-agent' => 'Autonime/' . PXA_VERSION . '; ' . home_url() );
		$r = wp_remote_get( self::JIKAN . (int) $mal . '/full', $args );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( is_wp_error( $r ) || 429 === $code || $code >= 500 ) {
			sleep( 2 );
			$r = wp_remote_get( self::JIKAN . (int) $mal . '/full', $args );
		}
		remove_action( 'http_api_curl', $force_v4, 10 );
		return $r;
	}

	/** Terjemahkan sinopsis; kalau gagal, catat alasannya */
	private static function translate_note( $text, &$notes ) {
		if ( ! Translator::can_translate() ) {
			$notes[] = 'Sinopsis masih bahasa Inggris karena terjemahan belum diatur. Isi API key di Anime API → Terjemahan.';
			return $text;
		}
		$tr = Translator::synopsis( $text );
		if ( $tr === $text || Translator::looks_english( $tr ) ) {
			$notes[] = 'Terjemahan sinopsis gagal' . ( Translator::$last_error ? ': ' . Translator::$last_error : '' ) . '. Coba lagi, atau cek Anime API → Terjemahan → Tes terjemahan.';
		}
		return $tr;
	}

	/* ================= layar edit ================= */

	public function add_box() {
		add_meta_box( 'autonime_completeness', 'Kelengkapan Data', array( $this, 'render_box' ), ContentTypes::post_type(), 'side', 'high' );
	}

	private static function fill_url( $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=autonime_fill&post=' . (int) $id ), 'autonime_fill_' . (int) $id );
	}

	public function render_box( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>Simpan dulu untuk mengecek kelengkapan data.</p>';
			return;
		}
		$s   = self::summary( $post->ID );
		$pct = round( $s['ok'] / max( 1, $s['total'] ) * 100 );
		$col = $s['penting'] ? '#d63638' : ( $s['opsional'] ? '#dba617' : '#00a32a' );
		echo '<p style="margin:0 0 6px"><strong style="font-size:15px;color:' . esc_attr( $col ) . '">' . (int) $s['ok'] . '/' . (int) $s['total'] . '</strong> data terisi</p>';
		echo '<div style="height:6px;background:#f0f0f1;border-radius:3px;overflow:hidden;margin-bottom:10px"><div style="height:100%;width:' . (int) $pct . '%;background:' . esc_attr( $col ) . '"></div></div>';
		if ( $s['penting'] ) {
			echo '<p style="margin:0 0 4px;color:#d63638"><strong>⚠ Penting, masih kosong:</strong></p><ul style="margin:0 0 10px 16px;list-style:disc">';
			foreach ( $s['penting'] as $l ) { echo '<li>' . esc_html( $l ) . '</li>'; }
			echo '</ul>';
		}
		if ( $s['opsional'] ) {
			echo '<p style="margin:0 0 4px;color:#646970">Opsional, masih kosong:</p><p style="margin:0 0 10px;color:#646970">' . esc_html( implode( ', ', $s['opsional'] ) ) . '</p>';
		}
		if ( ! $s['penting'] && ! $s['opsional'] ) {
			echo '<p style="color:#00a32a">Semua data lengkap.</p>';
			return;
		}
		$fillable = array_diff( array_keys( $s['penting'] + $s['opsional'] ), array( 'copyright' ) );
		if ( $fillable ) {
			echo '<p><a class="button button-primary" href="' . esc_url( self::fill_url( $post->ID ) ) . '">Isi data kosong otomatis</a></p>';
			echo '<p class="description">Dari AniList, lalu MyAnimeList. Hanya kolom kosong yang diisi. Simpan perubahan Anda dulu, karena halaman akan dimuat ulang.</p>';
		}
		$ts = (int) get_post_meta( $post->ID, self::META_TS, true );
		if ( $ts ) {
			echo '<p class="description">Terakhir dicek: ' . esc_html( human_time_diff( $ts ) ) . ' lalu.</p>';
		}
	}

	private static function is_anime_edit_screen() {
		$sc = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $sc && 'post' === $sc->base && ContentTypes::post_type() === $sc->post_type;
	}

	private static function notice_data() {
		global $post;
		if ( ! $post || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			return null;
		}
		$s = self::summary( $post->ID );
		$res = get_transient( 'autonime_fill_result_' . get_current_user_id() );
		if ( $res ) {
			delete_transient( 'autonime_fill_result_' . get_current_user_id() );
		}
		$msgs = array();
		if ( $res && (int) $res['post'] === (int) $post->ID ) {
			$parts = array();
			foreach ( $res['filled'] as $label => $src ) { $parts[] = $label . ' (' . $src . ')'; }
			$msgs[] = array( 'success', $parts ? 'Data diisi otomatis: ' . implode( ', ', $parts ) . '.' : 'Tidak ada data baru yang bisa diisi dari AniList/MyAnimeList.' );
			foreach ( $res['notes'] as $n ) { $msgs[] = array( 'info', $n ); }
		}
		if ( 'publish' !== $post->post_status && $s['penting'] ) {
			$msgs[] = array( 'warning', 'Data penting anime ini masih kosong: ' . implode( ', ', $s['penting'] ) . '. Periksa sebelum publish.' );
		}
		return array( 'msgs' => $msgs, 'url' => self::fill_url( $post->ID ), 'can_fill' => 'publish' !== $post->post_status && $s['penting'] );
	}

	public function classic_notice() {
		if ( ! self::is_anime_edit_screen() || ( function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post( get_post() ) ) ) {
			return;
		}
		$d = self::notice_data();
		if ( ! $d ) {
			return;
		}
		foreach ( $d['msgs'] as $m ) {
			$link = ( 'warning' === $m[0] && $d['can_fill'] ) ? ' <a href="' . esc_url( $d['url'] ) . '">Isi otomatis</a>' : '';
			echo '<div class="notice notice-' . esc_attr( $m[0] ) . ' is-dismissible"><p>' . esc_html( $m[1] ) . $link . '</p></div>';
		}
	}

	public function block_notice() {
		if ( ! self::is_anime_edit_screen() ) {
			return;
		}
		$d = self::notice_data();
		if ( ! $d || ! $d['msgs'] ) {
			return;
		}
		$js = '(function(){var d=' . wp_json_encode( $d ) . ';wp.domReady(function(){var n=wp.data.dispatch("core/notices");d.msgs.forEach(function(m){var opt={isDismissible:true};if(m[0]==="warning"&&d.can_fill){opt.actions=[{label:"Isi otomatis",url:d.url}];}n.createNotice(m[0],m[1],opt);});});})();';
		wp_register_script( 'autonime-fill-notice', false, array( 'wp-data', 'wp-notices', 'wp-dom-ready' ), PXA_VERSION, true );
		wp_enqueue_script( 'autonime-fill-notice' );
		wp_add_inline_script( 'autonime-fill-notice', $js );
	}

	public function handle_fill() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_fill_' . $id );
		$r = self::fill( $id );
		set_transient( 'autonime_fill_result_' . get_current_user_id(), array( 'post' => $id ) + $r, 120 );
		$back = wp_get_referer();
		wp_safe_redirect( $back && false === strpos( $back, 'admin-post.php' ) ? $back : get_edit_post_link( $id, 'url' ) );
		exit;
	}

	/* ================= kolom "Data" di daftar anime ================= */

	public function list_columns() {
		$pt = ContentTypes::post_type();
		add_filter( 'manage_' . $pt . '_posts_columns', function ( $cols ) {
			$cols['autonime_data'] = 'Data';
			return $cols;
		} );
		add_action( 'manage_' . $pt . '_posts_custom_column', function ( $col, $id ) {
			if ( 'autonime_data' !== $col ) {
				return;
			}
			$s = self::summary( $id );
			$col = $s['penting'] ? '#d63638' : ( $s['opsional'] ? '#996800' : '#00a32a' );
			$tip = $s['penting'] ? 'Kosong: ' . implode( ', ', $s['penting'] ) : ( $s['opsional'] ? 'Opsional kosong: ' . implode( ', ', $s['opsional'] ) : 'Lengkap' );
			echo '<span title="' . esc_attr( $tip ) . '" style="color:' . esc_attr( $col ) . ';font-weight:600">' . ( $s['penting'] ? '⚠ ' : '' ) . (int) $s['ok'] . '/' . (int) $s['total'] . '</span>';
			if ( $s['penting'] ) {
				echo '<br><small style="color:#d63638">' . esc_html( implode( ', ', array_slice( $s['penting'], 0, 3 ) ) ) . ( count( $s['penting'] ) > 3 ? ', …' : '' ) . '</small>';
			}
		}, 10, 2 );
	}

	/* ================= jadwal & halaman ringkasan ================= */

	public function ensure_schedule() {
		$next = wp_next_scheduled( self::HOOK );
		if ( self::settings()['auto'] && ! $next ) {
			wp_schedule_event( time() + 15 * MINUTE_IN_SECONDS, 'twicedaily', self::HOOK );
		} elseif ( ! self::settings()['auto'] && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/** Anime yang datanya belum lengkap, yang paling lama tidak dicek lebih dulu */
	public static function candidates( $limit, $min_age = DAY_IN_SECONDS ) {
		$s = self::settings();
		$status = $s['published'] ? array( 'draft', 'pending', 'future', 'publish' ) : array( 'draft', 'pending', 'future' );
		$ids = get_posts( array(
			'post_type'      => ContentTypes::post_type(),
			'post_status'    => $status,
			'posts_per_page' => 300,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		) );
		$out = array();
		foreach ( $ids as $id ) {
			$ts = (int) get_post_meta( $id, self::META_TS, true );
			if ( $min_age && $ts && time() - $ts < $min_age ) {
				continue;
			}
			$sum = self::summary( $id );
			$miss = array_diff( array_keys( $sum['penting'] + $sum['opsional'] ), array( 'copyright' ) );
			if ( $miss ) {
				$out[ $id ] = $ts;
			}
		}
		asort( $out );
		return array_slice( array_keys( $out ), 0, $limit );
	}

	public static function run_batch( $limit, $min_age = DAY_IN_SECONDS ) {
		$done = 0; $fields = 0;
		foreach ( self::candidates( $limit, $min_age ) as $id ) {
			$r = self::fill( $id );
			$done++;
			$fields += count( $r['filled'] );
			sleep( 1 ); // jaga batas request Jikan (3/detik) & AniList
		}
		$log = array( 'time' => time(), 'anime' => $done, 'fields' => $fields );
		update_option( 'autonime_fill_last', $log, false );
		return $log;
	}

	public function cron() {
		if ( self::settings()['auto'] ) {
			self::run_batch( 10 );
		}
	}

	public function admin_menu() {
		add_submenu_page( 'view_anime', 'Kelengkapan Data', 'Kelengkapan Data', 'edit_posts', self::PAGE_SLUG, array( $this, 'render_page' ) );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_fill_save' );
		update_option( self::OPT, array(
			'auto'      => empty( $_POST['auto'] ) ? 0 : 1,
			'published' => empty( $_POST['published'] ) ? 0 : 1,
			'jikan'     => empty( $_POST['jikan'] ) ? 0 : 1,
		) );
		$this->ensure_schedule();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&saved=1' ) );
		exit;
	}

	public function handle_batch() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_fill_batch' );
		$r = self::run_batch( 5, 0 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&ran=' . (int) $r['anime'] . '&fields=' . (int) $r['fields'] ) );
		exit;
	}

	public function render_page() {
		$s = self::settings();
		echo '<div class="wrap"><h1>Kelengkapan Data Anime</h1>';
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Pengaturan disimpan.</p></div>';
		}
		if ( isset( $_GET['ran'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . (int) $_GET['ran'] . ' anime dicek, ' . (int) $_GET['fields'] . ' kolom terisi.</p></div>';
		}
		echo '<p>Data kosong diisi dari <strong>AniList</strong> (tarik ulang, misalnya skor, episode, dan trailer yang baru keluar setelah import), lalu dari <strong>MyAnimeList</strong> lewat Jikan API. Hanya kolom yang kosong yang diisi, jadi data yang sudah Anda edit tidak pernah ditimpa.</p>';

		if ( current_user_can( 'manage_options' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="background:#fff;border:1px solid #dcdcde;padding:12px 16px;max-width:760px">';
			wp_nonce_field( 'autonime_fill_save' );
			echo '<input type="hidden" name="action" value="autonime_fill_save">';
			echo '<p><label><input type="checkbox" name="auto" value="1" ' . checked( $s['auto'], 1, false ) . '> Isi otomatis secara terjadwal (2× sehari, 10 anime per jalan; tiap anime dicek ulang paling cepat sehari sekali)</label></p>';
			echo '<p><label><input type="checkbox" name="published" value="1" ' . checked( $s['published'], 1, false ) . '> Termasuk anime yang sudah terbit (default: hanya draft)</label></p>';
			echo '<p><label><input type="checkbox" name="jikan" value="1" ' . checked( $s['jikan'], 1, false ) . '> Pakai MyAnimeList (Jikan) untuk data yang tidak ada di AniList</label></p>';
			$last = get_option( 'autonime_fill_last' );
			if ( $last ) {
				echo '<p class="description">Jalan terakhir: ' . esc_html( human_time_diff( $last['time'] ) ) . ' lalu, ' . (int) $last['anime'] . ' anime dicek, ' . (int) $last['fields'] . ' kolom terisi.</p>';
			}
			submit_button( 'Simpan', 'secondary', 'submit', false );
			echo '</form>';
		}

		$status = $s['published'] ? array( 'draft', 'pending', 'future', 'publish' ) : array( 'draft', 'pending', 'future' );
		$ids = get_posts( array( 'post_type' => ContentTypes::post_type(), 'post_status' => $status, 'posts_per_page' => 200, 'fields' => 'ids', 'no_found_rows' => true ) );
		$rows = array();
		foreach ( $ids as $id ) {
			$sum = self::summary( $id );
			if ( $sum['penting'] || $sum['opsional'] ) {
				$rows[ $id ] = $sum;
			}
		}
		uasort( $rows, function ( $a, $b ) { return count( $b['penting'] ) - count( $a['penting'] ) ?: $a['ok'] - $b['ok']; } );

		echo '<h2 style="margin-top:24px">' . ( $s['published'] ? 'Anime' : 'Draft anime' ) . ' yang datanya belum lengkap (' . count( $rows ) . ')</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 10px">';
		wp_nonce_field( 'autonime_fill_batch' );
		echo '<input type="hidden" name="action" value="autonime_fill_batch">';
		submit_button( 'Isi 5 anime sekarang', 'primary', 'submit', false );
		echo ' <span class="description">Sekitar 10–40 detik, tergantung banyaknya gambar dan sinopsis yang diterjemahkan.</span></form>';
		if ( ! $rows ) {
			echo '<p>Semua data lengkap.</p></div>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Anime</th><th>Status</th><th>Data</th><th>Penting, masih kosong</th><th>Opsional, masih kosong</th><th></th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, 100, true ) as $id => $sum ) {
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '"><strong>' . esc_html( get_the_title( $id ) ) . '</strong></a></td>';
			echo '<td>' . esc_html( get_post_status( $id ) ) . '</td>';
			echo '<td style="color:' . ( $sum['penting'] ? '#d63638' : '#996800' ) . ';font-weight:600">' . (int) $sum['ok'] . '/' . (int) $sum['total'] . '</td>';
			echo '<td style="color:#d63638">' . esc_html( implode( ', ', $sum['penting'] ) ) . '</td>';
			echo '<td style="color:#646970">' . esc_html( implode( ', ', $sum['opsional'] ) ) . '</td>';
			echo '<td><a class="button button-small" href="' . esc_url( self::fill_url( $id ) ) . '">Isi otomatis</a></td></tr>';
		}
		echo '</tbody></table>';
		if ( count( $rows ) > 100 ) {
			echo '<p class="description">Menampilkan 100 dari ' . count( $rows ) . '.</p>';
		}
		echo '</div>';
	}
}
