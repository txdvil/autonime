<?php
namespace PXA\Application;

/**
 * Auto Import: menarik anime baru dari AniList secara terjadwal (WP-Cron)
 * dan menyimpannya sebagai Draft. Publish tetap manual.
 */
class AutoImport {

	const HOOK       = 'autonime_auto_import_event';
	const OPT        = 'autonime_auto_settings';
	const OPT_LOG    = 'autonime_auto_log';
	const OPT_SEEN   = 'autonime_seen_ids';
	const LOCK       = 'autonime_auto_lock';
	const PAGE_SLUG  = 'autonime_auto_import';

	public static function defaults() {
		return array(
			'enabled'       => 0,
			'interval'      => 'autonime_6h',
			'sources'       => array( 'current_season', 'next_season' ),
			'formats'       => array( 'TV', 'MOVIE', 'ONA', 'OVA' ),
			'max_per_run'   => 5,
			'status'        => 'draft',
			'author'        => 0,
			'exclude_adult' => 1,
			'email'         => 0,
			'custom_season' => 'WINTER',
			'custom_year'   => (int) gmdate( 'Y' ),
			'cov_from'      => 2015,
			'cov_to'        => 0,
			'mention_ai'    => 1,
			'mention_days'  => 180,
		);
	}

	public static function season_labels() {
		return array( 'WINTER' => 'Winter (Musim Dingin)', 'SPRING' => 'Spring (Musim Semi)', 'SUMMER' => 'Summer (Musim Panas)', 'FALL' => 'Fall (Musim Gugur)' );
	}

	public static function year_options() {
		$max = (int) current_time( 'Y' ) + 1;
		return range( $max, 1970 );
	}

