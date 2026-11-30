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
			return $content;
		}
		$feed = is_feed();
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
