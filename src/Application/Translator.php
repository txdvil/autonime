<?php
namespace PXA\Application;

use \Google\Cloud\Translate\TranslateClient;

/**
 * Penerjemahan data anime ke bahasa Indonesia.
 * - Sinopsis: Claude API (utama) atau Google Translate (cadangan).
 * - Peran staf, karya asli, (opsional) genre: kamus tetap, tanpa API.
 * - Alat terjemah ulang sinopsis lama yang masih berbahasa Inggris.
 */
class Translator {

	const OPT       = 'autonime_translate_settings';
	const PAGE_SLUG = 'autonime_translate';
	const HOOK      = 'autonime_translate_batch_event';

	public static $last_error = '';

	public static function defaults() {
		return array(
			'engine'       => 'claude',
			'claude_key'   => '',
			'claude_model' => 'claude-haiku-5-5',
			'claude_base'  => '', // kosong = API resmi Anthropic; atau router kompatibel, mis. https://router.classai.id
			'roles'        => 1,
			'genres'       => 0,
			'auto_old'     => 0,
		);
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public function initialize() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 23 );
		add_action( 'admin_post_autonime_translate_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_autonime_translate_run', array( $this, 'handle_run' ) );
		add_action( 'admin_post_autonime_translate_test', array( $this, 'handle_test' ) );
		add_action( self::HOOK, array( $this, 'cron_batch' ) );
		add_action( 'init', array( $this, 'ensure_schedule' ) );
	}

	/* ================= sinopsis ================= */

	/** Terjemahkan sinopsis (teks biasa, tanpa slash). Gagal → teks asli. */
	public static function synopsis( $text ) {
		self::$last_error = '';
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return $text;
		}
		$s = self::settings();
		if ( 'claude' === $s['engine'] && $s['claude_key'] ) {
			$out = self::claude( $text, $s );
			if ( null !== $out ) {
				return $out;
			}
		}
		if ( in_array( $s['engine'], array( 'claude', 'google' ), true ) && get_option( 'translator_key' ) ) {
			$out = self::google( $text );
			if ( null !== $out ) {
				return $out;
			}
		}
		return $text;
	}

	public static function can_translate() {
		$s = self::settings();
		return ( 'claude' === $s['engine'] && $s['claude_key'] ) || ( 'off' !== $s['engine'] && get_option( 'translator_key' ) );
	}

	/** Alamat endpoint Messages: API resmi Anthropic atau router (mis. Classai) */
	public static function messages_url( $s = null ) {
		$s = $s ? $s : self::settings();
		$u = trim( (string) ( isset( $s['claude_base'] ) ? $s['claude_base'] : '' ) );
		if ( '' === $u ) {
			return 'https://api.anthropic.com/v1/messages';
		}
		$u = untrailingslashit( $u );
		return ( preg_match( '~/v1$~', $u ) ? $u : $u . '/v1' ) . '/messages';
	}

	public static function provider_name( $s = null ) {
		$s = $s ? $s : self::settings();
		return empty( $s['claude_base'] ) ? 'Claude' : 'Claude (' . wp_parse_url( $s['claude_base'], PHP_URL_HOST ) . ')';
	}

	/**
	 * Satu panggilan ke Claude (API resmi atau router). Dipakai terjemahan & pengenal judul anime.
	 * @return string|\WP_Error teks jawaban
	 */
	public static function claude_request( $system, $user, $max_tokens = 2048 ) {
		$s = self::settings();
		if ( empty( $s['claude_key'] ) ) {
			return new \WP_Error( 'no_key', 'API key Claude belum diisi (Anime API → Terjemahan)' );
		}
		$res = wp_remote_post( self::messages_url( $s ), array(
			'timeout' => 60,
			'headers' => array(
				'x-api-key'         => $s['claude_key'],
				'anthropic-version' => '2023-06-01',
				'content-type'      => 'application/json',
			),
			'body'    => wp_json_encode( array(
				'model'      => $s['claude_model'] ? $s['claude_model'] : 'claude-haiku-5-5',
				'max_tokens' => $max_tokens,
				'system'     => $system,
				'messages'   => array( array( 'role' => 'user', 'content' => $user ) ),
			) ),
		) );
		$name = self::provider_name( $s );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'http', $name . ': ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || empty( $body['content'] ) ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : ( isset( $body['message'] ) ? $body['message'] : 'HTTP ' . $code );
			return new \WP_Error( 'api', $name . ': ' . $msg );
		}
		$out = '';
		foreach ( (array) $body['content'] as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$out .= $block['text'];
			}
		}
		$out = trim( $out );
		return '' !== $out ? $out : new \WP_Error( 'empty', $name . ': jawaban kosong' );
	}

	private static function claude( $text, $s ) {
		$system = 'Kamu penerjemah untuk media pop culture Jepang berbahasa Indonesia (GwiGwi). '
			. 'Terjemahkan sinopsis anime dari pengguna ke bahasa Indonesia yang natural, enak dibaca, dan tidak kaku. '
			. 'Aturan: pertahankan nama karakter, nama tempat, nama sekolah/organisasi, judul karya, dan istilah Jepang apa adanya; '
			. 'pertahankan tag HTML yang ada (seperti <br>, <i>, <b>) di posisi yang sesuai; '
			. 'terjemahkan juga catatan sumber, misalnya "(Source: Crunchyroll)" menjadi "(Sumber: Crunchyroll)"; '
			. 'jangan menambah, mengurangi, atau menilai isi cerita. Balas HANYA dengan hasil terjemahan, tanpa pengantar.';

		$out = self::claude_request( $system, $text, 2048 );
		if ( is_wp_error( $out ) ) {
			self::$last_error = $out->get_error_message();
			return null;
		}
		return $out;
	}

	private static function google( $text ) {
		try {
			$client = new TranslateClient( array( 'key' => get_option( 'translator_key' ) ) );
			$r = $client->translate( $text, array( 'target' => 'id', 'format' => 'html' ) );
			return isset( $r['text'] ) ? html_entity_decode( $r['text'], ENT_QUOTES, 'UTF-8' ) : null;
		} catch ( \Throwable $e ) {
			self::$last_error = 'Google: ' . $e->getMessage();
			return null;
		}
	}

	/** Perkiraan sederhana: teks masih bahasa Inggris? */
	public static function looks_english( $text ) {
		$t = ' ' . strtolower( wp_strip_all_tags( (string) $text ) ) . ' ';
		if ( strlen( $t ) < 40 ) {
			return false;
		}
		$en = 0;
		foreach ( array( ' the ', ' and ', ' of ', ' to ', ' his ', ' her ', ' is ', ' with ', ' they ', ' who ' ) as $w ) {
			$en += substr_count( $t, $w );
		}
		$id = 0;
		foreach ( array( ' yang ', ' dan ', ' di ', ' dengan ', ' untuk ', ' tidak ', ' ini ', ' itu ', ' dia ', ' mereka ' ) as $w ) {
			$id += substr_count( $t, $w );
		}
		return $en > $id && $en >= 3;
	}

	/* ================= kamus tetap ================= */

	public static function source_label( $raw ) {
		$map = array(
			'ORIGINAL' => 'Orisinal', 'MANGA' => 'Manga', 'LIGHT_NOVEL' => 'Light Novel', 'VISUAL_NOVEL' => 'Visual Novel',
			'VIDEO_GAME' => 'Gim Video', 'GAME' => 'Gim', 'NOVEL' => 'Novel', 'WEB_NOVEL' => 'Novel Web', 'DOUJINSHI' => 'Doujinshi',
			'ANIME' => 'Anime', 'LIVE_ACTION' => 'Live Action', 'COMIC' => 'Komik', 'MULTIMEDIA_PROJECT' => 'Proyek Multimedia',
			'PICTURE_BOOK' => 'Buku Bergambar', 'OTHER' => 'Lainnya',
		);
		$k = strtoupper( trim( (string) $raw ) );
		return isset( $map[ $k ] ) ? $map[ $k ] : ucwords( strtolower( str_replace( '_', ' ', (string) $raw ) ) );
	}

	/** Peran staf AniList → Indonesia. Bagian dalam kurung (mis. "eps 1-3") dipertahankan. */
	public static function role_label( $role ) {
		if ( empty( self::settings()['roles'] ) ) {
			return $role;
		}
		$map = array(
			'Original Creator' => 'Pencipta Asli', 'Original Story' => 'Cerita Asli', 'Original Character Design' => 'Desain Karakter Asli',
			'Director' => 'Sutradara', 'Chief Director' => 'Sutradara Utama', 'Assistant Director' => 'Asisten Sutradara',
			'Episode Director' => 'Sutradara Episode', 'Unit Director' => 'Sutradara Unit', 'Series Director' => 'Sutradara Seri',
			'Series Composition' => 'Komposisi Seri', 'Script' => 'Naskah', 'Screenplay' => 'Skenario', 'Storyboard' => 'Storyboard',
			'Character Design' => 'Desain Karakter', 'Animation Character Design' => 'Desain Karakter Animasi',
			'Chief Animation Director' => 'Kepala Sutradara Animasi', 'Animation Director' => 'Sutradara Animasi',
			'Action Animation Director' => 'Sutradara Animasi Aksi', 'Key Animation' => 'Animasi Kunci', '2nd Key Animation' => 'Animasi Kunci Kedua',
			'In-Between Animation' => 'Animasi Antara', 'Music' => 'Musik', 'Sound Director' => 'Sutradara Suara', 'Sound Effects' => 'Efek Suara',
			'Art Director' => 'Sutradara Seni', 'Art Design' => 'Desain Seni', 'Background Art' => 'Seni Latar', 'Color Design' => 'Desain Warna',
			'Color Coordination' => 'Koordinasi Warna', 'Finishing Check' => 'Pemeriksaan Akhir', 'Director of Photography' => 'Direktur Fotografi',
			'Photography' => 'Fotografi', 'Editing' => 'Penyuntingan', '3D Director' => 'Sutradara 3D', 'CG Director' => 'Sutradara CG',
			'Mechanical Design' => 'Desain Mekanik', 'Prop Design' => 'Desain Properti', 'Producer' => 'Produser', 'Executive Producer' => 'Produser Eksekutif',
			'Animation Producer' => 'Produser Animasi', 'Planning' => 'Perencanaan', 'Production' => 'Produksi', 'Production Manager' => 'Manajer Produksi',
			'Theme Song Performance' => 'Penyanyi Lagu Tema', 'Theme Song Lyrics' => 'Lirik Lagu Tema', 'Theme Song Composition' => 'Komposer Lagu Tema',
			'Theme Song Arrangement' => 'Aransemen Lagu Tema', 'Insert Song Performance' => 'Penyanyi Lagu Sisipan', 'Insert Song Composition' => 'Komposer Lagu Sisipan',
			'Insert Song Arrangement' => 'Aransemen Lagu Sisipan', 'Insert Song Lyrics' => 'Lirik Lagu Sisipan', 'Translator' => 'Penerjemah',
			'Assistant Producer' => 'Asisten Produser', 'Setting' => 'Latar', 'Design Works' => 'Karya Desain', 'Title Logo Design' => 'Desain Logo Judul',
		);
		$base = trim( preg_replace( '/\s*\(.*$/', '', $role ) );
		$tail = substr( $role, strlen( $base ) );
		$tail = str_replace( array( '(eps ', '(ep ', 'OP', 'ED' ), array( '(ep. ', '(ep. ', 'OP', 'ED' ), $tail );
		return isset( $map[ $base ] ) ? $map[ $base ] . $tail : $role;
	}

	public static function genre_label( $name ) {
		if ( empty( self::settings()['genres'] ) ) {
			return $name;
		}
		$map = array(
			'Action' => 'Aksi', 'Adventure' => 'Petualangan', 'Comedy' => 'Komedi', 'Drama' => 'Drama', 'Ecchi' => 'Ecchi',
			'Fantasy' => 'Fantasi', 'Horror' => 'Horor', 'Mahou Shoujo' => 'Mahou Shoujo', 'Mecha' => 'Mecha', 'Music' => 'Musik',
			'Mystery' => 'Misteri', 'Psychological' => 'Psikologis', 'Romance' => 'Romansa', 'Sci-Fi' => 'Fiksi Ilmiah',
			'Slice of Life' => 'Slice of Life', 'Sports' => 'Olahraga', 'Supernatural' => 'Supranatural', 'Thriller' => 'Thriller', 'Hentai' => 'Hentai',
		);
		return isset( $map[ $name ] ) ? $map[ $name ] : $name;
	}

	/* ================= terjemah ulang sinopsis lama ================= */

	private static function meta_key() {
		$k = get_option( 'sinopsis' );
		return $k ? $k : 'sinopsis';
	}

	/** ID anime yang sinopsisnya masih bahasa Inggris (dicek sampai $scan post). */
	public static function find_english( $limit = 10, $scan = 400 ) {
		$done = get_option( 'autonime_translated_ids', array() );
		$done = is_array( $done ) ? $done : array();
		$ids = get_posts( array(
			'post_type' => ContentTypes::post_type(), 'post_status' => array( 'publish', 'draft', 'pending', 'future' ),
			'posts_per_page' => $scan, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC',
			'meta_key' => self::meta_key(), 'post__not_in' => array_keys( $done ),
		) );
		$out = array();
		foreach ( $ids as $id ) {
			if ( self::looks_english( get_post_meta( $id, self::meta_key(), true ) ) ) {
				$out[] = $id;
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		return $out;
	}

	public static function count_english() {
		return count( self::find_english( 1000, 3000 ) );
	}

	public static function run_batch( $limit = 5 ) {
		if ( ! self::can_translate() ) {
			return array( 'done' => 0, 'errors' => array( 'Belum ada API key untuk menerjemahkan.' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}
		$done_ids = get_option( 'autonime_translated_ids', array() );
		$done_ids = is_array( $done_ids ) ? $done_ids : array();
		$done = 0;
		$errors = array();
		foreach ( self::find_english( $limit ) as $id ) {
			$old = get_post_meta( $id, self::meta_key(), true );
			$new = self::synopsis( $old );
			if ( $new && $new !== $old ) {
				update_post_meta( $id, self::meta_key(), wp_slash( $new ) );
				$done++;
			} else {
				$errors[] = get_the_title( $id ) . ': ' . ( self::$last_error ? self::$last_error : 'tidak berubah' );
			}
			$done_ids[ $id ] = 1; // jangan dicoba terus-menerus
		}
		update_option( 'autonime_translated_ids', $done_ids, false );
		return array( 'done' => $done, 'errors' => $errors );
	}

	public function ensure_schedule() {
		$s = self::settings();
		$next = wp_next_scheduled( self::HOOK );
		if ( $s['auto_old'] && ! $next ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		} elseif ( ! $s['auto_old'] && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	public function cron_batch() {
		if ( empty( self::settings()['auto_old'] ) ) {
			return;
		}
		$r = self::run_batch( 10 );
		if ( 0 === $r['done'] && ! self::find_english( 1 ) ) {
			$s = self::settings();
			$s['auto_old'] = 0; // semua sudah beres
			update_option( self::OPT, $s );
		}
	}

	/* ================= admin ================= */

	public function admin_menu() {
		add_submenu_page( 'view_anime', 'Terjemahan', 'Terjemahan', 'manage_options', self::PAGE_SLUG, array( $this, 'render_admin' ) );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_translate_save' );
		$in  = wp_unslash( $_POST );
		$old = self::settings();
		$key = isset( $in['claude_key'] ) ? trim( $in['claude_key'] ) : '';
		update_option( self::OPT, array(
			'engine'       => ( isset( $in['engine'] ) && in_array( $in['engine'], array( 'claude', 'google', 'off' ), true ) ) ? $in['engine'] : 'claude',
			'claude_key'   => ( '' === $key || false !== strpos( $key, '•' ) ) ? $old['claude_key'] : sanitize_text_field( $key ),
			'claude_model' => sanitize_text_field( isset( $in['claude_model'] ) && $in['claude_model'] ? $in['claude_model'] : 'claude-haiku-5-5' ),
			'claude_base'  => ( function () use ( $in ) {
				$bu = isset( $in['claude_base'] ) ? trim( esc_url_raw( $in['claude_base'], array( 'https' ) ) ) : '';
				return ( '' === $bu || false !== stripos( $bu, 'api.anthropic.com' ) ) ? '' : untrailingslashit( $bu );
			} )(),
			'roles'        => empty( $in['roles'] ) ? 0 : 1,
			'genres'       => empty( $in['genres'] ) ? 0 : 1,
			'auto_old'     => empty( $in['auto_old'] ) ? 0 : 1,
		) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&saved=1' ) );
		exit;
	}

	public function handle_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_translate_test' );
		$sample = 'Ume Mizunoe is a first-year student who is great at Japanese but failed his science classes. To avoid repeating a year, he joins the student council. (Source: Official Site)';
		$out = self::synopsis( $sample );
		set_transient( 'autonime_translate_test', array( 'out' => $out, 'ok' => $out !== $sample, 'err' => self::$last_error ), 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tested=1' ) );
		exit;
	}

	public function handle_run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'not authorized' );
		}
		check_admin_referer( 'autonime_translate_run' );
		$r = self::run_batch( 5 );
		set_transient( 'autonime_translate_run', $r, 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&ran=1' ) );
		exit;
	}

	public function render_admin() {
		$s = self::settings();
		$masked = $s['claude_key'] ? substr( $s['claude_key'], 0, 7 ) . str_repeat( '•', 12 ) . substr( $s['claude_key'], -4 ) : '';
		$left = self::count_english();
		?>
		<div class="wrap">
			<h1>Terjemahan Bahasa Indonesia</h1>
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Disimpan.</p></div><?php endif; ?>
			<?php if ( isset( $_GET['tested'] ) && ( $t = get_transient( 'autonime_translate_test' ) ) ) : ?>
				<div class="notice notice-<?php echo $t['ok'] ? 'success' : 'error'; ?>"><p><strong><?php echo $t['ok'] ? 'Tes berhasil:' : 'Tes gagal.'; ?></strong> <?php echo esc_html( $t['ok'] ? $t['out'] : ( $t['err'] ? $t['err'] : 'Belum ada API key.' ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['ran'] ) && ( $r = get_transient( 'autonime_translate_run' ) ) ) : ?>
				<div class="notice notice-<?php echo $r['done'] ? 'success' : 'warning'; ?>"><p><?php echo (int) $r['done']; ?> sinopsis diterjemahkan.<?php if ( $r['errors'] ) { echo ' Gagal: ' . esc_html( implode( ' | ', array_slice( $r['errors'], 0, 3 ) ) ); } ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="autonime_translate_save">
				<?php wp_nonce_field( 'autonime_translate_save' ); ?>
				<h2>Sinopsis</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Penerjemah</th><td>
						<label style="display:block"><input type="radio" name="engine" value="claude" <?php checked( $s['engine'], 'claude' ); ?>> <strong>Claude API</strong> (disarankan: hasil natural, nama karakter &amp; istilah dijaga)</label>
						<label style="display:block"><input type="radio" name="engine" value="google" <?php checked( $s['engine'], 'google' ); ?>> Google Translate (memakai "Translator API Key" di Setting API)</label>
						<label style="display:block"><input type="radio" name="engine" value="off" <?php checked( $s['engine'], 'off' ); ?>> Jangan terjemahkan</label>
						<p class="description">Kalau Claude gagal dan Google Translate key tersedia, otomatis pakai Google sebagai cadangan.</p>
					</td></tr>
					<tr><th scope="row"><label for="tr-key">Claude API key</label></th><td><input id="tr-key" type="text" class="regular-text" name="claude_key" value="<?php echo esc_attr( $masked ); ?>" placeholder="sk-ant-..." autocomplete="off"><p class="description">Bisa memakai key yang sama dengan plugin GwiGwi Paraphraser. Kosongkan untuk mempertahankan key tersimpan.</p></td></tr>
					<tr><th scope="row"><label for="tr-base">Base URL</label></th><td><input id="tr-base" type="url" class="regular-text" name="claude_base" value="<?php echo esc_attr( $s['claude_base'] ); ?>" placeholder="https://api.anthropic.com (kosong = resmi)"><p class="description">Kosongkan untuk API resmi Anthropic. Isi bila memakai router yang mendukung format Anthropic Messages (<code>/v1/messages</code>), mis. <code>https://router.classai.id</code>, sama seperti di GwiGwi Paraphraser. Pakai API key dan nama model dari router tersebut. Berlaku untuk terjemahan sinopsis dan pengenal judul anime di artikel.</p></td></tr>
					<tr><th scope="row"><label for="tr-model">Model Claude</label></th><td><input id="tr-model" type="text" class="regular-text" name="claude_model" value="<?php echo esc_attr( $s['claude_model'] ); ?>"><p class="description">Default claude-haiku-5-5 (cepat dan murah, cukup untuk terjemahan). Kalau memakai router, tulis nama model sesuai daftar di router itu.</p></td></tr>
				</table>
				<h2>Data lain (tanpa API)</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Peran staf &amp; karya asli</th><td><label><input type="checkbox" name="roles" value="1" <?php checked( $s['roles'] ); ?>> Tampilkan dalam bahasa Indonesia</label><p class="description">Director → Sutradara, Series Composition → Komposisi Seri, Music → Musik, LIGHT_NOVEL → Light Novel, ORIGINAL → Orisinal, dan seterusnya. Hanya tampilan, data asli tidak diubah.</p></td></tr>
					<tr><th scope="row">Genre</th><td><label><input type="checkbox" name="genres" value="1" <?php checked( $s['genres'] ); ?>> Tampilkan nama genre dalam bahasa Indonesia</label><p class="description">Action → Aksi, Romance → Romansa, Sci-Fi → Fiksi Ilmiah. Hanya tampilan (halaman anime &amp; filter); URL dan term genre tidak berubah. Banyak pembaca anime Indonesia lebih terbiasa dengan nama Inggris, jadi defaultnya mati.</p></td></tr>
				</table>
				<h2>Sinopsis lama</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Masih bahasa Inggris</th><td><strong><?php echo (int) $left; ?></strong> anime terdeteksi.</td></tr>
					<tr><th scope="row">Otomatis</th><td><label><input type="checkbox" name="auto_old" value="1" <?php checked( $s['auto_old'] ); ?>> Terjemahkan 10 sinopsis lama per jam di latar belakang</label><p class="description">Berhenti sendiri kalau semua sudah selesai.</p></td></tr>
				</table>
				<?php submit_button( 'Simpan' ); ?>
			</form>

			<div style="display:flex;gap:8px;flex-wrap:wrap">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="autonime_translate_test"><?php wp_nonce_field( 'autonime_translate_test' ); ?><?php submit_button( 'Tes terjemahan', 'secondary', 'submit', false ); ?></form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="autonime_translate_run"><?php wp_nonce_field( 'autonime_translate_run' ); ?><?php submit_button( 'Terjemahkan 5 sinopsis lama sekarang', 'secondary', 'submit', false, array( 'onclick' => "this.value='Menerjemahkan...';" ) ); ?></form>
			</div>
		</div>
		<?php
	}
}
