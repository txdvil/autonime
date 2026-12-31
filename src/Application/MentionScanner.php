<?php
namespace PXA\Application;

/**
 * Cari judul anime yang disebut di artikel GwiGwi tapi belum ada di database,
 * cocokkan ke AniList, lalu antrekan untuk Auto Import (diprioritaskan).
 *
 * Sumber judul per artikel:
 *  - subjudul (H2/H3/H4) — artikel daftar biasanya memakai judul anime sebagai subjudul;
 *  - AI (Claude, memakai API key di menu Terjemahan) yang membaca judul, subjudul, dan awal artikel.
 * Judul hanya dianggap cocok kalau sama persis (atau hampir sama) dengan judul/sinonim di AniList,
 * supaya subjudul biasa seperti "Pendapat GwiGwi" tidak ikut diimpor.
 */
class MentionScanner {

	const OPT_Q     = 'autonime_mentions';
	const OPT_STATE = 'autonime_mentions_state';
	const MAX_Q     = 1500;
	const OPT_RULES = 'autonime_mentions_rules';
	/** Naikkan bila same_title() berubah, supaya hasil lama dicek ulang sekali */
	const RULES     = 2;

	const SEARCH_Q = '
query ($q: String) {
  Page (perPage: 6) {
    media (search: $q, type: ANIME, sort: SEARCH_MATCH) {
      id isAdult format seasonYear
      title { romaji english native }
      synonyms
    }
  }
}';

	public function initialize() {
		add_action( 'admin_post_autonime_mention_scan', array( $this, 'handle_scan' ) );
		add_action( 'admin_post_autonime_mention_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_autonime_mention_ignore', array( $this, 'handle_ignore' ) );
	}

	/* ================= antrean ================= */

	public static function queue() {
		$q = get_option( self::OPT_Q, array() );
		return is_array( $q ) ? $q : array();
	}

	private static function save_queue( $q ) {
		if ( count( $q ) > self::MAX_Q ) {
			// buang yang paling tidak berguna dulu: tidak cocok & jarang disebut
			uasort( $q, function ( $a, $b ) {
				$wa = ( 'nomatch' === $a['status'] ? 0 : 1 ) * 1000 + $a['count'];
				$wb = ( 'nomatch' === $b['status'] ? 0 : 1 ) * 1000 + $b['count'];
				return $wb - $wa;
			} );
			$q = array_slice( $q, 0, self::MAX_Q, true );
		}
		update_option( self::OPT_Q, $q, false );
	}

	public static function norm( $s ) {
		$s = html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		return preg_replace( '/[^\p{L}\p{N}]+/u', '', $s );
	}

