<?php
namespace PXA\Application;

/**
 * Halaman Daftar Anime: shortcode [gwigwi_anime_list]
 * Dirender di server (SEO friendly), pagination asli, filter via URL.
 */
class ArchivePage {

	const SHORTCODE = 'gwigwi_anime_list';
	const OPT       = 'autonime_archive_settings';
	const PAGE_SLUG = 'autonime_archive_page';

	private static $assets_done = false;

	public static function defaults() {
		return array(
			'h1'       => 'Daftar Anime Terbaru & Terlengkap',
			'intro'    => 'Cari anime berdasarkan musim, tahun, format, dan genre. Lihat yang sedang tayang musim ini, jadwal anime musim depan, lengkap dengan sinopsis bahasa Indonesia, studio, staf, dan pengisi suara.',
			'seo_title'=> 'Tentang Daftar Anime GwiGwi',
			'seo_text' => '',
			'per_page' => 30,
			'accent'   => '#4FB6F0',
		);
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public function initialize() {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 21 );
		add_action( 'admin_post_autonime_archive_save', array( $this, 'handle_save' ) );
		add_filter( 'wpseo_canonical', array( $this, 'canonical' ) );
		add_action( 'template_redirect', array( $this, 'redirect_taxonomies' ) );
		add_action( 'save_post_page', array( __CLASS__, 'forget_list_page' ) );
	}

	/* ---------- URL halaman daftar & link filter ---------- */

	/** Parameter URL untuk tiap taksonomi anime */
	public static function tax_params() {
		$t = self::tx();
		return array(
			$t['genre']  => 'gnr',
			$t['format'] => 'fmt',
			$t['season'] => 'msm',
			$t['year']   => 'thn',
			$t['studio'] => 'std',
			self::opt( 'anime_tag', 'anime_tags' ) => 'tg',
		);
	}

	public static function forget_list_page() {
		delete_option( 'autonime_list_page_id' );
	}