	public static function get_settings() {
		$s = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public static function source_labels() {
		return array(
			'mentions'       => 'Disebut di artikel GwiGwi (diprioritaskan)',
			'current_season' => 'Anime musim ini',
			'next_season'    => 'Anime musim depan (upcoming)',
			'airing'         => 'Sedang tayang (semua musim)',
			'trending'       => 'Trending di AniList',
			'custom'         => 'Musim & tahun tertentu (pilih di bawah)',
		);
	}

	public static function format_labels() {
		return array(
			'TV' => 'TV Show', 'TV_SHORT' => 'TV Short', 'MOVIE' => 'Movie',
			'ONA' => 'ONA', 'OVA' => 'OVA', 'SPECIAL' => 'Special', 'MUSIC' => 'Music',
		);
	}

	public static function interval_labels() {
		return array(
			'hourly'      => 'Tiap 1 jam',
			'autonime_6h' => 'Tiap 6 jam',
			'twicedaily'  => 'Tiap 12 jam',
			'daily'       => 'Sekali sehari',
		);
	}

	public function initialize() {
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
		add_action( self::HOOK, array( $this, 'cron_run' ) );
		add_action( 'init', array( $this, 'ensure_schedule' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 20 );
		add_action( 'admin_post_autonime_auto_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_autonime_auto_run', array( $this, 'handle_run' ) );
		add_action( 'admin_post_autonime_auto_reset_seen', array( $this, 'handle_reset_seen' ) );
		add_action( 'admin_post_autonime_coverage_refresh', array( $this, 'handle_coverage_refresh' ) );
		add_action( 'admin_notices', array( $this, 'admin_notice' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_auto_drafts' ) );
	}

	/* ---------------- Cron ---------------- */

	public function cron_schedules( $schedules ) {
		$schedules['autonime_6h'] = array( 'interval' => 6 * HOUR_IN_SECONDS, 'display' => 'Every 6 hours (Autonime)' );
		return $schedules;
	}

	/** Jadwalkan ulang kalau aktif tapi belum terjadwal, hapus jadwal kalau nonaktif. */
	public function ensure_schedule() {
		$s    = self::get_settings();
		$next = wp_next_scheduled( self::HOOK );
		if ( $s['enabled'] && ! $next ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, $s['interval'], self::HOOK );
		} elseif ( ! $s['enabled'] && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		$s = self::get_settings();
		if ( $s['enabled'] ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, $s['interval'], self::HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
		delete_transient( self::LOCK );
	}

	public function cron_run() {
		$s = self::get_settings();
		if ( $s['enabled'] ) {
			self::run( 'cron' );
		}
	}

	/* ---------------- Proses utama ---------------- */

	/**
	 * $override (opsional, untuk "Tarik Sekarang" dengan musim tertentu):
	 *   season, year, max
	 */
	public static function run( $trigger = 'manual', $override = array() ) {
		if ( get_transient( self::LOCK ) ) {
			return array( 'imported' => array(), 'errors' => array( 'Proses lain sedang berjalan, coba lagi beberapa menit lagi.' ) );
		}
		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 );
		}

		$s         = self::get_settings();
		$note      = '';
		if ( ! empty( $override['season'] ) && ! empty( $override['year'] ) ) {
			$s['sources']       = array( 'custom' );
			$s['custom_season'] = $override['season'];
			$s['custom_year']   = (int) $override['year'];
			if ( ! empty( $override['max'] ) ) {
				$s['max_per_run'] = (int) $override['max'];
			}
		}
		if ( in_array( 'custom', (array) $s['sources'], true ) ) {
			$note = $s['custom_season'] . ' ' . $s['custom_year'];
		}
		$post_type = get_option( 'ani_post_type' ) ? get_option( 'ani_post_type' ) : 'anime';
		$seen      = get_option( self::OPT_SEEN, array() );
		$seen      = is_array( $seen ) ? $seen : array();
		$max       = max( 1, min( 30, (int) $s['max_per_run'] ) );
		$formats   = array_intersect( (array) $s['formats'], array_keys( self::format_labels() ) );
		$author    = (int) $s['author'];
		if ( ! $author || ! get_userdata( $author ) ) {
			$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
			$author = $admins ? (int) $admins[0] : 0;
		}

		$imported  = array();
		$errors    = array();
		$skipped   = 0;
		$importer  = new ViewPage();
		$stop      = false;

		// 0) anime yang disebut di artikel GwiGwi: pindai artikel, cocokkan ke AniList, impor lebih dulu
		if ( in_array( 'mentions', (array) $s['sources'], true ) && empty( $override['season'] ) ) {
			$scan = MentionScanner::scan( 20 );
			$res  = MentionScanner::resolve( 8 );
			foreach ( array( $scan['error'], $res['error'] ) as $e ) {
				if ( $e ) {
					$errors[] = $e;
				}
			}
			foreach ( MentionScanner::importable() as $e ) {
				if ( $stop || count( $imported ) >= $max ) {
					break;
				}
				$aid = (int) $e['aid'];
				if ( isset( $seen[ $aid ] ) ) {
					MentionScanner::mark_aid( $aid, 'seen' );
					continue;
				}
				sleep( 2 );
				$r = self::import_one( $aid, $trigger, $s, $author, $importer );
				$seen[ $aid ] = 1;
				if ( $r['ok'] ) {
					$imported[] = array( 'id' => $r['id'], 'title' => $r['title'] . ' (disebut di ' . (int) $e['count'] . ' artikel)' );
				} elseif ( $r['error'] ) {
					$errors[] = $r['error'];
					if ( Anilist::$rate_limited ) {
						$stop = true;
					}
				} else {
					$skipped++;
				}
			}
		}

		foreach ( (array) $s['sources'] as $source ) {
			if ( $stop || count( $imported ) >= $max ) {
				break;
			}
			if ( 'mentions' === $source ) {
				continue;
			}
			// maksimal 3 halaman (150 anime) per sumber per jalan
			for ( $page = 1; $page <= 3; $page++ ) {
				if ( $stop || count( $imported ) >= $max ) {
					break;
				}
				$list = Anilist::list_media( $source, $formats, $page, 50, ! empty( $s['exclude_adult'] ), $s['custom_season'], $s['custom_year'] );
				if ( null === $list ) {
					$errors[] = Anilist::$last_error;
					$stop = Anilist::$rate_limited;
					break;
				}

				foreach ( $list['media'] as $m ) {
					if ( count( $imported ) >= $max ) {
						break;
					}
					$aid = (int) $m->id;
					if ( isset( $seen[ $aid ] ) ) {
						continue;
					}
					if ( self::already_exists( $aid, $m->title->romaji, $post_type ) ) {
						$seen[ $aid ] = 1;
						$skipped++;
						continue;
					}

					sleep( 2 ); // jaga-jaga rate limit AniList
					$data = Anilist::get_import_data( $aid );
					if ( ! $data ) {
						$errors[] = 'ID ' . $aid . ': ' . Anilist::$last_error;
						if ( Anilist::$rate_limited ) {
							$stop = true;
							break;
						}
						continue;
					}

					try {
						$res = $importer->do_import( wp_slash( $data ), array(
							'author' => $author,
							'status' => ( 'pending' === $s['status'] ) ? 'pending' : 'draft',
							'auto'   => true,
						) );
					} catch ( \Throwable $e ) {
						$errors[] = $data['romaji'] . ': ' . $e->getMessage();
						continue;
					}

					$seen[ $aid ] = 1;
					if ( ! empty( $res['id'] ) && 'Sukses Input' === $res['message'] ) {
						$imported[] = array( 'id' => (int) $res['id'], 'title' => $data['romaji'] );
					} else {
						$skipped++;
					}
				}

				if ( empty( $list['has_next'] ) ) {
					break;
				}
			}
		}

		update_option( self::OPT_SEEN, $seen, false );
		self::log( $trigger, $imported, $skipped, $errors, $note );

		if ( $imported && ! empty( $s['email'] ) ) {
			self::send_email( $imported );
		}

		delete_transient( self::LOCK );
		return array( 'imported' => $imported, 'errors' => $errors, 'skipped' => $skipped );
	}

	/**
	 * Impor satu anime berdasarkan ID AniList (dipakai antrean "disebut di artikel").
	 * @return array ok, id, title, error
	 */
	public static function import_one( $aid, $trigger = 'manual', $s = null, $author = 0, $importer = null ) {
		$s = $s ? $s : self::get_settings();
		$post_type = get_option( 'ani_post_type' ) ? get_option( 'ani_post_type' ) : 'anime';
		if ( ! $author ) {
			$author = (int) $s['author'];
			if ( ! $author || ! get_userdata( $author ) ) {
				$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
				$author = $admins ? (int) $admins[0] : 0;
			}
		}
		if ( self::already_exists( $aid, '', $post_type ) ) {
			MentionScanner::mark_aid( $aid, 'exists' );
			return array( 'ok' => false, 'id' => 0, 'title' => '', 'error' => '' );
		}
		$data = Anilist::get_import_data( $aid );
		if ( ! $data ) {
			return array( 'ok' => false, 'id' => 0, 'title' => '', 'error' => 'ID ' . $aid . ': ' . Anilist::$last_error );
		}
		$importer = $importer ? $importer : new ViewPage();
		try {
			$res = $importer->do_import( wp_slash( $data ), array(
				'author' => $author,
				'status' => ( 'pending' === $s['status'] ) ? 'pending' : 'draft',
				'auto'   => true,
			) );
		} catch ( \Throwable $e ) {
			return array( 'ok' => false, 'id' => 0, 'title' => $data['romaji'], 'error' => $data['romaji'] . ': ' . $e->getMessage() );
		}
		$seen = get_option( self::OPT_SEEN, array() );
		$seen = is_array( $seen ) ? $seen : array();
		$seen[ (int) $aid ] = 1;
		update_option( self::OPT_SEEN, $seen, false );
		if ( ! empty( $res['id'] ) && 'Sukses Input' === $res['message'] ) {
			MentionScanner::mark_aid( $aid, 'imported' );
			if ( 'manual' === $trigger ) {
				self::log( 'manual', array( array( 'id' => (int) $res['id'], 'title' => $data['romaji'] ) ), 0, array(), 'disebut di artikel' );
			}
			return array( 'ok' => true, 'id' => (int) $res['id'], 'title' => $data['romaji'], 'error' => '' );
		}
		MentionScanner::mark_aid( $aid, 'exists' );
		return array( 'ok' => false, 'id' => 0, 'title' => $data['romaji'], 'error' => '' );
	}

	/** Cek apakah anime sudah ada (berdasarkan animeID atau judul), termasuk draft & sampah. */
	public static function already_exists( $anime_id, $title, $post_type ) {
		$found = get_posts( array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
			'meta_key'       => 'animeID',
			'meta_value'     => $anime_id,
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		) );
		if ( $found ) {
			return true;
		}
		if ( $title ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
			return (bool) post_exists( $title, '', '', $post_type );
		}
		return false;
	}

	private static function log( $trigger, $imported, $skipped, $errors, $note = '' ) {
		$log = get_option( self::OPT_LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, array(
			'time'     => current_time( 'mysql' ),
			'trigger'  => $trigger,
			'note'     => $note,
			'imported' => $imported,
			'skipped'  => $skipped,
			'errors'   => array_slice( array_filter( $errors ), 0, 10 ),
		) );
		update_option( self::OPT_LOG, array_slice( $log, 0, 20 ), false );
	}

	private static function send_email( $imported ) {
		$lines = array();
		foreach ( $imported as $item ) {
			$lines[] = '- ' . $item['title'] . ' : ' . admin_url( 'post.php?post=' . $item['id'] . '&action=edit' );
		}
		wp_mail(
			get_option( 'admin_email' ),
			sprintf( '[%s] %d anime baru menunggu review', get_bloginfo( 'name' ), count( $imported ) ),
			"Auto Import Anime menambahkan draft berikut:\n\n" . implode( "\n", $lines ) . "\n\nSilakan review lalu publish secara manual."
		);
	}

	/* ---------------- Admin ---------------- */

	public static function drafts_count() {
		$post_type = get_option( 'ani_post_type' ) ? get_option( 'ani_post_type' ) : 'anime';
		$q = new \WP_Query( array(
			'post_type'      => $post_type,
			'post_status'    => array( 'draft', 'pending' ),
			'meta_key'       => '_autonime_auto',
			'fields'         => 'ids',
			'posts_per_page' => 1,
		) );
		return (int) $q->found_posts;
	}

	public static function drafts_url() {
		$post_type = get_option( 'ani_post_type' ) ? get_option( 'ani_post_type' ) : 'anime';
		return admin_url( 'edit.php?post_type=' . $post_type . '&autonime_auto=1' );
	}

	/** Filter daftar post: edit.php?post_type=anime&autonime_auto=1 -> hanya draft hasil auto import */
	public function filter_auto_drafts( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || empty( $_GET['autonime_auto'] ) ) {
			return;
		}
		global $pagenow;
		if ( 'edit.php' !== $pagenow ) {
			return;
		}
		$query->set( 'meta_key', '_autonime_auto' );
		if ( empty( $_GET['post_status'] ) ) {
			$query->set( 'post_status', array( 'draft', 'pending' ) );
		}
	}

	public function admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( isset( $_GET['page'] ) && self::PAGE_SLUG === $_GET['page'] ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = get_option( 'ani_post_type' ) ? get_option( 'ani_post_type' ) : 'anime';
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'edit-' . $post_type ), true ) ) {
			return;
		}
		$count = self::drafts_count();
		if ( $count < 1 ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>Auto Import Anime:</strong> %d anime baru menunggu review. <a href="%s">Lihat draft &rarr;</a></p></div>',
			$count,
			esc_url( self::drafts_url() )
		);
	}

	public function admin_menu() {
		add_submenu_page( 'view_anime', 'Auto Import', 'Auto Import', 'manage_options', self::PAGE_SLUG, array( $this, 'render_page' ) );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_auto_save' );

		$in = wp_unslash( $_POST );
		$s  = array(
			'enabled'       => empty( $in['enabled'] ) ? 0 : 1,
			'interval'      => ( isset( $in['interval'] ) && array_key_exists( $in['interval'], self::interval_labels() ) ) ? $in['interval'] : 'autonime_6h',
			'sources'       => array_values( array_intersect( (array) ( isset( $in['sources'] ) ? $in['sources'] : array() ), array_keys( self::source_labels() ) ) ),
			'formats'       => array_values( array_intersect( (array) ( isset( $in['formats'] ) ? $in['formats'] : array() ), array_keys( self::format_labels() ) ) ),
			'max_per_run'   => max( 1, min( 30, (int) ( isset( $in['max_per_run'] ) ? $in['max_per_run'] : 5 ) ) ),
			'status'        => ( isset( $in['status'] ) && 'pending' === $in['status'] ) ? 'pending' : 'draft',
			'author'        => isset( $in['author'] ) ? (int) $in['author'] : 0,
			'exclude_adult' => empty( $in['exclude_adult'] ) ? 0 : 1,
			'email'         => empty( $in['email'] ) ? 0 : 1,
			'custom_season' => ( isset( $in['custom_season'] ) && array_key_exists( $in['custom_season'], self::season_labels() ) ) ? $in['custom_season'] : 'WINTER',
			'cov_from'      => (int) self::get_settings()['cov_from'],
			'cov_to'        => (int) self::get_settings()['cov_to'],
			'mention_ai'    => empty( $in['mention_ai'] ) ? 0 : 1,
			'mention_days'  => max( 7, min( 3650, (int) ( isset( $in['mention_days'] ) ? $in['mention_days'] : 180 ) ) ),
			'custom_year'   => ( isset( $in['custom_year'] ) && in_array( (int) $in['custom_year'], self::year_options(), true ) ) ? (int) $in['custom_year'] : (int) current_time( 'Y' ),
		);
		update_option( self::OPT, $s );
		self::reschedule();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&saved=1' ) );
		exit;
	}

	public function handle_run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_auto_run' );
		$in       = wp_unslash( $_POST );
		$override = array();
		if ( ! empty( $in['run_season'] ) && array_key_exists( $in['run_season'], self::season_labels() )
			&& ! empty( $in['run_year'] ) && in_array( (int) $in['run_year'], self::year_options(), true ) ) {
			$override = array(
				'season' => $in['run_season'],
				'year'   => (int) $in['run_year'],
				'max'    => max( 1, min( 30, (int) ( isset( $in['run_max'] ) ? $in['run_max'] : 5 ) ) ),
			);
		}
		$res = self::run( 'manual', $override );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&ran=' . count( $res['imported'] ) ) );
		exit;
	}

	public function handle_reset_seen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_auto_reset_seen' );
		delete_option( self::OPT_SEEN );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&reset=1' ) );
		exit;
	}

	/* ---------------- Kelengkapan per musim & tahun ---------------- */

	const OPT_COVERAGE = 'autonime_coverage';

	public static function coverage_years() {
		$s    = self::get_settings();
		$max  = (int) current_time( 'Y' ) + 1;
		$to   = (int) $s['cov_to'] ? min( (int) $s['cov_to'], $max ) : $max;
		$from = max( 1970, min( (int) $s['cov_from'], $to ) );
		return range( $to, $from );
	}

	/**
	 * Daftar ID AniList untuk satu musim (dihitung pasti dengan membaca semua halaman).
	 * Catatan: pageInfo.total dari AniList tidak akurat (sering mentok 5000), jadi tidak dipakai.
	 * Satu request mengambil sampai 3 halaman x 50 anime sekaligus.
	 */
	public static function coverage_fetch_season( $season, $year ) {
		$s = self::get_settings();
		$formats = array_values( array_intersect( (array) $s['formats'], array_keys( self::format_labels() ) ) );
		$ids  = array();
		$page = 1;
		for ( $round = 0; $round < 6; $round++ ) {
			$parts = array();
			for ( $k = 0; $k < 3; $k++ ) {
				$parts[] = 'p' . $k . ': Page(page: ' . ( $page + $k ) . ', perPage: 50) { pageInfo { hasNextPage } media(type: ANIME, season: ' . $season . ', seasonYear: $y, format_in: $f, isAdult: $a, sort: ID) { id } }';
			}
			$query = 'query ($y: Int, $f: [MediaFormat], $a: Boolean) { ' . implode( ' ', $parts ) . ' }';
			$vars  = array( 'y' => (int) $year, 'f' => $formats ? $formats : null, 'a' => ! empty( $s['exclude_adult'] ) ? false : null );
			if ( $round > 0 ) {
				sleep( 2 );
			}
			$data = Anilist::request( $query, $vars );
			if ( ! $data ) {
				return null;
			}
			$more = false;
			for ( $k = 0; $k < 3; $k++ ) {
				$pk = 'p' . $k;
				if ( empty( $data->$pk ) ) {
					continue;
				}
				foreach ( (array) $data->$pk->media as $m ) {
					$ids[] = (int) $m->id;
				}
				$more = ! empty( $data->$pk->pageInfo->hasNextPage );
			}
			if ( ! $more ) {
				break;
			}
			$page += 3;
		}
		return array_values( array_unique( $ids ) );
	}

	/** Empat musim satu tahun: [ 'WINTER' => [id,...], ... ] */
	public static function coverage_fetch_year( $year ) {
		$out = array();
		foreach ( array( 'WINTER', 'SPRING', 'SUMMER', 'FALL' ) as $i => $season ) {
			if ( $i > 0 ) {
				sleep( 2 );
			}
			$ids = self::coverage_fetch_season( $season, $year );
			if ( null === $ids ) {
				return null;
			}
			$out[ $season ] = $ids;
		}
		return $out;
	}

	/** Semua ID AniList yang sudah ada di website (terbit, draft, dll; bukan sampah) */
	public static function wp_anilist_ids() {
		static $ids = null;
		if ( null !== $ids ) {
			return $ids;
		}
		global $wpdb;
		$pt = get_option( 'ani_post_type' ) ? get_option( 'ani_post_type' ) : 'anime';
		$col = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = 'animeID' AND p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft','inherit')",
			$pt
		) );
		$ids = array_flip( array_map( 'intval', $col ) );
		return $ids;
	}

	/** Jumlah anime musim itu yang sudah ada di website (semua status kecuali sampah) */
	public static function coverage_wp_count( $season, $year ) {
		$s   = self::get_settings();
		$map = array( 'WINTER' => 'Musim Dingin', 'SPRING' => 'Musim Semi', 'SUMMER' => 'Musim Panas', 'FALL' => 'Musim Gugur' );
		$fmt = array( 'TV' => 'TV Show', 'TV_SHORT' => 'TV Short', 'MOVIE' => 'Movie', 'ONA' => 'ONA', 'OVA' => 'OVA', 'SPECIAL' => 'Special', 'MUSIC' => 'Music' );
		$tax_season = get_option( 'anime_season' ) ? get_option( 'anime_season' ) : 'musim';
		$tax_year   = get_option( 'anime_year' ) ? get_option( 'anime_year' ) : 'anime_year';
		$tax_format = get_option( 'anime_format' ) ? get_option( 'anime_format' ) : 'format';
		$tq = array(
			'relation' => 'AND',
			array( 'taxonomy' => $tax_season, 'field' => 'name', 'terms' => $map[ $season ] ),
			array( 'taxonomy' => $tax_year, 'field' => 'name', 'terms' => (string) $year ),
		);
		$formats = array_intersect_key( $fmt, array_flip( (array) $s['formats'] ) );
		if ( $formats ) {
			$tq[] = array( 'taxonomy' => $tax_format, 'field' => 'name', 'terms' => array_values( $formats ) );
		}
		$q = new \WP_Query( array(
			'post_type'      => get_option( 'ani_post_type' ) ? get_option( 'ani_post_type' ) : 'anime',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'tax_query'      => $tq,
			'fields'         => 'ids',
			'posts_per_page' => 1,
		) );
		return (int) $q->found_posts;
	}

	public function handle_coverage_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_coverage_refresh' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}
		$in   = wp_unslash( $_POST );
		$s    = self::get_settings();
		$from = isset( $in['cov_from'] ) ? (int) $in['cov_from'] : (int) $s['cov_from'];
		$to   = isset( $in['cov_to'] ) ? (int) $in['cov_to'] : (int) $s['cov_to'];
		$s['cov_from'] = max( 1970, min( $from, (int) current_time( 'Y' ) + 1 ) );
		$s['cov_to']   = $to > 0 ? max( $s['cov_from'], min( $to, (int) current_time( 'Y' ) + 1 ) ) : 0;
		update_option( self::OPT, $s );

		$cov   = get_option( self::OPT_COVERAGE, array() );
		$cov   = is_array( $cov ) ? $cov : array();
		$only  = isset( $in['year'] ) ? (int) $in['year'] : 0;
		$years = $only ? array( $only ) : self::coverage_years();
		if ( ! $only ) {
			// dahulukan tahun yang belum pernah dihitung (atau masih format lama), lalu yang datanya paling lama
			usort( $years, function ( $a, $b ) use ( $cov ) {
				$ta = self::coverage_ok( $cov, $a ) ? $cov[ $a ]['time'] : '';
				$tb = self::coverage_ok( $cov, $b ) ? $cov[ $b ]['time'] : '';
				return strcmp( $ta, $tb );
			} );
		}
		$done  = 0;
		$err   = '';
		foreach ( $years as $i => $y ) {
			if ( $done >= 4 ) {
				break; // maksimal 4 tahun per klik (±40 detik) supaya tidak kena limit AniList / timeout
			}
			if ( $i > 0 ) {
				sleep( 2 );
			}
			$r = self::coverage_fetch_year( $y );
			if ( null === $r ) {
				$err = Anilist::$last_error;
				break;
			}
			$cov[ $y ] = array( 'seasons' => $r, 'time' => current_time( 'mysql' ), 'v' => 2 );
			$done++;
		}
		update_option( self::OPT_COVERAGE, $cov, false );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&cov=' . $done . ( $err ? '&cov_err=' . rawurlencode( $err ) : '' ) . '#kelengkapan' ) );
		exit;
	}

	/** Data tahun ini sudah format baru (daftar ID)? */
	public static function coverage_ok( $cov, $y ) {
		return isset( $cov[ $y ]['v'] ) && 2 === (int) $cov[ $y ]['v'] && ! empty( $cov[ $y ]['seasons'] );
	}

	private function render_coverage() {
		$s     = self::get_settings();
		$cov   = get_option( self::OPT_COVERAGE, array() );
		$cov   = is_array( $cov ) ? $cov : array();
		$years = self::coverage_years();
		$cur   = Anilist::season( 0 );
		$names = array( 'WINTER' => 'Winter', 'SPRING' => 'Spring', 'SUMMER' => 'Summer', 'FALL' => 'Fall' );
		$fmt_labels = array_intersect_key( self::format_labels(), array_flip( (array) $s['formats'] ) );
		$sum_t = 0; $sum_i = 0;
		$rows  = array();
		foreach ( $years as $y ) {
			$ok = self::coverage_ok( $cov, $y );
			$yr = array( 'year' => $y, 'seasons' => array(), 't' => null, 'i' => 0, 'time' => $ok ? $cov[ $y ]['time'] : '' );
			$wp = self::wp_anilist_ids();
			foreach ( array( 'WINTER', 'SPRING', 'SUMMER', 'FALL' ) as $se ) {
				if ( $ok ) {
					$list = (array) $cov[ $y ]['seasons'][ $se ];
					$t = count( $list );
					$i = 0;
					foreach ( $list as $aid ) {
						if ( isset( $wp[ (int) $aid ] ) ) { $i++; }
					}
				} else {
					$t = null;
					$i = self::coverage_wp_count( $se, $y ); // perkiraan dari musim/tahun sampai data AniList dihitung
				}
				$yr['seasons'][ $se ] = array( 't' => $t, 'i' => $i );
				$yr['i'] += $i;
				if ( null !== $t ) {
					$yr['t'] = (int) $yr['t'] + $t;
				}
			}
			if ( null !== $yr['t'] ) {
				$sum_t += $yr['t'];
				$sum_i += $yr['i'];
			}
			$rows[] = $yr;
		}
		$bar = function ( $i, $t ) {
			if ( null === $t ) {
				return '<span style="color:#8c8f94">–</span>';
			}
			$pct = $t > 0 ? min( 100, round( $i / $t * 100 ) ) : 100;
			$col = $pct >= 90 ? '#00a32a' : ( $pct >= 50 ? '#dba617' : '#d63638' );
			return '<div style="display:flex;align-items:center;gap:8px"><div style="flex:1;min-width:80px;height:8px;background:#f0f0f1;border-radius:4px;overflow:hidden"><div style="width:' . $pct . '%;height:100%;background:' . $col . '"></div></div><span style="min-width:36px;text-align:right">' . $pct . '%</span></div>';
		};
		?>
		<h2 id="kelengkapan">Kelengkapan per musim &amp; tahun</h2>
		<?php if ( isset( $_GET['cov'] ) ) : ?>
			<div class="notice notice-<?php echo ! empty( $_GET['cov_err'] ) ? 'warning' : 'success'; ?> is-dismissible"><p><?php echo (int) $_GET['cov']; ?> tahun diperbarui dari AniList.<?php $left = 0; $cv = get_option( self::OPT_COVERAGE, array() ); foreach ( self::coverage_years() as $yy ) { if ( ! self::coverage_ok( $cv, $yy ) ) { $left++; } } if ( $left ) { echo ' Masih ' . (int) $left . ' tahun belum dihitung, klik "Perbarui" lagi.'; } ?><?php if ( ! empty( $_GET['cov_err'] ) ) { echo ' Berhenti: ' . esc_html( wp_unslash( $_GET['cov_err'] ) ) . '. Klik lagi beberapa menit kemudian untuk melanjutkan.'; } ?></p></div>
		<?php endif; ?>
		<p>Jumlah anime di AniList dihitung pasti (daftar judul per musim) dengan filter yang sama dengan Auto Import: format <strong><?php echo esc_html( $fmt_labels ? implode( ', ', $fmt_labels ) : 'semua' ); ?></strong><?php echo ! empty( $s['exclude_adult'] ) ? ', tanpa anime 18+' : ''; ?>. "Sudah ada" dicocokkan lewat ID AniList tiap anime di website (terbit maupun draft).</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
			<input type="hidden" name="action" value="autonime_coverage_refresh">
			<?php wp_nonce_field( 'autonime_coverage_refresh' ); ?>
			<label>Dari tahun <input type="number" name="cov_from" value="<?php echo (int) $s['cov_from']; ?>" min="1970" max="<?php echo (int) current_time( 'Y' ) + 1; ?>" class="small-text"></label>
			<label>sampai <input type="number" name="cov_to" value="<?php echo (int) $s['cov_to'] ? (int) $s['cov_to'] : ''; ?>" placeholder="<?php echo (int) current_time( 'Y' ) + 1; ?>" min="1970" max="<?php echo (int) current_time( 'Y' ) + 1; ?>" class="small-text"></label>
			<?php submit_button( 'Perbarui data dari AniList', 'secondary', 'submit', false, array( 'onclick' => "this.value='Mengambil data, mohon tunggu...';" ) ); ?>
			<span class="description">Maksimal 4 tahun per klik (±40 detik); klik lagi untuk tahun berikutnya. Tahun yang belum dihitung didahulukan.</span>
		</form>

		<table class="widefat striped" style="max-width:1100px">
			<thead><tr><th style="width:170px">Tahun / Musim</th><th style="width:110px">Di AniList</th><th style="width:110px">Sudah ada</th><th style="width:110px">Kurang</th><th>Kelengkapan</th><th style="width:150px">Aksi</th></tr></thead>
			<tbody>
			<tr style="background:#f6f7f7"><th>Total (<?php echo esc_html( min( $years ) . '–' . max( $years ) ); ?>)</th><th><?php echo $sum_t ? number_format_i18n( $sum_t ) : '–'; ?></th><th><?php echo number_format_i18n( $sum_i ); ?></th><th><?php echo $sum_t ? number_format_i18n( max( 0, $sum_t - $sum_i ) ) : '–'; ?></th><td><?php echo $sum_t ? $bar( $sum_i, $sum_t ) : '–'; ?></td><td></td></tr>
			<?php foreach ( $rows as $r ) : $miss = null === $r['t'] ? null : max( 0, $r['t'] - $r['i'] ); ?>
				<tr style="border-top:2px solid #c3c4c7">
					<th><strong style="font-size:14px"><?php echo (int) $r['year']; ?></strong></th>
					<td><strong><?php echo null === $r['t'] ? '<span style="color:#8c8f94">belum dihitung</span>' : number_format_i18n( $r['t'] ); ?></strong></td>
					<td><strong><?php echo number_format_i18n( $r['i'] ); ?></strong></td>
					<td><strong style="color:<?php echo $miss ? '#d63638' : '#00a32a'; ?>"><?php echo null === $miss ? '–' : number_format_i18n( $miss ); ?></strong></td>
					<td><?php echo $bar( $r['i'], $r['t'] ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
							<input type="hidden" name="action" value="autonime_coverage_refresh"><input type="hidden" name="year" value="<?php echo (int) $r['year']; ?>">
							<?php wp_nonce_field( 'autonime_coverage_refresh' ); ?>
							<button type="submit" class="button-link" title="<?php echo $r['time'] ? esc_attr( 'Data AniList: ' . $r['time'] ) : ''; ?>">Hitung ulang <?php echo (int) $r['year']; ?></button>
						</form>
					</td>
				</tr>
				<?php foreach ( $r['seasons'] as $se => $c ) : $m = null === $c['t'] ? null : max( 0, $c['t'] - $c['i'] ); $is_cur = ( $se === $cur['season'] && (int) $r['year'] === (int) $cur['year'] ); ?>
				<tr>
					<td style="padding-left:28px"><?php echo esc_html( $names[ $se ] . ' ' . $r['year'] ); ?><?php if ( $is_cur ) : ?> <span style="background:#00a32a;color:#fff;border-radius:3px;padding:1px 6px;font-size:11px">musim ini</span><?php endif; ?></td>
					<td><?php echo null === $c['t'] ? '–' : number_format_i18n( $c['t'] ); ?></td>
					<td><?php echo number_format_i18n( $c['i'] ); ?></td>
					<td style="color:<?php echo $m ? '#d63638' : '#00a32a'; ?>"><?php echo null === $m ? '–' : number_format_i18n( $m ); ?></td>
					<td><?php echo $bar( $c['i'], $c['t'] ); ?></td>
					<td>
						<?php if ( $m ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
							<input type="hidden" name="action" value="autonime_auto_run">
							<input type="hidden" name="run_season" value="<?php echo esc_attr( $se ); ?>">
							<input type="hidden" name="run_year" value="<?php echo (int) $r['year']; ?>">
							<input type="hidden" name="run_max" value="<?php echo (int) min( 10, $m ); ?>">
							<?php wp_nonce_field( 'autonime_auto_run' ); ?>
							<button type="submit" class="button button-small" onclick="this.textContent='Menarik...';">Tarik <?php echo (int) min( 10, $m ); ?> anime</button>
						</form>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description" style="max-width:1100px">Catatan: data AniList terus bertambah, klik "Hitung ulang" untuk tahun berjalan sesekali. Anime yang pernah ditarik lalu draft-nya dihapus tidak ditarik ulang (lihat "Anime yang sudah pernah diproses"), jadi bisa tetap terhitung "kurang".</p>
		<?php
	}

	public function render_page() {
		$s     = self::get_settings();
		$log   = get_option( self::OPT_LOG, array() );
		$seen  = get_option( self::OPT_SEEN, array() );
		$next  = wp_next_scheduled( self::HOOK );
		$count = self::drafts_count();
		$cur   = Anilist::season( 0 );
		$nxt   = Anilist::season( 1 );
		?>
		<div class="wrap">
			<h1>Auto Import Anime</h1>

			<?php if ( isset( $_GET['saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Pengaturan disimpan.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['ran'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Selesai. <?php echo (int) $_GET['ran']; ?> anime baru ditambahkan sebagai draft. Detail ada di log di bawah.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['reset'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Daftar ID yang pernah diproses sudah dikosongkan.</p></div>
			<?php endif; ?>

			<div class="card" style="max-width:none">
				<h2 style="margin-top:0">Status</h2>
				<p>
					Auto import: <strong><?php echo $s['enabled'] ? '<span style="color:#00a32a">AKTIF</span>' : '<span style="color:#d63638">NONAKTIF</span>'; ?></strong><br>
					Jadwal berikutnya: <strong><?php echo $next ? esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next ), 'd M Y H:i' ) ) : '-'; ?></strong><br>
					Draft menunggu review: <strong><?php echo (int) $count; ?></strong>
					<?php if ( $count ) : ?> &mdash; <a href="<?php echo esc_url( self::drafts_url() ); ?>">lihat draft</a><?php endif; ?><br>
					Musim ini menurut AniList: <strong><?php echo esc_html( $cur['season'] . ' ' . $cur['year'] ); ?></strong>, musim depan: <strong><?php echo esc_html( $nxt['season'] . ' ' . $nxt['year'] ); ?></strong>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<input type="hidden" name="action" value="autonime_auto_run">
					<?php wp_nonce_field( 'autonime_auto_run' ); ?>
					<p style="margin:12px 0 8px">
						<label>Musim:
							<select name="run_season">
								<option value="">&mdash; pakai pengaturan di bawah &mdash;</option>
								<?php foreach ( self::season_labels() as $k => $v ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label style="margin-left:8px">Tahun:
							<select name="run_year">
								<?php foreach ( self::year_options() as $y ) : ?>
									<option value="<?php echo (int) $y; ?>" <?php selected( $y, (int) current_time( 'Y' ) ); ?>><?php echo (int) $y; ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label style="margin-left:8px">Jumlah:
							<input type="number" name="run_max" min="1" max="30" value="<?php echo (int) $s['max_per_run']; ?>" class="small-text">
						</label>
					</p>
					<?php submit_button( 'Tarik Sekarang', 'secondary', 'submit', false, array( 'onclick' => "this.value='Sedang menarik data, mohon tunggu...';" ) ); ?>
				</form>
				<p class="description">Pilih musim &amp; tahun untuk menarik musim tertentu sekali jalan (cocok untuk mengisi anime tahun-tahun yang terlewat). Biarkan "pakai pengaturan" untuk memakai pengaturan jadwal di bawah. Bisa memakan waktu hingga 1 menit.</p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="autonime_auto_save">
				<?php wp_nonce_field( 'autonime_auto_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Aktifkan</th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> Tarik anime baru secara otomatis</label></td>
					</tr>
					<tr>
						<th scope="row">Jadwal</th>
						<td><select name="interval">
							<?php foreach ( self::interval_labels() as $k => $v ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['interval'], $k ); ?>><?php echo esc_html( $v ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th scope="row">Sumber data</th>
						<td>
							<?php foreach ( self::source_labels() as $k => $v ) : ?>
								<label style="display:block"><input type="checkbox" name="sources[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $s['sources'], true ) ); ?>> <?php echo esc_html( $v ); ?></label>
							<?php endforeach; ?>
							<p style="margin:8px 0 0 24px">
								<select name="custom_season">
									<?php foreach ( self::season_labels() as $k => $v ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['custom_season'], $k ); ?>><?php echo esc_html( $v ); ?></option>
									<?php endforeach; ?>
								</select>
								<select name="custom_year">
									<?php foreach ( self::year_options() as $y ) : ?>
										<option value="<?php echo (int) $y; ?>" <?php selected( (int) $s['custom_year'], $y ); ?>><?php echo (int) $y; ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p class="description">Diurutkan dari yang paling populer. Musim &amp; tahun di atas hanya dipakai kalau "Musim &amp; tahun tertentu" dicentang.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Format</th>
						<td>
							<?php foreach ( self::format_labels() as $k => $v ) : ?>
								<label style="margin-right:12px"><input type="checkbox" name="formats[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $s['formats'], true ) ); ?>> <?php echo esc_html( $v ); ?></label>
							<?php endforeach; ?>
							<p class="description">Kosongkan semua untuk menarik semua format.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Maksimal per tarikan</th>
						<td><input type="number" name="max_per_run" min="1" max="30" value="<?php echo (int) $s['max_per_run']; ?>" class="small-text"> anime
							<p class="description">Disarankan 5&ndash;10. Tiap anime mengunduh cover, banner, dan menerjemahkan sinopsis.</p></td>
					</tr>
					<tr>
						<th scope="row">Simpan sebagai</th>
						<td><select name="status">
							<option value="draft" <?php selected( $s['status'], 'draft' ); ?>>Draft</option>
							<option value="pending" <?php selected( $s['status'], 'pending' ); ?>>Pending Review</option>
						</select>
						<p class="description">Anime tidak pernah dipublish otomatis.</p></td>
					</tr>
					<tr>
						<th scope="row">Penulis</th>
						<td><?php wp_dropdown_users( array(
							'name'             => 'author',
							'selected'         => $s['author'] ? $s['author'] : get_current_user_id(),
							'role__in'         => array( 'administrator', 'editor', 'author' ),
						) ); ?></td>
					</tr>
					<tr>
						<th scope="row">Lainnya</th>
						<td>
							<label style="display:block"><input type="checkbox" name="exclude_adult" value="1" <?php checked( $s['exclude_adult'] ); ?>> Lewati anime 18+ (adult)</label>
							<label style="display:block"><input type="checkbox" name="email" value="1" <?php checked( $s['email'] ); ?>> Kirim email ke <?php echo esc_html( get_option( 'admin_email' ) ); ?> kalau ada draft baru</label>
						</td>
					</tr>
					<tr>
						<th scope="row">Disebut di artikel</th>
						<td>
							<label style="display:block"><input type="checkbox" name="mention_ai" value="1" <?php checked( ! empty( $s['mention_ai'] ) ); ?>> Kenali judul anime dengan AI (Claude, memakai API key di menu Terjemahan)</label>
							<p class="description" style="margin:4px 0 8px 24px">Tanpa AI, judul hanya diambil dari subjudul artikel (H2/H3). Biaya AI kecil: 10 artikel per permintaan.</p>
							<label>Pindai artikel sampai <input type="number" name="mention_days" min="7" max="3650" value="<?php echo (int) $s['mention_days']; ?>" style="width:80px"> hari ke belakang</label>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Simpan Pengaturan' ); ?>
			</form>

			<h2>Log 20 tarikan terakhir</h2>
			<table class="widefat striped">
				<thead><tr><th style="width:150px">Waktu</th><th style="width:80px">Pemicu</th><th>Ditambahkan</th><th style="width:80px">Dilewati</th><th>Error</th></tr></thead>
				<tbody>
				<?php if ( empty( $log ) ) : ?>
					<tr><td colspan="5">Belum ada tarikan.</td></tr>
				<?php else : foreach ( $log as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['time'] ); ?></td>
						<td><?php echo 'cron' === $row['trigger'] ? 'Otomatis' : 'Manual'; ?><?php if ( ! empty( $row['note'] ) ) { echo '<br><small>' . esc_html( $row['note'] ) . '</small>'; } ?></td>
						<td><?php
							if ( empty( $row['imported'] ) ) {
								echo '&ndash;';
							} else {
								$links = array();
								foreach ( $row['imported'] as $it ) {
									$links[] = '<a href="' . esc_url( admin_url( 'post.php?post=' . (int) $it['id'] . '&action=edit' ) ) . '">' . esc_html( $it['title'] ) . '</a>';
								}
								echo implode( ', ', $links );
							}
						?></td>
						<td><?php echo (int) $row['skipped']; ?></td>
						<td style="color:#d63638"><?php echo esc_html( implode( ' | ', (array) $row['errors'] ) ); ?></td>
					</tr>
				<?php endforeach; endif; ?>
				</tbody>
			</table>

			<?php MentionScanner::render_section(); ?>

			<?php $this->render_coverage(); ?>

			<h2>Anime yang sudah pernah diproses</h2>
			<p><?php echo is_array( $seen ) ? count( $seen ) : 0; ?> ID AniList tersimpan. Anime yang sudah pernah ditarik tidak akan ditarik ulang, termasuk kalau draft-nya sudah Anda hapus.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Kosongkan daftar? Anime yang draft-nya sudah dihapus bisa tertarik lagi.');">
				<input type="hidden" name="action" value="autonime_auto_reset_seen">
				<?php wp_nonce_field( 'autonime_auto_reset_seen' ); ?>
				<?php submit_button( 'Kosongkan daftar', 'delete small', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