	/** Judul anime yang sudah ada di website (terbit maupun draft), dinormalisasi */
	private static function existing_norms() {
		static $set = null;
		if ( null !== $set ) {
			return $set;
		}
		global $wpdb;
		$pt = ContentTypes::post_type();
		$en = AnimeFields::key( 'english', 'english' );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.post_title, m.meta_value AS en FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status NOT IN ('auto-draft','inherit')",
			$en, $pt
		) );
		$set = array();
		foreach ( $rows as $r ) {
			foreach ( array( $r->post_title, $r->en ) as $t ) {
				$n = self::norm( $t );
				if ( strlen( $n ) >= 4 ) {
					$set[ $n ] = 1;
				}
			}
		}
		return $set;
	}

	/* ================= ambil judul dari artikel ================= */

	private static function clean_candidate( $t ) {
		$t = html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' );
		$t = preg_replace( '/^\s*(\d+|[ivx]+)\s*[\.\)\-–:]\s*/iu', '', $t ); // "1. Judul", "2) Judul"
		$t = trim( preg_replace( '/\s+/u', ' ', $t ), " \t\n\r\0\x0B\"'“”‘’«»:;-–—|" );
		return $t;
	}

	private static function headings( $content ) {
		$out = array();
		if ( preg_match_all( '#<h[2-4][^>]*>(.*?)</h[2-4]>#is', (string) $content, $m ) ) {
			foreach ( $m[1] as $h ) {
				$c = self::clean_candidate( $h );
				$words = count( preg_split( '/\s+/u', $c ) );
				if ( mb_strlen( $c ) >= 4 && mb_strlen( $c ) <= 110 && $words <= 16 ) {
					$out[] = $c;
				}
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 25 );
	}

	/** Minta Claude menyebutkan judul anime di beberapa artikel sekaligus. [post_id => [judul...]] */
	private static function ai_titles( $posts, &$error ) {
		$error = '';
		$ts = Translator::settings();
		if ( empty( $ts['claude_key'] ) ) {
			$error = 'AI tidak aktif: isi API key Claude di Anime API → Terjemahan.';
			return array();
		}
		$items = array();
		foreach ( $posts as $p ) {
			$text = wp_strip_all_tags( strip_shortcodes( $p->post_content ) );
			$items[] = array(
				'id'        => (int) $p->ID,
				'judul'     => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'subjudul'  => self::headings( $p->post_content ),
				'awal'      => mb_substr( preg_replace( '/\s+/u', ' ', $text ), 0, 700 ),
			);
		}
		$system = 'Kamu membantu redaksi media pop culture Jepang. Dari setiap artikel, sebutkan judul ANIME (serial TV, film anime, ONA, OVA) yang dibahas atau disebut. '
			. 'Tulis judul seperti tertulis di artikel, lengkap dengan musim/season bila disebut (misalnya "Kaiju No. 8 Season 2"). '
			. 'JANGAN masukkan: judul game, manga/light novel yang belum diadaptasi anime, film live-action, drama, nama orang, nama karakter, studio, atau acara. '
			. 'Kalau ragu sebuah judul itu anime, jangan dimasukkan. Balas HANYA JSON objek: {"<id artikel>": ["judul", ...], ...}. Artikel tanpa anime → array kosong.';
		$txt = Translator::claude_request( $system, wp_json_encode( $items, JSON_UNESCAPED_UNICODE ), 2000 );
		if ( is_wp_error( $txt ) ) {
			$error = $txt->get_error_message();
			return array();
		}
		if ( preg_match( '/\{.*\}/s', $txt, $m ) ) {
			$txt = $m[0];
		}
		$data = json_decode( $txt, true );
		if ( ! is_array( $data ) ) {
			$error = Translator::provider_name() . ': jawaban bukan JSON';
			return array();
		}
		$out = array();
		foreach ( $data as $pid => $titles ) {
			$out[ (int) $pid ] = array_values( array_filter( array_map( array( __CLASS__, 'clean_candidate' ), (array) $titles ) ) );
		}
		return $out;
	}

	/**
	 * Pindai artikel: artikel baru dulu, lalu mundur ke artikel lama (sampai N hari ke belakang).
	 * @return array [ 'posts' => n, 'new' => n kandidat baru, 'error' => '' ]
	 */
	public static function scan( $limit = 20 ) {
		$s     = AutoImport::get_settings();
		$state = wp_parse_args( (array) get_option( self::OPT_STATE, array() ), array( 'max_id' => 0, 'back_id' => 0, 'posts' => 0, 'time' => 0 ) );
		$skip_cats = array_map( 'intval', (array) ArticleCards::settings()['cats_skip'] );

		$base = array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $limit, 'no_found_rows' => true, 'suppress_filters' => true );
		$posts = array();
		if ( $state['max_id'] ) {
			// artikel yang terbit setelah pindaian terakhir
			global $wpdb;
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish' AND ID > %d ORDER BY ID ASC LIMIT %d", $state['max_id'], $limit ) );
			$posts = $ids ? get_posts( $base + array( 'post__in' => array_map( 'intval', $ids ), 'orderby' => 'ID', 'order' => 'ASC' ) ) : array();
		}
		if ( count( $posts ) < $limit ) {
			// mundur ke artikel lama (belum dipindai) dalam rentang hari yang dipilih
			$args = $base + array(
				'posts_per_page' => $limit - count( $posts ),
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'date_query'     => array( array( 'after' => (int) $s['mention_days'] . ' days ago' ) ),
			);
			if ( $state['back_id'] ) {
				global $wpdb;
				$older = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish' AND ID < %d ORDER BY ID DESC LIMIT %d", $state['back_id'], $limit - count( $posts ) ) );
				$args['post__in'] = $older ? array_map( 'intval', $older ) : array( 0 );
			}
			$posts = array_merge( $posts, get_posts( $args ) );
		}
		if ( ! $posts ) {
			$state['time'] = time();
			update_option( self::OPT_STATE, $state, false );
			return array( 'posts' => 0, 'new' => 0, 'error' => '' );
		}

		$ai = array();
		$error = '';
		if ( ! empty( $s['mention_ai'] ) ) {
			foreach ( array_chunk( $posts, 10 ) as $chunk ) {
				$err = '';
				$ai += self::ai_titles( $chunk, $err );
				if ( $err ) {
					$error = $err;
					break;
				}
			}
		}

		$q = self::queue();
		$existing = self::existing_norms();
		$new = 0;
		foreach ( $posts as $p ) {
			$pid = (int) $p->ID;
			if ( ! $state['max_id'] || $pid > $state['max_id'] ) {
				$state['max_id'] = max( $state['max_id'], $pid );
			}
			if ( ! $state['back_id'] || $pid < $state['back_id'] ) {
				$state['back_id'] = $pid;
			}
			$state['posts']++;
			if ( $skip_cats && array_intersect( $skip_cats, wp_get_post_categories( $pid ) ) ) {
				continue;
			}
			$cands = array();
			foreach ( self::headings( $p->post_content ) as $h ) {
				$cands[ self::norm( $h ) ] = array( $h, 'subjudul' );
			}
			foreach ( isset( $ai[ $pid ] ) ? $ai[ $pid ] : array() as $t ) {
				$cands[ self::norm( $t ) ] = array( $t, 'AI' ); // AI menimpa label subjudul yang sama
			}
			foreach ( $cands as $n => $c ) {
				if ( strlen( $n ) < 4 || isset( $existing[ $n ] ) ) {
					continue;
				}
				if ( ! isset( $q[ $n ] ) ) {
					$q[ $n ] = array( 'label' => $c[0], 'via' => $c[1], 'count' => 0, 'posts' => array(), 'status' => 'pending', 'aid' => 0, 'match' => '', 'added' => time() );
					$new++;
				}
				if ( ! in_array( $pid, $q[ $n ]['posts'], true ) ) {
					$q[ $n ]['count']++;
					$q[ $n ]['posts'] = array_slice( array_merge( array( $pid ), $q[ $n ]['posts'] ), 0, 5 );
				}
				if ( 'AI' === $c[1] ) {
					$q[ $n ]['via'] = 'AI';
				}
			}
		}
		self::save_queue( $q );
		$state['time'] = time();
		update_option( self::OPT_STATE, $state, false );
		return array( 'posts' => count( $posts ), 'new' => $new, 'error' => $error );
	}

	/* ================= cocokkan ke AniList ================= */

	private static function variants( $s ) {
		$v = array( self::norm( $s ) );
		$noparen = preg_replace( '/\s*[\(\[].*?[\)\]]\s*/u', ' ', $s );
		$v[] = self::norm( $noparen );
		return array_values( array_unique( array_filter( $v ) ) );
	}

	/** Sisa judul (sudah dinormalisasi) yang menandai musim/bagian lain: "2", "ii", "s3", "season2", "part2", "2ndseason", "第2期" */
	const SEQUEL_REST = '/\p{N}|^[ivx]+$|^(the)?final|^movie/u';
	/** Musim pertama sama dengan judul tanpa nomor */
	const FIRST_REST  = '/^(s|season|part|cour)?0?1$|^1stseason$/';

	/** Cocok kalau sama persis, atau satu diawali yang lain dengan panjang ≥ 85% dan sisanya bukan penanda musim lain */
	private static function same_title( $a, $b ) {
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( $a === $b ) {
			return true;
		}
		$la = strlen( $a );
		$lb = strlen( $b );
		$short = $la < $lb ? $a : $b;
		$long  = $la < $lb ? $b : $a;
		if ( strlen( $short ) < 10 || 0 !== strpos( $long, $short ) || strlen( $short ) / strlen( $long ) < 0.85 ) {
			return false;
		}
		$rest = substr( $long, strlen( $short ) );
		return preg_match( self::FIRST_REST, $rest ) || ! preg_match( self::SEQUEL_REST, $rest );
	}

	/** Sekali per versi aturan: judul berpenanda musim yang dicocokkan aturan lama dikembalikan ke "Belum dicek" */
	private static function requeue_old_matches() {
		if ( (int) get_option( self::OPT_RULES, 1 ) >= self::RULES ) {
			return;
		}
		$q      = self::queue();
		$marker = '/\p{N}|[ivx]+$|final|movie/u';
		foreach ( $q as $n => $e ) {
			if ( ! in_array( $e['status'], array( 'match', 'exists', 'imported', 'seen' ), true ) ) {
				continue;
			}
			$old = self::norm( preg_replace( '/ \([^()]*\)$/', '', (string) $e['match'] ) );
			if ( $old === (string) $n || ( ! preg_match( $marker, (string) $n ) && ! preg_match( $marker, $old ) ) ) {
				continue;
			}
			$q[ $n ]['status'] = 'pending';
			$q[ $n ]['aid']    = 0;
			$q[ $n ]['match']  = '';
		}
		self::save_queue( $q );
		update_option( self::OPT_RULES, self::RULES, false );
	}

	public static function resolve( $limit = 8 ) {
		self::requeue_old_matches();
		$q = self::queue();
		$pending = array_filter( $q, function ( $e ) { return 'pending' === $e['status']; } );
		uasort( $pending, function ( $a, $b ) { return $b['count'] - $a['count']; } );
		$post_type = ContentTypes::post_type();
		$exclude_adult = ! empty( AutoImport::get_settings()['exclude_adult'] );
		$done = 0; $matched = 0; $error = '';
		foreach ( array_slice( $pending, 0, $limit, true ) as $n => $e ) {
			$data = Anilist::request( self::SEARCH_Q, array( 'q' => $e['label'] ) );
			if ( ! $data ) {
				$error = Anilist::$last_error;
				if ( Anilist::$rate_limited ) {
					break;
				}
				continue;
			}
			$done++;
			$found = null;
			$cand = self::variants( $e['label'] );
			foreach ( (array) $data->Page->media as $m ) {
				if ( $exclude_adult && ! empty( $m->isAdult ) ) {
					continue;
				}
				$titles = array_merge( array( $m->title->romaji, $m->title->english, $m->title->native ), (array) $m->synonyms );
				foreach ( $titles as $t ) {
					foreach ( self::variants( $t ) as $tv ) {
						foreach ( $cand as $cv ) {
							if ( self::same_title( $cv, $tv ) ) {
								$found = $m;
								break 4;
							}
						}
					}
				}
			}
			if ( ! $found ) {
				$q[ $n ]['status'] = 'nomatch';
			} else {
				$q[ $n ]['aid']   = (int) $found->id;
				$q[ $n ]['match'] = trim( $found->title->romaji . ( $found->seasonYear ? ' (' . $found->format . ', ' . $found->seasonYear . ')' : ' (' . $found->format . ')' ) );
				$q[ $n ]['status'] = AutoImport::already_exists( $found->id, $found->title->romaji, $post_type ) ? 'exists' : 'match';
				$matched++;
			}
			$q[ $n ]['checked'] = time();
			usleep( 800000 ); // jaga batas request AniList
		}
		self::save_queue( $q );
		return array( 'checked' => $done, 'matched' => $matched, 'error' => $error );
	}

	/** Entri siap impor, paling sering disebut lebih dulu */
	public static function importable() {
		$q = array_filter( self::queue(), function ( $e ) { return 'match' === $e['status'] && $e['aid']; } );
		uasort( $q, function ( $a, $b ) { return $b['count'] - $a['count']; } );
		return $q;
	}

	public static function mark_aid( $aid, $status ) {
		$q = self::queue();
		foreach ( $q as $n => $e ) {
			if ( (int) $e['aid'] === (int) $aid ) {
				$q[ $n ]['status'] = $status;
			}
		}
		self::save_queue( $q );
	}

	/* ================= tombol di halaman Auto Import ================= */

	public function handle_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_mention_scan' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}
		$a = self::scan( 30 );
		$b = self::resolve( 10 );
		set_transient( 'autonime_mention_msg', sprintf(
			'%d artikel dipindai, %d judul baru ditemukan, %d judul dicek ke AniList (%d cocok).%s',
			$a['posts'], $a['new'], $b['checked'], $b['matched'],
			( $a['error'] || $b['error'] ) ? ' Catatan: ' . trim( $a['error'] . ' ' . $b['error'] ) : ''
		), 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . AutoImport::PAGE_SLUG . '#disebut' ) );
		exit;
	}

	public function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		$aid = isset( $_GET['aid'] ) ? absint( $_GET['aid'] ) : 0;
		check_admin_referer( 'autonime_mention_import_' . $aid );
		$r = AutoImport::import_one( $aid, 'manual' );
		set_transient( 'autonime_mention_msg', $r['ok'] ? 'Diimpor sebagai draft: ' . $r['title'] : 'Gagal mengimpor: ' . $r['error'], 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . AutoImport::PAGE_SLUG . '#disebut' ) );
		exit;
	}

	public function handle_ignore() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		$n = isset( $_GET['n'] ) ? sanitize_text_field( wp_unslash( $_GET['n'] ) ) : '';
		check_admin_referer( 'autonime_mention_ignore_' . $n );
		$q = self::queue();
		if ( isset( $q[ $n ] ) ) {
			$q[ $n ]['status'] = ( 'ignored' === $q[ $n ]['status'] ) ? ( $q[ $n ]['aid'] ? 'match' : 'pending' ) : 'ignored';
			self::save_queue( $q );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . AutoImport::PAGE_SLUG . '#disebut' ) );
		exit;
	}

	public static function render_section() {
		$s = AutoImport::get_settings();
		$q = self::queue();
		$state = (array) get_option( self::OPT_STATE, array() );
		$msg = get_transient( 'autonime_mention_msg' );
		if ( $msg ) {
			delete_transient( 'autonime_mention_msg' );
		}
		$labels = array(
			'match'    => array( 'Siap diimpor', '#2271b1' ),
			'pending'  => array( 'Belum dicek', '#646970' ),
			'exists'   => array( 'Sudah ada', '#00a32a' ),
			'imported' => array( 'Diimpor', '#00a32a' ),
			'seen'     => array( 'Pernah diproses', '#996800' ),
			'nomatch'  => array( 'Tidak cocok di AniList', '#a7aaad' ),
			'ignored'  => array( 'Diabaikan', '#a7aaad' ),
		);
		$counts = array_fill_keys( array_keys( $labels ), 0 );
		foreach ( $q as $e ) {
			if ( isset( $counts[ $e['status'] ] ) ) {
				$counts[ $e['status'] ]++;
			}
		}
		$filter = isset( $_GET['mstatus'] ) && isset( $labels[ $_GET['mstatus'] ] ) ? sanitize_key( $_GET['mstatus'] ) : '';
		$rows = array_filter( $q, function ( $e ) use ( $filter ) {
			return $filter ? $e['status'] === $filter : in_array( $e['status'], array( 'match', 'pending' ), true );
		} );
		uasort( $rows, function ( $a, $b ) {
			$o = array( 'match' => 0, 'pending' => 1 );
			$oa = isset( $o[ $a['status'] ] ) ? $o[ $a['status'] ] : 2;
			$ob = isset( $o[ $b['status'] ] ) ? $o[ $b['status'] ] : 2;
			return $oa - $ob ?: $b['count'] - $a['count'];
		} );
		$base = admin_url( 'admin.php?page=' . AutoImport::PAGE_SLUG );
		?>
		<h2 id="disebut">Anime yang disebut di artikel GwiGwi</h2>
		<?php if ( $msg ) : ?><div class="notice notice-info inline"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
		<p>Judul anime diambil dari subjudul artikel<?php echo ! empty( $s['mention_ai'] ) ? ' dan dikenali AI (Claude)' : ''; ?>, lalu dicocokkan ke AniList. Yang cocok dan belum ada di website
			<?php echo in_array( 'mentions', (array) $s['sources'], true ) ? '<strong>diimpor lebih dulu</strong> setiap Auto Import berjalan, mulai dari yang paling sering disebut.' : 'bisa diimpor dari tabel ini. Centang sumber <em>Disebut di artikel GwiGwi</em> di pengaturan supaya diimpor otomatis.'; ?></p>
		<p class="description">
			<?php echo (int) ( isset( $state['posts'] ) ? $state['posts'] : 0 ); ?> artikel sudah dipindai<?php echo ! empty( $state['time'] ) ? ', terakhir ' . esc_html( human_time_diff( $state['time'] ) ) . ' lalu' : ''; ?>.
			Rentang: artikel baru + <?php echo (int) $s['mention_days']; ?> hari ke belakang.
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:8px 0 12px">
			<?php wp_nonce_field( 'autonime_mention_scan' ); ?>
			<input type="hidden" name="action" value="autonime_mention_scan">
			<?php submit_button( 'Pindai 30 artikel sekarang', 'secondary', 'submit', false ); ?>
			<span class="description">Sekaligus mengecek 10 judul ke AniList. Sekitar 20–60 detik.</span>
		</form>
		<p class="subsubsub" style="float:none;margin:0 0 8px">
			<a href="<?php echo esc_url( $base . '#disebut' ); ?>" <?php echo $filter ? '' : 'class="current"'; ?>>Perlu tindakan (<?php echo (int) ( $counts['match'] + $counts['pending'] ); ?>)</a>
			<?php foreach ( array( 'exists', 'imported', 'seen', 'nomatch', 'ignored' ) as $k ) : ?>
				| <a href="<?php echo esc_url( add_query_arg( 'mstatus', $k, $base ) . '#disebut' ); ?>" <?php echo $filter === $k ? 'class="current"' : ''; ?>><?php echo esc_html( $labels[ $k ][0] ); ?> (<?php echo (int) $counts[ $k ]; ?>)</a>
			<?php endforeach; ?>
		</p>
		<table class="widefat striped">
			<thead><tr><th>Judul di artikel</th><th style="width:90px">Disebut</th><th>Cocok di AniList</th><th style="width:150px">Status</th><th style="width:170px"></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="5"><?php echo $q ? 'Tidak ada.' : 'Belum ada. Klik "Pindai 30 artikel sekarang" untuk mulai.'; ?></td></tr>
			<?php else : foreach ( array_slice( $rows, 0, 100, true ) as $n => $e ) :
				$st = isset( $labels[ $e['status'] ] ) ? $labels[ $e['status'] ] : array( $e['status'], '#646970' );
				$links = array();
				foreach ( $e['posts'] as $pid ) {
					$links[] = '<a href="' . esc_url( get_permalink( $pid ) ) . '" target="_blank" title="' . esc_attr( get_the_title( $pid ) ) . '">#' . (int) $pid . '</a>';
				}
				?>
				<tr>
					<td><strong><?php echo esc_html( $e['label'] ); ?></strong><br><small style="color:#646970">dari <?php echo esc_html( $e['via'] ); ?> · <?php echo implode( ' ', $links ); // phpcs:ignore ?></small></td>
					<td><?php echo (int) $e['count']; ?> artikel</td>
					<td><?php echo $e['aid'] ? '<a href="https://anilist.co/anime/' . (int) $e['aid'] . '" target="_blank">' . esc_html( $e['match'] ) . '</a>' : '&ndash;'; ?></td>
					<td style="color:<?php echo esc_attr( $st[1] ); ?>;font-weight:600"><?php echo esc_html( $st[0] ); ?></td>
					<td>
						<?php if ( 'match' === $e['status'] ) : ?>
							<a class="button button-small button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=autonime_mention_import&aid=' . (int) $e['aid'] ), 'autonime_mention_import_' . (int) $e['aid'] ) ); ?>">Impor</a>
						<?php endif; ?>
						<?php if ( in_array( $e['status'], array( 'match', 'pending', 'nomatch', 'ignored' ), true ) ) : ?>
							<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=autonime_mention_ignore&n=' . rawurlencode( $n ) ), 'autonime_mention_ignore_' . $n ) ); ?>"><?php echo 'ignored' === $e['status'] ? 'Pulihkan' : 'Abaikan'; ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; endif; ?>
			</tbody>
		</table>
		<?php
	}
}
