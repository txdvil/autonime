<?php
namespace PXA\Application;

/**
 * Update otomatis dari GitHub Releases (repo publik).
 *
 * Cara kerja:
 * - Header plugin "Update URI: https://github.com/<owner>/<repo>" membuat WordPress
 *   menanyakan update lewat filter update_plugins_github.com (bukan ke wordpress.org).
 * - Kelas ini membaca rilis terbaru di GitHub; kalau tag (mis. v2.0.1) lebih baru dari
 *   versi terpasang, WordPress menampilkan "Update tersedia" dan bisa update otomatis.
 * - File yang dipasang: aset rilis bernama <slug>.zip (dibuat GitHub Actions).
 */
class GithubUpdater {

	const OWNER = 'txdvil';
	const REPO  = 'autonime';
	const SLUG  = 'autonime';
	const CACHE = 'autonime_gh_release';

	public function initialize() {
		add_filter( 'update_plugins_github.com', array( $this, 'check' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'details' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_folder' ), 10, 4 );
		add_filter( 'plugin_action_links_' . PXA_PLUGIN, array( $this, 'action_links' ) );
		add_action( 'admin_init', array( $this, 'maybe_force_check' ) );
		add_action( 'upgrader_process_complete', array( $this, 'clear_cache' ), 10, 0 );
	}

	/** Rilis terbaru dari GitHub (dicache 6 jam) */
	public static function latest( $force = false ) {
		$cached = get_site_transient( self::CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$res = wp_remote_get( 'https://api.github.com/repos/' . self::OWNER . '/' . self::REPO . '/releases/latest', array(
			'timeout' => 15,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
			),
		) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			// gagal (mis. limit API): coba lagi 1 jam lagi, jangan ganggu admin
			set_site_transient( self::CACHE, array( 'error' => true ), HOUR_IN_SECONDS );
			return array( 'error' => true );
		}
		$r = json_decode( wp_remote_retrieve_body( $res ), true );
		$package = '';
		foreach ( (array) ( isset( $r['assets'] ) ? $r['assets'] : array() ) as $a ) {
			if ( isset( $a['name'] ) && self::SLUG . '.zip' === $a['name'] ) {
				$package = $a['browser_download_url'];
				break;
			}
		}
		if ( ! $package && ! empty( $r['zipball_url'] ) ) {
			$package = $r['zipball_url']; // cadangan; nama folder dibetulkan di fix_folder()
		}
		$data = array(
			'version' => ltrim( (string) ( isset( $r['tag_name'] ) ? $r['tag_name'] : '' ), 'vV' ),
			'package' => $package,
			'url'     => isset( $r['html_url'] ) ? $r['html_url'] : 'https://github.com/' . self::OWNER . '/' . self::REPO,
			'notes'   => isset( $r['body'] ) ? (string) $r['body'] : '',
			'date'    => isset( $r['published_at'] ) ? $r['published_at'] : '',
		);
		set_site_transient( self::CACHE, $data, 6 * HOUR_IN_SECONDS );
		return $data;
	}

	/** Dipanggil WordPress saat mengecek update plugin ber-Update URI github.com */
	public function check( $update, $plugin_data, $plugin_file, $locales ) {
		if ( PXA_PLUGIN !== $plugin_file ) {
			return $update;
		}
		$r = self::latest();
		if ( ! empty( $r['error'] ) || empty( $r['version'] ) || empty( $r['package'] ) ) {
			return $update;
		}
		return array(
			'id'           => 'github.com/' . self::OWNER . '/' . self::REPO,
			'slug'         => self::SLUG,
			'version'      => $r['version'],
			'url'          => $r['url'],
			'package'      => $r['package'],
			'tested'       => get_bloginfo( 'version' ),
			'requires_php' => '7.4',
		);
	}

	/** Isi jendela "Lihat detail versi" */
	public function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$r = self::latest();
		$notes = ! empty( $r['notes'] ) ? wpautop( esc_html( $r['notes'] ) ) : '<p>Lihat catatan rilis di GitHub.</p>';
		return (object) array(
			'name'          => 'Automatic Import Anime (Autonime)',
			'slug'          => self::SLUG,
			'version'       => isset( $r['version'] ) ? $r['version'] : PXA_VERSION,
			'author'        => 'GwiGwi',
			'homepage'      => 'https://github.com/' . self::OWNER . '/' . self::REPO,
			'download_link' => isset( $r['package'] ) ? $r['package'] : '',
			'last_updated'  => isset( $r['date'] ) ? $r['date'] : '',
			'sections'      => array(
				'changelog'   => $notes,
				'description' => '<p>Import anime dari AniList, halaman daftar & single anime, kartu anime di artikel, dan terjemahan bahasa Indonesia untuk gwigwi.com.</p>',
			),
		);
	}

	/** Pastikan folder hasil ekstrak bernama "autonime" (penting kalau memakai zipball) */
	public function fix_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		if ( empty( $hook_extra['plugin'] ) || PXA_PLUGIN !== $hook_extra['plugin'] ) {
			return $source;
		}
		global $wp_filesystem;
		$wanted = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $wanted ) ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $wanted, true ) ) {
			return $wanted;
		}
		return $source;
	}

	public function action_links( $links ) {
		$url = wp_nonce_url( add_query_arg( 'autonime_check_update', 1, admin_url( 'plugins.php' ) ), 'autonime_check_update' );
		$links[] = '<a href="' . esc_url( $url ) . '">Cek update</a>';
		return $links;
	}

	/** Tombol "Cek update" di halaman Plugins: abaikan cache dan cek sekarang */
	public function maybe_force_check() {
		if ( empty( $_GET['autonime_check_update'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		check_admin_referer( 'autonime_check_update' );
		self::latest( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php?plugin_status=all' ) );
		exit;
	}

	public function clear_cache() {
		delete_site_transient( self::CACHE );
	}
}
