<?php
namespace PXA\Application;

/**
 * Kartu anime yang disisipkan sendiri di tengah artikel.
 *
 * Cara menyisipkan:
 *  - Editor blok (Gutenberg): blok "Kartu Anime" dengan kotak pencarian.
 *  - Editor klasik / widget Text Editor Elementor: tombol "Sisipkan Anime" di samping "Add Media".
 *  - Manual: shortcode [anime_card id="123"] atau [anime_card id="123,456" judul="Anime Musim Ini"].
 *
 * Shortcode/blok tidak langsung mengeluarkan HTML kartu, tapi penanda teks pendek.
 * Penanda itu diganti dengan kartu di akhir rantai filter the_content, supaya kartu
 * tidak dibuang tema/plugin yang mengolah ulang isi artikel (masalah yang sama seperti kartu akhir artikel).
 */
class InlineCards {

	const SHORTCODE = 'anime_card';
	const BLOCK     = 'autonime/anime-card';
	const TOKEN_RE  = '#(?:<p[^>]*>\s*){0,2}\{gwc-card:([0-9,]+):([A-Za-z0-9_\-]*)\}(?:\s*</p>){0,2}#';

	public function initialize() {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		add_filter( 'the_content', array( $this, 'replace_tokens' ), PHP_INT_MAX - 50 );
		add_filter( 'get_the_excerpt', array( $this, 'strip_tokens' ), PHP_INT_MAX );
		add_filter( 'the_excerpt', array( $this, 'strip_tokens' ), PHP_INT_MAX );
		// tombol "Sisipkan Anime" di editor klasik & Elementor
		add_action( 'media_buttons', array( $this, 'media_button' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_classic_assets' ) );
	}

	/* ================= penanda ================= */

	private static function clean_ids( $raw ) {
		$ids = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		return array_slice( $ids, 0, 12 );
	}

	private static function token( $ids, $label ) {
		$ids = self::clean_ids( $ids );
		if ( ! $ids ) {
			return '';
		}
		$b64 = rtrim( strtr( base64_encode( (string) $label ), '+/', '-_' ), '=' );
		return '<p class="gwc-ph">{gwc-card:' . implode( ',', $ids ) . ':' . $b64 . '}</p>';
	}

	private static function decode_label( $b64 ) {
		if ( '' === $b64 ) {
			return '';
		}
		$s = base64_decode( strtr( $b64, '-_', '+/' ) );
		return $s ? sanitize_text_field( $s ) : '';
	}

	/** ID anime yang disisipkan di isi artikel (dipakai supaya tidak diulang di kartu akhir artikel) */
	public static function ids_in( $content ) {
		if ( false === strpos( (string) $content, '{gwc-card:' ) ) {
			return array();
		}
		preg_match_all( '#\{gwc-card:([0-9,]+):#', $content, $m );
		$ids = array();
		foreach ( $m[1] as $list ) {
			$ids = array_merge( $ids, self::clean_ids( $list ) );
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Kartu sisipan yang tertulis di isi artikel ASLI (shortcode atau blok), lengkap dengan
	 * teks paragraf sebelumnya sebagai jangkar posisi. Dipakai kalau penanda dibuang tema/plugin lain.
	 *
	 * @return array[] masing-masing: ids, label, anchor
	 */
	public static function items_in_raw( $raw ) {
		$raw = (string) $raw;
		if ( false === strpos( $raw, 'anime_card' ) && false === strpos( $raw, 'autonime/anime-card' ) ) {
			return array();
		}
		$found = array();
		if ( preg_match_all( '#<!--\s+wp:autonime/anime-card(\s+(\{.*?\}))?\s+/?-->#s', $raw, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $x ) {
				$at = ! empty( $x[2][0] ) ? json_decode( $x[2][0], true ) : array();
				$found[] = array( 'pos' => $x[0][1], 'ids' => isset( $at['ids'] ) ? $at['ids'] : array(), 'label' => isset( $at['label'] ) ? (string) $at['label'] : '' );
			}
		}
		if ( preg_match_all( '/' . get_shortcode_regex( array( self::SHORTCODE ) ) . '/', $raw, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $x ) {
				if ( '[' === $x[1][0] ) {
					continue; // [[anime_card]] = ditulis apa adanya
				}
				$at = shortcode_parse_atts( $x[3][0] );
				$at = is_array( $at ) ? $at : array();
				$found[] = array( 'pos' => $x[0][1], 'ids' => isset( $at['id'] ) ? $at['id'] : '', 'label' => isset( $at['judul'] ) ? (string) $at['judul'] : '' );
			}
		}
		usort( $found, function ( $a, $b ) { return $a['pos'] - $b['pos']; } );
		$out = array();
		foreach ( $found as $f ) {
			$ids = self::clean_ids( $f['ids'] );
			if ( ! $ids ) {
				continue;
			}
			// teks paragraf terakhir sebelum shortcode/blok
			$before = substr( $raw, max( 0, $f['pos'] - 3000 ), min( 3000, $f['pos'] ) );
			$before = preg_replace( '#<!--.*?-->#s', "\n", $before );
			$before = preg_replace( '#</(p|h[1-6]|li|figcaption|blockquote|div|figure|ul|ol|table)>#i', "\n", $before );
			$before = strip_shortcodes( $before );
			$lines  = array_values( array_filter( array_map( function ( $l ) { return self::norm( $l ); }, preg_split( '/\n+/', $before ) ) ) );
			$out[]  = array( 'ids' => $ids, 'label' => $f['label'], 'anchor' => $lines ? substr( end( $lines ), -40 ) : '' );
		}
		return $out;
	}

	/** huruf & angka saja, huruf kecil (tahan terhadap tag, entitas, dan tanda kutip yang diubah tema) */
	private static function norm( $html ) {
		$t = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( $t, 'UTF-8' ) : strtolower( $t );
		return preg_replace( '/[^\p{L}\p{N}]+/u', '', $t );
	}

	/** Posisi (setelah tag penutup) elemen yang teksnya berakhir dengan jangkar, atau -1 */
	private static function anchor_pos( $content, $anchor, $from = 0 ) {
		if ( '' === $anchor ) {
			return -1;
		}
		if ( ! preg_match_all( '#</(p|h[1-6]|li|ul|ol|figcaption|figure|blockquote|table|div)>#i', $content, $m, PREG_OFFSET_CAPTURE, $from ) ) {
			return -1;
		}
		$prev = $from;
		foreach ( $m[0] as $close ) {
			$end  = $close[1] + strlen( $close[0] );
			$text = self::norm( substr( $content, $prev, $end - $prev ) );
			$prev = $end;
			if ( '' !== $text && substr( $text, -strlen( $anchor ) ) === $anchor ) {
				return $end;
			}
		}
		return -1;
	}

	private static function is_main_content() {
		return is_singular() && ! is_feed() && ! doing_filter( 'get_the_excerpt' ) && ! doing_filter( 'wp_trim_excerpt' )
			&& (int) get_the_ID() === (int) get_queried_object_id();
	}

	/** ID anime di kartu sisipan artikel ini (dari isi artikel asli) */
	public static function ids_in_post( $post_id ) {
		$p = get_post( $post_id );
		$ids = array();
		foreach ( self::items_in_raw( $p ? $p->post_content : '' ) as $it ) {
			$ids = array_merge( $ids, $it['ids'] );
		}
		return array_values( array_unique( $ids ) );
	}

	/** Hanya anime yang sudah terbit yang ditampilkan ke pengunjung */
	private static function published( $ids ) {
		$pt = ContentTypes::post_type();
		return array_values( array_filter( self::clean_ids( $ids ), function ( $id ) use ( $pt ) {
			return get_post_type( $id ) === $pt && 'publish' === get_post_status( $id );
		} ) );
	}

	public static function render( $ids, $label = '' ) {
		$ids = self::published( $ids );
		if ( ! $ids ) {
			return '';
		}
		return ArticleCards::render_block( $ids, null, array( 'inline' => true, 'label' => $label ) );
	}

	public function replace_tokens( $content ) {
		if ( false === strpos( (string) $content, '{gwc-card:' ) ) {
			return $this->fallback( $content );
		}
		$feed = is_feed();
		if ( self::is_main_content() ) {
			ArticleCards::dbg( 'kartu sisipan: penanda ditemukan di isi akhir (jalur normal)' );
		}
		return preg_replace_callback( self::TOKEN_RE, function ( $m ) use ( $feed ) {
			if ( $feed ) {
				// di RSS cukup tautan teks
				$links = array();
				foreach ( self::published( $m[1] ) as $id ) {
					$links[] = '<a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
				}
				return $links ? '<p>Info anime: ' . implode( ', ', $links ) . '</p>' : '';
			}
			return self::render( $m[1], self::decode_label( $m[2] ) );
		}, $content );
	}

	/**
	 * Penanda kartu dibuang tema/plugin lain (mis. filter yang menyusun ulang isi artikel).
	 * Ambil kartu dari isi artikel asli dan sisipkan setelah paragraf yang sama.
	 */
	private function fallback( $content ) {
		if ( ! self::is_main_content() || false !== strpos( (string) $content, 'class="gwc gwc-inline' ) ) {
			return $content;
		}
		$post  = get_post();
		$items = self::items_in_raw( $post ? $post->post_content : '' );
		if ( ! $items ) {
			return $content;
		}
		$end_block = strpos( $content, '<aside class="gwc gwc-end' );
		$limit     = false === $end_block ? strlen( $content ) : $end_block;
		$main      = substr( $content, 0, $limit );
		$tail      = substr( $content, $limit );
		$cursor    = 0;
		$placed    = 0;
		$orphans   = '';
		foreach ( $items as $it ) {
			$html = self::render( $it['ids'], $it['label'] );
			if ( '' === $html ) {
				continue;
			}
			$pos = self::anchor_pos( $main, $it['anchor'], $cursor );
			if ( $pos < 0 && $cursor > 0 ) {
				$pos = self::anchor_pos( $main, $it['anchor'], 0 );
			}
			if ( $pos < 0 ) {
				$orphans .= $html; // jangkar tidak ketemu: taruh di akhir isi artikel
				continue;
			}
			$main   = substr( $main, 0, $pos ) . $html . substr( $main, $pos );
			$cursor = $pos + strlen( $html );
			$placed++;
		}
		ArticleCards::dbg( 'kartu sisipan: penanda DIBUANG filter lain → jalur cadangan, ' . count( $items ) . ' kartu (' . $placed . ' di posisinya' . ( $orphans ? ', sisanya di akhir isi' : '' ) . ')' );
		return $main . $orphans . $tail;
	}

	public function strip_tokens( $text ) {
		return is_string( $text ) ? preg_replace( '#\{gwc-card:[0-9,]+:[A-Za-z0-9_\-]*\}#', '', $text ) : $text;
	}

	/* ================= shortcode ================= */

	public function shortcode( $atts ) {
		$a = shortcode_atts( array( 'id' => '', 'judul' => '' ), $atts, self::SHORTCODE );
		return self::token( $a['id'], $a['judul'] );
	}

	/* ================= blok Gutenberg ================= */

	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'autonime-block-card',
			PXA_PLUGIN_URL . 'src/block-card.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-server-side-render', 'wp-i18n' ),
			PXA_VERSION,
			true
		);
		wp_add_inline_script( 'autonime-block-card', 'window.AutonimeBlock=' . wp_json_encode( array( 'canPublish' => current_user_can( 'publish_posts' ) ) ) . ';', 'before' );
		register_block_type( self::BLOCK, array(
			'api_version'     => 3,
			'title'           => 'Kartu Anime',
			'category'        => 'embed',
			'icon'            => 'format-video',
			'description'     => 'Cari anime dari database lalu tampilkan kartunya di dalam artikel.',
			'keywords'        => array( 'anime', 'autonime', 'kartu' ),
			'editor_script'   => 'autonime-block-card',
			'supports'        => array( 'html' => false, 'align' => false ),
			'attributes'      => array(
				'ids'   => array( 'type' => 'array', 'default' => array(), 'items' => array( 'type' => 'integer' ) ),
				'label' => array( 'type' => 'string', 'default' => '' ),
			),
			'render_callback' => array( $this, 'render_block_cb' ),
		) );
	}

	public function render_block_cb( $attrs ) {
		$ids   = isset( $attrs['ids'] ) ? $attrs['ids'] : array();
		$label = isset( $attrs['label'] ) ? $attrs['label'] : '';
		// pratinjau di editor (ServerSideRender) langsung menampilkan kartu, termasuk anime draft
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ) {
			$pt  = ContentTypes::post_type();
			$ids = array_values( array_filter( self::clean_ids( $ids ), function ( $id ) use ( $pt ) {
				return get_post_type( $id ) === $pt;
			} ) );
			return $ids ? ArticleCards::render_block( $ids, null, array( 'inline' => true, 'label' => $label ) ) : '';
		}
		return self::token( $ids, $label );
	}

