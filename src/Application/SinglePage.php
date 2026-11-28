<?php
namespace PXA\Application;

/**
 * Template halaman single anime (pengganti template Elementor/JetEngine).
 * Bisa diaktifkan/dimatikan di Anime API → Halaman Single.
 */
class SinglePage {

	const OPT       = 'autonime_single_settings';
	const PAGE_SLUG = 'autonime_single_page';

	public static function defaults() {
		return array(
			'enabled'   => 0,
			'list_url'  => '',
			'copyright' => 'Hak cipta gambar, judul, dan karya milik pemegang hak masing-masing. Data anime bersumber dari AniList.',
			'news'      => 1,
			'accent'    => '',
			'tax_redirect' => 1,
		);
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public function initialize() {
		add_filter( 'template_include', array( $this, 'template' ), 999 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 22 );
		add_action( 'admin_post_autonime_single_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_autonime_snapshot', array( $this, 'handle_snapshot' ) );
		add_action( 'save_post', array( $this, 'clear_cache' ) );
	}

	private static function active_here() {
		$s = self::settings();
		return ! empty( $s['enabled'] ) && is_singular( ContentTypes::post_type() );
	}

	public function template( $template ) {
		if ( self::active_here() ) {
			$t = PXA_PLUGIN_DIR . 'src/templates/single-anime.php';
			if ( file_exists( $t ) ) {
				return $t;
			}
		}
		return $template;
	}

	public function enqueue() {
		if ( ! self::active_here() ) {
			return;
		}
		wp_enqueue_style( 'gwa-fonts', 'https://fonts.googleapis.com/css2?family=Oswald:wght@500;600&display=swap', array(), null );
		wp_enqueue_style( 'gws-single', PXA_PLUGIN_URL . 'src/single.css', array(), PXA_VERSION );
		wp_enqueue_script( 'gws-single', PXA_PLUGIN_URL . 'src/single.js', array(), PXA_VERSION, true );
	}

	public function clear_cache( $post_id ) {
		delete_transient( 'gws_rel_' . $post_id );
	}

	/* ---------- helper data ---------- */

	private static function k( $opt, $default ) {
		return AnimeFields::key( $opt, $default );
	}

	private static function tx( $opt, $default ) {
		$v = get_option( $opt );
		return $v ? $v : $default;
	}

	private static function terms( $post_id, $tax ) {
		$t = get_the_terms( $post_id, $tax );
		return ( $t && ! is_wp_error( $t ) ) ? $t : array();
	}

	private static function season_en( $name ) {
		$map = array( 'Musim Semi' => 'Spring', 'Musim Panas' => 'Summer', 'Musim Gugur' => 'Fall', 'Musim Dingin' => 'Winter' );
		return isset( $map[ $name ] ) ? $map[ $name ] : $name;
	}

	/** Staf dari HTML importer: <div><strong>Role</strong>…<span>Nama</span></div> */
	public static function parse_staff( $html ) {
		$out = array();
		if ( preg_match_all( '#<strong>(.*?)</strong>.*?<span>(.*?)</span>\s*</div>#s', (string) $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $row ) {
				$role = trim( wp_strip_all_tags( $row[1] ) );
				$name = trim( wp_strip_all_tags( $row[2] ) );
				if ( $role && $name ) {
					$out[] = array( 'role' => $role, 'name' => $name );
				}
			}
		}
		return $out;
	}

	/** Karakter dari HTML importer: <h3>SEIYUU sebagai <span class="seiyuu">KARAKTER</span></h3> <img src> */
	public static function parse_characters( $html ) {
		$out = array();
		if ( preg_match_all( '#<h3>(.*?)<span class="sepa_rator">sebagai</span>\s*<span class="seiyuu">(.*?)</span></h3>.*?<img src="([^"]*)"#s', (string) $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $row ) {
				$out[] = array(
					'va'    => trim( wp_strip_all_tags( $row[1] ) ),
					'name'  => trim( wp_strip_all_tags( $row[2] ) ),
					'image' => trim( $row[3] ),
				);
			}
		}
		return $out;
	}

	public static function parse_links( $str ) {
		$out = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) $str ) ) ) as $item ) {
			$p = explode( '|', $item, 2 );
			if ( 2 === count( $p ) && $p[1] ) {
				$out[] = array( 'site' => trim( $p[0] ), 'url' => trim( $p[1] ) );
			}
		}
		return $out;
	}

	public static function youtube_id( $url ) {
		if ( preg_match( '#(?:youtube\.com/(?:embed/|watch\?v=|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,})#', (string) $url, $m ) ) {
			return $m[1];
		}
		return '';
	}

	private static function iso_date( $str ) {
		$months = array( 'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12 );
		if ( preg_match( '/^(\d{1,2})\s+([a-z]+)\s+(\d{4})$/i', trim( (string) $str ), $m ) && isset( $months[ strtolower( $m[2] ) ] ) && (int) $m[3] > 1900 ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $months[ strtolower( $m[2] ) ], $m[1] );
		}
		return '';
	}

	private static function list_url() {
		return ArchivePage::list_url();
	}

	/** Berita terkait & rekomendasi (dicache 12 jam) */
	private static function related( $post_id, $title, $genre_ids ) {
		$key = 'gws_rel_' . $post_id;
		$c = get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$news = array();
		if ( ! empty( self::settings()['news'] ) && $title ) {
			$nq = new \WP_Query( array( 'post_type' => 'post', 'post_status' => 'publish', 's' => $title, 'posts_per_page' => 3, 'no_found_rows' => true, 'fields' => 'ids' ) );
			$news = $nq->posts;
		}
		$recs = array();
		if ( $genre_ids ) {
			$rq = new \WP_Query( array(
				'post_type' => ContentTypes::post_type(), 'post_status' => 'publish', 'posts_per_page' => 6,
				'post__not_in' => array( $post_id ), 'orderby' => 'rand', 'no_found_rows' => true, 'fields' => 'ids',
				'tax_query' => array( array( 'taxonomy' => self::tx( 'anime_genre', 'anime_genres' ), 'field' => 'term_id', 'terms' => $genre_ids ) ),
			) );
			$recs = $rq->posts;
		}
		$c = array( 'news' => $news, 'recs' => $recs );
		set_transient( $key, $c, 12 * HOUR_IN_SECONDS );
		return $c;
	}

	/* ---------- render ---------- */

	public static function render( $post_id ) {
		$s       = self::settings();
		$title   = get_the_title( $post_id );
		$jp      = get_post_meta( $post_id, self::k( 'japanese', 'japanese' ), true );
		$en      = get_post_meta( $post_id, self::k( 'english', 'english' ), true );
		$rating  = get_post_meta( $post_id, self::k( 'rating', 'rating' ), true );
		$episode = get_post_meta( $post_id, self::k( 'episode', 'episode' ), true );
		$start   = get_post_meta( $post_id, self::k( 'start_date', 'start_date' ), true );
		$source  = get_post_meta( $post_id, self::k( 'karya_asli', 'karya_asli' ), true );
		$synop   = get_post_meta( $post_id, self::k( 'sinopsis', 'sinopsis' ), true );
		$trailer = get_post_meta( $post_id, self::k( 'video_trailer', 'video_trailer' ), true );
		$copy    = get_post_meta( $post_id, 'copyright', true );
		$staff   = self::parse_staff( get_post_meta( $post_id, self::k( 'staff', 'staff' ), true ) );
		$chars   = self::parse_characters( get_post_meta( $post_id, self::k( 'character', 'karakter' ), true ) );
		$links   = self::parse_links( get_post_meta( $post_id, self::k( 'streaming', 'streaming' ), true ) );
		$banner  = get_post_meta( $post_id, self::k( 'banner', 'header' ), true );
		$aid     = get_post_meta( $post_id, 'animeID', true );

		$director = get_post_meta( $post_id, self::k( 'sutradara', 'sutradara' ), true );
		if ( ! $director || '-' === trim( $director ) ) {
			$director = '';
			foreach ( $staff as $st ) {
				if ( 'director' === strtolower( $st['role'] ) ) { $director = $st['name']; break; }
			}
		}

		$format = self::terms( $post_id, self::tx( 'anime_format', 'format' ) );
		$season = self::terms( $post_id, self::tx( 'anime_season', 'musim' ) );
		$year   = self::terms( $post_id, self::tx( 'anime_year', 'anime_year' ) );
		$studio = self::terms( $post_id, self::tx( 'anime_studio', 'studi_animasi' ) );
		$genres = self::terms( $post_id, self::tx( 'anime_genre', 'anime_genres' ) );
		$tags   = self::terms( $post_id, self::tx( 'anime_tag', 'anime_tags' ) );

		$format_name = $format ? $format[0]->name : '';
		$season_lbl  = trim( ( $season ? self::season_en( $season[0]->name ) : '' ) . ' ' . ( $year ? $year[0]->name : '' ) );
		$studio_name = $studio ? $studio[0]->name : '';
		$ep_ok       = $episode && '-' !== $episode;
		$yt          = self::youtube_id( $trailer );

		$banner_url = '';
		if ( $banner ) {
			$banner_url = is_numeric( $banner ) ? wp_get_attachment_image_url( (int) $banner, 'full' ) : ( is_string( $banner ) && 0 === strpos( $banner, 'http' ) ? $banner : '' );
		}
		$cover = has_post_thumbnail( $post_id ) ? get_the_post_thumbnail( $post_id, 'medium_large', array( 'class' => 'gws-cover-img', 'alt' => 'Cover ' . $title, 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width: 760px) 120px, 240px' ) ) : '';

		$rel = self::related( $post_id, $title, wp_list_pluck( $genres, 'term_id' ) );

		$info = array_filter( array(
			'Format'       => $format_name,
			'Episode'      => $ep_ok ? $episode : '',
			'Mulai tayang' => $start,
			'Musim'        => $season_lbl,
			'Studio'       => $studio_name,
			'Sutradara'    => $director,
			'Karya asli'   => $source ? Translator::source_label( $source ) : '',
			'Skor'         => ( '' !== (string) $rating && '0' !== (string) $rating ) ? $rating . '/10' : '',
		) );

		$accent = ! empty( $s['accent'] ) ? $s['accent'] : ArchivePage::settings()['accent'];
		$main_chars = array_slice( $chars, 0, 8 );
		$more_chars = array_slice( $chars, 8 );
		$main_staff = array_slice( $staff, 0, 8 );
		$more_staff = array_slice( $staff, 8 );
		$main_tags  = array_slice( $tags, 0, 8 );
		$more_tags  = array_slice( $tags, 8 );
		$share_url  = rawurlencode( get_permalink( $post_id ) );
		$share_txt  = rawurlencode( $title );

		ob_start(); ?>
<div class="gws" style="--gws-accent:<?php echo esc_attr( $accent ); ?>">
	<section class="gws-hero">
		<div class="gws-banner"<?php echo $banner_url ? ' style="background-image:url(' . esc_url( $banner_url ) . ')"' : ''; ?>></div>
		<div class="gws-wrap gws-hero-inner">
			<div class="gws-cover"><?php echo $cover ? $cover : '<span class="gws-noimg">GwiGwi</span>'; ?></div>
			<div class="gws-head">
				<nav class="gws-crumb" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Beranda</a> › <a href="<?php echo esc_url( self::list_url() ); ?>">Anime</a> › <span><?php echo esc_html( $title ); ?></span></nav>
				<h1 class="gws-h1"><?php echo esc_html( $title ); ?></h1>
				<?php if ( $jp || $en ) : ?>
				<p class="gws-alt"><?php if ( $jp ) : ?><span lang="ja"><?php echo esc_html( $jp ); ?></span><?php endif; ?><?php if ( $jp && $en ) : ?> · <?php endif; ?><?php echo esc_html( $en ); ?></p>
				<?php endif; ?>
				<div class="gws-facts">
					<?php if ( isset( $info['Skor'] ) ) : ?><span class="gws-score"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3 6.9 7.5.7-5.7 5 1.7 7.4L12 18l-6.5 4 1.7-7.4-5.7-5 7.5-.7z"/></svg><?php echo esc_html( $info['Skor'] ); ?></span><?php endif; ?>
					<?php if ( $format_name ) : ?><span class="gws-fact"><?php echo esc_html( $format_name ); ?></span><?php endif; ?>
					<?php if ( $ep_ok ) : ?><span class="gws-fact"><?php echo esc_html( $episode ); ?> Episode</span><?php endif; ?>
					<?php if ( $season_lbl ) : ?><span class="gws-fact"><?php echo esc_html( $season_lbl ); ?></span><?php endif; ?>
					<?php if ( $studio_name ) : ?><a class="gws-fact gws-fact-link" href="<?php echo esc_url( ArchivePage::filter_url( $studio[0] ) ); ?>"><?php echo esc_html( $studio_name ); ?></a><?php endif; ?>
				</div>
				<div class="gws-actions">
					<?php if ( $yt ) : ?><a class="gws-btn" href="#trailer"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>Tonton Trailer</a><?php endif; ?>
					<?php if ( $links ) : ?><a class="gws-btn gws-btn-ghost" href="#tonton">Tonton di mana?</a><?php endif; ?>
					<details class="gws-share">
						<summary aria-label="Bagikan"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg></summary>
						<div class="gws-share-menu">
							<a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo $share_url; ?>" target="_blank" rel="noopener">Facebook</a>
							<a href="https://twitter.com/intent/tweet?url=<?php echo $share_url; ?>&amp;text=<?php echo $share_txt; ?>" target="_blank" rel="noopener">X / Twitter</a>
							<a href="https://wa.me/?text=<?php echo $share_txt . '%20' . $share_url; ?>" target="_blank" rel="noopener">WhatsApp</a>
							<a href="https://t.me/share/url?url=<?php echo $share_url; ?>&amp;text=<?php echo $share_txt; ?>" target="_blank" rel="noopener">Telegram</a>
						</div>
					</details>
				</div>
			</div>
		</div>
	</section>

	<div class="gws-wrap gws-body">
		<div class="gws-cols">
			<div class="gws-main">
				<?php if ( $synop ) : ?>
				<section class="gws-sec gws-o-synopsis">
					<h2 class="gws-h2">Sinopsis</h2>
					<div class="gws-synopsis"><?php echo wp_kses_post( wpautop( $synop ) ); ?></div>
					<?php if ( $genres ) : ?>
					<div class="gws-genres">
						<?php foreach ( $genres as $g ) : $gl = ArchivePage::filter_url( $g ); ?>
							<a class="gws-genre" href="<?php echo esc_url( $gl ); ?>"><?php echo esc_html( Translator::genre_label( $g->name ) ); ?></a>
						<?php endforeach; ?>
					</div>
					<?php endif; ?>
				</section>
				<?php endif; ?>

				<?php if ( $chars ) : ?>
				<section class="gws-sec gws-o-chars" aria-labelledby="gws-karakter">
					<h2 id="gws-karakter" class="gws-h2">Karakter &amp; Pengisi Suara</h2>
					<div class="gws-chars"><?php foreach ( $main_chars as $c ) { echo self::char_card( $c ); } ?></div>
					<?php if ( $more_chars ) : ?>
					<details class="gws-more">
						<summary>Lihat semua (<?php echo count( $chars ); ?>)</summary>
						<div class="gws-chars"><?php foreach ( $more_chars as $c ) { echo self::char_card( $c ); } ?></div>
					</details>
					<?php endif; ?>
				</section>
				<?php endif; ?>

				<?php if ( $yt ) : ?>
				<section class="gws-sec gws-o-trailer" id="trailer">
					<h2 class="gws-h2">Trailer</h2>
					<div class="gws-video" data-gws-yt="<?php echo esc_attr( $yt ); ?>">
						<button type="button" class="gws-video-btn" aria-label="Putar trailer <?php echo esc_attr( $title ); ?>">
							<img src="https://i.ytimg.com/vi/<?php echo esc_attr( $yt ); ?>/hqdefault.jpg" alt="" loading="lazy" width="480" height="360">
							<span class="gws-play"><svg aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>
						</button>
					</div>
				</section>
				<?php endif; ?>

				<?php if ( $staff ) : ?>
				<section class="gws-sec gws-o-staff">
					<h2 class="gws-h2">Staf</h2>
					<dl class="gws-staff"><?php foreach ( $main_staff as $st ) { echo self::staff_row( $st ); } ?></dl>
					<?php if ( $more_staff ) : ?>
					<details class="gws-more">
						<summary>Lihat staf lengkap (<?php echo count( $staff ); ?>)</summary>
						<dl class="gws-staff"><?php foreach ( $more_staff as $st ) { echo self::staff_row( $st ); } ?></dl>
					</details>
					<?php endif; ?>
				</section>
				<?php endif; ?>

				<?php if ( $rel['news'] ) : ?>
				<section class="gws-sec gws-o-news">
					<h2 class="gws-h2">Berita Terkait di GwiGwi</h2>
					<div class="gws-news">
						<?php foreach ( $rel['news'] as $nid ) : ?>
						<a class="gws-news-item" href="<?php echo esc_url( get_permalink( $nid ) ); ?>">
							<span class="gws-news-img"><?php echo get_the_post_thumbnail( $nid, 'medium', array( 'loading' => 'lazy', 'alt' => '' ) ); ?></span>
							<span class="gws-news-text"><span class="gws-news-title"><?php echo esc_html( get_the_title( $nid ) ); ?></span><span class="gws-news-date"><?php echo esc_html( get_the_date( '', $nid ) ); ?></span></span>
						</a>
						<?php endforeach; ?>
					</div>
				</section>
				<?php endif; ?>
			</div>

			<aside class="gws-side">
				<?php if ( $info ) : ?>
				<section class="gws-box gws-o-info">
					<h2 class="gws-h3">Informasi</h2>
					<dl class="gws-info">
						<?php foreach ( $info as $k => $v ) : ?><div><dt><?php echo esc_html( $k ); ?></dt><dd><?php echo esc_html( $v ); ?></dd></div><?php endforeach; ?>
					</dl>
				</section>
				<?php endif; ?>
				<?php if ( $links ) : ?>
				<section class="gws-box gws-o-links" id="tonton">
					<h2 class="gws-h3">Tonton &amp; Link Resmi</h2>
					<div class="gws-links">
						<?php foreach ( $links as $l ) : ?><a href="<?php echo esc_url( $l['url'] ); ?>" target="_blank" rel="noopener nofollow"><span><?php echo esc_html( $l['site'] ); ?></span><span aria-hidden="true">↗</span></a><?php endforeach; ?>
					</div>
				</section>
				<?php endif; ?>
				<?php if ( $tags ) : ?>
				<section class="gws-box gws-o-tags">
					<h2 class="gws-h3">Tag</h2>
					<div class="gws-tags">
						<?php foreach ( $main_tags as $t ) { echo self::tag_link( $t ); } ?>
						<?php if ( $more_tags ) : ?>
						<details class="gws-tags-more"><summary>+<?php echo count( $more_tags ); ?> lainnya</summary><div class="gws-tags"><?php foreach ( $more_tags as $t ) { echo self::tag_link( $t ); } ?></div></details>
						<?php endif; ?>
					</div>
				</section>
				<?php endif; ?>
			</aside>
		</div>

		<?php if ( $rel['recs'] ) : ?>
		<section class="gws-sec" aria-labelledby="gws-mirip">
			<h2 id="gws-mirip" class="gws-h2">Rekomendasi Anime Mirip</h2>
			<div class="gws-recs">
				<?php foreach ( $rel['recs'] as $rid ) : ?>
				<a class="gws-rec" href="<?php echo esc_url( get_permalink( $rid ) ); ?>">
					<span class="gws-rec-cover"><?php echo get_the_post_thumbnail( $rid, 'medium_large', array( 'loading' => 'lazy', 'alt' => get_the_title( $rid ), 'sizes' => '(max-width: 760px) 30vw, 190px' ) ); ?></span>
					<span class="gws-rec-title"><?php echo esc_html( get_the_title( $rid ) ); ?></span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>
		<?php endif; ?>

		<footer class="gws-copy">
			<?php if ( $copy ) : ?><p class="gws-copy-main"><?php echo esc_html( $copy ); ?></p><?php endif; ?>
			<p><?php echo esc_html( $s['copyright'] ); ?><?php if ( $aid ) : ?> <a href="https://anilist.co/anime/<?php echo (int) $aid; ?>" target="_blank" rel="noopener nofollow">Lihat di AniList</a><?php endif; ?></p>
		</footer>
	</div>
</div>
<?php
		// schema.org
		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => ( 'Movie' === $format_name ) ? 'Movie' : 'TVSeries',
			'name'     => $title,
			'url'      => get_permalink( $post_id ),
		);
		$alt = array_values( array_filter( array( $jp, $en ) ) );
		if ( $alt ) { $schema['alternateName'] = $alt; }
		if ( has_post_thumbnail( $post_id ) ) { $schema['image'] = get_the_post_thumbnail_url( $post_id, 'full' ); }
		if ( $synop ) { $schema['description'] = wp_trim_words( wp_strip_all_tags( $synop ), 60, '…' ); }
		if ( $genres ) { $schema['genre'] = wp_list_pluck( $genres, 'name' ); }
		if ( $ep_ok && 'Movie' !== $format_name && is_numeric( $episode ) ) { $schema['numberOfEpisodes'] = (int) $episode; }
		$iso = self::iso_date( $start );
		if ( $iso ) { $schema[ 'Movie' === $format_name ? 'datePublished' : 'startDate' ] = $iso; }
		if ( $studio_name ) { $schema['productionCompany'] = array( '@type' => 'Organization', 'name' => $studio_name ); }
		if ( $director ) { $schema['director'] = array( '@type' => 'Person', 'name' => $director ); }
		if ( $chars ) {
			$schema['actor'] = array_map( function ( $c ) { return array( '@type' => 'Person', 'name' => $c['va'] ); }, array_slice( array_filter( $chars, function ( $c ) { return '' !== $c['va']; } ), 0, 10 ) );
			$schema['actor'] = array_values( $schema['actor'] );
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $schema ) . '</script>';

		return ob_get_clean();
	}

	private static function char_card( $c ) {
		ob_start(); ?>
		<div class="gws-char">
			<span class="gws-char-img"><?php if ( $c['image'] ) : ?><img src="<?php echo esc_url( $c['image'] ); ?>" alt="<?php echo esc_attr( $c['name'] ); ?>" loading="lazy" width="52" height="72"><?php endif; ?></span>
			<span class="gws-char-name"><?php echo esc_html( $c['name'] ); ?></span>
			<span class="gws-char-va"><?php echo esc_html( $c['va'] ? $c['va'] : '–' ); ?><small>Pengisi suara</small></span>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function staff_row( $st ) {
		return '<div><dt>' . esc_html( Translator::role_label( $st['role'] ) ) . '</dt><dd>' . esc_html( $st['name'] ) . '</dd></div>';
	}

	private static function tag_link( $t ) {
		$l = ArchivePage::filter_url( $t );
		return '<a class="gws-tag" href="' . esc_url( $l ) . '">' . esc_html( $t->name ) . '</a>';
	}

	/* ---------- admin ---------- */

	public function admin_menu() {
		add_submenu_page( 'view_anime', 'Halaman Single', 'Halaman Single', 'manage_options', self::PAGE_SLUG, array( $this, 'render_admin' ) );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_single_save' );
		$in = wp_unslash( $_POST );
		update_option( self::OPT, array(
			'enabled'   => empty( $in['enabled'] ) ? 0 : 1,
			'list_url'  => esc_url_raw( isset( $in['list_url'] ) ? $in['list_url'] : '' ),
			'copyright' => sanitize_text_field( isset( $in['copyright'] ) ? $in['copyright'] : '' ),
			'news'      => empty( $in['news'] ) ? 0 : 1,
			'tax_redirect' => empty( $in['tax_redirect'] ) ? 0 : 1,
			'accent'    => sanitize_hex_color( isset( $in['accent'] ) ? $in['accent'] : '' ) ?: '',
		) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&saved=1' ) );
		exit;
	}

	public function handle_snapshot() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_snapshot' );
		$ok = ContentTypes::jet_engine_active() ? ContentTypes::take_snapshot( true ) : false;
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&snap=' . ( $ok ? 1 : 0 ) ) );
		exit;
	}

	public function render_admin() {
		$s    = self::settings();
		$snap = ContentTypes::snapshot();
		$jet  = ContentTypes::jet_engine_active();
		$pt   = ContentTypes::post_type();
		$sample = get_posts( array( 'post_type' => $pt, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
		?>
		<div class="wrap">
			<h1>Halaman Single Anime</h1>
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Disimpan.</p></div><?php endif; ?>
			<?php if ( isset( $_GET['snap'] ) ) : ?><div class="notice notice-<?php echo $_GET['snap'] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo $_GET['snap'] ? 'Pengaturan CPT & taksonomi dari JetEngine berhasil disalin.' : 'Gagal: JetEngine harus aktif untuk menyalin pengaturan.'; ?></p></div><?php endif; ?>

			<div class="card" style="max-width:none">
				<h2 style="margin-top:0">Status CPT "<?php echo esc_html( $pt ); ?>" (persiapan lepas JetEngine)</h2>
				<p>JetEngine: <strong><?php echo $jet ? 'AKTIF' : 'TIDAK AKTIF'; ?></strong><br>
				Salinan pengaturan CPT &amp; taksonomi: <strong><?php echo $snap ? 'TERSIMPAN' : 'BELUM ADA'; ?></strong><?php if ( $snap && ! empty( $snap['taken'] ) ) : ?> (<?php echo esc_html( $snap['taken'] ); ?>)<?php endif; ?></p>
				<?php if ( $snap ) : ?>
					<p>URL anime: <code>/<?php echo esc_html( isset( $snap['args']['rewrite']['slug'] ) ? $snap['args']['rewrite']['slug'] : $pt ); ?>/judul-anime/</code> · Taksonomi: <code><?php echo esc_html( implode( ', ', array_keys( $snap['taxonomies'] ) ) ); ?></code></p>
				<?php endif; ?>
				<?php if ( $jet ) : ?>
					<p><?php echo $snap ? '✅ Aman untuk menonaktifkan JetEngine. Plugin ini akan mendaftarkan CPT &amp; taksonomi dengan pengaturan yang sama.' : 'Buka halaman ini sekali selagi JetEngine aktif supaya pengaturannya tersalin.'; ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="autonime_snapshot"><?php wp_nonce_field( 'autonime_snapshot' ); ?><?php submit_button( 'Salin ulang dari JetEngine', 'secondary', 'submit', false ); ?></form>
				<?php else : ?>
					<p><?php echo $snap ? '✅ CPT &amp; taksonomi didaftarkan oleh plugin Autonime.' : '⚠️ Belum ada salinan dari JetEngine, jadi dipakai pengaturan bawaan (URL /' . esc_html( $pt ) . '/judul/). Kalau URL taksonomi berbeda dari sebelumnya, aktifkan JetEngine sebentar lalu buka halaman ini.'; ?></p>
				<?php endif; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="autonime_single_save">
				<?php wp_nonce_field( 'autonime_single_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Template Autonime</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> Pakai template halaman single dari plugin ini</label><p class="description">Menggantikan template single anime dari Elementor/JetEngine. Header &amp; footer tetap dari tema. Matikan untuk kembali ke template lama.<?php if ( $sample ) : ?> Contoh: <a href="<?php echo esc_url( get_permalink( $sample[0] ) ); ?>" target="_blank">lihat satu halaman anime</a>.<?php endif; ?></p></td></tr>
					<tr><th scope="row"><label for="gws-list">URL halaman daftar anime</label></th><td><input id="gws-list" type="url" class="regular-text" name="list_url" value="<?php echo esc_attr( $s['list_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/anime/' ) ); ?>"><p class="description">Untuk link breadcrumb "Anime". Kosongkan untuk otomatis.</p></td></tr>
					<tr><th scope="row"><label for="gws-copy">Teks copyright umum</label></th><td><input id="gws-copy" type="text" class="large-text" name="copyright" value="<?php echo esc_attr( $s['copyright'] ); ?>"><p class="description">Tampil di paling bawah setiap halaman anime. Copyright khusus per anime diisi di kolom "Copyright" saat edit anime.</p></td></tr>
					<tr><th scope="row">Halaman genre/tag/studio</th><td><label><input type="checkbox" name="tax_redirect" value="1" <?php checked( $s['tax_redirect'] ); ?>> Alihkan ke halaman daftar anime dengan filter aktif</label><p class="description">Contoh: /anime-genres/comedy/ → <?php echo esc_html( ArchivePage::list_url() ); ?>?gnr=comedy (redirect 301).</p></td></tr>
					<tr><th scope="row">Berita terkait</th><td><label><input type="checkbox" name="news" value="1" <?php checked( $s['news'] ); ?>> Tampilkan artikel GwiGwi yang menyebut judul anime</label></td></tr>
					<tr><th scope="row"><label for="gws-accent">Warna aksen</label></th><td><input id="gws-accent" type="text" class="regular-text" name="accent" value="<?php echo esc_attr( $s['accent'] ); ?>" placeholder="ikut Halaman Daftar"></td></tr>
				</table>
				<?php submit_button( 'Simpan' ); ?>
			</form>
		</div>
		<?php
	}
}