	/** Halaman yang memuat shortcode [gwigwi_anime_list] (dicari sekali, lalu disimpan) */
	public static function list_url() {
		$single = get_option( SinglePage::OPT, array() );
		if ( ! empty( $single['list_url'] ) ) {
			return $single['list_url'];
		}
		$id = (int) get_option( 'autonime_list_page_id' );
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( '[' . self::SHORTCODE ) . '%';
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='page' AND post_status='publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1", $like ) );
			if ( ! $id ) {
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_type='page' AND p.post_status='publish' AND m.meta_key='_elementor_data' AND m.meta_value LIKE %s ORDER BY p.ID ASC LIMIT 1", $like ) );
			}
			update_option( 'autonime_list_page_id', $id ? $id : -1, true );
		}
		if ( $id > 0 ) {
			return get_permalink( $id );
		}
		$link = get_post_type_archive_link( self::tx()['pt'] );
		return $link ? $link : home_url( '/' . self::tx()['pt'] . '/' );
	}

	/** Link ke halaman daftar dengan filter term aktif */
	public static function filter_url( $term ) {
		$params = self::tax_params();
		if ( ! $term || empty( $params[ $term->taxonomy ] ) ) {
			$l = get_term_link( $term );
			return is_wp_error( $l ) ? self::list_url() : $l;
		}
		return add_query_arg( $params[ $term->taxonomy ], $term->slug, self::list_url() );
	}

	/** /anime-genres/comedy/ → /anime/?gnr=comedy (301) */
	public function redirect_taxonomies() {
		if ( ! is_tax() || is_admin() ) {
			return;
		}
		$set = get_option( SinglePage::OPT, array() );
		if ( isset( $set['tax_redirect'] ) && ! $set['tax_redirect'] ) {
			return;
		}
		$term = get_queried_object();
		if ( $term && isset( self::tax_params()[ $term->taxonomy ] ) ) {
			wp_safe_redirect( self::filter_url( $term ), 301 );
			exit;
		}
	}

	/* ---------- helper nama taksonomi & meta (ikut Mapping Data plugin) ---------- */

	private static function opt( $key, $default ) {
		$v = get_option( $key );
		return $v ? $v : $default;
	}

	private static function tx() {
		return array(
			'pt'     => self::opt( 'ani_post_type', 'anime' ),
			'genre'  => self::opt( 'anime_genre', 'anime_genres' ),
			'format' => self::opt( 'anime_format', 'format' ),
			'season' => self::opt( 'anime_season', 'musim' ),
			'year'   => self::opt( 'anime_year', 'anime_year' ),
			'studio' => self::opt( 'anime_studio', 'studi_animasi' ),
			'ep'     => self::opt( 'episode', 'episode' ),
			'rating' => self::opt( 'rating', 'rating' ),
		);
	}

	/** Nama term musim yang dipakai importer */
	private static function season_term_name( $anilist_season ) {
		$map = array( 'SPRING' => 'Musim Semi', 'SUMMER' => 'Musim Panas', 'FALL' => 'Musim Gugur', 'WINTER' => 'Musim Dingin' );
		return isset( $map[ $anilist_season ] ) ? $map[ $anilist_season ] : '';
	}

	private static function season_label( $anilist_season ) {
		return ucfirst( strtolower( $anilist_season ) );
	}

	/** tax_query untuk satu musim AniList (season + year) */
	private static function season_tax( $s ) {
		$t = self::tx();
		return array(
			'relation' => 'AND',
			array( 'taxonomy' => $t['season'], 'field' => 'name', 'terms' => self::season_term_name( $s['season'] ) ),
			array( 'taxonomy' => $t['year'], 'field' => 'name', 'terms' => (string) $s['year'] ),
		);
	}

	private static function short_format( $name ) {
		$map = array( 'TV Show' => 'TV', 'TV Short' => 'TV Short', 'Movie' => 'Movie', 'Special' => 'Special' );
		return isset( $map[ $name ] ) ? $map[ $name ] : $name;
	}

	private static function first_term( $post_id, $tax ) {
		$terms = get_the_terms( $post_id, $tax );
		return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
	}

	/* ---------- aset ---------- */

	private static function page_has_shortcode() {
		if ( ! is_singular() && ! is_post_type_archive() ) {
			return false;
		}
		if ( is_post_type_archive() ) {
			return true; // template arsip Elementor bisa memuat shortcode
		}
		$post = get_queried_object();
		if ( ! $post || empty( $post->post_content ) && ! get_post_meta( $post->ID, '_elementor_data', true ) ) {
			return false;
		}
		if ( has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
			return true;
		}
		$el = get_post_meta( $post->ID, '_elementor_data', true );
		return is_string( $el ) && false !== strpos( $el, self::SHORTCODE );
	}

	public function maybe_enqueue() {
		if ( self::page_has_shortcode() ) {
			self::enqueue();
		}
	}

	private static function enqueue() {
		if ( self::$assets_done ) {
			return;
		}
		self::$assets_done = true;
		wp_enqueue_style( 'gwa-fonts', 'https://fonts.googleapis.com/css2?family=Oswald:wght@500;600&display=swap', array(), null );
		wp_enqueue_style( 'gwa-archive', PXA_PLUGIN_URL . 'src/archive.css', array(), PXA_VERSION );
		wp_enqueue_script( 'gwa-archive', PXA_PLUGIN_URL . 'src/archive.js', array(), PXA_VERSION, true );
	}

	/* ---------- Yoast canonical ---------- */

	public function canonical( $canonical ) {
		if ( ! self::page_has_shortcode() || is_post_type_archive() ) {
			return $canonical;
		}
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		$base  = get_permalink( get_queried_object_id() );
		if ( self::has_filters() ) {
			return $base; // halaman hasil filter: canonical ke halaman utama
		}
		return $paged > 1 ? trailingslashit( $base ) . user_trailingslashit( 'page/' . $paged, 'paged' ) : $base;
	}

	private static function req( $k ) {
		return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
	}

	private static function has_filters() {
		foreach ( array( 'cari', 'thn', 'msm', 'fmt', 'gnr', 'std', 'tg', 'urut', 'tab' ) as $k ) {
			if ( '' !== self::req( $k ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- render ---------- */

	private static function card( $post_id, $show_ep, $lazy, $sizes ) {
		$t      = self::tx();
		$format = self::short_format( self::first_term( $post_id, $t['format'] ) );
		$year   = self::first_term( $post_id, $t['year'] );
		$studio = self::first_term( $post_id, $t['studio'] );
		$ep     = get_post_meta( $post_id, $t['ep'], true );
		$title  = get_the_title( $post_id );
		$meta   = implode( ' · ', array_filter( array( $studio, $year ) ) );

		$img = '';
		if ( has_post_thumbnail( $post_id ) ) {
			$img = get_the_post_thumbnail( $post_id, 'medium_large', array(
				'class'   => 'gwa-cover-img',
				'alt'     => $title,
				'sizes'   => $sizes,
				'loading' => $lazy ? 'lazy' : 'eager',
			) );
		}

		ob_start(); ?>
		<a class="gwa-card" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>">
			<span class="gwa-cover">
				<?php echo $img ? $img : '<span class="gwa-noimg" aria-hidden="true">GwiGwi</span>'; ?>
				<?php if ( $format ) : ?><span class="gwa-badge gwa-badge-format"><?php echo esc_html( $format ); ?></span><?php endif; ?>
				<?php if ( $show_ep && $ep && '-' !== $ep ) : ?><span class="gwa-badge gwa-badge-ep"><?php echo esc_html( $ep ); ?> EP</span><?php endif; ?>
			</span>
			<span class="gwa-title"><?php echo esc_html( $title ); ?></span>
			<?php if ( $meta ) : ?><span class="gwa-meta"><?php echo esc_html( $meta ); ?></span><?php endif; ?>
		</a>
		<?php
		return ob_get_clean();
	}

	private static function terms_for( $tax, $args = array() ) {
		$terms = get_terms( wp_parse_args( $args, array( 'taxonomy' => $tax, 'hide_empty' => true ) ) );
		return is_wp_error( $terms ) ? array() : $terms;
	}

	public function render( $atts = array() ) {
		self::enqueue();
		$s = self::settings();
		$t = self::tx();
		$atts = shortcode_atts( array( 'per_page' => $s['per_page'] ), $atts, self::SHORTCODE );

		$cur  = Anilist::season( 0 );
		$next = Anilist::season( 1 );
		$base = is_singular() ? get_permalink() : get_post_type_archive_link( $t['pt'] );

		// --- input filter ---
		$f = array(
			'cari' => self::req( 'cari' ),
			'thn'  => self::req( 'thn' ),
			'msm'  => self::req( 'msm' ),
			'fmt'  => self::req( 'fmt' ),
			'gnr'  => self::req( 'gnr' ),
			'std'  => self::req( 'std' ),
			'tg'   => self::req( 'tg' ),
			'urut' => self::req( 'urut' ),
			'tab'  => self::req( 'tab' ),
		);
		$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );

		$q = array(
			'post_type'      => $t['pt'],
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 60, (int) $atts['per_page'] ) ),
			'paged'          => $paged,
			'ignore_sticky_posts' => true,
		);
		$tax = array( 'relation' => 'AND' );
		if ( $f['thn'] ) { $tax[] = array( 'taxonomy' => $t['year'], 'field' => 'slug', 'terms' => $f['thn'] ); }
		if ( $f['msm'] ) { $tax[] = array( 'taxonomy' => $t['season'], 'field' => 'slug', 'terms' => $f['msm'] ); }
		if ( $f['fmt'] ) { $tax[] = array( 'taxonomy' => $t['format'], 'field' => 'slug', 'terms' => $f['fmt'] ); }
		if ( $f['gnr'] ) { $tax[] = array( 'taxonomy' => $t['genre'], 'field' => 'slug', 'terms' => $f['gnr'] ); }
		if ( $f['std'] ) { $tax[] = array( 'taxonomy' => $t['studio'], 'field' => 'slug', 'terms' => $f['std'] ); }
		if ( $f['tg'] ) { $tax[] = array( 'taxonomy' => self::opt( 'anime_tag', 'anime_tags' ), 'field' => 'slug', 'terms' => $f['tg'] ); }
		if ( 'musim-ini' === $f['tab'] ) { $tax[] = self::season_tax( $cur ); }
		if ( 'upcoming' === $f['tab'] ) { $tax[] = self::season_tax( $next ); }
		if ( count( $tax ) > 1 ) { $q['tax_query'] = $tax; }
		if ( $f['cari'] ) { $q['s'] = $f['cari']; }

		$sort = $f['urut'] ? $f['urut'] : ( 'populer' === $f['tab'] ? 'skor' : 'terbaru' );
		if ( 'skor' === $sort ) {
			$q['meta_query'] = array(
				'relation'     => 'OR',
				'gwa_rating'   => array( 'key' => $t['rating'], 'type' => 'NUMERIC' ),
				array( 'key' => $t['rating'], 'compare' => 'NOT EXISTS' ),
			);
			$q['orderby'] = array( 'gwa_rating' => 'DESC', 'date' => 'DESC' );
		} elseif ( 'judul' === $sort ) {
			$q['orderby'] = 'title';
			$q['order']   = 'ASC';
		} else {
			$q['orderby'] = 'date';
			$q['order']   = 'DESC';
		}
		$query = new \WP_Query( $q );

		// --- baris musim ini ---
		$season_q = new \WP_Query( array(
			'post_type'      => $t['pt'],
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			'tax_query'      => self::season_tax( $cur ),
			'no_found_rows'  => true,
			'meta_query'     => array(
				'relation'   => 'OR',
				'gwa_rating' => array( 'key' => $t['rating'], 'type' => 'NUMERIC' ),
				array( 'key' => $t['rating'], 'compare' => 'NOT EXISTS' ),
			),
			'orderby'        => array( 'gwa_rating' => 'DESC', 'date' => 'DESC' ),
		) );

		// --- data filter ---
		$years   = self::terms_for( $t['year'] );
		usort( $years, function ( $a, $b ) { return strcmp( $b->name, $a->name ); } );
		$years   = array_filter( $years, function ( $x ) { return ctype_digit( $x->name ); } );
		$seasons = self::terms_for( $t['season'] );
		$formats = self::terms_for( $t['format'] );
		$genres  = self::terms_for( $t['genre'], array( 'orderby' => 'count', 'order' => 'DESC', 'number' => 18 ) );
		usort( $genres, function ( $a, $b ) { return strcasecmp( $a->name, $b->name ); } );

		$tab_url = function ( $tab ) use ( $base ) {
			return $tab ? add_query_arg( 'tab', $tab, $base ) : $base;
		};
		$active_tab = in_array( $f['tab'], array( 'musim-ini', 'upcoming', 'populer' ), true ) ? $f['tab'] : '';
		$filter_count = count( array_filter( array( $f['cari'], $f['thn'], $f['msm'], $f['fmt'], $f['gnr'], $f['std'], $f['tg'] ) ) );
		// genre aktif yang tidak masuk 18 teratas tetap ditampilkan
		if ( $f['gnr'] && ! in_array( $f['gnr'], wp_list_pluck( $genres, 'slug' ), true ) ) {
			$gt = get_term_by( 'slug', $f['gnr'], $t['genre'] );
			if ( $gt ) { array_unshift( $genres, $gt ); }
		}
		// chip filter aktif (judul halaman ikut menyesuaikan)
		$active = array();
		foreach ( array( 'gnr' => array( $t['genre'], 'Genre' ), 'std' => array( $t['studio'], 'Studio' ), 'tg' => array( self::opt( 'anime_tag', 'anime_tags' ), 'Tag' ), 'fmt' => array( $t['format'], 'Format' ), 'msm' => array( $t['season'], 'Musim' ), 'thn' => array( $t['year'], 'Tahun' ) ) as $param => $info ) {
			if ( $f[ $param ] ) {
				$term = get_term_by( 'slug', $f[ $param ], $info[0] );
				$label = $term ? $term->name : $f[ $param ];
				if ( 'gnr' === $param ) { $label = Translator::genre_label( $label ); }
				$active[] = array( 'label' => $info[1] . ': ' . $label, 'url' => add_query_arg( array_filter( array_diff_key( $f, array( $param => 1 ) ) ), $base ) );
			}
		}

		$from  = $query->found_posts ? ( ( $paged - 1 ) * $q['posts_per_page'] + 1 ) : 0;
		$to    = min( $query->found_posts, $paged * $q['posts_per_page'] );
		$cur_label  = self::season_label( $cur['season'] ) . ' ' . $cur['year'];
		$next_label = self::season_label( $next['season'] ) . ' ' . $next['year'];
		$sizes = '(max-width: 600px) 45vw, (max-width: 1100px) 22vw, 200px';
		$item_list = array();

		ob_start(); ?>
<div class="gwa" style="--gwa-accent:<?php echo esc_attr( $s['accent'] ); ?>">
<div class="gwa-wrap">

	<section class="gwa-intro">
		<nav class="gwa-crumb" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Beranda</a> › <span>Anime</span></nav>
		<h1 class="gwa-h1"><?php echo esc_html( $s['h1'] ); ?></h1>
		<?php if ( $s['intro'] ) : ?><p class="gwa-lead"><?php echo esc_html( $s['intro'] ); ?></p><?php endif; ?>
		<div class="gwa-chips">
			<a class="gwa-chip<?php echo 'musim-ini' === $active_tab ? ' is-on' : ''; ?>" href="<?php echo esc_url( $tab_url( 'musim-ini' ) ); ?>">Musim Ini · <?php echo esc_html( $cur_label ); ?></a>
			<a class="gwa-chip<?php echo 'upcoming' === $active_tab ? ' is-on' : ''; ?>" href="<?php echo esc_url( $tab_url( 'upcoming' ) ); ?>">Upcoming · <?php echo esc_html( $next_label ); ?></a>
			<a class="gwa-chip<?php echo 'populer' === $active_tab ? ' is-on' : ''; ?>" href="<?php echo esc_url( $tab_url( 'populer' ) ); ?>">Paling Populer</a>
			<?php
			$movie = get_term_by( 'name', 'Movie', $t['format'] );
			if ( $movie ) : ?>
				<a class="gwa-chip<?php echo $f['fmt'] === $movie->slug ? ' is-on' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'fmt', $movie->slug, $base ) ); ?>">Anime Movie</a>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( $season_q->have_posts() && 1 === $paged && ! self::has_filters() ) : ?>
	<section class="gwa-season" aria-labelledby="gwa-musim-ini">
		<div class="gwa-sec-head">
			<div>
				<span class="gwa-kicker">SEDANG TAYANG</span>
				<h2 id="gwa-musim-ini" class="gwa-h2">Anime Musim Ini – <?php echo esc_html( $cur_label ); ?></h2>
			</div>
			<a class="gwa-more" href="<?php echo esc_url( $tab_url( 'musim-ini' ) ); ?>">Lihat semua →</a>
			<button type="button" class="gwa-arrow" data-gwa-scroll="-1" aria-label="Sebelumnya">‹</button>
			<button type="button" class="gwa-arrow" data-gwa-scroll="1" aria-label="Berikutnya">›</button>
		</div>
		<div class="gwa-row" data-gwa-row>
			<?php foreach ( $season_q->posts as $i => $p ) { echo self::card( $p->ID, true, $i > 5, '(max-width: 600px) 40vw, 190px' ); } ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="gwa-main">
		<details class="gwa-filter" data-gwa-filter open>
			<summary class="gwa-filter-toggle">Filter<?php echo $filter_count ? ' (' . (int) $filter_count . ')' : ''; ?></summary>
			<form class="gwa-filter-body" method="get" action="<?php echo esc_url( $base ); ?>">
				<div class="gwa-filter-title">Filter</div>
				<?php if ( $active_tab ) : ?><input type="hidden" name="tab" value="<?php echo esc_attr( $active_tab ); ?>"><?php endif; ?>
				<?php foreach ( array( 'std', 'tg' ) as $hk ) : if ( $f[ $hk ] ) : ?><input type="hidden" name="<?php echo esc_attr( $hk ); ?>" value="<?php echo esc_attr( $f[ $hk ] ); ?>"><?php endif; endforeach; ?>
				<label class="gwa-field">Cari judul
					<input type="search" name="cari" value="<?php echo esc_attr( $f['cari'] ); ?>" placeholder="mis. Jujutsu Kaisen">
				</label>
				<div class="gwa-2col">
					<label class="gwa-field">Tahun
						<select name="thn"><option value="">Semua</option>
						<?php foreach ( $years as $y ) : ?><option value="<?php echo esc_attr( $y->slug ); ?>" <?php selected( $f['thn'], $y->slug ); ?>><?php echo esc_html( $y->name ); ?></option><?php endforeach; ?>
						</select>
					</label>
					<label class="gwa-field">Musim
						<select name="msm"><option value="">Semua</option>
						<?php foreach ( $seasons as $se ) : ?><option value="<?php echo esc_attr( $se->slug ); ?>" <?php selected( $f['msm'], $se->slug ); ?>><?php echo esc_html( $se->name ); ?></option><?php endforeach; ?>
						</select>
					</label>
				</div>
				<?php if ( $formats ) : ?>
				<fieldset class="gwa-group"><legend>Format</legend>
					<div class="gwa-pills">
						<label class="gwa-pill"><input type="radio" name="fmt" value="" <?php checked( $f['fmt'], '' ); ?>><span>Semua</span></label>
						<?php foreach ( $formats as $fo ) : ?>
						<label class="gwa-pill"><input type="radio" name="fmt" value="<?php echo esc_attr( $fo->slug ); ?>" <?php checked( $f['fmt'], $fo->slug ); ?>><span><?php echo esc_html( self::short_format( $fo->name ) ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<?php endif; ?>
				<?php if ( $genres ) : ?>
				<fieldset class="gwa-group"><legend>Genre</legend>
					<div class="gwa-pills">
						<label class="gwa-pill"><input type="radio" name="gnr" value="" <?php checked( $f['gnr'], '' ); ?>><span>Semua</span></label>
						<?php foreach ( $genres as $g ) : ?>
						<label class="gwa-pill"><input type="radio" name="gnr" value="<?php echo esc_attr( $g->slug ); ?>" <?php checked( $f['gnr'], $g->slug ); ?>><span><?php echo esc_html( Translator::genre_label( $g->name ) ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<?php endif; ?>
				<button type="submit" class="gwa-btn">Terapkan Filter</button>
				<?php if ( $filter_count ) : ?><a class="gwa-reset" href="<?php echo esc_url( $active_tab ? $tab_url( $active_tab ) : $base ); ?>">Hapus filter</a><?php endif; ?>
			</form>
		</details>

		<div class="gwa-results">
			<div class="gwa-tabs-bar">
				<nav class="gwa-tabs" aria-label="Kategori">
					<a href="<?php echo esc_url( $tab_url( '' ) ); ?>" class="<?php echo '' === $active_tab ? 'is-on' : ''; ?>"<?php echo '' === $active_tab ? ' aria-current="page"' : ''; ?>>Semua</a>
					<a href="<?php echo esc_url( $tab_url( 'musim-ini' ) ); ?>" class="<?php echo 'musim-ini' === $active_tab ? 'is-on' : ''; ?>"<?php echo 'musim-ini' === $active_tab ? ' aria-current="page"' : ''; ?>>Musim Ini</a>
					<a href="<?php echo esc_url( $tab_url( 'upcoming' ) ); ?>" class="<?php echo 'upcoming' === $active_tab ? 'is-on' : ''; ?>"<?php echo 'upcoming' === $active_tab ? ' aria-current="page"' : ''; ?>>Upcoming</a>
					<a href="<?php echo esc_url( $tab_url( 'populer' ) ); ?>" class="<?php echo 'populer' === $active_tab ? 'is-on' : ''; ?>"<?php echo 'populer' === $active_tab ? ' aria-current="page"' : ''; ?>>Populer</a>
				</nav>
				<form class="gwa-sort" method="get" action="<?php echo esc_url( $base ); ?>">
					<?php foreach ( array( 'cari', 'thn', 'msm', 'fmt', 'gnr', 'std', 'tg', 'tab' ) as $k ) : if ( $f[ $k ] ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $f[ $k ] ); ?>">
					<?php endif; endforeach; ?>
					<label>Urutkan
						<select name="urut" data-gwa-autosubmit>
							<option value="terbaru" <?php selected( $sort, 'terbaru' ); ?>>Terbaru</option>
							<option value="skor" <?php selected( $sort, 'skor' ); ?>>Skor tertinggi</option>
							<option value="judul" <?php selected( $sort, 'judul' ); ?>>Judul A–Z</option>
						</select>
					</label>
					<noscript><button type="submit">OK</button></noscript>
				</form>
			</div>

			<?php if ( $query->have_posts() ) : ?>
				<?php if ( $active ) : ?>
				<div class="gwa-active" aria-label="Filter aktif">
					<?php foreach ( $active as $a ) : ?><a class="gwa-active-chip" href="<?php echo esc_url( $a['url'] ); ?>" aria-label="Hapus filter <?php echo esc_attr( $a['label'] ); ?>"><?php echo esc_html( $a['label'] ); ?> <span aria-hidden="true">×</span></a><?php endforeach; ?>
				</div>
				<?php endif; ?>
				<p class="gwa-count">Menampilkan <?php echo (int) $from; ?>–<?php echo (int) $to; ?> dari <?php echo number_format_i18n( $query->found_posts ); ?> anime</p>
				<div class="gwa-grid">
					<?php foreach ( $query->posts as $i => $p ) {
						echo self::card( $p->ID, false, $i > 4, $sizes );
						$item_list[] = array( '@type' => 'ListItem', 'position' => $from + $i, 'url' => get_permalink( $p->ID ), 'name' => get_the_title( $p->ID ) );
					} ?>
				</div>
				<?php
				$links = paginate_links( array(
					'total'     => $query->max_num_pages,
					'current'   => $paged,
					'type'      => 'array',
					'mid_size'  => 1,
					'end_size'  => 1,
					'prev_text' => '‹<span class="gwa-sr"> Halaman sebelumnya</span>',
					'next_text' => '›<span class="gwa-sr"> Halaman berikutnya</span>',
				) );
				if ( $links ) : ?>
				<nav class="gwa-pager" aria-label="Halaman"><?php echo implode( '', $links ); ?></nav>
				<?php endif; ?>
			<?php else : ?>
				<div class="gwa-empty">
					<p>Belum ada anime yang cocok dengan pilihan ini.</p>
					<a class="gwa-btn" href="<?php echo esc_url( $base ); ?>">Lihat semua anime</a>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( $s['seo_text'] && 1 === $paged && ! self::has_filters() ) : ?>
	<section class="gwa-about">
		<div class="gwa-about-text">
			<h2 class="gwa-h2 gwa-h2-sm"><?php echo esc_html( $s['seo_title'] ); ?></h2>
			<div class="gwa-about-body"><?php echo wp_kses_post( wpautop( $s['seo_text'] ) ); ?></div>
		</div>
		<div class="gwa-about-links">
			<h3>Jelajahi per musim</h3>
			<a href="<?php echo esc_url( $tab_url( 'musim-ini' ) ); ?>">Anime <?php echo esc_html( $cur_label ); ?></a>
			<a href="<?php echo esc_url( $tab_url( 'upcoming' ) ); ?>">Anime <?php echo esc_html( $next_label ); ?></a>
			<a href="<?php echo esc_url( $tab_url( 'populer' ) ); ?>">Anime paling populer</a>
		</div>
	</section>
	<?php endif; ?>

</div>
</div>
<?php if ( $item_list ) : ?>
<script type="application/ld+json"><?php echo wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $s['h1'], 'itemListElement' => $item_list ) ); ?></script>
<?php endif;
		wp_reset_postdata();
		return ob_get_clean();
	}

	/* ---------- admin ---------- */

	public function admin_menu() {
		add_submenu_page( 'view_anime', 'Halaman Daftar', 'Halaman Daftar', 'manage_options', self::PAGE_SLUG, array( $this, 'render_admin' ) );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_archive_save' );
		$in = wp_unslash( $_POST );
		$accent = sanitize_hex_color( isset( $in['accent'] ) ? $in['accent'] : '' );
		update_option( self::OPT, array(
			'h1'        => sanitize_text_field( isset( $in['h1'] ) ? $in['h1'] : '' ),
			'intro'     => sanitize_textarea_field( isset( $in['intro'] ) ? $in['intro'] : '' ),
			'seo_title' => sanitize_text_field( isset( $in['seo_title'] ) ? $in['seo_title'] : '' ),
			'seo_text'  => wp_kses_post( isset( $in['seo_text'] ) ? $in['seo_text'] : '' ),
			'per_page'  => max( 6, min( 60, (int) ( isset( $in['per_page'] ) ? $in['per_page'] : 30 ) ) ),
			'accent'    => $accent ? $accent : '#4FB6F0',
		) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&saved=1' ) );
		exit;
	}

	public function render_admin() {
		$s = self::settings(); ?>
		<div class="wrap">
			<h1>Halaman Daftar Anime</h1>
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Disimpan.</p></div><?php endif; ?>
			<div class="card" style="max-width:none">
				<h2 style="margin-top:0">Cara pakai</h2>
				<p>Tempel shortcode ini di halaman /anime (widget <strong>Shortcode</strong> di Elementor, atau langsung di editor):</p>
				<p><code style="font-size:15px">[<?php echo esc_html( self::SHORTCODE ); ?>]</code></p>
				<p class="description">Shortcode ini menggantikan Listing Grid JetEngine dan filter JetSmartFilters. Header dan footer tetap dari tema.</p>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="autonime_archive_save">
				<?php wp_nonce_field( 'autonime_archive_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="gwa-h1">Judul (H1)</label></th><td><input id="gwa-h1" type="text" class="large-text" name="h1" value="<?php echo esc_attr( $s['h1'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="gwa-intro">Paragraf pembuka</label></th><td><textarea id="gwa-intro" class="large-text" rows="3" name="intro"><?php echo esc_textarea( $s['intro'] ); ?></textarea></td></tr>
					<tr><th scope="row"><label for="gwa-seo-title">Judul blok SEO</label></th><td><input id="gwa-seo-title" type="text" class="large-text" name="seo_title" value="<?php echo esc_attr( $s['seo_title'] ); ?>"></td></tr>
					<tr><th scope="row">Teks SEO (bawah halaman)</th><td><?php wp_editor( $s['seo_text'], 'gwa_seo_text', array( 'textarea_name' => 'seo_text', 'textarea_rows' => 8, 'media_buttons' => false ) ); ?><p class="description">150–300 kata. Blok ini hanya tampil di halaman 1 tanpa filter. Kosongkan untuk menyembunyikan.</p></td></tr>
					<tr><th scope="row"><label for="gwa-pp">Anime per halaman</label></th><td><input id="gwa-pp" type="number" min="6" max="60" class="small-text" name="per_page" value="<?php echo (int) $s['per_page']; ?>"></td></tr>
					<tr><th scope="row"><label for="gwa-accent">Warna aksen</label></th><td><input id="gwa-accent" type="text" class="regular-text" name="accent" value="<?php echo esc_attr( $s['accent'] ); ?>"><p class="description">Kode warna hex, default #4FB6F0.</p></td></tr>
				</table>
				<?php submit_button( 'Simpan' ); ?>
			</form>
		</div>
		<?php
	}
}