	/* ================= pencarian (REST) ================= */

	public function register_rest() {
		register_rest_route( 'autonime/v1', '/cari', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'rest_search' ),
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'q'   => array( 'type' => 'string', 'default' => '' ),
				'ids' => array( 'type' => 'string', 'default' => '' ),
			),
		) );
		register_rest_route( 'autonime/v1', '/anilist', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'rest_anilist' ),
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array( 'q' => array( 'type' => 'string', 'default' => '' ) ),
		) );
		register_rest_route( 'autonime/v1', '/impor', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'rest_import' ),
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'anilist' => array( 'type' => 'integer', 'required' => true ),
				'publish' => array( 'type' => 'boolean', 'default' => false ),
			),
		) );
	}

	const ANILIST_SEARCH = '
query ($q: String) {
  Page (perPage: 10) {
    media (search: $q, type: ANIME, sort: SEARCH_MATCH) {
      id isAdult format season seasonYear episodes
      title { romaji english native }
      coverImage { medium }
    }
  }
}';

	/** post ID anime di website untuk ID AniList (atau 0) */
	private static function wp_id_for( $anilist_id ) {
		$found = get_posts( array(
			'post_type'      => ContentTypes::post_type(),
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'meta_key'       => 'animeID',
			'meta_value'     => (int) $anilist_id,
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		) );
		return $found ? (int) $found[0] : 0;
	}

	public function rest_anilist( $req ) {
		$q = trim( (string) $req['q'] );
		if ( mb_strlen( $q ) < 2 ) {
			return array();
		}
		$data = Anilist::request( self::ANILIST_SEARCH, array( 'q' => $q ) );
		if ( ! $data ) {
			return new \WP_Error( 'anilist', Anilist::$last_error ? Anilist::$last_error : 'AniList tidak bisa dihubungi', array( 'status' => 502 ) );
		}
		$season = array( 'WINTER' => 'Winter', 'SPRING' => 'Spring', 'SUMMER' => 'Summer', 'FALL' => 'Fall' );
		$out = array();
		foreach ( (array) $data->Page->media as $m ) {
			if ( ! empty( $m->isAdult ) ) {
				continue;
			}
			$wp = self::wp_id_for( $m->id );
			$out[] = array(
				'anilist' => (int) $m->id,
				'title'   => (string) $m->title->romaji,
				'alt'     => trim( implode( ' · ', array_filter( array( (string) $m->title->english, (string) $m->title->native ) ) ) ),
				'meta'    => implode( ' · ', array_filter( array(
					(string) $m->format,
					trim( ( isset( $season[ (string) $m->season ] ) ? $season[ (string) $m->season ] : '' ) . ' ' . $m->seasonYear ),
					$m->episodes ? $m->episodes . ' ep' : '',
				) ) ),
				'cover'   => isset( $m->coverImage->medium ) ? (string) $m->coverImage->medium : '',
				'wp'      => $wp ? self::item( $wp ) : null,
			);
		}
		return $out;
	}

	public function rest_import( $req ) {
		$aid = absint( $req['anilist'] );
		if ( ! $aid ) {
			return new \WP_Error( 'bad', 'ID AniList kosong', array( 'status' => 400 ) );
		}
		$existing = self::wp_id_for( $aid );
		if ( $existing ) {
			return self::item( $existing );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 );
		}
		$data = Anilist::get_import_data( $aid );
		if ( ! $data ) {
			return new \WP_Error( 'anilist', Anilist::$last_error ? Anilist::$last_error : 'Gagal mengambil data dari AniList', array( 'status' => 502 ) );
		}
		$publish = ! empty( $req['publish'] ) && current_user_can( 'publish_posts' );
		try {
			$importer = new ViewPage();
			$res = $importer->do_import( wp_slash( $data ), array(
				'author' => get_current_user_id(),
				'status' => $publish ? 'publish' : 'draft',
			) );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'import', $e->getMessage(), array( 'status' => 500 ) );
		}
		$id = ! empty( $res['id'] ) ? (int) $res['id'] : self::wp_id_for( $aid );
		if ( ! $id ) {
			return new \WP_Error( 'import', ! empty( $res['message'] ) ? $res['message'] : 'Import gagal', array( 'status' => 500 ) );
		}
		// supaya Auto Import tidak mencoba menarik anime ini lagi
		$seen = get_option( AutoImport::OPT_SEEN, array() );
		$seen = is_array( $seen ) ? $seen : array();
		$seen[ $aid ] = 1;
		update_option( AutoImport::OPT_SEEN, $seen, false );
		return self::item( $id );
	}

	private static function item( $id ) {
		$k      = function ( $opt, $def ) { return AnimeFields::key( $opt, $def ); };
		$tax    = function ( $opt, $def ) use ( $id ) {
			$t = get_the_terms( $id, get_option( $opt ) ? get_option( $opt ) : $def );
			return ( $t && ! is_wp_error( $t ) ) ? $t[0]->name : '';
		};
		$thumb = get_the_post_thumbnail_url( $id, 'thumbnail' );
		return array(
			'id'     => (int) $id,
			'title'  => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
			'alt'    => trim( implode( ' · ', array_filter( array( get_post_meta( $id, $k( 'english', 'english' ), true ), get_post_meta( $id, $k( 'japanese', 'japanese' ), true ) ) ) ) ),
			'meta'   => implode( ' · ', array_filter( array( $tax( 'anime_format', 'format' ), trim( $tax( 'anime_season', 'musim' ) . ' ' . $tax( 'anime_year', 'anime_year' ) ) ) ) ),
			'cover'  => $thumb ? $thumb : '',
			'status' => get_post_status( $id ),
		);
	}

	public function rest_search( $req ) {
		$pt = ContentTypes::post_type();
		if ( $req['ids'] ) {
			$ids = array_filter( self::clean_ids( $req['ids'] ), function ( $id ) use ( $pt ) {
				return get_post_type( $id ) === $pt;
			} );
			return array_values( array_map( array( __CLASS__, 'item' ), $ids ) );
		}
		$q = trim( (string) $req['q'] );
		if ( mb_strlen( $q ) < 2 ) {
			return array();
		}
		$base = array( 'post_type' => $pt, 'post_status' => array( 'publish', 'draft', 'pending', 'future' ), 'fields' => 'ids', 'posts_per_page' => 12, 'no_found_rows' => true );
		// 1) judul (romaji) mirip
		$ids = get_posts( $base + array( 's' => $q, 'orderby' => 'relevance' ) );
		// 2) judul Inggris / Jepang
		if ( count( $ids ) < 12 ) {
			$more = get_posts( $base + array(
				'post__not_in' => $ids ? $ids : array( 0 ),
				'meta_query'   => array(
					'relation' => 'OR',
					array( 'key' => AnimeFields::key( 'english', 'english' ), 'value' => $q, 'compare' => 'LIKE' ),
					array( 'key' => AnimeFields::key( 'japanese', 'japanese' ), 'value' => $q, 'compare' => 'LIKE' ),
				),
			) );
			$ids = array_merge( $ids, $more );
		}
		return array_values( array_map( array( __CLASS__, 'item' ), array_slice( $ids, 0, 12 ) ) );
	}

	/* ================= editor klasik & Elementor ================= */

	public function media_button( $editor_id = '' ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		echo '<button type="button" class="button autonime-insert-btn" data-editor="' . esc_attr( $editor_id ) . '"><span class="dashicons dashicons-format-video" style="vertical-align:text-top;margin-right:2px"></span> Sisipkan Anime</button>';
	}

	public function enqueue_classic( $hook ) {
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			$this->enqueue_classic_assets();
		}
	}

	public function enqueue_classic_assets() {
		wp_enqueue_script( 'autonime-classic-insert', PXA_PLUGIN_URL . 'src/classic-insert.js', array(), PXA_VERSION, true );
		wp_localize_script( 'autonime-classic-insert', 'AutonimeInsert', array(
			'api'        => esc_url_raw( rest_url( 'autonime/v1/cari' ) ),
			'apiAnilist' => esc_url_raw( rest_url( 'autonime/v1/anilist' ) ),
			'apiImport'  => esc_url_raw( rest_url( 'autonime/v1/impor' ) ),
			'canPublish' => current_user_can( 'publish_posts' ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		) );
	}
}
